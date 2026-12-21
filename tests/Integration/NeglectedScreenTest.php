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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\Neglected;
use GlpiPlugin\Erm\NeglectConfig;
use GlpiPlugin\Erm\Rights;

/** Neglected risks screen and the deadlines form of the entity tab. */
final class NeglectedScreenTest extends IntegrationTestCase
{
    private const TODAY = '2026-12-20';

    protected function setUp(): void
    {
        parent::setUp();
        NeglectConfig::resetCache();
        EntityConfig::resetCache();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        NeglectConfig::resetCache();
    }

    private function render(callable $fn): string
    {
        ob_start();
        try {
            $fn();
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    /** Raw insert: dates and states are the point, so no trigger may touch them. */
    private function risk(array $o = []): int
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks', $o + [
            'name' => 'screen-' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'is_deleted' => 0,
            'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => 0, 'status' => 'identified',
            'residual_level' => 'medium', 'inherent_level' => 'medium', 'date_creation' => '2026-01-01 00:00:00',
        ]);
        return (int) $DB->insertId();
    }

    private function entity(string $name): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => $name . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    public function testPageRendersForAUserWithRightsAndEscapesRiskNames(): void
    {
        $name = '<b>Bad ' . bin2hex(random_bytes(3)) . '</b>';
        $this->risk(['name' => $name]);
        $this->loginAsSuperAdmin();
        $html = $this->render(fn() => Neglected::show([], self::TODAY));
        $this->assertStringContainsString(htmlescape($name), $html);
        $this->assertStringNotContainsString($name, $html);
        $this->assertStringContainsString(htmlescape(__('What is a neglected risk?', 'erm')), $html);
        // Created in January and checked in December: three times the deadline, the Committee level, with its text
        $this->assertStringContainsString('3/3', $html);
        $this->assertStringContainsString(htmlescape(__('Level 3: the Committee is told', 'erm')), $html);
        $this->assertStringContainsString('for="neglected_entity"', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function testEmptyStateSentence(): void
    {
        $this->loginAsSuperAdmin();
        $html = $this->render(fn() => Neglected::show(['reason' => 'no_treatment'], self::TODAY));
        $this->assertStringContainsString(htmlescape(__('No risk is neglected with these filters.', 'erm')), $html);
    }

    public function testDeniedWithoutTheRightAndMenuEntryOnlyWithIt(): void
    {
        $this->loginAsSuperAdmin();
        $this->assertTrue(Neglected::canView());
        $this->assertIsArray(Neglected::getMenuContent());

        $_SESSION['glpiactiveprofile'][Rights::RISK] = 0;
        $this->assertFalse(Neglected::canView());
        $this->assertFalse(Neglected::getMenuContent());
        $this->expectException(AccessDeniedHttpException::class);
        Neglected::show([], self::TODAY);
    }

    public function testFiltersRejectUnknownValues(): void
    {
        $this->loginAsSuperAdmin();
        $this->assertSame([], Neglected::filters(['level' => 'extreme', 'reason' => 'x; DROP', 'entities_id' => 'abc']));
        $this->assertSame([], Neglected::filters(['level' => ['high'], 'reason' => ['no_treatment'], 'entities_id' => ['1']]));
        $this->assertSame(['level' => 'high', 'reason' => 'no_treatment'], Neglected::filters(['level' => 'high', 'reason' => 'no_treatment']));
        $this->assertSame([], Neglected::filters(['entities_id' => '-1']));
        $this->assertSame([], Neglected::filters(['entities_id' => '']));
        $this->assertSame(['entities_id' => 0], Neglected::filters(['entities_id' => '0']));
    }

    public function testFilterByLevelAndReasonReachesTheList(): void
    {
        $med = $this->risk(['name' => 'med-' . bin2hex(random_bytes(3))]);
        $high = $this->risk(['name' => 'high-' . bin2hex(random_bytes(3)), 'residual_level' => 'high']);
        $this->assertGreaterThan(0, $med + $high);
        $this->loginAsSuperAdmin();
        $rows = Neglected::rows(Neglected::filters(['level' => 'high']), self::TODAY);
        $this->assertSame([$high], array_column($rows, 'id'));
    }

    public function testAnEntityTheUserCannotSeeIsIgnoredAndNotSelectable(): void
    {
        $a = $this->entity('a');
        $b = $this->entity('b');
        global $DB;
        $uid = $this->createUser('audit');
        $DB->delete('glpi_profiles_users', ['users_id' => $uid]);
        $DB->insert('glpi_profiles_users', ['users_id' => $uid, 'profiles_id' => $this->roleProfile('audit'),
            'entities_id' => $a, 'is_recursive' => 0, 'is_dynamic' => 0]);
        $inB = $this->risk(['entities_id' => $b, 'name' => 'secret-b-' . bin2hex(random_bytes(3))]);
        $this->loginAs($uid);
        $this->assertSame([], Neglected::filters(['entities_id' => (string) $b]));
        $this->assertArrayNotHasKey('entities_id', Neglected::filters(['entities_id' => (string) $b]));
        $html = $this->render(fn() => Neglected::show(['entities_id' => (string) $b], self::TODAY));
        $this->assertStringNotContainsString('value="' . $b . '"', $html);
        $this->assertStringNotContainsString('secret-b-', $html);
        $this->assertGreaterThan(0, $inB);
    }

    public function testPreviewOnlyForWhoCanConfigureAndRespectsTheRisksTheyCanSee(): void
    {
        $owner = $this->createUser('owner');
        $this->risk(['users_id' => $owner, 'residual_level' => 'critical', 'name' => 'prev-' . bin2hex(random_bytes(3))]);
        $this->loginAsSuperAdmin();
        $html = $this->render(fn() => Neglected::show([], self::TODAY));
        $this->assertStringContainsString(htmlescape(__('Notices the next run would send', 'erm')), $html);

        $this->loginAs($this->createUser('audit'));
        $html = $this->render(fn() => Neglected::show([], self::TODAY));
        $this->assertStringNotContainsString(htmlescape(__('Notices the next run would send', 'erm')), $html);
    }

    // ---- deadlines form ----

    public function testSaveFromPostNeedsTheRightToConfigure(): void
    {
        $this->loginAs($this->createUser('audit'));
        try {
            Neglected::saveFromPost(0, ['neglect' => ['*' => ['high' => '10']]]);
            $this->fail('AccessDenied expected');
        } catch (AccessDeniedHttpException) {
            $this->assertSame(0, countElementsInTable('glpi_plugin_erm_neglectpolicies'));
        }
    }

    public function testSaveFromPostSavesAndSurfacesErrorsPerCell(): void
    {
        $this->loginAsSuperAdmin();
        $ok = Neglected::saveFromPost(0, ['neglect' => ['*' => ['high' => ' 10 ', 'low' => '']]]);
        $this->assertSame(1, $ok['saved']);
        $this->assertSame([], $ok['messages']);
        NeglectConfig::resetCache();
        $this->assertSame(10, NeglectConfig::overrides()['*'][0]['high']);

        $bad = Neglected::saveFromPost(0, ['neglect' => ['*' => ['high' => '999', 'medium' => 'x'], '<i>' => ['low' => '5']]]);
        $this->assertSame(0, $bad['saved']);
        $this->assertCount(3, $bad['messages']);
        $all = implode(' ', $bad['messages']);
        $this->assertStringContainsString('&lt;i&gt;', $all);
        $this->assertStringNotContainsString('<i>', $all);
        $this->assertStringContainsString(Neglected::errorText(['code' => 'invalid_days', 'cell' => '*.high']), $all);
        $this->assertSame(10, NeglectConfig::overrides()['*'][0]['high'], 'a rejected form changes nothing');
    }

    public function testEntityTabShowsTheDeadlinesMatrixWithEffectiveValues(): void
    {
        $this->loginAsSuperAdmin();
        NeglectConfig::saveMatrix(0, ['*' => ['critical' => 3]]);
        $entity = new \Entity();
        $entity->getFromDB(0);
        $html = $this->render(fn() => EntityConfig::displayTabContentForItem($entity));
        $this->assertStringContainsString(htmlescape(__('Neglected risks deadlines', 'erm')), $html);
        $this->assertStringContainsString('name="neglect[*][critical]"', $html);
        $this->assertStringContainsString('value="3"', $html);
        $this->assertStringContainsString('placeholder="15"', $html);
        $this->assertStringContainsString('front/neglectpolicy.form.php', $html);
    }

    public function testMatrixViewShowsInheritedValueFromTheParent(): void
    {
        $child = $this->entity('child');
        NeglectConfig::saveMatrix(0, ['*' => ['high' => 20]]);
        $rows = NeglectConfig::matrixView($child);
        $general = $rows[0];
        $this->assertSame('*', $general['key']);
        $high = array_values(array_filter($general['cells'], fn($c) => $c['level'] === 'high'))[0];
        $this->assertSame(['', 20, 'inherited'], [$high['input'], $high['effective'], $high['origin']]);
    }

    public function testRootEntityIsADistinctOptionAndAllIsTheDefault(): void
    {
        $child = $this->entity('c');
        $inRoot = $this->risk(['name' => 'in-root-' . bin2hex(random_bytes(3))]);
        $inChild = $this->risk(['entities_id' => $child, 'name' => 'in-child-' . bin2hex(random_bytes(3))]);
        $this->loginAsSuperAdmin();

        $html = $this->render(fn() => Neglected::show([], self::TODAY));
        $this->assertMatchesRegularExpression('#<option value="" selected>#', $html);
        $this->assertDoesNotMatchRegularExpression('#<option value="0"[^>]*selected#', $html);
        $this->assertStringContainsString('<option value="0"', $html);

        $html = $this->render(fn() => Neglected::show(['entities_id' => '0'], self::TODAY));
        $this->assertMatchesRegularExpression('#<option value="0"\s+selected#', $html);
        $this->assertDoesNotMatchRegularExpression('#<option value="" selected>#', $html);
        $rows = Neglected::rows(Neglected::filters(['entities_id' => '0']), self::TODAY);
        $this->assertEqualsCanonicalizing([$inRoot, $inChild], array_column($rows, 'id'));
        $rows = Neglected::rows(Neglected::filters(['entities_id' => (string) $child]), self::TODAY);
        $this->assertSame([$inChild], array_column($rows, 'id'));
    }

    public function testPreviewListsRowsEscapesNamesAndOmitsRisksTheViewerCannotRead(): void
    {
        global $DB;
        $a = $this->entity('pa');
        $b = $this->entity('pb');
        $uid = $this->createUser('manager');
        $DB->delete('glpi_profiles_users', ['users_id' => $uid]);
        $DB->insert('glpi_profiles_users', ['users_id' => $uid, 'profiles_id' => $this->roleProfile('manager'),
            'entities_id' => $a, 'is_recursive' => 0, 'is_dynamic' => 0]);
        $visible = '<i>Visible ' . bin2hex(random_bytes(3)) . '</i>';
        $this->risk(['entities_id' => $a, 'users_id' => $uid, 'residual_level' => 'critical', 'name' => $visible]);
        $this->risk(['entities_id' => $b, 'users_id' => $uid, 'residual_level' => 'critical', 'name' => 'hidden-b-' . bin2hex(random_bytes(3))]);
        $this->loginAs($uid);
        $this->assertTrue(\GlpiPlugin\Erm\NeglectConfig::canConfigure($a));

        $html = $this->render(fn() => Neglected::show([], self::TODAY));
        $start = strpos($html, htmlescape(__('Notices the next run would send', 'erm')));
        $this->assertNotFalse($start);
        $preview = substr($html, $start);
        $this->assertStringContainsString(htmlescape($visible), $preview);
        $this->assertStringNotContainsString($visible, $preview);
        $this->assertStringNotContainsString('hidden-b-', $html);
    }

    public function testEntityTabIsReadOnlyWithoutTheUpdateRight(): void
    {
        $this->loginAsSuperAdmin();
        $_SESSION['glpiactiveprofile'][Rights::CONFIG] = READ;
        $entity = new \Entity();
        $entity->getFromDB(0);
        $html = $this->render(fn() => EntityConfig::displayTabContentForItem($entity));
        $start = strpos($html, 'front/neglectpolicy.form.php');
        $this->assertNotFalse($start);
        $form = substr($html, $start);
        $this->assertMatchesRegularExpression('#name="neglect\[\*\]\[critical\]"[^>]*disabled#', $form);
        $this->assertStringNotContainsString('name="update"', $form);
    }
}
