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
use GlpiPlugin\Erm\Onboarding;
use GlpiPlugin\Erm\ReviewPolicy;
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Risk;

/** Wizard presets, preview of risks beyond the policy and the confirmed bring-forward. */
final class ReviewPolicyWizardTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ReviewPolicyConfig::resetCache();
        EntityConfig::resetCache();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ReviewPolicyConfig::resetCache();
        EntityConfig::resetCache();
    }

    private function entity(int $parent = 0): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => 'wizard' . bin2hex(random_bytes(3)), 'entities_id' => $parent]);
        $this->assertGreaterThan(0, $id);
        // Log in again so that the session sees the new entity
        $this->loginAsSuperAdmin();
        return $id;
    }

    /** Active, assessed risk with a critical level (financial, 5 x 5) and the given review date. */
    private function risk(int $entityId, ?string $reviewDate, int $ownerId = 0, string $rootKey = 'financial', int $level = 5): int
    {
        global $DB;
        $id = (new Risk())->add([
            'name' => 'Wizard risk ' . bin2hex(random_bytes(3)), 'entities_id' => $entityId,
            'plugin_erm_categories_id' => Category::idByKey($rootKey), 'users_id' => $ownerId ?: \Session::getLoginUserID(),
            'inherent_probability' => $level, 'inherent_impact' => $level, 'residual_probability' => $level, 'residual_impact' => $level,
        ]);
        $this->assertGreaterThan(0, $id);
        $DB->update(Risk::getTable(), ['review_date' => $reviewDate === null ? null : $reviewDate . ' 00:00:00'], ['id' => $id]);
        return $id;
    }

    private function reviewDate(int $id): ?string
    {
        global $DB;
        $d = $DB->request(['SELECT' => 'review_date', 'FROM' => Risk::getTable(), 'WHERE' => ['id' => $id]])->current()['review_date'];
        return $d === null ? null : substr((string) $d, 0, 10);
    }

    private function historyCount(int $id): int
    {
        return countElementsInTable('glpi_logs', ['itemtype' => Risk::class, 'items_id' => $id]);
    }

    private function savePolicy(int $entityId, int $months = 6): void
    {
        $res = ReviewPolicyConfig::saveMatrix($entityId, [Category::idByKey('financial') => ['critical' => $months]], null);
        $this->assertTrue($res['ok']);
        ReviewPolicyConfig::resetCache();
    }

    private function far(): string
    {
        return date('Y-m-d', strtotime('+3 years'));
    }

    public function testWizardSavesEveryCellExplicitly(): void
    {
        $entity = $this->entity();
        $cells = ReviewPolicyConfig::presetCells('demanding', $entity);
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($entity, $cells, null)['ok']);
        ReviewPolicyConfig::resetCache();

        $rootKeys = array_values(array_filter(array_keys(Category::TAXONOMY), fn($k) => !str_contains($k, '.')));
        foreach ($rootKeys as $key) {
            $id = Category::idByKey($key);
            if ($id === 0) {
                continue;
            }
            $this->assertSame(4, countElementsInTable('glpi_plugin_erm_reviewpolicies', ['entities_id' => $entity, 'plugin_erm_categories_id' => $id]), "$key has its four cells");
        }
        $this->assertSame(4, countElementsInTable('glpi_plugin_erm_reviewpolicies', ['entities_id' => $entity, 'plugin_erm_categories_id' => 0]), 'general row');
        $this->assertSame(1, ReviewPolicyConfig::monthsFor(['plugin_erm_categories_id' => Category::idByKey('financial'), 'entities_id' => $entity, 'residual_level' => 'critical']));
        $this->assertTrue(ReviewPolicyConfig::hasPolicy($entity));
        $roots = countElementsInTable(Category::getTable(), ['plugin_erm_categories_id' => 0]);
        $this->assertSame(($roots + 1) * 4, countElementsInTable('glpi_plugin_erm_reviewpolicies', ['entities_id' => $entity]));
    }

    public function testPresetCellsCoverEveryRootOfTheTaxonomy(): void
    {
        $cells = ReviewPolicyConfig::presetCells('standard', 0);
        foreach (array_filter(array_keys(Category::TAXONOMY), fn($k) => !str_contains($k, '.')) as $key) {
            $id = Category::idByKey($key);
            if ($id > 0) {
                $this->assertSame(array_fill_keys(ReviewPolicy::LEVELS, true), array_map(fn($v) => $v !== null, $cells[$id]), $key);
            }
        }
        $this->assertArrayHasKey(0, $cells);
        $this->assertSame(3, $cells[Category::idByKey('financial')]['critical']);
    }

    public function testPreviewCountsOnlyActiveRisksBeyondThePolicy(): void
    {
        global $DB;
        $entity = $this->entity();
        $child = $this->entity($entity);
        $other = $this->entity();
        $beyond = $this->risk($entity, $this->far());
        $inChild = $this->risk($child, $this->far());
        $within = $this->risk($entity, date('Y-m-d', strtotime('+1 month')));
        $noDate = $this->risk($entity, null);
        $closed = $this->risk($entity, $this->far());
        $deleted = $this->risk($entity, $this->far());
        $unassessed = $this->risk($entity, $this->far(), 0, 'financial', 0);
        $outside = $this->risk($other, $this->far());
        $DB->update(Risk::getTable(), ['status' => 'closed'], ['id' => $closed]);
        $DB->update(Risk::getTable(), ['is_deleted' => 1], ['id' => $deleted]);
        $this->savePolicy($entity);

        $preview = ReviewPolicyConfig::previewBeyond($entity);
        $this->assertSame(2, $preview['count']);
        $ids = $preview['ids'];
        sort($ids);
        $expected = [$beyond, $inChild];
        sort($expected);
        $this->assertSame($expected, $ids);
        foreach ([$within, $noDate, $closed, $deleted, $unassessed, $outside] as $excluded) {
            $this->assertNotContains($excluded, $ids);
        }
    }

    public function testPreviewIsEmptyWhileThereIsNoSavedPolicy(): void
    {
        $entity = $this->entity();
        $this->risk($entity, $this->far());
        $this->assertSame(['count' => 0, 'ids' => []], ReviewPolicyConfig::previewBeyond($entity));
    }

    public function testApplyDefaultsToDryRunAndChangesNothing(): void
    {
        $entity = $this->entity();
        $id = $this->risk($entity, $this->far());
        $this->savePolicy($entity);
        $before = $this->historyCount($id);

        $res = ReviewPolicyConfig::applyBringForward($entity);
        $this->assertTrue($res['dryRun']);
        $this->assertSame(1, $res['moved'], 'reports what it would do');
        $this->assertSame([$id], $res['ids']);
        $this->assertSame(0, $res['skipped']);
        $this->assertSame($this->far(), $this->reviewDate($id));
        $this->assertSame($before, $this->historyCount($id));

        $real = ReviewPolicyConfig::applyBringForward($entity, false);
        $this->assertFalse($real['dryRun']);
        $this->assertSame(1, $real['moved']);
        $this->assertSame(ReviewPolicy::nextDate(date('Y-m-d'), 6), $this->reviewDate($id));
    }

    public function testApplySkipsRisksTheUserCannotUpdateAndReportsHowMany(): void
    {
        global $DB;
        $entity = $this->entity();
        $owner = $this->createUser('owner');
        $mine = $this->risk($entity, $this->far(), $owner);
        $theirs = $this->risk($entity, $this->far());
        $this->savePolicy($entity);
        // "See own" profile that may also configure the policy
        $DB->update('glpi_profilerights', ['rights' => READ | UPDATE], ['profiles_id' => $this->roleProfile('owner'), 'name' => Rights::CONFIG]);
        $this->loginAs($owner);

        $dry = ReviewPolicyConfig::applyBringForward($entity);
        $this->assertSame(1, $dry['moved']);
        $this->assertSame(1, $dry['skipped'], 'the total counts the risks the user cannot see');
        $this->assertSame([], $dry['skippedIds'], 'ids of other people are not disclosed');

        $res = ReviewPolicyConfig::applyBringForward($entity, false);
        $this->assertSame(
            ['ok' => true, 'dryRun' => false, 'moved' => 1, 'skipped' => 1, 'ids' => [$mine], 'skippedIds' => [], 'errors' => []],
            $res
        );
        $this->assertSame($this->far(), $this->reviewDate($theirs));
        $this->assertNotSame($this->far(), $this->reviewDate($mine));

        // A read-only user sees the risks it would skip, and cannot apply
        $this->loginAs($this->createUser('audit'));
        $seen = ReviewPolicyConfig::applyBringForward($entity);
        $this->assertSame(0, $seen['moved']);
        $this->assertSame([$theirs], $seen['skippedIds']);
        $none = ReviewPolicyConfig::applyBringForward($entity, false);
        $this->assertFalse($none['ok']);
        $this->assertSame($this->far(), $this->reviewDate($theirs));
    }

    public function testApplyWritesOneHistoryLinePerRisk(): void
    {
        $entity = $this->entity();
        $a = $this->risk($entity, $this->far());
        $b = $this->risk($entity, $this->far());
        $c = $this->risk($entity, date('Y-m-d', strtotime('+1 month')));
        $this->savePolicy($entity);
        $before = [$a => $this->historyCount($a), $b => $this->historyCount($b), $c => $this->historyCount($c)];

        ReviewPolicyConfig::applyBringForward($entity, false);
        $this->assertSame($before[$a] + 1, $this->historyCount($a));
        $this->assertSame($before[$b] + 1, $this->historyCount($b));
        $this->assertSame($before[$c], $this->historyCount($c), 'a risk within the policy gets no line');

        // Running it again finds nothing left to move
        $again = ReviewPolicyConfig::applyBringForward($entity, false);
        $this->assertSame(0, $again['moved']);
        $this->assertSame($before[$a] + 1, $this->historyCount($a));
    }

    public function testApplyOnlyBringsForward(): void
    {
        $entity = $this->entity();
        $beyond = $this->risk($entity, $this->far());
        $within = date('Y-m-d', strtotime('+2 months'));
        $near = $this->risk($entity, $within);
        $this->savePolicy($entity);

        ReviewPolicyConfig::applyBringForward($entity, false);
        $this->assertLessThan($this->far(), $this->reviewDate($beyond));
        $this->assertSame($within, $this->reviewDate($near), 'an earlier date is never moved later');
    }

    public function testSavingRequiresTheConfigurationRight(): void
    {
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $post = ['entities_id' => $entity, 'policy' => [$cat => ['high' => '2']]];

        $this->loginAs($this->createUser('audit'));
        EntityConfig::saveFromForm($entity, $post);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_reviewpolicies', ['entities_id' => $entity]));

        $this->loginAs($this->createUser('manager'));
        EntityConfig::saveFromForm($entity, $post);
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_reviewpolicies', ['entities_id' => $entity]));
        $this->messages();
    }

    public function testInvalidValuesShowAMessageAndSaveNothing(): void
    {
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $this->messages();
        EntityConfig::saveFromForm($entity, ['policy' => [$cat => ['low' => '4', 'high' => '99']], 'event_review_days' => '30']);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_reviewpolicies', ['entities_id' => $entity]));
        $this->assertStringContainsString('36', $this->messages());

        EntityConfig::saveFromForm($entity, ['policy' => [], 'event_review_days' => 'abc']);
        $this->assertStringContainsString('365', $this->messages());
        $this->assertSame(30, ReviewPolicyConfig::eventDays($entity));
    }

    public function testOnboardingStepIsDoneOnceThePolicyIsSaved(): void
    {
        $entity = $this->entity();
        $step = fn(bool $has) => array_column(Onboarding::steps(['review_policy' => $has]), 'done', 'key')['review_policy'];
        $this->assertFalse($step(ReviewPolicyConfig::hasPolicy($entity)));
        $this->savePolicy($entity);
        $this->assertTrue($step(ReviewPolicyConfig::hasPolicy($entity)));
    }

    public function testRejectedSaveReturnsFalseAndAcceptedReturnsTrue(): void
    {
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $this->assertFalse(EntityConfig::saveFromForm($entity, ['policy' => [$cat => ['high' => '99']]]));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_reviewpolicies', ['entities_id' => $entity]));
        $this->assertTrue(EntityConfig::saveFromForm($entity, ['policy' => [$cat => ['high' => '2']]]));
        $this->assertFalse(EntityConfig::saveFromForm($entity, ['impact' => [2 => 'abc']]), 'invalid impact is a failure too');

        $this->loginAs($this->createUser('audit'));
        $this->assertFalse(EntityConfig::saveFromForm($entity, ['policy' => [$cat => ['high' => '3']]]), 'no right');
        $this->messages();
    }

    public function testErrorMessageEscapesTheCategoryName(): void
    {
        $entity = $this->entity();
        $id = (new Category())->add(['name' => '<script>alert(1)</script>', 'plugin_erm_categories_id' => 0, 'entities_id' => 0, 'is_recursive' => 1]);
        $this->assertGreaterThan(0, $id);
        EntityConfig::resetCache();
        $this->messages();
        $this->assertFalse(EntityConfig::saveFromForm($entity, ['policy' => [$id => ['high' => '99']]]));
        $msg = $this->messages();
        $this->assertStringNotContainsString('<script>', $msg);
        $this->assertStringContainsString('&lt;script&gt;', $msg);
    }
}
