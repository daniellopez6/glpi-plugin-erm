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

use GlpiPlugin\Erm\NeglectRules;
use PHPUnit\Framework\TestCase;

final class NeglectRulesTest extends TestCase
{
    private const TODAY = '2026-12-20';

    /** @return array<string, mixed> */
    private function risk(array $over = []): array
    {
        return $over + [
            'status' => 'identified', 'treatment' => '', 'review_date' => null,
            'residual_level' => 'medium', 'inherent_level' => 'high', 'date_creation' => '2026-12-20 10:00:00',
        ];
    }

    /** @param list<array{reason:string,since:string,days:int}> $r */
    private function byReason(array $r): array
    {
        $out = [];
        foreach ($r as $x) {
            $out[$x['reason']] = $x;
        }
        return $out;
    }

    public function testStalledStateUsesStateSince(): void
    {
        $r = NeglectRules::reasons($this->risk(), [], self::TODAY, '2026-11-05 08:00:00');
        $this->assertSame([['reason' => 'stalled_state', 'since' => '2026-11-05', 'days' => 45]], $r);
    }

    public function testStalledStateFallsBackToCreationDate(): void
    {
        $r = NeglectRules::reasons($this->risk(['date_creation' => '2026-12-10 23:59:59']), [], self::TODAY, null);
        $this->assertSame([['reason' => 'stalled_state', 'since' => '2026-12-10', 'days' => 10]], $r);
    }

    public function testNoDateAtAllMeansNoStalledReason(): void
    {
        $this->assertSame([], NeglectRules::reasons($this->risk(['date_creation' => null]), [], self::TODAY, null));
    }

    public function testFutureStateSinceNeverGivesNegativeDays(): void
    {
        $r = NeglectRules::reasons($this->risk(), [], self::TODAY, '2026-12-25');
        $this->assertSame(0, $r[0]['days']);
    }

    public function testClosedAndAcceptedNeverCount(): void
    {
        foreach (['closed', 'accepted'] as $status) {
            $risk = $this->risk(['status' => $status, 'review_date' => '2026-01-01', 'residual_level' => 'critical']);
            $actions = [['status' => 'open', 'due_date' => '2026-01-01', 'users_id' => 0]];
            $this->assertSame([], NeglectRules::reasons($risk, $actions, self::TODAY, '2026-01-01'));
        }
    }

    public function testOverdueReview(): void
    {
        $r = $this->byReason(NeglectRules::reasons($this->risk(['review_date' => '2026-12-01']), [], self::TODAY, null));
        $this->assertSame(['reason' => 'overdue_review', 'since' => '2026-12-01', 'days' => 19], $r['overdue_review']);
    }

    public function testReviewDueTodayOrLaterIsNotOverdue(): void
    {
        foreach (['2026-12-20', '2027-01-10', '', null] as $date) {
            $r = $this->byReason(NeglectRules::reasons($this->risk(['review_date' => $date]), [], self::TODAY, null));
            $this->assertArrayNotHasKey('overdue_review', $r);
        }
    }

    public function testOverdueActionTakesTheOldestDueDate(): void
    {
        $actions = [
            ['status' => 'open', 'due_date' => '2026-12-10', 'users_id' => 3],
            ['status' => 'in_progress', 'due_date' => '2026-11-30', 'users_id' => 3],
            ['status' => 'done', 'due_date' => '2026-01-01', 'users_id' => 3],
            ['status' => 'cancelled', 'due_date' => '2026-01-02', 'users_id' => 3],
            ['status' => 'open', 'due_date' => '2027-01-01', 'users_id' => 3],
        ];
        $r = $this->byReason(NeglectRules::reasons($this->risk(), $actions, self::TODAY, null));
        $this->assertSame(['reason' => 'overdue_action', 'since' => '2026-11-30', 'days' => 20], $r['overdue_action']);
    }

    public function testOpenActionWithoutResponsibleCounts(): void
    {
        $actions = [['status' => 'open', 'due_date' => '2027-02-01', 'users_id' => 0]];
        $r = $this->byReason(NeglectRules::reasons($this->risk(['date_creation' => '2026-12-05 00:00:00']), $actions, self::TODAY, null));
        $this->assertSame(['reason' => 'overdue_action', 'since' => '2026-12-05', 'days' => 15], $r['overdue_action']);
    }

    public function testOpenActionWithoutResponsibleUsesItsDueDateWhenPast(): void
    {
        $actions = [['status' => 'open', 'due_date' => '2026-12-15', 'users_id' => null]];
        $r = $this->byReason(NeglectRules::reasons($this->risk(), $actions, self::TODAY, null));
        $this->assertSame('2026-12-15', $r['overdue_action']['since']);
        $this->assertSame(5, $r['overdue_action']['days']);
    }

    public function testFinishedActionWithoutResponsibleDoesNotCount(): void
    {
        $actions = [['status' => 'done', 'due_date' => '2026-12-01', 'users_id' => 0]];
        $r = $this->byReason(NeglectRules::reasons($this->risk(), $actions, self::TODAY, null));
        $this->assertArrayNotHasKey('overdue_action', $r);
    }

    public function testNoTreatmentOnlyForHighOrCriticalAssessedWithoutActions(): void
    {
        foreach (['high', 'critical'] as $level) {
            $risk = $this->risk(['status' => 'assessed', 'residual_level' => $level]);
            $r = $this->byReason(NeglectRules::reasons($risk, [], self::TODAY, '2026-12-10'));
            $this->assertSame(['reason' => 'no_treatment', 'since' => '2026-12-10', 'days' => 10], $r['no_treatment']);
        }
        foreach (['low', 'medium'] as $level) {
            $risk = $this->risk(['status' => 'assessed', 'residual_level' => $level]);
            $this->assertArrayNotHasKey('no_treatment', $this->byReason(NeglectRules::reasons($risk, [], self::TODAY, null)));
        }
        $risk = $this->risk(['status' => 'identified', 'residual_level' => 'critical']);
        $this->assertArrayNotHasKey('no_treatment', $this->byReason(NeglectRules::reasons($risk, [], self::TODAY, null)));
        $risk = $this->risk(['status' => 'in_treatment', 'residual_level' => 'critical']);
        $this->assertArrayNotHasKey('no_treatment', $this->byReason(NeglectRules::reasons($risk, [], self::TODAY, null)));
        $risk = $this->risk(['status' => 'assessed', 'residual_level' => 'critical']);
        $actions = [['status' => 'open', 'due_date' => '2027-03-01', 'users_id' => 2]];
        $this->assertArrayNotHasKey('no_treatment', $this->byReason(NeglectRules::reasons($risk, $actions, self::TODAY, null)));
    }

    public function testReasonsComeInTheFixedOrder(): void
    {
        $risk = $this->risk(['status' => 'assessed', 'residual_level' => 'critical', 'review_date' => '2026-12-01']);
        $r = NeglectRules::reasons($risk, [], self::TODAY, '2026-12-01');
        $this->assertSame(['stalled_state', 'overdue_review', 'no_treatment'], array_column($r, 'reason'));
        $this->assertSame(['stalled_state', 'overdue_review', 'overdue_action', 'no_treatment'], NeglectRules::REASONS);
    }

    public function testLevelThresholds(): void
    {
        $this->assertSame(0, NeglectRules::level(14, 15));
        $this->assertSame(1, NeglectRules::level(15, 15));
        $this->assertSame(1, NeglectRules::level(29, 15));
        $this->assertSame(2, NeglectRules::level(30, 15));
        $this->assertSame(2, NeglectRules::level(44, 15));
        $this->assertSame(3, NeglectRules::level(45, 15));
        $this->assertSame(3, NeglectRules::level(500, 15));
        $this->assertSame(0, NeglectRules::level(0, 7));
    }

    public function testUrgencyExactValues(): void
    {
        $this->assertSame(4.0, NeglectRules::urgency('critical', 15, 15));
        $this->assertSame(6.0, NeglectRules::urgency('high', 30, 15));
        $this->assertSame(1.0, NeglectRules::urgency('low', 90, 90));
        $this->assertSame(NeglectRules::urgency('medium', 10, 5), NeglectRules::urgency('bogus', 10, 5));
        $this->assertSame(0.0, NeglectRules::urgency('high', -3, 15));
        $this->assertSame(10.0, NeglectRules::urgency('medium', 5, 0));
    }

    public function testUrgencyOrdering(): void
    {
        $this->assertGreaterThan(NeglectRules::urgency('high', 15, 15), NeglectRules::urgency('critical', 15, 15));
        $this->assertGreaterThan(NeglectRules::urgency('high', 15, 15), NeglectRules::urgency('high', 30, 15));
        $this->assertGreaterThan(NeglectRules::urgency('medium', 50, 45), NeglectRules::urgency('critical', 10, 7));
    }

    public function testMalformedDatesNeverThrow(): void
    {
        foreach (['2026-13-45', 'abc', 'abcdefghij', '2026-02-30', '', null] as $bad) {
            $risk = $this->risk(['review_date' => $bad, 'date_creation' => $bad]);
            $actions = [['status' => 'open', 'due_date' => $bad, 'users_id' => 1]];
            $this->assertSame([], NeglectRules::reasons($risk, $actions, self::TODAY, $bad));
        }
        $r = NeglectRules::reasons($this->risk(), [], self::TODAY, '2026-13-45');
        $this->assertSame('2026-12-20', $r[0]['since'], 'bad stateSince falls back to creation date');
        $r = NeglectRules::reasons($this->risk(['review_date' => '2026-13-45']), [], self::TODAY, null);
        $this->assertSame(['stalled_state'], array_column($r, 'reason'));
        $actions = [['status' => 'open', 'due_date' => 'abc', 'users_id' => 1]];
        $this->assertSame(['stalled_state'], array_column(NeglectRules::reasons($this->risk(), $actions, self::TODAY, null), 'reason'));
        $this->assertSame([], NeglectRules::reasons($this->risk(), [], 'garbage', null));
    }

    public function testNoTreatmentUsesInherentLevelWhenNoResidual(): void
    {
        $risk = $this->risk(['status' => 'assessed', 'residual_level' => '', 'inherent_level' => 'critical']);
        $this->assertContains('no_treatment', array_column(NeglectRules::reasons($risk, [], self::TODAY, null), 'reason'));
        $risk = $this->risk(['status' => 'assessed', 'residual_level' => 'low', 'inherent_level' => 'critical']);
        $this->assertNotContains('no_treatment', array_column(NeglectRules::reasons($risk, [], self::TODAY, null), 'reason'));
    }

    public function testReasonLabelsCoverEveryReason(): void
    {
        $labels = NeglectRules::reasonLabels();
        $this->assertSame(NeglectRules::REASONS, array_keys($labels));
        foreach ($labels as $label) {
            $this->assertNotSame('', $label);
        }
    }

    public function testLevelClampsDeadlineAndIgnoresNegativeDays(): void
    {
        $this->assertSame(1, NeglectRules::level(1, 0));
        $this->assertSame(3, NeglectRules::level(3, -5));
        $this->assertSame(0, NeglectRules::level(-10, 7));
    }

    public function testEffectiveLevelFallbacks(): void
    {
        $this->assertSame('critical', NeglectRules::effectiveLevel(['residual_level' => 'critical', 'inherent_level' => 'low']));
        $this->assertSame('high', NeglectRules::effectiveLevel(['residual_level' => '', 'inherent_level' => 'high']));
        $this->assertSame('high', NeglectRules::effectiveLevel(['residual_level' => null, 'inherent_level' => 'high']));
        $this->assertSame('medium', NeglectRules::effectiveLevel(['residual_level' => '', 'inherent_level' => '']));
        $this->assertSame('medium', NeglectRules::effectiveLevel([]));
        $this->assertSame('medium', NeglectRules::effectiveLevel(['residual_level' => 'weird']));
    }
}
