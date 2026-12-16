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

namespace GlpiPlugin\Erm;

use DateTimeImmutable;

/**
 * Evidence that risk reviews are kept up to date. Pure logic (no database) so it can be unit tested.
 */
final class ReviewCompliance
{
    /** Months of review history that count for the on-time figure. */
    public const WINDOW_MONTHS = 12;

    /**
     * Compliance figures for the dashboard.
     *
     * - current: active risks with a review date that is today or later (a date equal to today is current;
     *   a risk without a date is not).
     * - reviewed / onTime: reviews done inside the window (review_date after today minus 12 months). A review is on
     *   time when review_date <= due_date; without due_date the next_review_date of the previous review of the same
     *   risk (ordered by review_date, then id) is used, and the first review of a risk counts as on time.
     *
     * Contract: $reviews must hold ALL reviews of the active risks, not only those inside the window, because the
     * previous-review lookup needs the full history. The window is applied here.
     *
     * @param list<array<string,mixed>> $risks   active risks (id, review_date)
     * @param list<array<string,mixed>> $reviews rows with plugin_erm_risks_id, review_date, due_date, next_review_date
     * @return array{active:int, current:int, reviewed:int, onTime:int}
     */
    public static function summary(array $risks, array $reviews, string $today): array
    {
        $current = 0;
        foreach ($risks as $r) {
            if (self::isCurrent($r['review_date'] ?? null, $today)) {
                $current++;
            }
        }

        [$reviewed, $onTime] = self::scan($reviews, $today);

        return ['active' => count($risks), 'current' => $current, 'reviewed' => $reviewed, 'onTime' => $onTime];
    }

    /**
     * Risks with at least one late review inside the window (same rule and contract as summary()).
     *
     * @param list<array<string,mixed>> $reviews
     * @return list<int>
     */
    public static function lateRiskIds(array $reviews, string $today): array
    {
        return self::scan($reviews, $today)[2];
    }

    /**
     * @param list<array<string,mixed>> $reviews
     * @return array{0:int, 1:int, 2:list<int>} reviews in the window, those on time, risks with a late one
     */
    private static function scan(array $reviews, string $today): array
    {
        $cutoff = self::cutoff($today);
        $byRisk = [];
        foreach ($reviews as $rv) {
            $byRisk[(int) $rv['plugin_erm_risks_id']][] = $rv;
        }

        $reviewed = 0;
        $onTime = 0;
        $late = [];
        foreach ($byRisk as $riskId => $list) {
            usort($list, static fn(array $a, array $b): int
                => [self::day($a['review_date'] ?? null), (int) ($a['id'] ?? 0)] <=> [self::day($b['review_date'] ?? null), (int) ($b['id'] ?? 0)]);
            $previousNext = '';
            foreach ($list as $rv) {
                $date = self::day($rv['review_date'] ?? null);
                if ($date > $cutoff) {
                    $reviewed++;
                    $due = self::day($rv['due_date'] ?? null);
                    if ($due === '') {
                        $due = $previousNext;
                    }
                    if ($due === '' || $date <= $due) {
                        $onTime++;
                    } else {
                        $late[$riskId] = $riskId;
                    }
                }
                $previousNext = self::day($rv['next_review_date'] ?? null);
            }
        }

        return [$reviewed, $onTime, array_values($late)];
    }

    /** Whether a risk review date is current: set and today or later. */
    public static function isCurrent(mixed $reviewDate, string $today): bool
    {
        $date = self::day($reviewDate);
        return $date !== '' && $date >= $today;
    }

    /** Date exactly 12 months before today, clamped to the last day of the month (29/02 -> 28/02). */
    private static function cutoff(string $today): string
    {
        $t = new DateTimeImmutable($today);
        $target = $t->modify('first day of this month')->modify('-' . self::WINDOW_MONTHS . ' months');
        $day = min((int) $t->format('j'), (int) $target->format('t'));
        return $target->setDate((int) $target->format('Y'), (int) $target->format('n'), $day)->format('Y-m-d');
    }

    /** Date part (Y-m-d) of a value that may carry a time; empty string when there is no date. */
    private static function day(mixed $value): string
    {
        return $value === null ? '' : substr((string) $value, 0, 10);
    }
}
