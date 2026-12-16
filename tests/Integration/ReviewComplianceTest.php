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
use GlpiPlugin\Erm\Dashboard;
use GlpiPlugin\Erm\DrillFilter;
use GlpiPlugin\Erm\Review;
use GlpiPlugin\Erm\Risk;

/** "Reviews up to date" card: active risks only, and the drill-down of risks without a current date. */
final class ReviewComplianceTest extends IntegrationTestCase
{
    private function entity(): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => 'compliance' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    private function risk(int $entityId, ?string $reviewDate, array $extra = []): int
    {
        global $DB;
        $id = (new Risk())->add(['name' => 'Compliance risk', 'entities_id' => $entityId,
            'plugin_erm_categories_id' => Category::idByKey('financial')] + $extra);
        $this->assertGreaterThan(0, $id);
        $DB->update(Risk::getTable(), ['review_date' => $reviewDate], ['id' => $id]);
        return $id;
    }

    /** @return list<array<string,mixed>> active risks of the entity as the dashboard sees them */
    private function active(int $entityId): array
    {
        return array_values(array_filter(Risk::activeRisks(), static fn($r) => (int) $r['entities_id'] === $entityId));
    }

    public function testCardCountsActiveRisksOnly(): void
    {
        global $DB;
        $entity = $this->entity();
        $future = date('Y-m-d', strtotime('+2 months'));
        $past = date('Y-m-d', strtotime('-2 months'));
        $current = $this->risk($entity, $future);
        $late = $this->risk($entity, $past);
        $none = $this->risk($entity, null);
        $closed = $this->risk($entity, $future);
        $deleted = $this->risk($entity, $future);
        $DB->update(Risk::getTable(), ['status' => 'closed'], ['id' => $closed]);
        $DB->update(Risk::getTable(), ['is_deleted' => 1], ['id' => $deleted]);

        // One review on time (first review) on an active risk, one on the closed risk that must not count
        $this->assertGreaterThan(0, (new Review())->add(['plugin_erm_risks_id' => $current, 'comment' => 'Reviewed', 'conclusion' => 'unchanged']));
        $this->assertGreaterThan(0, (new Review())->add(['plugin_erm_risks_id' => $closed, 'comment' => 'Reviewed', 'conclusion' => 'unchanged']));
        $DB->update(Risk::getTable(), ['review_date' => $future], ['id' => $current]);

        $risks = $this->active($entity);
        $ids = array_map('intval', array_column($risks, 'id'));
        $this->assertEqualsCanonicalizing([$current, $late, $none], $ids);

        $c = Dashboard::reviewCompliance($risks);
        $this->assertSame(3, $c['active']);
        $this->assertSame(1, $c['current']);
        $this->assertSame(1, $c['reviewed']);
        $this->assertSame(1, $c['onTime']);

        // No active risks: zeros, no error
        $this->assertSame(['active' => 0, 'current' => 0, 'reviewed' => 0, 'onTime' => 0], Dashboard::reviewCompliance([]));
    }

    public function testDrillListsNonCurrentRisks(): void
    {
        $entity = $this->entity();
        $current = $this->risk($entity, date('Y-m-d', strtotime('+2 months')));
        $today = $this->risk($entity, date('Y-m-d'));
        $late = $this->risk($entity, date('Y-m-d', strtotime('-1 day')));
        $none = $this->risk($entity, null);

        $this->assertStringContainsString('reviews=1', Dashboard::drillURL(['reviews' => 1]));
        $filters = DrillFilter::fromQuery(['reviews' => '1']);
        $this->assertSame(['reviews' => 1], $filters);

        $risks = $this->active($entity);
        $rows = DrillFilter::apply($risks, $filters, ['reviews' => Dashboard::reviewsNotCurrent($risks)]);
        $this->assertEqualsCanonicalizing([$late, $none], array_map('intval', array_column($rows, 'id')));
        $this->assertNotContains($current, array_map('intval', array_column($rows, 'id')));
        $this->assertNotContains($today, array_map('intval', array_column($rows, 'id')));
    }

    public function testDrillListsRisksWithALateReview(): void
    {
        global $DB;
        $entity = $this->entity();
        $late = $this->risk($entity, date('Y-m-d', strtotime('-2 months')));
        $onTime = $this->risk($entity, date('Y-m-d', strtotime('+2 months')));
        foreach ([$late, $onTime] as $id) {
            $this->assertGreaterThan(0, (new Review())->add(['plugin_erm_risks_id' => $id, 'comment' => 'Reviewed', 'conclusion' => 'unchanged']));
        }

        $risks = $this->active($entity);
        $c = Dashboard::reviewCompliance($risks);
        $this->assertSame([2, 1], [$c['reviewed'], $c['onTime']]);
        $rows = DrillFilter::apply($risks, DrillFilter::fromQuery(['late' => '1']), ['late' => Dashboard::reviewsLate($risks)]);
        $this->assertSame([$late], array_map('intval', array_column($rows, 'id')));

        ob_start();
        Dashboard::showList(['late' => '1']);
        $this->assertStringContainsString(__('With a late review in the last 12 months', 'erm'), (string) ob_get_clean());
    }
}
