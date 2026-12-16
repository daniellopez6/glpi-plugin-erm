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

namespace GlpiPlugin\Erm\Tests\Unit;

use GlpiPlugin\Erm\ReviewPolicy;
use PHPUnit\Framework\TestCase;

final class ReviewPolicyTest extends TestCase
{
    public function testDefaultsMatchTheSpecMatrix(): void
    {
        $this->assertSame(3, ReviewPolicy::defaultMonths('financial', 'critical'));
        $this->assertSame(6, ReviewPolicy::defaultMonths('operational', 'high'));
        $this->assertSame(12, ReviewPolicy::defaultMonths('*', 'low'));
        $this->assertSame(6, ReviewPolicy::defaultMonths('unknown_root', 'critical'));
        $this->assertSame(12, ReviewPolicy::defaultMonths('unknown_root', 'medium'));
        $this->assertSame(6, ReviewPolicy::defaultMonths('compliance', 'medium'));
        $this->assertSame(3, ReviewPolicy::defaultMonths('fraud', 'high'));
    }

    public function testResolveUsesClosestCategoryThenClosestEntity(): void
    {
        $overrides = [
            10 => [1 => ['high' => 2], 5 => ['high' => 9]],
            20 => [5 => ['high' => 7]],
        ];
        // Category 10 is closer than 20; inside it, entity 1 is closer than 5.
        $this->assertSame(2, ReviewPolicy::resolve('high', [10, 20], 'financial', [1, 5], $overrides));
        // Entity 1 has nothing in category 20, so entity 5 applies there.
        $this->assertSame(7, ReviewPolicy::resolve('high', [20], 'financial', [1, 5], $overrides));
        // Closest category wins even when a farther one has a closer entity.
        $this->assertSame(9, ReviewPolicy::resolve('high', [10], 'financial', [5], $overrides));
    }

    public function testResolveFallsBackToDefaultsWhenNoOverride(): void
    {
        $overrides = [10 => [1 => ['low' => 24]]];
        $this->assertSame(3, ReviewPolicy::resolve('critical', [10], 'financial', [1], $overrides));
        $this->assertSame(12, ReviewPolicy::resolve('low', [99], 'financial', [1], $overrides));
        $this->assertSame(6, ReviewPolicy::resolve('high', [], 'operational', [], []));
    }

    public function testNextDateClampsToEndOfMonth(): void
    {
        $this->assertSame('2027-02-28', ReviewPolicy::nextDate('2027-01-31', 1));
        $this->assertSame('2028-02-29', ReviewPolicy::nextDate('2028-01-31', 1));
        $this->assertSame('2027-03-15', ReviewPolicy::nextDate('2026-12-15', 3));
    }

    public function testBringForwardOnlyMovesEarlier(): void
    {
        $this->assertSame('2027-03-01', ReviewPolicy::bringForward('2027-06-01', '2027-03-01'));
        $this->assertNull(ReviewPolicy::bringForward('2027-03-01', '2027-06-01'));
        $this->assertNull(ReviewPolicy::bringForward('2027-03-01', '2027-03-01'));
        $this->assertSame('2027-03-01', ReviewPolicy::bringForward(null, '2027-03-01'));
        $this->assertSame('2027-03-01', ReviewPolicy::bringForward('', '2027-03-01'));
    }

    public function testIsWorseFollowsTheLevelOrder(): void
    {
        $this->assertTrue(ReviewPolicy::isWorse('low', 'medium'));
        $this->assertTrue(ReviewPolicy::isWorse('medium', 'critical'));
        $this->assertTrue(ReviewPolicy::isWorse('high', 'critical'));
        $this->assertFalse(ReviewPolicy::isWorse('high', 'high'));
        $this->assertFalse(ReviewPolicy::isWorse('critical', 'low'));
    }

    public function testIsFirstLevelOnlyFromNoLevelToAKnownLevel(): void
    {
        $this->assertTrue(ReviewPolicy::isFirstLevel('', 'low'));
        $this->assertTrue(ReviewPolicy::isFirstLevel('', 'critical'));
        $this->assertFalse(ReviewPolicy::isFirstLevel('', ''));
        $this->assertFalse(ReviewPolicy::isFirstLevel('low', 'high'));
        $this->assertFalse(ReviewPolicy::isFirstLevel('high', ''));
        $this->assertFalse(ReviewPolicy::isWorse('', 'low'), 'isWorse compares known levels only');
    }

    public function testEventAdvancesOnLossAndNearMissAfterLastReview(): void
    {
        $this->assertTrue(ReviewPolicy::eventAdvances('loss', '2026-12-01', '2026-11-01'));
        $this->assertTrue(ReviewPolicy::eventAdvances('near_miss', '2026-12-01', '2026-11-01'));
        $this->assertFalse(ReviewPolicy::eventAdvances('gain', '2026-12-01', '2026-11-01'));
        $this->assertFalse(ReviewPolicy::eventAdvances('loss', '2026-10-01', '2026-11-01'));
        $this->assertTrue(ReviewPolicy::eventAdvances('loss', '2026-12-01', null));
        $this->assertTrue(ReviewPolicy::eventAdvances('loss', null, '2026-11-01'));
    }

    public function testIsBeyondComparesAgainstTodayPlusMonths(): void
    {
        $this->assertTrue(ReviewPolicy::isBeyond('2027-06-01', '2026-12-15', 3));
        $this->assertFalse(ReviewPolicy::isBeyond('2027-03-15', '2026-12-15', 3));
        $this->assertFalse(ReviewPolicy::isBeyond('2027-01-01', '2026-12-15', 3));
        $this->assertFalse(ReviewPolicy::isBeyond(null, '2026-12-15', 3));
        $this->assertFalse(ReviewPolicy::isBeyond('', '2026-12-15', 3));
    }

    public function testValidMonthsRejectsOutOfRangeAndNonIntegers(): void
    {
        $this->assertSame(1, ReviewPolicy::validMonths(1));
        $this->assertSame(36, ReviewPolicy::validMonths(36));
        $this->assertSame(6, ReviewPolicy::validMonths('6'));
        $this->assertNull(ReviewPolicy::validMonths(0));
        $this->assertNull(ReviewPolicy::validMonths(37));
        $this->assertNull(ReviewPolicy::validMonths('abc'));
        $this->assertNull(ReviewPolicy::validMonths(['3']));
        $this->assertNull(ReviewPolicy::validMonths(2.5));
        $this->assertNull(ReviewPolicy::validMonths('2.5'));
        $this->assertNull(ReviewPolicy::validMonths(null));
        $this->assertSame(1, ReviewPolicy::validDays(1));
        $this->assertSame(365, ReviewPolicy::validDays('365'));
        $this->assertNull(ReviewPolicy::validDays(0));
        $this->assertNull(ReviewPolicy::validDays(366));
        $this->assertNull(ReviewPolicy::validDays([30]));
    }

    public function testAddDays(): void
    {
        $this->assertSame('2027-01-14', ReviewPolicy::addDays('2026-12-15', 30));
        $this->assertSame('2027-03-01', ReviewPolicy::addDays('2027-02-28', 1));
    }
}
