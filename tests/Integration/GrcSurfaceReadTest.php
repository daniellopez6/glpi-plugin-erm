<?php

/**
 * -------------------------------------------------------------------------
 * ERM - Enterprise Risk Management plugin for GLPI
 * Copyright (C) 2026 daniellopez6
 * https://github.com/daniellopez6/glpi-plugin-erm
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Erm\Tests\Integration;

use GlpiPlugin\Erm\Consolidated;
use GlpiPlugin\Erm\ControlFeed;
use GlpiPlugin\Erm\Notifier;
use GlpiPlugin\Erm\Risk;
use GlpiPlugin\Erm\Risk_Item;

/**
 * ERM reads the controls of a risk through the GRC Manager classes: visibility of each control and of the linked
 * ISMS risks, entities, and the cron running in the session of the risk owner.
 */
final class GrcSurfaceReadTest extends IntegrationTestCase
{
    private const NS = 'GlpiPlugin\\Grcmanager\\';

    protected function setUp(): void
    {
        parent::setUp();
        if (!\Plugin::isPluginActive('grcmanager')) {
            $this->markTestSkipped('GLPI GRC Manager is not installed');
        }
    }

    private function rightOf(string $class): string
    {
        return (self::NS . $class)::$rightname;
    }

    /** User of the audit role whose profile reads exactly the given GRC Manager classes. */
    private function userReading(array $classes, int $entity = 0, bool $recursive = true): int
    {
        global $DB;
        $uid = $this->createUser('audit');
        $DB->update('glpi_profiles_users', ['entities_id' => $entity, 'is_recursive' => (int) $recursive], ['users_id' => $uid]);
        $pid = (int) $DB->request(['SELECT' => 'profiles_id', 'FROM' => 'glpi_profiles_users', 'WHERE' => ['users_id' => $uid]])->current()['profiles_id'];
        $rights = [];
        foreach (['Risk', 'Control', 'ControlTest'] as $c) {
            $rights[$this->rightOf($c)] = ($rights[$this->rightOf($c)] ?? 0) | (in_array($c, $classes, true) ? READ : 0);
        }
        foreach ($rights as $name => $value) {
            $DB->delete('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name]);
            $DB->insert('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name, 'rights' => $value]);
        }
        return $uid;
    }

    private function entity(string $name): int
    {
        global $DB;
        $DB->insert('glpi_entities', ['name' => $name, 'entities_id' => 0, 'completename' => $name, 'level' => 2]);
        return (int) $DB->insertId();
    }

    private function grcRisk(string $title, int $entity = 0): int
    {
        global $DB;
        $DB->insert((self::NS . 'Risk')::getTable(), ['title' => $title, 'entities_id' => $entity, 'is_recursive' => 0]);
        return (int) $DB->insertId();
    }

    /** @param list<string> $results test results, oldest first */
    private function grcControl(string $code, array $results = [], array $risks = []): int
    {
        global $DB;
        // Controls are global in GRC Manager: they carry no entity, the entity of a link is the one of its risk
        $DB->insert((self::NS . 'Control')::getTable(), ['code' => $code, 'theme' => 'organizational']);
        $id = (int) $DB->insertId();
        foreach ($risks as $riskId) {
            $DB->insert('glpi_plugin_grcmanager_controls_risks', ['plugin_grcmanager_controls_id' => $id, 'plugin_grcmanager_risks_id' => $riskId]);
        }
        foreach ($results as $i => $result) {
            $DB->insert((self::NS . 'ControlTest')::getTable(), ['plugin_grcmanager_controls_id' => $id,
                'test_date' => '2026-01-' . sprintf('%02d', $i + 1), 'result' => $result]);
        }
        return $id;
    }

    private function ermRisk(array $links, int $owner = 0, int $entity = 0): int
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $id = (int) (new Risk())->add(['name' => 'Surface risk', 'entities_id' => $entity, 'users_id' => $owner,
            'plugin_erm_categories_id' => $this->categoryId()]);
        $this->assertGreaterThan(0, $id);
        foreach ($links as [$itemtype, $itemId]) {
            // Straight into ERM's own table: the link rules are not what is under test here
            $DB->insert(Risk_Item::getTable(), ['plugin_erm_risks_id' => $id, 'itemtype' => $itemtype, 'items_id' => $itemId]);
        }
        return $id;
    }

    /** @return list<string> control codes of a risk as the current user sees them */
    private function codes(int $riskId): array
    {
        return array_column(ControlFeed::controlsByRisk([$riskId])[$riskId] ?? [], 'code');
    }

    public function testDirectAndIsmsControlsAreListedWithTheirLastTest(): void
    {
        $isms = $this->grcRisk('Surface ISMS');
        $direct = $this->grcControl('SRF-1', ['effective', 'ineffective']);
        $this->grcControl('SRF-2', ['partial'], [$isms]);
        $risk = $this->ermRisk([[ControlFeed::GRC_CONTROL, $direct], [Consolidated::GRC_RISK, $isms]]);
        $this->loginAs($this->userReading(['Risk', 'Control', 'ControlTest']));
        $this->assertTrue(ControlFeed::available());
        $feed = ControlFeed::controlsByRisk([$risk])[$risk];
        $this->assertSame(['SRF-1', 'SRF-2'], array_column($feed, 'code'));
        $this->assertSame(['ineffective', 'partial'], array_column($feed, 'result'));
        $this->assertSame(1, ControlFeed::summaryByRisk([$risk])[$risk]['ineffective']);
    }

    public function testControlRightWithoutRiskRightHidesTheControlsOfLinkedRisks(): void
    {
        $isms = $this->grcRisk('Surface ISMS');
        $direct = $this->grcControl('SRF-1', ['effective']);
        $this->grcControl('SRF-2', ['effective'], [$isms]);
        $risk = $this->ermRisk([[ControlFeed::GRC_CONTROL, $direct], [Consolidated::GRC_RISK, $isms]]);
        if ($this->rightOf('Risk') === $this->rightOf('Control')) {
            $this->markTestSkipped('This GRC Manager protects risks and controls with one right');
        }
        $this->loginAs($this->userReading(['Control']));
        $this->assertSame(['SRF-1'], $this->codes($risk), 'Without the right on risks, controls reached through a GRC risk are not listed');
    }

    public function testNoControlRightShowsNothing(): void
    {
        $control = $this->grcControl('SRF-1', ['effective']);
        $risk = $this->ermRisk([[ControlFeed::GRC_CONTROL, $control]]);
        if ($this->rightOf('Risk') === $this->rightOf('Control')) {
            $this->markTestSkipped('This GRC Manager protects risks and controls with one right');
        }
        $this->loginAs($this->userReading(['Risk']));
        $this->assertSame([], ControlFeed::controlsByRisk([$risk]));
    }

    public function testControlsReachedThroughRisksOfAnotherEntityAreNotListed(): void
    {
        $mine = $this->entity('Surface mine');
        $other = $this->entity('Surface other');
        $isms = $this->grcRisk('Surface mine ISMS', $mine);
        $foreign = $this->grcRisk('Surface other ISMS', $other);
        $this->grcControl('SRF-1', ['effective'], [$isms]);
        $this->grcControl('SRF-2', ['effective'], [$foreign]);
        $risk = $this->ermRisk([[Consolidated::GRC_RISK, $isms], [Consolidated::GRC_RISK, $foreign]]);
        $this->loginAs($this->userReading(['Risk', 'Control', 'ControlTest'], $mine, false));
        $this->assertSame(['SRF-1'], $this->codes($risk));
    }

    public function testLinkedGrcRiskTheReaderCannotSeeIsNotListed(): void
    {
        $mine = $this->entity('Surface mine');
        $other = $this->entity('Surface other');
        $seen = $this->grcRisk('Surface seen', $mine);
        $this->grcControl('SRF-9', ['effective'], [$seen]);
        $unseen = $this->grcRisk('Surface unseen', $other);
        $this->grcControl('SRF-1', ['effective'], [$unseen]);
        $risk = $this->ermRisk([[Consolidated::GRC_RISK, $unseen]]);
        $this->loginAs($this->userReading(['Risk', 'Control', 'ControlTest'], $mine, false));
        $this->assertSame([], $this->codes($risk));
        $seenRisk = $this->ermRisk([[Consolidated::GRC_RISK, $seen]]);
        $this->loginAs($this->userReading(['Risk', 'Control', 'ControlTest'], $mine, false));
        $this->assertSame(['SRF-9'], $this->codes($seenRisk), 'The visible linked risk does list its control');
    }

    public function testGrcRisksAreReadByTheirClassAndSupplierRisksHaveNoOwner(): void
    {
        global $DB;
        $this->grcRisk('Surface ISMS');
        $DB->insert((self::NS . 'SupplierRisk')::getTable(), ['title' => 'Surface supplier', 'entities_id' => 0, 'is_recursive' => 1, 'risk_level' => 'high']);
        $this->loginAsSuperAdmin();
        Consolidated::resetCache();
        $rows = Consolidated::grcRisks();
        $this->assertContains('Surface ISMS', array_column($rows['isms'], 'title'));
        $supplier = array_values(array_filter($rows['suppliers'], fn($r) => $r['title'] === 'Surface supplier'));
        $this->assertSame('', $supplier[0]['owner']);
        $this->assertSame('high', $supplier[0]['level']);
    }

    /** @return list<array<string,mixed>> control_failed alerts of the risk raised by the cron */
    private function failedAlerts(int $riskId): array
    {
        $alerts = Notifier::collect(date('Y-m-d'))[$riskId] ?? [];
        return array_values(array_filter($alerts, fn($a) => $a['type'] === 'control_failed'));
    }

    public function testCronAlertsUseTheSessionOfTheRiskOwner(): void
    {
        $control = $this->grcControl('SRF-1', ['effective', 'ineffective']);
        $owner = $this->userReading(['Control', 'ControlTest']);
        $risk = $this->ermRisk([[ControlFeed::GRC_CONTROL, $control]], $owner);
        $_SESSION = ['marker' => 'cron'];
        $alerts = $this->failedAlerts($risk);
        $this->assertCount(1, $alerts);
        $this->assertSame($owner, $alerts[0]['users_id']);
        $this->assertSame(['marker' => 'cron'], $_SESSION, 'The session before the cron is restored');
    }

    public function testCronRaisesNoAlertWhenTheOwnerCannotSeeTheControls(): void
    {
        if ($this->rightOf('Risk') === $this->rightOf('Control')) {
            $this->markTestSkipped('This GRC Manager protects risks and controls with one right');
        }
        $control = $this->grcControl('SRF-1', ['ineffective']);
        $owner = $this->userReading(['Risk']);
        $risk = $this->ermRisk([[ControlFeed::GRC_CONTROL, $control]], $owner);
        $this->assertSame([], $this->failedAlerts($risk));
    }

    public function testCronSkipsInactiveOwners(): void
    {
        global $DB;
        $control = $this->grcControl('SRF-1', ['ineffective']);
        $owner = $this->userReading(['Control', 'ControlTest']);
        $risk = $this->ermRisk([[ControlFeed::GRC_CONTROL, $control]], $owner);
        $DB->update('glpi_users', ['is_active' => 0], ['id' => $owner]);
        $this->assertSame([], $this->failedAlerts($risk));
        $DB->update('glpi_users', ['is_active' => 1, 'is_deleted' => 1], ['id' => $owner]);
        $this->assertSame([], $this->failedAlerts($risk));
    }

    public function testAsOwnerRestoresTheSessionAndAFailureDoesNotBlockTheNextOwner(): void
    {
        $first = $this->userReading(['Control']);
        $second = $this->userReading(['Control']);
        $_SESSION = ['marker' => 'before'];
        $this->assertNull(Notifier::asOwner($first, function () {
            throw new \RuntimeException('boom');
        }));
        $this->assertSame(['marker' => 'before'], $_SESSION, 'The session is restored after a failure');
        $this->assertSame($second, Notifier::asOwner($second, fn() => (int) \Session::getLoginUserID()));
        $this->assertSame(['marker' => 'before'], $_SESSION);
    }

    public function testControlRisksAreMemoizedPerRequestAndResetClearsThem(): void
    {
        global $DB;
        $isms = $this->grcRisk('Surface ISMS');
        $this->grcControl('SRF-1', ['effective'], [$isms]);
        $this->loginAs($this->userReading(['Risk', 'Control']));
        $this->assertCount(1, \GlpiPlugin\Erm\GrcReader::controlRisks([$isms]));
        $DB->delete('glpi_plugin_grcmanager_controls_risks', ['plugin_grcmanager_risks_id' => $isms]);
        $this->assertCount(1, \GlpiPlugin\Erm\GrcReader::controlRisks([$isms]), 'Second read comes from the cache');
        \GlpiPlugin\Erm\GrcReader::resetCache();
        $this->assertSame([], \GlpiPlugin\Erm\GrcReader::controlRisks([$isms]));
    }

    public function testAsOwnerKeepsThePhpSessionOfTheCaller(): void
    {
        $owner = $this->userReading(['Control']);
        $_SESSION = ['valid_id' => 'caller-session', 'marker' => 'caller'];
        $phpSession = session_id();
        $seen = Notifier::asOwner($owner, fn() => [(int) \Session::getLoginUserID(), $_SESSION['valid_id'] ?? null]);
        $this->assertSame($owner, $seen[0]);
        $this->assertSame(['valid_id' => 'caller-session', 'marker' => 'caller'], $_SESSION, 'The caller session, valid_id included, is back untouched');
        $this->assertSame($phpSession, session_id(), 'The PHP session id did not change (temporary init: no regeneration)');
    }

    public function testOwnerWhoseDefaultEntityIsASiblingStillGetsTheAlert(): void
    {
        global $DB;
        $a = $this->entity('Surface A');
        $b = $this->entity('Surface B');
        $isms = $this->grcRisk('Surface ISMS in A', $a);
        $this->grcControl('SRF-1', ['ineffective'], [$isms]);
        $owner = $this->userReading(['Risk', 'Control', 'ControlTest'], $a, false);
        // Same profile also in B, and B is the owner's default entity
        $profile = (int) $DB->request(['SELECT' => 'profiles_id', 'FROM' => 'glpi_profiles_users', 'WHERE' => ['users_id' => $owner]])->current()['profiles_id'];
        $DB->insert('glpi_profiles_users', ['users_id' => $owner, 'profiles_id' => $profile, 'entities_id' => $b, 'is_recursive' => 0, 'is_dynamic' => 0]);
        $DB->update('glpi_users', ['entities_id' => $b], ['id' => $owner]);
        $risk = $this->ermRisk([[Consolidated::GRC_RISK, $isms]], $owner, $a);
        $alerts = $this->failedAlerts($risk);
        $this->assertCount(1, $alerts, 'The owner reaches the controls through entity A even though the default entity is B');
    }
}
