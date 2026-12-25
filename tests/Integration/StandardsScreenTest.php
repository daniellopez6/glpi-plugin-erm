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

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- small stand-ins for GRC Manager's classes

namespace GlpiPlugin\Erm\Tests\Integration;

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Erm\Concern;
use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Standards;
use GlpiPlugin\Erm\StandardsConfig;

/** Stand-in for GRC Manager's self-service report class (what Concern needs to see GRC as active). */
class StdGrcStubReport
{
    public static function canReportRisk(): bool
    {
        return true;
    }

    public static function getMineURL(): string
    {
        return '/stub/mine';
    }
}

/** Stand-in for a GRC Manager class with a list page. */
class StdGrcStubPage
{
    public static function canView(): bool
    {
        return true;
    }

    public static function getSearchURL($full = true): string
    {
        return '/stub/grc-risks';
    }
}

/** Standards screen, risk tab and entity section. */
final class StandardsScreenTest extends IntegrationTestCase
{
    private const TODAY = '2026-12-21';

    protected function setUp(): void
    {
        parent::setUp();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
        Concern::useGrcForTests();
        Standards::useGrcPageForTests(null);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
        Concern::useGrcForTests();
        Standards::useGrcPageForTests(null);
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

    /** Risk row closed by default (covers its areas). */
    private function risk(array $o = []): int
    {
        return $this->insertErmRisk($o + ['status' => 'closed']);
    }

    private function entity(string $name): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => $name . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    private function firstArea(string $standard = 'iso9001'): array
    {
        return StandardsConfig::catalog(0, 'en_GB')[$standard]['areas'][0];
    }

    private function customStandard(): void
    {
        $this->loginAsSuperAdmin();
        $r = StandardsConfig::saveCustomStandard(0, ['key' => 'custom:ohs', 'name' => '<i>Safety</i>', 'areas' => [
            ['key' => 'falls', 'name' => '<u>Falls</u>', 'summary' => 'Work at height.', 'suggest_categories' => ['operational']],
            ['key' => 'noise', 'name' => 'Noise', 'summary' => 'Hearing.', 'suggest_categories' => []],
        ]]);
        $this->assertSame([], $r['errors']);
        StandardsConfig::setActive(0, ['custom:ohs' => true]);
    }

    // ---- screen ----

    public function testDeniedWithoutRightAndMenuEntryOnlyWithIt(): void
    {
        $this->loginAsSuperAdmin();
        $this->assertTrue(Standards::canView());
        $this->assertIsArray(Standards::getMenuContent());
        $_SESSION['glpiactiveprofile'][Rights::RISK] = 0;
        $this->assertFalse(Standards::canView());
        $this->assertFalse(Standards::getMenuContent());
        $this->expectException(AccessDeniedHttpException::class);
        Standards::show([], self::TODAY);
    }

    public function testEmptyStateExplainsAndOffersTheActivationButtonOnlyToWhoCanConfigure(): void
    {
        $this->loginAsSuperAdmin();
        $html = $this->render(fn() => Standards::show([], self::TODAY));
        $this->assertStringContainsString('id="erm-standards-empty"', $html);
        $this->assertStringContainsString(htmlescape(__('No standard is active for this entity.', 'erm')), $html);
        $this->assertStringContainsString(htmlescape(__('Activate standards', 'erm')), $html);
        $this->assertStringContainsString('forcetab=', $html, 'the button opens the tab of the entity');
        $this->assertStringNotContainsString(htmlescape(__('Ask someone with the ERM configuration right on this entity to activate them.', 'erm')), $html);

        $this->loginAs($this->createUser('audit'));
        $html = $this->render(fn() => Standards::show([], self::TODAY));
        $this->assertStringContainsString(htmlescape(__('No standard is active for this entity.', 'erm')), $html);
        $this->assertStringContainsString(htmlescape(__('Ask someone with the ERM configuration right on this entity to activate them.', 'erm')), $html);
        $this->assertStringNotContainsString(htmlescape(__('Activate standards', 'erm')), $html, 'no button without the configuration right');
    }

    public function testCardsShowCountsStatesAsTextDraftNoticeAndEscapeNames(): void
    {
        $this->customStandard();
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $area = $this->firstArea();
        $name = '<b>Bad ' . bin2hex(random_bytes(3)) . '</b>';
        $riskId = $this->risk(['name' => $name, 'status' => 'identified', 'residual_level' => 'high']);
        $this->linkStandardArea($riskId, 'iso9001', $area['key']);
        $this->linkStandardArea($this->risk(['status' => 'closed']), 'custom:ohs', 'falls');
        $html = $this->render(fn() => Standards::show([], self::TODAY));

        $this->assertStringContainsString(htmlescape($name), $html);
        $this->assertStringNotContainsString($name, $html);
        $this->assertStringNotContainsString('<i>Safety</i>', $html);
        $this->assertStringNotContainsString('<u>Falls</u>', $html);
        $this->assertStringContainsString(htmlescape('<u>Falls</u>'), $html);
        $this->assertStringContainsString(htmlescape($area['name']), $html);
        $this->assertStringContainsString(htmlescape($area['summary']), $html);
        // The state is written, never colour only
        foreach (Standards::stateLabels() as $label) {
            $this->assertStringContainsString(htmlescape($label), $html);
        }
        $this->assertStringContainsString(htmlescape(__('Untreated', 'erm')), $html);
        // Draft notice and custom standard notice
        $this->assertStringContainsString(htmlescape(__('Draft content: the areas and summaries shipped with ERM must be validated by someone who knows the standard. They are a guide and do not replace the standard.', 'erm')), $html);
        $this->assertStringContainsString(htmlescape(__('Defined by your organization.', 'erm')), $html);
        $this->assertStringContainsString('?id=' . $riskId, $html);
        // Accessibility
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('for="standards_entity"', $html);
        $this->assertStringNotContainsString('<th>', $html);
        $this->assertStringContainsString('<th scope="col">', $html);
    }

    /** Fresh entity with iso9001 active, so these tests do not depend on other linked risks. */
    private function evidenceEntity(): int
    {
        $e = $this->entity('evs');
        StandardsConfig::setActive($e, ['iso9001' => true]);
        return $e;
    }

    /** A risk in treatment with one planned action (no work registered), linked to the area. */
    private function inTreatment(int $e, string $areaKey, string $reviewDate): int
    {
        global $DB;
        $id = $this->risk(['entities_id' => $e, 'status' => 'in_treatment', 'review_date' => $reviewDate, 'last_review_date' => '2025-12-01']);
        $DB->insert('glpi_plugin_erm_actions', ['plugin_erm_risks_id' => $id, 'entities_id' => $e, 'name' => 'a',
            'users_id' => 1, 'status' => 'planned', 'due_date' => '2027-06-01']);
        $this->linkStandardArea($id, 'iso9001', $areaKey);
        return $id;
    }

    public function testCoveredAreaShowsDemonstrableBadge(): void
    {
        $e = $this->evidenceEntity();
        $this->linkStandardArea($this->risk(['entities_id' => $e, 'status' => 'closed']), 'iso9001', $this->firstArea()['key']);
        $html = $this->render(fn() => Standards::show(['entities_id' => $e], self::TODAY));

        $this->assertStringContainsString('erm-area-evidence', $html);
        $this->assertStringContainsString(htmlescape(__('Demonstrable', 'erm')), $html);
        $this->assertStringContainsString('id="erm-standard-evidence-iso9001"', $html, 'summary line with counts');
        $this->assertSame(1, substr_count($html, htmlescape(__('An area is shown as demonstrable when each risk treated in it is closed, accepted, or in treatment with a recorded review whose next date has not passed and at least one non-cancelled action with a started or closed linked ticket or project task. It is a guide for the audit, not a compliance measure.', 'erm'))), 'help text once');
        $this->assertStringNotContainsString(htmlescape(__('Missing review', 'erm')), $html);
        // The summary line always names both; only the area badge must not say "Without support".
        $this->assertDoesNotMatchRegularExpression('/erm-area-evidence[^>]*><i[^>]*><\/i>' . preg_quote(htmlescape(__('Without support', 'erm')), '/') . '/', $html);
    }

    public function testUnprovenAreaListsTheMissingItem(): void
    {
        $e = $this->evidenceEntity();
        $areas = StandardsConfig::catalog(0, 'en_GB')['iso9001']['areas'];
        $this->inTreatment($e, $areas[0]['key'], '2026-01-01');
        $html = $this->render(fn() => Standards::show(['entities_id' => $e], self::TODAY));

        $this->assertStringContainsString(htmlescape(__('Without support', 'erm')), $html);
        $this->assertSame(1, substr_count($html, htmlescape(__('Missing review', 'erm')) . '<'));
        $this->assertSame(1, substr_count($html, htmlescape(__('Missing registered work', 'erm')) . '<'));

        // A second risk with a current recorded review lacks only the work.
        $this->inTreatment($e, $areas[1]['key'], '2027-03-01');
        $html = $this->render(fn() => Standards::show(['entities_id' => $e], self::TODAY));
        $this->assertSame(1, substr_count($html, htmlescape(__('Missing review', 'erm')) . '<'));
        $this->assertSame(2, substr_count($html, htmlescape(__('Missing registered work', 'erm')) . '<'));
    }

    public function testAreaCoveredOnlyByPendingRisksSaysWhy(): void
    {
        $e = $this->evidenceEntity();
        $this->linkStandardArea($this->risk(['entities_id' => $e, 'status' => 'assessed', 'residual_level' => 'low']), 'iso9001', $this->firstArea()['key']);
        $html = $this->render(fn() => Standards::show(['entities_id' => $e], self::TODAY));

        $this->assertStringContainsString(htmlescape(__('Without support', 'erm')) . ': ' . htmlescape(__('No treated risks yet', 'erm')), $html);
    }

    public function testAreaNotCoveredShowsNoBadge(): void
    {
        $e = $this->evidenceEntity();
        $this->linkStandardArea($this->risk(['entities_id' => $e, 'status' => 'identified', 'residual_level' => 'high']), 'iso9001', $this->firstArea()['key']);
        $html = $this->render(fn() => Standards::show(['entities_id' => $e], self::TODAY));

        $this->assertStringNotContainsString(htmlescape(__('Demonstrable', 'erm')), $html);
        $this->assertStringNotContainsString(htmlescape(__('Without support', 'erm')), $html);
        $this->assertStringNotContainsString('erm-area-evidence', $html);
    }

    public function testEvidenceLineAbsentWithoutCoveredAreasButHelpStaysOnceInTheBox(): void
    {
        $e = $this->evidenceEntity();
        $html = $this->render(fn() => Standards::show(['entities_id' => $e], self::TODAY));

        $this->assertStringNotContainsString('id="erm-standard-evidence-iso9001"', $html);
        $this->assertSame(1, substr_count($html, htmlescape(__('An area is shown as demonstrable when each risk treated in it is closed, accepted, or in treatment with a recorded review whose next date has not passed and at least one non-cancelled action with a started or closed linked ticket or project task. It is a guide for the audit, not a compliance measure.', 'erm'))), 'help is always in the help box');
    }

    public function testDemonstrableHelpIsShownOnceWithSeveralStandardsWithCoveredAreas(): void
    {
        $e = $this->entity('evs2');
        StandardsConfig::setActive($e, ['iso9001' => true, 'iso37001' => true]);
        $this->linkStandardArea($this->risk(['entities_id' => $e, 'status' => 'closed']), 'iso9001', $this->firstArea()['key']);
        $this->linkStandardArea($this->risk(['entities_id' => $e, 'status' => 'closed']), 'iso37001', $this->firstArea('iso37001')['key']);
        $html = $this->render(fn() => Standards::show(['entities_id' => $e], self::TODAY));

        $this->assertStringContainsString('id="erm-standard-evidence-iso9001"', $html);
        $this->assertStringContainsString('id="erm-standard-evidence-iso37001"', $html);
        $this->assertSame(1, substr_count($html, htmlescape(__('An area is shown as demonstrable when each risk treated in it is closed, accepted, or in treatment with a recorded review whose next date has not passed and at least one non-cancelled action with a started or closed linked ticket or project task. It is a guide for the audit, not a compliance measure.', 'erm'))));
    }

    public function testRisksTheViewerCannotReadAreNeitherListedNorCounted(): void
    {
        global $DB;
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $area = $this->firstArea();
        $a = $this->entity('sa');
        $b = $this->entity('sb');
        $uid = $this->createUser('audit');
        $DB->delete('glpi_profiles_users', ['users_id' => $uid]);
        $DB->insert('glpi_profiles_users', ['users_id' => $uid, 'profiles_id' => $this->roleProfile('audit'),
            'entities_id' => $a, 'is_recursive' => 0, 'is_dynamic' => 0]);
        $mine = $this->risk(['entities_id' => $a, 'name' => 'visible-' . bin2hex(random_bytes(3))]);
        $other = $this->risk(['entities_id' => $b, 'name' => 'secret-b-' . bin2hex(random_bytes(3))]);
        $this->linkStandardArea($mine, 'iso9001', $area['key']);
        $this->linkStandardArea($other, 'iso9001', $area['key']);
        StandardsConfig::resetCache();
        $this->loginAs($uid);
        $html = $this->render(fn() => Standards::show(['entities_id' => (string) $a], self::TODAY));
        $this->assertStringContainsString('visible-', $html);
        $this->assertStringNotContainsString('secret-b-', $html);
        $cards = Standards::cards(['entities_id' => $a], self::TODAY);
        $this->assertSame(1, $cards[0]['areas'][0]['counts']['treated']);
    }

    public function testOwnOnlyUserDoesNotSeeRisksOfOthers(): void
    {
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $area = $this->firstArea();
        $owner = $this->createUser('owner');
        $mine = $this->risk(['users_id' => $owner, 'name' => 'mine-' . bin2hex(random_bytes(3))]);
        $notMine = $this->risk(['users_id' => 1, 'name' => 'notmine-' . bin2hex(random_bytes(3))]);
        $this->linkStandardArea($mine, 'iso9001', $area['key']);
        $this->linkStandardArea($notMine, 'iso9001', $area['key']);
        $this->loginAs($owner);
        $html = $this->render(fn() => Standards::show([], self::TODAY));
        $this->assertStringContainsString('mine-', $html);
        $this->assertStringNotContainsString('notmine-', $html);
    }

    public function testEntityFilterRejectsInaccessibleEntities(): void
    {
        global $DB;
        $a = $this->entity('fa');
        $b = $this->entity('fb');
        $uid = $this->createUser('audit');
        $DB->delete('glpi_profiles_users', ['users_id' => $uid]);
        $DB->insert('glpi_profiles_users', ['users_id' => $uid, 'profiles_id' => $this->roleProfile('audit'),
            'entities_id' => $a, 'is_recursive' => 0, 'is_dynamic' => 0]);
        $this->loginAs($uid);
        $this->assertSame([], Standards::filters(['entities_id' => (string) $b]));
        $this->assertSame([], Standards::filters(['entities_id' => 'abc']));
        $this->assertSame([], Standards::filters(['entities_id' => ['1']]));
        $this->assertSame([], Standards::filters(['entities_id' => '']));
        $this->assertSame(['entities_id' => $a], Standards::filters(['entities_id' => (string) $a]));
        $html = $this->render(fn() => Standards::show(['entities_id' => (string) $b], self::TODAY));
        $this->assertStringNotContainsString('value="' . $b . '"', $html);
    }

    public function testGrcCardForIso27001AndLinkOnlyWhenGrcIsActive(): void
    {
        StandardsConfig::setActive(0, ['iso27001' => true]);
        $this->loginAsSuperAdmin();
        $html = $this->render(fn() => Standards::show([], self::TODAY));
        $this->assertStringContainsString(htmlescape(__('Managed in GRC Manager', 'erm')), $html);
        $this->assertStringNotContainsString('/stub/grc-risks', $html);

        Concern::useGrcForTests(StdGrcStubReport::class, true);
        Standards::useGrcPageForTests(StdGrcStubPage::class);
        $html = $this->render(fn() => Standards::show([], self::TODAY));
        $this->assertStringContainsString('href="/stub/grc-risks"', $html);

        // GRC plugin not active: no link even if the class exists
        Concern::useGrcForTests(StdGrcStubReport::class, false);
        $html = $this->render(fn() => Standards::show([], self::TODAY));
        $this->assertStringContainsString(htmlescape(__('Managed in GRC Manager', 'erm')), $html);
        $this->assertStringNotContainsString('/stub/grc-risks', $html);
    }

    public function testGrcCardShowsThemeTableWhenFiguresExist(): void
    {
        $this->requireGrc();
        StandardsConfig::setActive(0, ['iso27001' => true]);
        $this->loginAsSuperAdmin();
        \GlpiPlugin\Erm\GrcReader::resetCache();
        $before = \GlpiPlugin\Erm\StandardsReader::grcCoverage();
        $n = random_int(1000, 9000);
        $this->grcControl("A.5.$n", ['ineffective', 'effective']);
        $this->grcControl('A.8.' . $n, ['effective', 'ineffective']);
        \GlpiPlugin\Erm\GrcReader::resetCache();
        $after = \GlpiPlugin\Erm\StandardsReader::grcCoverage();
        $this->assertSame($before['themes']['A.5']['full'] + 1, $after['themes']['A.5']['full']);
        $this->assertSame($before['themes']['A.8']['partial'] + 1, $after['themes']['A.8']['partial']);
        $html = $this->render(fn() => Standards::show([], self::TODAY));
        $label = static fn(array $t): string => htmlescape(__('Full coverage', 'erm') . ': ' . $t['full'] . ', ' . __('Partial coverage', 'erm')
            . ': ' . $t['partial'] . ', ' . __('Not covered', 'erm') . ': ' . $t['none']);
        foreach (['A.5', 'A.8'] as $theme) {
            $row = substr($html, (int) strpos($html, 'id="erm-standard-grc-theme-' . $theme . '"'));
            $row = substr($row, 0, (int) strpos($row, '</tr>'));
            $this->assertStringContainsString('aria-label="' . $label($after['themes'][$theme]) . '"', $row);
        }

        $this->assertStringContainsString('id="erm-standard-grc-themes"', $html);
        $other = $after['total'] - array_sum(array_column($after['themes'], 'total'));
        $this->assertStringContainsString(htmlescape(sprintf(__('Other controls (code outside A.5 to A.8): %1$d. Total controls: %2$d.', 'erm'), $other, $after['total'])), $html);
        $this->assertStringContainsString(htmlescape(__('ISO/IEC 27001: coverage by effectiveness tests (GRC)', 'erm')), $html);
        foreach (['A.5', 'A.6', 'A.7', 'A.8'] as $theme) {
            $this->assertStringContainsString('id="erm-standard-grc-theme-' . $theme . '"', $html);
        }
        $this->assertStringContainsString('scope="row"', $html);
        $this->assertStringContainsString('role="img"', $html);
        $this->assertStringContainsString(htmlescape(__('Managed in GRC Manager', 'erm')), $html);
        \GlpiPlugin\Erm\GrcReader::resetCache();
    }

    public function testGrcCardKeepsManagedInGrcTextWithoutFigures(): void
    {
        StandardsConfig::setActive(0, ['iso27001' => true]);
        // an audit user without any GRC Manager right: no figures (fail closed), the plain card stays
        $uid = $this->createUser('audit');
        $this->loginAs($uid);
        $html = $this->render(fn() => Standards::show([], self::TODAY));
        $this->assertStringContainsString(htmlescape(__('Managed in GRC Manager', 'erm')), $html);
        $this->assertStringNotContainsString('erm-standard-grc-themes', $html);
    }

    public function testGrcThemeRowsGuardAgainstZeroTotals(): void
    {
        $rows = Standards::grcThemeRows(['total' => 0, 'full' => 0, 'partial' => 0, 'none' => 0, 'themes' => [
            'A.5' => ['total' => 0, 'full' => 0, 'partial' => 0, 'none' => 0, 'risks' => 0],
            'A.6' => ['total' => 4, 'full' => 1, 'partial' => 1, 'none' => 2, 'risks' => 3],
        ]]);
        $this->assertSame(0, $rows[0]['full_pct']);
        $this->assertSame(0, $rows[0]['none_pct']);
        $over = Standards::grcThemeRows(['themes' => ['A.7' => ['total' => 3, 'full' => 1, 'partial' => 1, 'none' => 1, 'risks' => 0]]]);
        $this->assertSame(33, $over[0]['full_pct']);
        $this->assertSame(33, $over[0]['partial_pct']);
        $this->assertSame(34, $over[0]['none_pct'], 'never above 100 in total');
        $this->assertSame('A.6', $rows[1]['code']);
        $this->assertSame(25, $rows[1]['full_pct']);
        $this->assertSame(25, $rows[1]['partial_pct']);
        $this->assertSame(50, $rows[1]['none_pct']);
        $this->assertSame(3, $rows[1]['risks']);
        $this->assertNotSame('', $rows[1]['name']);
    }

    // ---- risk tab ----

    private function riskObject(int $id): \GlpiPlugin\Erm\Risk
    {
        $risk = new \GlpiPlugin\Erm\Risk();
        $this->assertTrue($risk->getFromDB($id));
        return $risk;
    }

    private function categoryOf(string $key): int
    {
        $id = \GlpiPlugin\Erm\Category::idByKey($key);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    public function testTabListsLinksAndSuggestionsWithoutLinkingByItself(): void
    {
        global $DB;
        $this->customStandard();
        $riskId = $this->risk(['plugin_erm_categories_id' => $this->categoryOf('operational')]);
        $this->linkStandardArea($riskId, 'custom:ohs', 'noise');
        $this->loginAsSuperAdmin();
        $html = $this->render(fn() => Standards::displayTabContentForItem($this->riskObject($riskId)));
        $this->assertStringContainsString('Noise', $html);
        $this->assertStringContainsString(htmlescape('<u>Falls</u>'), $html, 'the suggestion is shown');
        $this->assertStringContainsString('name="confirm"', $html);
        $this->assertStringContainsString('name="dismiss"', $html);
        $this->assertStringContainsString('name="remove"', $html);
        $this->assertStringContainsString('for="standards_pick"', $html);
        $this->assertStringContainsString(htmlescape('<i>Safety</i>'), $html);
        $this->assertStringNotContainsString('<u>Falls</u>', $html);
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId]), 'nothing linked by showing');
        $this->assertStringNotContainsString('<script', $html);
        $this->assertNotNull($DB);
    }

    public function testTabNameCountsLinksAndHidesOnNewItems(): void
    {
        $this->customStandard();
        $riskId = $this->risk();
        $this->linkStandardArea($riskId, 'custom:ohs', 'noise');
        $this->loginAsSuperAdmin();
        $tab = (new Standards())->getTabNameForItem($this->riskObject($riskId));
        $this->assertStringContainsString(htmlescape(Standards::getTypeName(2)), (string) $tab);
        $this->assertStringContainsString('1', (string) $tab);
        $this->assertSame('', (new Standards())->getTabNameForItem(new \GlpiPlugin\Erm\Risk()));
    }

    public function testConfirmingASuggestionAddsItAndDismissChangesNothing(): void
    {
        $this->customStandard();
        $riskId = $this->risk(['plugin_erm_categories_id' => $this->categoryOf('operational')]);
        $this->loginAsSuperAdmin();
        $r = Standards::saveLinksFromPost($riskId, ['dismiss' => '1']);
        $this->assertSame([], $r['messages']);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId]));

        $r = Standards::saveLinksFromPost($riskId, ['confirm' => 'custom:ohs/falls']);
        $this->assertSame([], $r['messages']);
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId, 'area_key' => 'falls']));

        $r = Standards::saveLinksFromPost($riskId, ['pair' => 'custom:ohs/noise', 'add' => '1']);
        $this->assertSame([], $r['messages']);
        $this->assertSame(2, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId]));

        Standards::saveLinksFromPost($riskId, ['remove' => 'custom:ohs/falls']);
        $this->assertSame(['noise'], array_column(iterator_to_array($GLOBALS['DB']->request(['FROM' => 'glpi_plugin_erm_risks_standardareas', 'WHERE' => ['plugin_erm_risks_id' => $riskId]])), 'area_key'));
    }

    public function testLinkErrorsAreShownAsMessagesAndNothingChanges(): void
    {
        $this->customStandard();
        StandardsConfig::setActive(0, ['iso9001' => false]);
        $riskId = $this->risk();
        $this->loginAsSuperAdmin();
        $r = Standards::saveLinksFromPost($riskId, ['pair' => 'iso9001/' . $this->firstArea()['key'], 'add' => '1']);
        $this->assertCount(1, $r['messages']);
        $this->assertStringContainsString(htmlescape('iso9001/' . $this->firstArea()['key']), $r['messages'][0]);
        $r = Standards::saveLinksFromPost($riskId, ['pair' => 'custom:ohs/<x>', 'add' => '1']);
        $this->assertCount(1, $r['messages']);
        $this->assertStringContainsString('&lt;x&gt;', $r['messages'][0]);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId]));
        $r = Standards::saveLinksFromPost($riskId, ['add' => '1']);
        $this->assertCount(1, $r['messages']);
    }

    public function testLinkingNeedsTheRightToUpdateTheRiskAndTheTabIsReadOnlyOtherwise(): void
    {
        $this->customStandard();
        $riskId = $this->risk(['plugin_erm_categories_id' => $this->categoryOf('operational')]);
        $this->linkStandardArea($riskId, 'custom:ohs', 'noise');
        $this->loginAs($this->createUser('audit'));
        $html = $this->render(fn() => Standards::displayTabContentForItem($this->riskObject($riskId)));
        $this->assertStringContainsString('Noise', $html);
        $this->assertStringNotContainsString('name="remove"', $html);
        $this->assertStringNotContainsString('name="confirm"', $html);
        $this->assertStringNotContainsString('name="add"', $html);
        try {
            Standards::saveLinksFromPost($riskId, ['pair' => 'custom:ohs/falls', 'add' => '1']);
            $this->fail('AccessDenied expected');
        } catch (AccessDeniedHttpException) {
            $this->assertSame(1, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId]));
        }
    }

    public function testTabOfARiskTheUserCannotReadShowsNothing(): void
    {
        $owner = $this->createUser('owner');
        $notMine = $this->risk(['users_id' => 1]);
        $this->linkStandardArea($notMine, 'custom:none', 'x');
        $this->loginAs($owner);
        $this->expectException(AccessDeniedHttpException::class);
        Standards::saveLinksFromPost($notMine, ['dismiss' => '1']);
    }

    public function testAddingOneLinkNeverRemovesTheOthersOrphansAndInactiveIncluded(): void
    {
        $this->customStandard();
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $riskId = $this->risk();
        $this->linkStandardArea($riskId, 'custom:ohs', 'noise');
        $this->linkStandardArea($riskId, 'custom:ohs', 'gone');          // area no longer in the catalog
        $this->linkStandardArea($riskId, 'iso37001', $this->firstArea('iso37001')['key']); // standard not active
        $this->loginAsSuperAdmin();
        $r = StandardsConfig::addLink($riskId, 'custom:ohs', 'falls');
        $this->assertSame(['saved' => 1, 'errors' => []], $r);
        $this->assertSame(4, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId]));
        $this->assertSame(['saved' => 0, 'errors' => []], StandardsConfig::addLink($riskId, 'custom:ohs', 'falls'));
        $dry = StandardsConfig::addLink($riskId, 'custom:ohs', 'noise', true);
        $this->assertSame([], $dry['errors']);
        $this->assertSame('standard_inactive', StandardsConfig::addLink($riskId, 'iso37001', $this->firstArea('iso37001')['key'])['errors'][0]['code'] ?? '');
    }

    public function testRemovingAnOrphanWorksAndOnlyThatLinkGoes(): void
    {
        $this->customStandard();
        $riskId = $this->risk();
        $this->linkStandardArea($riskId, 'custom:ohs', 'noise');
        $this->linkStandardArea($riskId, 'custom:ohs', 'gone');
        $this->loginAsSuperAdmin();
        $r = Standards::saveLinksFromPost($riskId, ['remove' => 'custom:ohs/gone']);
        $this->assertSame([], $r['messages']);
        $this->assertSame(['noise'], array_column(iterator_to_array($GLOBALS['DB']->request(['FROM' => 'glpi_plugin_erm_risks_standardareas', 'WHERE' => ['plugin_erm_risks_id' => $riskId]])), 'area_key'));
        $this->assertSame(0, StandardsConfig::removeLink($riskId, 'custom:ohs', 'gone')['removed']);
    }

    public function testAddForARiskOutsideTheReadableSetNeverWipesLinks(): void
    {
        global $DB;
        $this->customStandard();
        // A user who can update (profile right) but whose visibility subquery excludes the risk: own-only profile and a risk of someone else
        $owner = $this->createUser('owner');
        $riskId = $this->risk(['users_id' => $owner]);
        $this->linkStandardArea($riskId, 'custom:ohs', 'noise');
        $this->linkStandardArea($riskId, 'custom:ohs', 'gone');
        $this->loginAs($owner);
        $DB->update('glpi_plugin_erm_risks', ['users_id' => 1], ['id' => $riskId]);
        try {
            Standards::saveLinksFromPost($riskId, ['pair' => 'custom:ohs/falls', 'add' => '1']);
        } catch (AccessDeniedHttpException) {
            // denied is fine; the point is that nothing is wiped
        }
        $this->assertSame(2, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId]));
    }

    public function testTabShowsOrphansAndInactiveLinksWithRemoveAndCountMatchesTheList(): void
    {
        $this->customStandard();
        $riskId = $this->risk();
        $this->linkStandardArea($riskId, 'custom:ohs', 'noise');
        $this->linkStandardArea($riskId, 'custom:ohs', 'gone');
        $this->linkStandardArea($riskId, 'iso37001', $this->firstArea('iso37001')['key']);
        $this->loginAsSuperAdmin();
        $html = $this->render(fn() => Standards::displayTabContentForItem($this->riskObject($riskId)));
        $this->assertStringContainsString(htmlescape(__('area no longer in the catalog', 'erm')), $html);
        $this->assertStringContainsString(htmlescape(__('standard not active for this entity', 'erm')), $html);
        $this->assertSame(3, substr_count($html, 'name="remove"'));
        $this->assertStringContainsString('(3)', $html);
        $this->assertStringContainsString('3', strip_tags((string) (new Standards())->getTabNameForItem($this->riskObject($riskId))));
    }

    private function areaRows(array $keys): array
    {
        return array_map(fn($k) => ['key' => $k, 'name' => ucfirst($k), 'summary' => 's', 'suggest_categories' => []], $keys);
    }

    public function testLinkedAreaCannotBeRemovedRenamedOrBlankedAndLinksStayIntact(): void
    {
        $this->customStandard();
        $riskId = $this->risk();
        $this->linkStandardArea($riskId, 'custom:ohs', 'falls');
        $std = ['key' => 'custom:ohs', 'name' => 'Safety'];
        // rename falls -> falls2 (a rename is a removal of the old key)
        $r = StandardsConfig::saveCustomStandard(0, $std + ['areas' => $this->areaRows(['falls2', 'noise'])]);
        $this->assertSame(0, $r['saved']);
        $this->assertSame('area_has_links', $r['errors'][0]['code']);
        $this->assertSame('falls', $r['errors'][0]['key']);
        $this->assertSame(1, $r['errors'][0]['count']);
        // blank row through the form handler
        $post = ['save_custom' => '1', 'key' => 'custom:ohs', 'name' => 'Safety', 'areas' => [
            ['key' => '', 'name' => '', 'summary' => '', 'suggest_categories' => []],
            ['key' => 'noise', 'name' => 'Noise', 'summary' => 's'],
        ]];
        $res = Standards::saveConfigFromPost(0, $post);
        $this->assertCount(1, $res['messages']);
        $this->assertStringContainsString('falls', $res['messages'][0]);
        $this->assertStringContainsString('1', $res['messages'][0]);
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId, 'area_key' => 'falls']));
        $this->assertArrayHasKey('falls', array_column(StandardsConfig::catalog(0, 'en_GB')['custom:ohs']['areas'], null, 'key'));
    }

    public function testUnlinkedAreaCanBeRemovedAndNewKeysCanBeSetOnNewRows(): void
    {
        $this->customStandard();
        $riskId = $this->risk();
        $this->linkStandardArea($riskId, 'custom:ohs', 'falls');
        $std = ['key' => 'custom:ohs', 'name' => 'Safety'];
        $r = StandardsConfig::saveCustomStandard(0, $std + ['areas' => $this->areaRows(['falls', 'fire'])]);
        $this->assertSame([], $r['errors']);
        $keys = array_column(StandardsConfig::catalog(0, 'en_GB')['custom:ohs']['areas'], 'key');
        $this->assertSame(['falls', 'fire'], $keys, 'noise (unlinked) removed, fire added');
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId]));
    }

    public function testExistingAreaKeyIsReadOnlyInTheForm(): void
    {
        $this->customStandard();
        $html = $this->section();
        $this->assertStringContainsString('<code>falls</code><input type="hidden" name="areas[0][key]" value="falls"', $html);
        $this->assertStringNotContainsString('id="std_cu_1_0_key"', $html);
        $this->assertStringContainsString('id="std_new_0_key"', $html);
    }

    // ---- entity section ----

    private function section(int $entity = 0): string
    {
        $entityObj = new \Entity();
        $entityObj->getFromDB($entity);
        return $this->render(fn() => EntityConfig::displayTabContentForItem($entityObj));
    }

    public function testSectionShowsEffectiveValueAndWhereItComesFromWithNamedGroups(): void
    {
        $child = $this->entity('child');
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive(0, ['iso9001' => true]);
        StandardsConfig::resetCache();
        $html = $this->section($child);
        $this->assertStringContainsString(htmlescape(__('Standards of the catalogue', 'erm')), $html);
        $this->assertStringContainsString('<fieldset', $html);
        $this->assertStringContainsString('<legend', $html);
        $this->assertStringContainsString('name="standard_active[iso9001]"', $html);
        $this->assertStringContainsString(htmlescape(__('Active (inherited from the parent entity)', 'erm')), $html);
        $this->assertStringContainsString(htmlescape(__('Not active (default)', 'erm')), $html);
        $this->assertStringContainsString('front/standards.form.php', $html);
        $this->assertStringNotContainsString('<script', $html);
        $mine = substr($html, (int) strpos($html, 'front/standards.form.php'));
        $this->assertStringNotContainsString('<th>', $mine);
        $this->assertDoesNotMatchRegularExpression('#<label(?![^>]*\sfor=)[^>]*>#', $mine, 'every label is tied to a control');
    }

    public function testSectionIsDisabledAndWithoutSaveWithoutTheConfigurationRight(): void
    {
        $this->loginAsSuperAdmin();
        $_SESSION['glpiactiveprofile'][Rights::CONFIG] = READ;
        $html = $this->section();
        $start = strpos($html, 'front/standards.form.php');
        $this->assertNotFalse($start);
        $part = substr($html, $start);
        $this->assertMatchesRegularExpression('#name="standard_active\[iso9001\]"[^>]*disabled#', $part);
        $this->assertStringNotContainsString('name="save_active"', $part);
        $this->assertStringNotContainsString('name="save_custom"', $part);
    }

    public function testPostDeniedWithoutTheConfigurationRight(): void
    {
        $this->loginAs($this->createUser('audit'));
        foreach ([['save_active' => '1', 'standard_active' => ['iso9001' => 'on']], ['save_custom' => '1', 'key' => 'x', 'name' => 'X'], ['delete_custom' => '1', 'key' => 'custom:x', 'confirm_delete' => '1']] as $post) {
            try {
                Standards::saveConfigFromPost(0, $post);
                $this->fail('AccessDenied expected');
            } catch (AccessDeniedHttpException) {
                $this->assertSame(0, countElementsInTable('glpi_plugin_erm_standardsactive'));
                $this->assertSame(0, countElementsInTable('glpi_plugin_erm_standards'));
            }
        }
    }

    public function testActivationSaveOnOffInheritAndStructuredErrors(): void
    {
        $this->loginAsSuperAdmin();
        $r = Standards::saveConfigFromPost(0, ['save_active' => '1', 'standard_active' => ['iso9001' => 'on', 'iso37001' => 'off', 'iso26000' => 'inherit']]);
        $this->assertSame([], $r['messages']);
        $this->assertSame(['iso9001'], StandardsConfig::activeKeys(0));
        $this->assertSame(2, countElementsInTable('glpi_plugin_erm_standardsactive'));

        $bad = Standards::saveConfigFromPost(0, ['save_active' => '1', 'standard_active' => ['<b>nope</b>' => 'on']]);
        $this->assertCount(1, $bad['messages']);
        $this->assertStringContainsString('&lt;b&gt;nope&lt;/b&gt;', $bad['messages'][0]);
        $this->assertStringNotContainsString('<b>', $bad['messages'][0]);
    }

    public function testCustomStandardCreateEditErrorsAndDeleteWithConfirmation(): void
    {
        $this->loginAsSuperAdmin();
        $post = ['save_custom' => '1', 'key' => 'ohs2', 'name' => 'Safety', 'comment' => 'c', 'is_recursive' => '1', 'areas' => [
            ['key' => 'falls', 'name' => 'Falls', 'summary' => 'Heights.', 'suggest_categories' => ['operational']],
            ['key' => '', 'name' => '', 'summary' => '', 'suggest_categories' => []],
        ]];
        $r = Standards::saveConfigFromPost(0, $post);
        $this->assertSame([], $r['messages']);
        $cat = StandardsConfig::catalog(0, 'en_GB')['custom:ohs2'];
        $this->assertCount(1, $cat['areas'], 'the empty row is ignored');
        $this->assertSame(['operational'], $cat['areas'][0]['suggest_categories']);

        $bad = $post;
        $bad['name'] = '';
        $bad['areas'][0]['summary'] = str_repeat('x', 300);
        $r = Standards::saveConfigFromPost(0, $bad);
        $this->assertCount(2, $r['messages']);
        $this->assertSame('Safety', StandardsConfig::catalog(0, 'en_GB')['custom:ohs2']['title']);

        $r = Standards::saveConfigFromPost(0, ['delete_custom' => '1', 'key' => 'custom:ohs2']);
        $this->assertCount(1, $r['messages'], 'deleting needs the confirmation box');
        $this->assertArrayHasKey('custom:ohs2', StandardsConfig::catalog(0, 'en_GB'));
        $r = Standards::saveConfigFromPost(0, ['delete_custom' => '1', 'key' => 'custom:ohs2', 'confirm_delete' => '1']);
        $this->assertSame([], $r['messages']);
        $this->assertArrayNotHasKey('custom:ohs2', StandardsConfig::catalog(0, 'en_GB'));
    }

    public function testSectionListsCustomStandardsWithLabelledFieldsAndCategoryOptions(): void
    {
        $this->customStandard();
        $html = $this->section();
        $this->assertStringContainsString(htmlescape('<i>Safety</i>'), $html);
        $this->assertStringNotContainsString('<i>Safety</i>', $html);
        $this->assertStringContainsString('name="areas[0][suggest_categories][]"', $html);
        $this->assertStringContainsString('<option value="operational"', $html);
        $this->assertStringContainsString('name="confirm_delete"', $html);
        $this->assertStringContainsString('name="save_custom"', $html);
        preg_match_all('#<(?:input|select|textarea)\b[^>]*\bid="([^"]+)"#', $html, $ids);
        preg_match_all('#<label\b[^>]*\bfor="([^"]+)"#', $html, $fors);
        foreach ($fors[1] as $for) {
            $this->assertContains($for, $ids[1], "label for=$for has a control");
        }
        $this->assertSame(count($ids[1]), count(array_unique($ids[1])), 'ids are unique');
    }

    public function testSaveFromPostSurfacesTheErrorTextOfEveryCode(): void
    {
        $codes = ['not_allowed', 'unknown_key', 'invalid_key', 'key_taken', 'name_required', 'name_too_long', 'too_many_areas',
            'area_invalid_key', 'area_duplicate_key', 'area_name_required', 'area_name_too_long', 'area_summary_too_long',
            'area_invalid_categories', 'invalid_pair', 'unknown_area', 'standard_inactive', 'confirm_required', 'area_has_links'];
        foreach ($codes as $code) {
            $text = Standards::errorText(['code' => $code, 'key' => '<k>']);
            $this->assertNotSame('', $text, $code);
            $this->assertStringNotContainsString('<k>', $text, $code);
        }
    }
}
