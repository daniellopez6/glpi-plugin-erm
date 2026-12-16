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
use GlpiPlugin\Erm\Event;
use GlpiPlugin\Erm\Event_Item;
use GlpiPlugin\Erm\Review;
use GlpiPlugin\Erm\ReviewPolicy;
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Risk;

/** Reviews: due date in force when recorded and next date from the policy. */
final class ReviewPolicyReviewTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ReviewPolicyConfig::resetCache();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ReviewPolicyConfig::resetCache();
    }

    /** @param array{0:int,1:int}|null $level residual probability and impact */
    private function newRisk(?array $level): int
    {
        $this->loginAsSuperAdmin();
        $input = ['name' => 'Review risk', 'entities_id' => 0, 'plugin_erm_categories_id' => Category::idByKey('financial')];
        if ($level !== null) {
            $input['residual_probability'] = $level[0];
            $input['residual_impact'] = $level[1];
        }
        $id = (new Risk())->add($input);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /** @return array<string,mixed> */
    private function row(string $table, int $id): array
    {
        global $DB;
        return $DB->request(['FROM' => $table, 'WHERE' => ['id' => $id]])->current();
    }

    private function setReviewDate(int $riskId, ?string $date): void
    {
        global $DB;
        $DB->update(Risk::getTable(), ['review_date' => $date], ['id' => $riskId]);
    }

    private function review(int $riskId, array $extra = []): int
    {
        $id = (new Review())->add(['plugin_erm_risks_id' => $riskId, 'comment' => 'Reviewed', 'conclusion' => 'unchanged'] + $extra);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    private function loadRisk(int $riskId): Risk
    {
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        return $risk;
    }

    private function day(?string $value): ?string
    {
        return $value === null ? null : substr((string) $value, 0, 10);
    }

    public function testReviewStoresTheDueDateInForce(): void
    {
        $riskId = $this->newRisk([4, 4]);
        $this->setReviewDate($riskId, '2031-05-01');
        $first = $this->review($riskId, ['next_review_date' => '2031-08-01']);
        $this->assertSame('2031-05-01', $this->day($this->row(Review::getTable(), $first)['due_date']));

        // A linked loss event brings the due date forward; the next review stores the moved date
        $eventId = (new Event())->add(['name' => 'Loss', 'entities_id' => 0, 'event_type' => 'loss', 'occurrence_date' => date('Y-m-d')]);
        $this->assertGreaterThan(0, $eventId);
        $this->assertGreaterThan(0, (new Event_Item())->add(['plugin_erm_events_id' => $eventId, 'itemtype' => Risk::class, 'items_id' => $riskId]));
        $moved = $this->day($this->row(Risk::getTable(), $riskId)['review_date']);
        $this->assertSame(ReviewPolicy::addDays(date('Y-m-d'), 30), $moved);
        $second = $this->review($riskId, ['next_review_date' => '2031-09-01']);
        $this->assertSame($moved, $this->day($this->row(Review::getTable(), $second)['due_date']));

        // A risk without a due date stores none
        $this->setReviewDate($riskId, null);
        $third = $this->review($riskId, ['next_review_date' => '2031-10-01']);
        $this->assertNull($this->row(Review::getTable(), $third)['due_date']);
    }

    public function testSuggestedNextDateComesFromThePolicy(): void
    {
        // financial + high = 3 months, counted from the review date
        $riskId = $this->newRisk([4, 4]);
        $id = $this->review($riskId, ['review_date' => '2030-01-31']);
        $this->assertSame('2030-04-30', $this->day($this->row(Review::getTable(), $id)['next_review_date']));
        $this->assertSame('2030-04-30', $this->day($this->row(Risk::getTable(), $riskId)['review_date']));

        // The default shown on the form comes from the same policy (financial + high = 3 months from today)
        $this->assertSame(ReviewPolicy::nextDate(date('Y-m-d'), 3), Review::suggestedNextDate($this->loadRisk($riskId)));
    }

    public function testEmptyNextDateUsesThePolicyInsteadOfKeepingTheOldOne(): void
    {
        $riskId = $this->newRisk([5, 5]);
        $this->setReviewDate($riskId, '2040-01-01');
        $this->review($riskId, ['review_date' => '2030-06-15']);
        $this->assertSame('2030-09-15', $this->day($this->row(Risk::getTable(), $riskId)['review_date']));
    }

    public function testManualNextDateIsRespected(): void
    {
        $riskId = $this->newRisk([4, 4]);
        $id = $this->review($riskId, ['review_date' => '2030-06-15', 'next_review_date' => '2031-01-10']);
        $this->assertSame('2031-01-10', $this->day($this->row(Review::getTable(), $id)['next_review_date']));
        $this->assertSame('2031-01-10', $this->day($this->row(Risk::getTable(), $riskId)['review_date']));
    }

    public function testRiskWithoutLevelSuggestsTwelveMonths(): void
    {
        $riskId = $this->newRisk(null);
        $this->setReviewDate($riskId, '2040-01-01');
        $id = $this->review($riskId, ['review_date' => '2030-06-15']);
        // No level: nothing is computed and the risk keeps its date
        $this->assertNull($this->row(Review::getTable(), $id)['next_review_date']);
        $this->assertSame('2040-01-01', $this->day($this->row(Risk::getTable(), $riskId)['review_date']));
        $this->assertSame(date('Y-m-d', strtotime('+12 months')), Review::suggestedNextDate($this->loadRisk($riskId)));
    }
}
