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
 * Neglected-risk rules: why a risk counts as unattended, for how long, and how urgent it is.
 * Pure logic (no GLPI, no database) so it can be unit tested. The only translatable text is reasonLabels().
 */
final class NeglectRules
{
    /** Closed list of reasons, in the order they are reported. */
    public const REASONS = ['stalled_state', 'overdue_review', 'overdue_action', 'no_treatment'];

    /** Level 1 is reached at 1x the deadline, level 2 at 2x and level 3 at 3x. */
    public const LEVEL_MULTIPLES = [1, 2, 3];

    private const LEVEL_WEIGHT = ['low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];
    private const EXCLUDED_STATUSES = ['closed', 'accepted'];
    private const FINISHED_ACTIONS = ['done', 'cancelled'];

    /**
     * Translated, plain-language label of each reason.
     *
     * @return array<string, string>
     */
    public static function reasonLabels(): array
    {
        return [
            'stalled_state'  => __('Stuck in its current status', 'erm'),
            'overdue_review' => __('Review overdue', 'erm'),
            'overdue_action' => __('Treatment action overdue or without a responsible', 'erm'),
            'no_treatment'   => __('High impact with no treatment action', 'erm'),
        ];
    }

    /**
     * Reasons why the risk is unattended. Each carries the date it began and its age in days (never negative); the
     * deadline decides later whether the age is already a problem, see level().
     *
     * @param array<string, mixed>                                        $risk
     * @param list<array{status?:mixed, due_date?:mixed, users_id?:mixed}> $actions All actions linked to the risk
     * @param ?string $stateSince When the risk entered its current status (history), null when unknown
     * @return list<array{reason:string, since:string, days:int}>
     */
    public static function reasons(array $risk, array $actions, string $today, ?string $stateSince): array
    {
        $status = (string) ($risk['status'] ?? '');
        if (self::day($today) === null || in_array($status, self::EXCLUDED_STATUSES, true)) {
            return [];
        }
        $found = [];

        $entered = self::day($stateSince) ?? self::day($risk['date_creation'] ?? null);
        if ($entered !== null) {
            $found['stalled_state'] = $entered;
        }

        $review = self::day($risk['review_date'] ?? null);
        if ($review !== null && $review < $today) {
            $found['overdue_review'] = $review;
        }

        $actionSince = self::overdueActionSince($actions, $today, self::day($risk['date_creation'] ?? null));
        if ($actionSince !== null) {
            $found['overdue_action'] = $actionSince;
        }

        if (
            $status === 'assessed' && $actions === [] && $entered !== null
            && in_array(self::effectiveLevel($risk), ['high', 'critical'], true)
        ) {
            $found['no_treatment'] = $entered;
        }

        $out = [];
        foreach (self::REASONS as $reason) {
            if (isset($found[$reason])) {
                $out[] = ['reason' => $reason, 'since' => $found[$reason], 'days' => self::daysBetween($found[$reason], $today)];
            }
        }
        return $out;
    }

    /**
     * Escalation level reached: 0 below the deadline, then 1, 2 at twice and 3 at three times the deadline.
     */
    public static function level(int $daysSince, int $deadline): int
    {
        $deadline = max(1, $deadline);
        $reached = 0;
        foreach (self::LEVEL_MULTIPLES as $i => $multiple) {
            if ($daysSince >= $deadline * $multiple) {
                $reached = $i + 1;
            }
        }
        return $reached;
    }

    /**
     * Sort key, higher first: level weight times age measured in deadlines.
     */
    public static function urgency(string $level, int $days, int $deadline): float
    {
        $weight = self::LEVEL_WEIGHT[$level] ?? self::LEVEL_WEIGHT['medium'];
        return $weight * (max(0, $days) / max(1, $deadline));
    }

    /**
     * Residual level, else inherent, else medium.
     *
     * @param array<string, mixed> $risk
     */
    public static function effectiveLevel(array $risk): string
    {
        foreach (['residual_level', 'inherent_level'] as $field) {
            $value = $risk[$field] ?? '';
            if (is_string($value) && isset(self::LEVEL_WEIGHT[$value])) {
                return $value;
            }
        }
        return 'medium';
    }

    /**
     * Start of the overdue-action reason: the oldest past due date among open actions, or, for an open action
     * without a responsible and without a past due date, the risk creation date.
     *
     * @param list<array{status?:mixed, due_date?:mixed, users_id?:mixed}> $actions
     */
    private static function overdueActionSince(array $actions, string $today, ?string $fallback): ?string
    {
        $oldest = null;
        foreach ($actions as $action) {
            if (in_array((string) ($action['status'] ?? ''), self::FINISHED_ACTIONS, true)) {
                continue;
            }
            $due = self::day($action['due_date'] ?? null);
            $candidate = null;
            if ($due !== null && $due < $today) {
                $candidate = $due;
            } elseif ((int) ($action['users_id'] ?? 0) === 0) {
                $candidate = $fallback;
            }
            if ($candidate !== null && ($oldest === null || $candidate < $oldest)) {
                $oldest = $candidate;
            }
        }
        return $oldest;
    }

    /** The Y-m-d part of a date or datetime, or null when empty or not a real date. */
    private static function day(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$/s', $value, $m) !== 1) {
            return null;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? substr($value, 0, 10) : null;
    }

    private static function daysBetween(string $from, string $to): int
    {
        $diff = (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to));
        return $diff->invert === 1 ? 0 : (int) $diff->days;
    }
}
