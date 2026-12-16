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

use GlpiPlugin\Erm\ReviewCompliance;
use PHPUnit\Framework\TestCase;

final class ReviewComplianceTest extends TestCase
{
    private const TODAY = '2026-12-16';

    /** @return array<string,mixed> */
    private function review(int $risk, string $date, ?string $due, ?string $next = null): array
    {
        return ['plugin_erm_risks_id' => $risk, 'review_date' => $date, 'due_date' => $due, 'next_review_date' => $next];
    }

    public function testRiskWithoutDateIsNotCurrent(): void
    {
        $risks = [
            ['id' => 1, 'review_date' => null],
            ['id' => 2, 'review_date' => ''],
            ['id' => 3, 'review_date' => '2026-12-16 00:00:00'],
            ['id' => 4, 'review_date' => '2026-12-15'],
            ['id' => 5, 'review_date' => '2027-01-01'],
        ];
        $s = ReviewCompliance::summary($risks, [], self::TODAY);
        $this->assertSame(5, $s['active']);
        $this->assertSame(2, $s['current']);
        $this->assertSame(0, $s['reviewed']);
        $this->assertSame(0, $s['onTime']);
    }

    public function testOnTimeUsesDueDateWhenPresent(): void
    {
        $reviews = [
            $this->review(1, '2026-06-01', '2026-06-10', '2026-01-01'),
            $this->review(1, '2026-09-01', '2026-08-31', '2026-12-01'),
        ];
        $s = ReviewCompliance::summary([['id' => 1, 'review_date' => '2027-01-01']], $reviews, self::TODAY);
        $this->assertSame(2, $s['reviewed']);
        $this->assertSame(1, $s['onTime']);
    }

    public function testFallsBackToPreviousReviewNextDate(): void
    {
        $reviews = [
            $this->review(1, '2026-03-01', null, '2026-06-01'),
            $this->review(1, '2026-05-30', null, '2026-08-01'),
            $this->review(1, '2026-09-15', null, '2026-12-01'),
        ];
        $s = ReviewCompliance::summary([['id' => 1, 'review_date' => '2027-01-01']], $reviews, self::TODAY);
        // first: on time (no previous); second: 05-30 <= 06-01 on time; third: 09-15 > 08-01 late
        $this->assertSame(3, $s['reviewed']);
        $this->assertSame(2, $s['onTime']);
    }

    public function testLateRiskIdsListsRisksWithALateReviewInTheWindow(): void
    {
        $reviews = [
            $this->review(1, '2026-09-01', '2026-08-31'),
            $this->review(1, '2026-10-01', '2026-09-30'),
            $this->review(2, '2026-09-01', '2026-09-01'),
            $this->review(3, '2024-09-01', '2024-08-01'),
            $this->review(4, '2026-03-01', null, '2026-06-01'),
            $this->review(4, '2026-07-01', null),
        ];
        $this->assertSame([1, 4], ReviewCompliance::lateRiskIds($reviews, self::TODAY));
        $this->assertSame([], ReviewCompliance::lateRiskIds([], self::TODAY));
    }

    public function testFirstReviewCountsAsOnTime(): void
    {
        $s = ReviewCompliance::summary([['id' => 1, 'review_date' => null]], [$this->review(1, '2026-10-01', null, null)], self::TODAY);
        $this->assertSame(1, $s['reviewed']);
        $this->assertSame(1, $s['onTime']);
    }

    public function testOnlyLastTwelveMonthsCount(): void
    {
        $reviews = [
            $this->review(1, '2025-12-16', null, '2026-03-01'), // exactly 12 months ago: outside, but it is the previous review
            $this->review(1, '2025-12-17', null, '2026-03-01'), // inside; previous review next date is 2026-03-01, reviewed 2025-12-17: on time
            $this->review(1, '2026-06-01', null, '2026-09-01'), // reviewed 2026-06-01 after the previous next date 2026-03-01: late
            $this->review(2, '2024-01-01', '2023-12-01'),       // far outside
        ];
        $s = ReviewCompliance::summary([['id' => 1, 'review_date' => null], ['id' => 2, 'review_date' => null]], $reviews, self::TODAY);
        $this->assertSame(2, $s['reviewed']);
        $this->assertSame(1, $s['onTime']);
    }

    public function testEqualDateIsOnTime(): void
    {
        $reviews = [
            $this->review(1, '2026-06-01 10:30:00', '2026-06-01'),
            $this->review(2, '2026-02-01', null, '2026-05-01'),
            $this->review(2, '2026-05-01 08:00:00', null, '2026-08-01'),
        ];
        $s = ReviewCompliance::summary([['id' => 1, 'review_date' => null], ['id' => 2, 'review_date' => null]], $reviews, self::TODAY);
        $this->assertSame(3, $s['reviewed']);
        $this->assertSame(3, $s['onTime']);
    }

    public function testEmptyInputGivesZeros(): void
    {
        $this->assertSame(['active' => 0, 'current' => 0, 'reviewed' => 0, 'onTime' => 0], ReviewCompliance::summary([], [], self::TODAY));
    }
}
