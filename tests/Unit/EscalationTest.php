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

use GlpiPlugin\Erm\Escalation;
use PHPUnit\Framework\TestCase;

final class EscalationTest extends TestCase
{
    private const TODAY = '2026-12-20';

    /** @return array{owner:int, group_members:list<int>, supervisor:int, committee:list<int>} */
    private function ctx(array $over = []): array
    {
        return $over + ['owner' => 10, 'group_members' => [], 'supervisor' => 0, 'committee' => [90, 91]];
    }

    // ---- recipientsFor ----

    public function testLevelOneIsTheOwnerOnly(): void
    {
        $this->assertSame([10], Escalation::recipientsFor(1, $this->ctx(['group_members' => [20], 'supervisor' => 30])));
        $this->assertSame([], Escalation::recipientsFor(1, $this->ctx(['owner' => 0])));
    }

    public function testLevelTwoPrefersGroupThenSupervisorThenCommitteeAndKeepsTheOwner(): void
    {
        $this->assertSame([10, 20, 21], Escalation::recipientsFor(2, $this->ctx(['group_members' => [20, 21], 'supervisor' => 30])));
        $this->assertSame([10, 30], Escalation::recipientsFor(2, $this->ctx(['supervisor' => 30])));
        $this->assertSame([10, 90, 91], Escalation::recipientsFor(2, $this->ctx()));
    }

    public function testLevelThreeIsTheCommittee(): void
    {
        $this->assertSame([90, 91], Escalation::recipientsFor(3, $this->ctx(['group_members' => [20], 'supervisor' => 30])));
        $this->assertSame([], Escalation::recipientsFor(3, $this->ctx(['committee' => []])));
    }

    public function testRecipientsAreDeduplicatedIntegersNeverZero(): void
    {
        $this->assertSame([10, 20], Escalation::recipientsFor(2, $this->ctx(['group_members' => [10, 20, '20', 0, -3, 'x']])));
        $this->assertSame([10, 90], Escalation::recipientsFor(2, $this->ctx(['committee' => [10, 90, 90, 0]])));
        $this->assertSame([], Escalation::recipientsFor(2, $this->ctx(['owner' => 0, 'committee' => []])));
    }

    public function testUnknownLevelHasNoRecipients(): void
    {
        $this->assertSame([], Escalation::recipientsFor(0, $this->ctx()));
        $this->assertSame([], Escalation::recipientsFor(4, $this->ctx()));
    }

    // ---- due ----

    /** Row of NeglectedRisks::list with a single reason of $days days against a 10 day deadline. */
    private function row(int $days, string $reason = 'stalled_state', int $deadline = 10): array
    {
        $since = (new \DateTimeImmutable(self::TODAY))->modify("-$days days")->format('Y-m-d');
        return ['risk_id' => 1, 'deadline' => $deadline, 'reasons' => [['reason' => $reason, 'since' => $since, 'days' => $days]]];
    }

    private function sent(int $level, int $daysAgo, string $reason = 'stalled_state'): array
    {
        $date = (new \DateTimeImmutable(self::TODAY))->modify("-$daysAgo days")->format('Y-m-d') . ' 07:00:00';
        return ['level' => $level, 'reason' => $reason, 'date_sent' => $date];
    }

    public function testNoticeAtEachLevelOfTheReason(): void
    {
        $this->assertSame([['level' => 1, 'reason' => 'stalled_state']], Escalation::due($this->row(10), [], self::TODAY));
        $this->assertSame([['level' => 2, 'reason' => 'stalled_state']], Escalation::due($this->row(20), [], self::TODAY));
        $this->assertSame([['level' => 3, 'reason' => 'stalled_state']], Escalation::due($this->row(45), [], self::TODAY));
        $this->assertSame([], Escalation::due($this->row(9), [], self::TODAY));
    }

    public function testRepeatWindowIsSevenDays(): void
    {
        $row = $this->row(12);
        $this->assertSame([], Escalation::due($row, [$this->sent(1, 0)], self::TODAY));
        $this->assertSame([], Escalation::due($row, [$this->sent(1, 6)], self::TODAY));
        $this->assertSame([['level' => 1, 'reason' => 'stalled_state']], Escalation::due($row, [$this->sent(1, 7)], self::TODAY));
    }

    public function testHigherLevelGoesOutEvenInsideTheWindowOfALowerOne(): void
    {
        $this->assertSame([['level' => 2, 'reason' => 'stalled_state']], Escalation::due($this->row(20), [$this->sent(1, 1)], self::TODAY));
    }

    public function testNeverALowerLevelThanOneAlreadySentInTheEpisode(): void
    {
        // The deadline grew after level 2 went out: the age now reaches only level 1
        $this->assertSame([], Escalation::due($this->row(12), [$this->sent(2, 3)], self::TODAY));
    }

    public function testNoticesOfAnOldEpisodeDoNotCount(): void
    {
        // The reason began 11 days ago; a level 3 notice from 30 days ago belongs to an earlier episode
        $row = $this->row(11);
        $this->assertSame([['level' => 1, 'reason' => 'stalled_state']], Escalation::due($row, [$this->sent(3, 30)], self::TODAY));
    }

    public function testOneNoticePerReasonAndOtherReasonsAreIndependent(): void
    {
        $row = $this->row(12);
        $row['reasons'][] = ['reason' => 'overdue_review', 'since' => '2026-11-20', 'days' => 30];
        $due = Escalation::due($row, [$this->sent(1, 1, 'stalled_state')], self::TODAY);
        $this->assertSame([['level' => 3, 'reason' => 'overdue_review']], $due);
    }

    public function testReasonThatDisappearedYieldsNothing(): void
    {
        $row = $this->row(12);
        $row['reasons'] = [];
        $this->assertSame([], Escalation::due($row, [$this->sent(1, 30)], self::TODAY));
    }

    public function testRowWithoutReasonsOrDeadlineYieldsNothing(): void
    {
        $this->assertSame([], Escalation::due(['risk_id' => 1], [], self::TODAY));
    }
}
