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
use GlpiPlugin\Erm\NeglectConfig;
use GlpiPlugin\Erm\NeglectedRisks;
use GlpiPlugin\Erm\Rights;

/** Neglected-risk deadlines (matrix, inheritance) and the list of neglected risks. */
final class NeglectedRisksTest extends IntegrationTestCase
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

    private function entity(string $name, int $parent): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => $name . bin2hex(random_bytes(3)), 'entities_id' => $parent]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /** Raw insert: the dates and states are the point of these tests, so no trigger may touch them. */
    private function risk(array $o = []): int
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks', $o + [
            'name' => 'neglect-' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'is_deleted' => 0,
            'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => 0, 'status' => 'identified',
            'residual_level' => 'medium', 'inherent_level' => 'medium', 'date_creation' => '2026-01-01 00:00:00',
        ]);
        return (int) $DB->insertId();
    }

    private function statusLog(int $riskId, string $date): void
    {
        global $DB;
        $DB->insert('glpi_logs', ['itemtype' => \GlpiPlugin\Erm\Risk::class, 'items_id' => $riskId, 'itemtype_link' => '',
            'linked_action' => 0, 'user_name' => 'x', 'date_mod' => $date, 'id_search_option' => 12,
            'old_value' => 'identified', 'new_value' => 'assessed']);
    }

    private function action(int $riskId, array $o = []): void
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_actions', $o + ['plugin_erm_risks_id' => $riskId, 'entities_id' => 0,
            'name' => 'a', 'users_id' => 1, 'status' => 'planned', 'due_date' => '2027-06-01']);
    }

    /** @return list<int> */
    private function ids(array $filters = []): array
    {
        return array_column(NeglectedRisks::list($filters, self::TODAY), 'risk_id');
    }

    // ---- matrix ----

    public function testDaysForUsesStarterValuesAndFallsBackToMedium(): void
    {
        $this->assertSame(7, NeglectConfig::daysFor(['residual_level' => 'critical', 'entities_id' => 0]));
        $this->assertSame(90, NeglectConfig::daysFor(['residual_level' => '', 'inherent_level' => 'low', 'entities_id' => 0]));
        $this->assertSame(45, NeglectConfig::daysFor(['residual_level' => '', 'inherent_level' => '', 'entities_id' => 0]));
    }

    public function testSaveMatrixOverridesWithCategoryBeatingWildcardAndInheritedBySubEntity(): void
    {
        $parent = $this->entity('p', 0);
        $child = $this->entity('c', $parent);
        $this->loginAsSuperAdmin();
        $res = NeglectConfig::saveMatrix($parent, ['*' => ['high' => 20], 'financial' => ['high' => 5]]);
        $this->assertSame(['saved' => 2, 'errors' => []], $res);

        $fin = ['plugin_erm_categories_id' => Category::idByKey('financial'), 'residual_level' => 'high', 'entities_id' => $child];
        $ops = ['plugin_erm_categories_id' => Category::idByKey('operational'), 'residual_level' => 'high', 'entities_id' => $child];
        $this->assertSame(5, NeglectConfig::daysFor($fin));
        $this->assertSame(20, NeglectConfig::daysFor($ops));
        $this->assertSame(15, NeglectConfig::daysFor(array_merge($ops, ['entities_id' => 0])), 'root entity keeps the starter value');

        // A cell in the child wins over the parent
        NeglectConfig::saveMatrix($child, ['financial' => ['high' => 9]]);
        $this->assertSame(9, NeglectConfig::daysFor($fin));
    }

    public function testSaveMatrixIsIdempotentAndEmptyValueRemovesTheCell(): void
    {
        $this->loginAsSuperAdmin();
        $this->assertSame(1, NeglectConfig::saveMatrix(0, ['*' => ['low' => 30]])['saved']);
        $this->assertSame(0, NeglectConfig::saveMatrix(0, ['*' => ['low' => '30']])['saved']);
        $this->assertSame(30, NeglectConfig::daysFor(['residual_level' => 'low', 'entities_id' => 0]));
        $this->assertSame(1, NeglectConfig::saveMatrix(0, ['*' => ['low' => '']])['saved']);
        $this->assertSame(90, NeglectConfig::daysFor(['residual_level' => 'low', 'entities_id' => 0]));
    }

    public function testSaveMatrixRejectsEverythingWhenAnyValueIsInvalid(): void
    {
        $this->loginAsSuperAdmin();
        $res = NeglectConfig::saveMatrix(0, ['*' => ['high' => 10, 'medium' => 0, 'low' => 366, 'critical' => 'x', 'bogus' => 5],
            'nonsense' => ['high' => 5]]);
        $codes = array_column($res['errors'], 'code');
        $this->assertSame(0, $res['saved']);
        $this->assertContains('invalid_days', $codes);
        $this->assertContains('unknown_level', $codes);
        $this->assertContains('unknown_category', $codes);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_neglectpolicies'), 'the valid cell was not written either');
    }

    public function testSaveMatrixAcceptsTheLimitsOfTheRange(): void
    {
        $this->loginAsSuperAdmin();
        $this->assertSame(2, NeglectConfig::saveMatrix(0, ['*' => ['high' => 1, 'low' => 365]])['saved']);
    }

    public function testSaveMatrixNeedsTheConfigurationRight(): void
    {
        $this->loginAs($this->createUser('audit'));
        $res = NeglectConfig::saveMatrix(0, ['*' => ['high' => 10]]);
        $this->assertSame(0, $res['saved']);
        $this->assertSame('not_allowed', $res['errors'][0]['code']);
        $this->assertFalse(NeglectConfig::canConfigure(0));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_neglectpolicies'));
    }

    public function testSaveMatrixRecordsHistoryOnTheEntity(): void
    {
        $this->loginAsSuperAdmin();
        $before = countElementsInTable('glpi_logs', ['itemtype' => 'Entity', 'items_id' => 0]);
        NeglectConfig::saveMatrix(0, ['*' => ['high' => 10]]);
        $this->assertSame($before + 1, countElementsInTable('glpi_logs', ['itemtype' => 'Entity', 'items_id' => 0]));
    }

    // ---- list ----

    public function testClosedAcceptedAndTrashedRisksNeverCount(): void
    {
        $this->loginAsSuperAdmin();
        $open = $this->risk();
        $this->risk(['status' => 'closed']);
        $this->risk(['status' => 'accepted']);
        $this->risk(['is_deleted' => 1]);
        $this->assertSame([$open], $this->ids());
    }

    public function testRiskBelowItsDeadlineIsOmittedAndAtDeadlineIsLevelOne(): void
    {
        $this->loginAsSuperAdmin();
        $this->risk(['date_creation' => '2026-11-07 00:00:00']); // 43 days, medium deadline 45
        $at = $this->risk(['date_creation' => '2026-11-05 00:00:00']); // 45 days
        $rows = NeglectedRisks::list([], self::TODAY);
        $this->assertSame([$at], array_column($rows, 'risk_id'));
        $this->assertSame(1, $rows[0]['escalation_level']);
        $this->assertSame(45, $rows[0]['deadline']);
        $this->assertSame('medium', $rows[0]['level']);
        $this->assertSame([['reason' => 'stalled_state', 'since' => '2026-11-05', 'days' => 45]], $rows[0]['reasons']);
    }

    public function testEscalationLevelGrowsWithAge(): void
    {
        $this->loginAsSuperAdmin();
        $two = $this->risk(['date_creation' => '2026-09-20 00:00:00']); // 91 days = 2x45+1
        $three = $this->risk(['date_creation' => '2026-08-07 00:00:00']); // 135 days = 3x45
        $by = array_column(NeglectedRisks::list([], self::TODAY), 'escalation_level', 'risk_id');
        ksort($by);
        $this->assertSame([$two => 2, $three => 3], $by);
    }

    public function testStateEntryComesFromTheLogAndFallsBackToCreation(): void
    {
        $this->loginAsSuperAdmin();
        $recentlyMoved = $this->risk(); // created long ago, changed status 5 days ago
        $this->statusLog($recentlyMoved, '2026-06-01 10:00:00');
        $this->statusLog($recentlyMoved, '2026-12-15 10:00:00');
        $stuck = $this->risk(['date_creation' => '2026-12-18 00:00:00']);
        $this->statusLog($stuck, '2026-09-01 08:00:00'); // newest entry is the state entry
        $none = $this->risk();
        $this->assertSame(
            [$recentlyMoved => '2026-12-15', $stuck => '2026-09-01', $none => null],
            NeglectedRisks::stateSince([$recentlyMoved, $stuck, $none])
        );
        $rows = array_column(NeglectedRisks::list([], self::TODAY), null, 'risk_id');
        $this->assertArrayNotHasKey($recentlyMoved, $rows);
        $this->assertSame('2026-09-01', $rows[$stuck]['reasons'][0]['since']);
        $this->assertSame('2026-01-01', $rows[$none]['reasons'][0]['since']);
        $this->assertSame([], NeglectedRisks::stateSince([]));
    }

    public function testStateSinceReadsTheRealHistoryOfAStatusChange(): void
    {
        $this->loginAsSuperAdmin();
        $_SESSION['glpi_currenttime'] = '2026-12-19 10:00:00'; // GLPI stamps its history with the session clock
        $risk = new \GlpiPlugin\Erm\Risk();
        $id = $risk->add(['name' => 'real log', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId(),
            'inherent_probability' => 3, 'inherent_impact' => 3]);
        $this->assertGreaterThan(0, $id);
        $this->assertNull(NeglectedRisks::stateSince([$id])[$id], 'creation writes no status entry');
        $risk->update(['id' => $id, 'status' => 'assessed']);
        $this->assertSame('2026-12-19', NeglectedRisks::stateSince([$id])[$id]);
    }

    public function testReasonsOverdueReviewActionAndNoTreatment(): void
    {
        $this->loginAsSuperAdmin();
        $recent = '2026-12-10 00:00:00';
        $review = $this->risk(['date_creation' => $recent, 'review_date' => '2026-10-01']); // 80 days
        $action = $this->risk(['date_creation' => $recent]);
        $this->action($action, ['due_date' => '2026-10-01']);
        $unowned = $this->risk(['date_creation' => '2026-09-01 00:00:00']);
        $this->action($unowned, ['users_id' => 0]);
        $this->statusLog($unowned, '2026-12-15 00:00:00'); // recently moved, so only the action reason counts
        $noTreatment = $this->risk(['status' => 'assessed', 'residual_level' => 'high', 'date_creation' => '2026-12-01 00:00:00']);
        $this->statusLog($noTreatment, '2026-11-20 00:00:00'); // 30 days in assessed, high deadline 15
        $fine = $this->risk(['status' => 'assessed', 'residual_level' => 'high', 'date_creation' => $recent]);
        $this->action($fine);

        $by = array_column(NeglectedRisks::list([], self::TODAY), null, 'risk_id');
        $this->assertSame(['overdue_review'], array_column($by[$review]['reasons'], 'reason'));
        $this->assertSame(['overdue_action'], array_column($by[$action]['reasons'], 'reason'));
        $this->assertSame('2026-10-01', $by[$action]['reasons'][0]['since']);
        $this->assertSame(['overdue_action'], array_column($by[$unowned]['reasons'], 'reason'));
        $this->assertSame(['stalled_state', 'no_treatment'], array_column($by[$noTreatment]['reasons'], 'reason'));
        $this->assertSame(2, $by[$noTreatment]['escalation_level']);
        $this->assertArrayNotHasKey($fine, $by);

        $this->assertSame([$review], $this->ids(['reason' => 'overdue_review']));
        $this->assertSame([$noTreatment], $this->ids(['reason' => 'no_treatment']));
    }

    public function testRiskWithNoLevelNoOwnerNoGroupAndNoHistoryStillWorks(): void
    {
        $this->loginAsSuperAdmin();
        $id = $this->risk(['residual_level' => '', 'inherent_level' => '', 'users_id' => 0, 'groups_id' => 0]);
        $row = NeglectedRisks::list([], self::TODAY)[0];
        $this->assertSame($id, $row['risk_id']);
        $this->assertSame('medium', $row['level']);
        $this->assertSame(45, $row['deadline']);
        $this->assertSame(0, $row['owner_id']);
    }

    public function testOrderedByUrgencyAndFilteredByLevel(): void
    {
        $this->loginAsSuperAdmin();
        $mediumOld = $this->risk(['date_creation' => '2026-01-01 00:00:00']);
        $critical = $this->risk(['residual_level' => 'critical', 'date_creation' => '2026-12-01 00:00:00']); // 19/7 deadlines
        $low = $this->risk(['residual_level' => 'low', 'date_creation' => '2026-09-01 00:00:00']); // 110/90
        $rows = NeglectedRisks::list([], self::TODAY);
        $this->assertSame([$mediumOld, $critical, $low], array_column($rows, 'risk_id'));
        $urgencies = array_column($rows, 'urgency');
        $sorted = $urgencies;
        rsort($sorted);
        $this->assertSame($sorted, $urgencies);
        $this->assertSame([$critical], $this->ids(['level' => 'critical']));
    }

    public function testUsesTheConfiguredDeadline(): void
    {
        $this->loginAsSuperAdmin();
        $id = $this->risk(['date_creation' => '2026-12-10 00:00:00']); // 10 days
        $this->assertSame([], $this->ids());
        NeglectConfig::saveMatrix(0, ['*' => ['medium' => 10]]);
        $this->assertSame([$id], $this->ids());
    }

    public function testEntityVisibilityAndEntityFilter(): void
    {
        $a = $this->entity('a', 0);
        $b = $this->entity('b', 0);
        $inA = $this->risk(['entities_id' => $a]);
        $inB = $this->risk(['entities_id' => $b]);
        $this->loginAsSuperAdmin();
        $this->assertEqualsCanonicalizing([$inA, $inB], $this->ids());
        $this->assertSame([$inA], $this->ids(['entities_id' => $a]));

        global $DB;
        $uid = $this->createUser('audit');
        $DB->delete('glpi_profiles_users', ['users_id' => $uid]);
        $DB->insert('glpi_profiles_users', ['users_id' => $uid, 'profiles_id' => $this->roleProfile('audit'),
            'entities_id' => $a, 'is_recursive' => 0, 'is_dynamic' => 0]);
        $this->loginAs($uid);
        $this->assertSame([$inA], $this->ids(), 'a user of entity A never sees the risk of B');
    }

    public function testOwnOnlyUserSeesOnlyTheirRisksAndNoRightSeesNothing(): void
    {
        $me = $this->createUser('owner');
        $mine = $this->risk(['users_id' => $me]);
        $this->risk(['users_id' => $this->createUser('owner')]);
        $this->loginAs($me);
        $_SESSION['glpiactiveprofile'][Rights::RISK] = READ_OWNED;
        $this->assertSame([$mine], $this->ids());

        $_SESSION['glpiactiveprofile'][Rights::RISK] = 0;
        $this->assertSame([], $this->ids());
    }

    /** Number of SELECT statements the server has executed in this session. */
    private function selects(): int
    {
        global $DB;
        $n = 0;
        foreach ($DB->doQuery("SHOW SESSION STATUS WHERE Variable_name IN ('Com_select', 'Com_stmt_execute')") as $row) {
            $n += (int) $row['Value'];
        }
        return $n;
    }

    public function testQueryCountDoesNotGrowWithTheNumberOfRisks(): void
    {
        $this->loginAsSuperAdmin();
        for ($i = 0; $i < 5; $i++) {
            $id = $this->risk(['review_date' => '2026-10-01', 'status' => 'assessed', 'residual_level' => 'high']);
            $this->action($id, ['due_date' => '2026-10-01']);
            $this->statusLog($id, '2026-08-01 00:00:00');
        }
        NeglectedRisks::list([], self::TODAY); // warms the per-request caches
        $before = $this->selects();
        $five = count(NeglectedRisks::list([], self::TODAY));
        $withFive = $this->selects() - $before - 1; // minus the SHOW that reads the counter's own state
        for ($i = 0; $i < 15; $i++) {
            $id = $this->risk(['review_date' => '2026-10-01', 'status' => 'assessed', 'residual_level' => 'high']);
            $this->action($id, ['due_date' => '2026-10-01']);
            $this->statusLog($id, '2026-08-01 00:00:00');
        }
        $before = $this->selects();
        $twenty = count(NeglectedRisks::list([], self::TODAY));
        $withTwenty = $this->selects() - $before - 1;
        $this->assertSame(5, $five);
        $this->assertSame(20, $twenty);
        $this->assertSame($withFive, $withTwenty, 'same queries for 20 risks as for 5');
        $this->assertLessThanOrEqual(6, $withTwenty);
    }
}
