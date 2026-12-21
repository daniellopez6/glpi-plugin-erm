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

use GlpiPlugin\Erm\Category;
use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\StandardsConfig;
use GlpiPlugin\Erm\StandardsReader;

/** Coverage per standard and area, standards of a risk and suggestions. */
final class StandardsReaderTest extends IntegrationTestCase
{
    private const TODAY = '2026-12-21';

    /** @var list<string> */
    private array $areas = [];

    protected function setUp(): void
    {
        parent::setUp();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
        $this->areas = array_column(StandardsConfig::catalog(0, 'en_GB')['iso9001']['areas'], 'key');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
    }

    private function entity(string $name, int $parent): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => $name . bin2hex(random_bytes(3)), 'entities_id' => $parent]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    private function risk(array $o = []): int
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks', $o + [
            'name' => 'cov-' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'is_deleted' => 0,
            'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => 0, 'status' => 'identified',
            'residual_level' => 'medium', 'inherent_level' => 'medium',
        ]);
        return (int) $DB->insertId();
    }

    private function link(int $riskId, string $standard, string $area): void
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId, 'standard_key' => $standard, 'area_key' => $area]);
    }

    private function action(int $riskId, string $status = 'planned'): void
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_actions', ['plugin_erm_risks_id' => $riskId, 'entities_id' => 0, 'name' => 'a',
            'users_id' => 1, 'status' => $status, 'due_date' => '2027-06-01']);
    }

    /** A user whose only profile applies to one entity, not recursive. */
    private function userOnlyIn(string $role, int $entityId): int
    {
        global $DB;
        $uid = $this->createUser($role);
        $DB->update('glpi_profiles_users', ['entities_id' => $entityId, 'is_recursive' => 0], ['users_id' => $uid]);
        return $uid;
    }

    /** @return array<string, array<string,mixed>> area key => area */
    private function areasOf(array $coverage): array
    {
        $out = [];
        foreach ($coverage['areas'] as $area) {
            $out[$area['key']] = $area;
        }
        return $out;
    }

    public function testEveryRiskStateIsCountedAndAreaStatesFollow(): void
    {
        [$a, $b, $c, $d] = $this->areas;
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $this->loginAsSuperAdmin();
        $closed = $this->risk(['status' => 'closed']);
        $acceptedOk = $this->risk(['status' => 'accepted', 'acceptance_valid_until' => '2027-12-31']);
        $acceptedOld = $this->risk(['status' => 'accepted', 'acceptance_valid_until' => '2026-01-01']);
        $treatedWith = $this->risk(['status' => 'in_treatment']);
        $this->action($treatedWith);
        $treatedWithout = $this->risk(['status' => 'in_treatment']);
        $cancelledOnly = $this->risk(['status' => 'in_treatment']);
        $this->action($cancelledOnly, 'cancelled');
        $highOpen = $this->risk(['status' => 'identified', 'residual_level' => 'high']);
        $lowOpen = $this->risk(['status' => 'assessed', 'residual_level' => 'low']);
        foreach ([$closed, $acceptedOk, $treatedWith, $lowOpen] as $id) {
            $this->link($id, 'iso9001', $a);
        }
        foreach ([$acceptedOld, $treatedWithout, $cancelledOnly, $highOpen] as $id) {
            $this->link($id, 'iso9001', $b);
        }
        $this->link($closed, 'iso9001', $c);
        $this->link($closed, 'iso37001', $d); // another standard: not counted here

        $cov = StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB');
        $this->assertSame('iso9001', $cov['standard']['key']);
        $this->assertFalse($cov['standard']['custom']);
        $areas = $this->areasOf($cov);
        $this->assertSame(count($this->areas), count($cov['areas']));
        $this->assertSame('covered', $areas[$a]['state']);
        $this->assertSame(['treated' => 3, 'untreated' => 0, 'pending' => 1], $areas[$a]['counts']);
        $this->assertSame('at_risk', $areas[$b]['state']);
        $this->assertSame(['treated' => 0, 'untreated' => 4, 'pending' => 0], $areas[$b]['counts']);
        $this->assertSame('covered', $areas[$c]['state']);
        $this->assertSame('uncovered', $areas[$d]['state']);
        $this->assertSame([], $areas[$d]['risks']);
        $this->assertSame(['uncovered' => count($this->areas) - 3, 'at_risk' => 1, 'covered' => 2], $cov['summary']);
        $names = array_column($areas[$a]['risks'], 'state', 'id');
        $this->assertSame(['treated', 'treated', 'treated', 'pending'], array_values($names));
        $this->assertNotSame('', $areas[$a]['name']);
        $this->assertNotSame('', $areas[$a]['summary']);
    }

    public function testInactiveOrUnknownStandardGivesNothingAndGrcStandardIsInformative(): void
    {
        $this->loginAsSuperAdmin();
        $this->assertSame([], StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB'));
        $this->assertSame([], StandardsReader::coverage('nope', [], self::TODAY, 'en_GB'));
        StandardsConfig::setActive(0, ['iso27001' => true]);
        $cov = StandardsReader::coverage('iso27001', [], self::TODAY, 'en_GB');
        $this->assertTrue($cov['managed_in_grc']);
        $this->assertArrayNotHasKey('areas', $cov);
        $this->assertSame('iso27001', $cov['standard']['key']);
    }

    public function testUnreadableRisksAreNeverCountedNorListed(): void
    {
        $mine = $this->entity('mine', 0);
        $theirs = $this->entity('theirs', 0);
        $a = $this->areas[0];
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $visible = $this->risk(['entities_id' => $mine, 'residual_level' => 'high']);
        $hiddenEntity = $this->risk(['entities_id' => $theirs, 'residual_level' => 'high']);
        $deleted = $this->risk(['entities_id' => $mine, 'is_deleted' => 1, 'residual_level' => 'high']);
        foreach ([$visible, $hiddenEntity, $deleted] as $id) {
            $this->link($id, 'iso9001', $a);
        }
        $this->loginAs($this->userOnlyIn('manager', $mine));
        $area = $this->areasOf(StandardsReader::coverage('iso9001', ['entities_id' => $mine], self::TODAY, 'en_GB'))[$a];
        $this->assertSame([$visible], array_column($area['risks'], 'id'));
        $this->assertSame(1, $area['counts']['untreated']);
        $this->assertStringNotContainsString((string) $hiddenEntity, json_encode(StandardsReader::forRisk($hiddenEntity)));
        $this->assertSame([], StandardsReader::forRisk($hiddenEntity));
    }

    public function testOwnOnlyUserSeesOnlyOwnRisks(): void
    {
        global $DB;
        $a = $this->areas[0];
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $uid = $this->createUser('owner');
        $own = $this->risk(['users_id' => $uid, 'residual_level' => 'high']);
        $foreign = $this->risk(['users_id' => $uid + 100000, 'residual_level' => 'high']);
        $this->link($own, 'iso9001', $a);
        $this->link($foreign, 'iso9001', $a);
        $this->loginAs($uid);
        $area = $this->areasOf(StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB'))[$a];
        $this->assertSame([$own], array_column($area['risks'], 'id'));
        $this->assertSame([], StandardsReader::forRisk($foreign));
        $this->assertNotSame([], StandardsReader::forRisk($own));
    }

    public function testEntityFilterAndInheritedActivation(): void
    {
        $parent = $this->entity('p', 0);
        $child = $this->entity('c', $parent);
        $a = $this->areas[0];
        StandardsConfig::setActive($parent, ['iso9001' => true]);
        $inParent = $this->risk(['entities_id' => $parent]);
        $inChild = $this->risk(['entities_id' => $child]);
        $this->link($inParent, 'iso9001', $a);
        $this->link($inChild, 'iso9001', $a);
        $this->loginAsSuperAdmin();
        $all = $this->areasOf(StandardsReader::coverage('iso9001', ['entities_id' => $parent], self::TODAY, 'en_GB'))[$a];
        $this->assertEqualsCanonicalizing([$inParent, $inChild], array_column($all['risks'], 'id'));
        $only = $this->areasOf(StandardsReader::coverage('iso9001', ['entities_id' => $child], self::TODAY, 'en_GB'))[$a];
        $this->assertSame([$inChild], array_column($only['risks'], 'id'), 'the child inherits the activation');
        StandardsConfig::setActive($child, ['iso9001' => false]);
        $this->assertSame([], StandardsReader::coverage('iso9001', ['entities_id' => $child], self::TODAY, 'en_GB'));
    }

    public function testCustomStandardCoverageUsesItsOwnAreas(): void
    {
        $e = $this->entity('e', 0);
        StandardsConfig::saveCustomStandard($e, ['key' => 'custom:ohs', 'name' => 'Occupational safety', 'areas' => [
            ['key' => 'falls', 'name' => 'Falls', 'summary' => 'Work at height.'], ['key' => 'noise', 'name' => 'Noise', 'summary' => 'Hearing.'],
        ]]);
        StandardsConfig::setActive($e, ['custom:ohs' => true]);
        $r = $this->risk(['entities_id' => $e, 'residual_level' => 'critical']);
        $this->link($r, 'custom:ohs', 'falls');
        $cov = StandardsReader::coverage('custom:ohs', ['entities_id' => $e], self::TODAY, 'en_GB');
        $this->assertTrue($cov['standard']['custom']);
        $this->assertSame('Occupational safety', $cov['standard']['title']);
        $this->assertSame(['uncovered' => 1, 'at_risk' => 1, 'covered' => 0], $cov['summary']);
        $this->assertSame(['falls', 'noise'], array_column($cov['areas'], 'key'));
    }

    public function testQueryCountDoesNotDependOnTheNumberOfRisks(): void
    {
        $a = $this->areas[0];
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $this->loginAsSuperAdmin();
        for ($i = 0; $i < 5; $i++) {
            $id = $this->risk(['status' => 'in_treatment']);
            $this->action($id);
            $this->link($id, 'iso9001', $a);
        }
        StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB');
        $five = StandardsReader::lastQueryCount();
        for ($i = 0; $i < 20; $i++) {
            $id = $this->risk(['status' => 'in_treatment']);
            $this->action($id);
            $this->link($id, 'iso9001', $this->areas[$i % 3]);
        }
        $cov = StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB');
        $this->assertCount(25, array_merge(...array_column($cov['areas'], 'risks')));
        $this->assertSame($five, StandardsReader::lastQueryCount());
        $this->assertGreaterThan(0, $five);
        $this->assertLessThanOrEqual(3, $five);
    }

    // ---- standards of a risk ----

    public function testForRiskListsLinksAndSuggestionsExcludingLinked(): void
    {
        StandardsConfig::setActive(0, ['iso9001' => true, 'iso37001' => true]);
        $this->loginAsSuperAdmin();
        $cat = StandardsConfig::catalog(0, 'en_GB');
        // Find a category that has a key and an area suggesting it in an active standard
        $target = null;
        foreach (['iso9001', 'iso37001'] as $std) {
            foreach ($cat[$std]['areas'] as $area) {
                foreach ($area['suggest_categories'] as $ck) {
                    $id = Category::idByKey($ck);
                    if ($id > 0 && $target === null) {
                        $target = ['std' => $std, 'area' => $area['key'], 'category' => $id];
                    }
                }
            }
        }
        $this->assertNotNull($target, 'a shipped area suggests an existing category');
        $risk = $this->risk(['plugin_erm_categories_id' => $target['category']]);
        $res = StandardsReader::forRisk($risk, 'en_GB');
        $suggested = array_map(static fn(array $s): string => $s['standard_key'] . '/' . $s['area_key'], $res['suggestions']);
        $this->assertContains($target['std'] . '/' . $target['area'], $suggested);
        $this->assertSame([], $res['linked']);
        $this->assertSame(1, \GlpiPlugin\Erm\StandardsConfig::linkAreas($risk, [[$target['std'], $target['area']]])['saved']);
        $res = StandardsReader::forRisk($risk, 'en_GB');
        $this->assertSame($target['std'] . '/' . $target['area'], $res['linked'][0]['standard_key'] . '/' . $res['linked'][0]['area_key']);
        $this->assertNotSame('', $res['linked'][0]['area_name']);
        $suggested = array_map(static fn(array $s): string => $s['standard_key'] . '/' . $s['area_key'], $res['suggestions']);
        $this->assertNotContains($target['std'] . '/' . $target['area'], $suggested, 'already linked');
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $risk]), 'suggestions never link by themselves');
    }

    public function testForRiskSuggestsOnlyFromActiveStandardsAndNothingWithoutCategoryKey(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $risk = $this->risk();
        $this->assertSame([], StandardsReader::forRisk($risk, 'en_GB')['suggestions'], 'nothing active');
        StandardsConfig::setActive(0, ['iso9001' => true, 'iso37001' => true, 'iso37301' => true, 'iso26000' => true]);
        StandardsConfig::resetCache();
        $plain = (int) (new Category())->add(['name' => 'Renamed ' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'plugin_erm_categories_id' => 0]);
        EntityConfig::resetCache();
        $DB->update('glpi_plugin_erm_risks', ['plugin_erm_categories_id' => $plain], ['id' => $risk]);
        $this->assertSame([], StandardsReader::forRisk($risk, 'en_GB')['suggestions']);
    }

    public function testActiveStandardsForTheScreens(): void
    {
        $e = $this->entity('e', 0);
        StandardsConfig::setActive($e, ['iso9001' => true, 'iso27001' => true]);
        $list = StandardsReader::activeStandards($e, 'es_AR');
        $this->assertSame(['iso9001', 'iso27001'], array_column($list, 'key'));
        $this->assertTrue($list[1]['managed_in_grc']);
        $this->assertNotEmpty($list[0]['areas']);
        $this->assertSame([], StandardsReader::activeStandards(0, 'es_AR'));
    }

    public function testWithoutFilterRisksOfAnEntityWhereTheStandardIsOffAreNotCounted(): void
    {
        $parent = $this->entity('p', 0);
        $child = $this->entity('c', $parent);
        $a = $this->areas[0];
        StandardsConfig::setActive($parent, ['iso9001' => true]);
        StandardsConfig::setActive($child, ['iso9001' => false]);
        $inParent = $this->risk(['entities_id' => $parent]);
        $inChild = $this->risk(['entities_id' => $child]);
        $this->link($inParent, 'iso9001', $a);
        $this->link($inChild, 'iso9001', $a);
        $this->loginAsSuperAdmin();
        \Session::changeActiveEntities($parent, true);
        $area = $this->areasOf(StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB'))[$a];
        $this->assertSame([$inParent], array_column($area['risks'], 'id'));
    }

    public function testWithoutFilterOnlyTheActiveEntityTreeCounts(): void
    {
        $x = $this->entity('x', 0);
        $y = $this->entity('y', 0);
        $a = $this->areas[0];
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $rx = $this->risk(['entities_id' => $x]);
        $ry = $this->risk(['entities_id' => $y]);
        $this->link($rx, 'iso9001', $a);
        $this->link($ry, 'iso9001', $a);
        $this->loginAsSuperAdmin();
        \Session::changeActiveEntities($x, true);
        $area = $this->areasOf(StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB'))[$a];
        $this->assertSame([$rx], array_column($area['risks'], 'id'));
    }

    public function testNoAccessToTheEntityGivesNothing(): void
    {
        $mine = $this->entity('mine', 0);
        $theirs = $this->entity('theirs', 0);
        StandardsConfig::saveCustomStandard($theirs, ['key' => 'custom:secret', 'name' => 'Secret standard', 'areas' => [
            ['key' => 'zone', 'name' => 'Secret zone', 'summary' => 'Hidden text.'],
        ]]);
        StandardsConfig::setActive($theirs, ['custom:secret' => true, 'iso9001' => true]);
        $risk = $this->risk(['entities_id' => $theirs]);
        $this->link($risk, 'custom:secret', 'zone');
        $this->loginAs($this->userOnlyIn('manager', $mine));
        $this->assertSame([], StandardsReader::coverage('custom:secret', ['entities_id' => $theirs], self::TODAY, 'en_GB'));
        $this->assertSame([], StandardsReader::coverage('iso9001', ['entities_id' => $theirs], self::TODAY, 'en_GB'));
        $this->assertSame([], StandardsReader::activeStandards($theirs, 'en_GB'));
        $this->assertSame([], StandardsReader::forRisk($risk, 'en_GB'));
        // A user with no right to read risks gets nothing even for an entity they can reach
        StandardsConfig::setActive($mine, ['iso9001' => true]);
        $this->assertNotSame([], StandardsReader::activeStandards($mine, 'en_GB'));
    }
}
