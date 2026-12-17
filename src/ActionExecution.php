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

/**
 * Computes what the work linked to a corrective action says about its execution.
 * Pure logic (no database) so it can be unit tested; the callers load the linked tickets and tasks.
 */
final class ActionExecution
{
    /** Computed statuses, in the order the rules are applied. */
    public const STATUSES = ['no_work', 'done', 'delayed', 'in_progress', 'planned'];

    /** Warnings, in the order they are reported. */
    public const FLAGS = ['declared_done_work_pending', 'work_done_not_declared', 'overdue_without_work', 'work_removed', 'close_date_unknown'];

    /** Warnings that mean the declared status and the work disagree. */
    public const DISCREPANCY_FLAGS = ['declared_done_work_pending', 'work_done_not_declared', 'overdue_without_work'];

    /**
     * @param array<string,mixed>|null $ticket status, is_deleted, solvedate, closedate, time_to_resolve; null when missing
     * @return array{state:string, due:?string, closedOn:?string, unassigned:bool}
     */
    public static function ticketLink(?array $ticket, bool $assigned): array
    {
        if ($ticket === null) {
            return self::link('missing');
        }
        if ((int) ($ticket['is_deleted'] ?? 0) === 1) {
            return self::link('removed');
        }
        $status = (int) ($ticket['status'] ?? 1);
        if ($status === 5 || $status === 6) {
            return self::link(
                'closed',
                self::date($ticket['time_to_resolve'] ?? null),
                self::date($ticket['solvedate'] ?? null) ?? self::date($ticket['closedate'] ?? null)
            );
        }
        $state = in_array($status, [2, 3, 4], true) ? 'started' : 'not_started';
        return self::link($state, self::date($ticket['time_to_resolve'] ?? null), null, !$assigned);
    }

    /**
     * @param array<string,mixed>|null $task is_deleted, percent_done, real_start_date, real_end_date, plan_end_date,
     *                                       is_finished (from a LEFT JOIN, so it may be null); null when missing
     * @return array{state:string, due:?string, closedOn:?string, unassigned:bool}
     */
    public static function taskLink(?array $task): array
    {
        if ($task === null) {
            return self::link('missing');
        }
        if ((int) ($task['is_deleted'] ?? 0) === 1) {
            return self::link('removed');
        }
        $due = self::date($task['plan_end_date'] ?? null);
        $percent = (int) ($task['percent_done'] ?? 0);
        if ($percent >= 100 || (int) ($task['is_finished'] ?? 0) === 1) {
            return self::link('closed', $due, self::date($task['real_end_date'] ?? null));
        }
        $started = $percent > 0 || self::date($task['real_start_date'] ?? null) !== null;
        return self::link($started ? 'started' : 'not_started', $due);
    }

    /**
     * @param array{status:string, due_date:?string} $action
     * @param list<array{state:string, due:?string, closedOn:?string, unassigned:bool}> $links
     * @param string $now Y-m-d H:i:s
     * @return array{status:string, declared:string, flags:list<string>,
     *     counts:array{total:int, closed:int, started:int, notStarted:int, removed:int, overdue:int, unassigned:int},
     *     workClosedOn:?string, onTime:?bool, nextDue:?string}
     */
    public static function evaluate(array $action, array $links, string $now): array
    {
        $declared = (string) ($action['status'] ?? '');
        $actionDue = self::date($action['due_date'] ?? null);
        $actionDue = $actionDue === null ? null : self::day($actionDue);
        $today = self::day($now);
        $actionOverdue = $actionDue !== null && $actionDue < $today;

        $closed = [];
        $pending = [];
        $started = 0;
        $notStarted = 0;
        $removed = 0;
        $unassigned = 0;
        foreach ($links as $l) {
            switch ($l['state'] ?? '') {
                case 'closed':
                    $closed[] = $l;
                    break;
                case 'started':
                    $started++;
                    $pending[] = $l;
                    break;
                case 'not_started':
                    $notStarted++;
                    $pending[] = $l;
                    break;
                default:
                    $removed++;
            }
            if (!empty($l['unassigned'])) {
                $unassigned++;
            }
        }

        $overdue = 0;
        $ownDues = [];
        foreach ($pending as $l) {
            $due = self::date($l['due'] ?? null);
            if ($due !== null) {
                $ownDues[] = self::day($due);
            }
            if ($actionOverdue || ($due !== null && $due < $now)) {
                $overdue++;
            }
        }

        $valid = count($closed) + count($pending);
        if ($valid === 0) {
            $status = 'no_work';
        } elseif ($pending === []) {
            $status = 'done';
        } elseif ($overdue > 0) {
            $status = 'delayed';
        } elseif ($started > 0 || $closed !== []) {
            $status = 'in_progress';
        } else {
            $status = 'planned';
        }

        $workClosedOn = null;
        $unknownClose = false;
        foreach ($closed as $l) {
            $on = self::date($l['closedOn'] ?? null);
            if ($on === null) {
                $unknownClose = true;
                continue;
            }
            $on = self::day($on);
            if ($workClosedOn === null || $on > $workClosedOn) {
                $workClosedOn = $on;
            }
        }
        if ($status !== 'done') {
            $workClosedOn = null;
            $unknownClose = false;
        } elseif ($unknownClose) {
            $workClosedOn = null;
        }
        $onTime = $status === 'done' && $workClosedOn !== null && $actionDue !== null ? $workClosedOn <= $actionDue : null;

        $raised = [
            'declared_done_work_pending' => $declared === 'done' && $pending !== [],
            'work_done_not_declared'     => $status === 'done' && in_array($declared, ['planned', 'in_progress'], true),
            'overdue_without_work'       => $status === 'no_work' && $actionOverdue && !in_array($declared, ['done', 'cancelled'], true),
            'work_removed'               => $removed > 0,
            'close_date_unknown'         => $status === 'done' && $unknownClose,
        ];
        $flags = array_values(array_filter(self::FLAGS, fn(string $f): bool => $raised[$f]));

        $nextDue = null;
        if ($status !== 'done' && $status !== 'no_work') {
            $dates = $ownDues;
            if ($actionDue !== null) {
                $dates[] = $actionDue;
            }
            $nextDue = $dates === [] ? null : min($dates);
        }

        return [
            'status'       => $status,
            'declared'     => $declared,
            'flags'        => $flags,
            'counts'       => [
                'total'      => count($links),
                'closed'     => count($closed),
                'started'    => $started,
                'notStarted' => $notStarted,
                'removed'    => $removed,
                'overdue'    => $overdue,
                'unassigned' => $unassigned,
            ],
            'workClosedOn' => $workClosedOn,
            'onTime'       => $onTime,
            'nextDue'      => $nextDue,
        ];
    }

    /**
     * Indicators over evaluated actions; the ones declared cancelled are ignored.
     *
     * @param list<array<string,mixed>> $rows results of evaluate()
     * @return array{total:int, withEvidence:int, onTime:int, onTimeBase:int, discrepancies:int}
     */
    public static function summary(array $rows): array
    {
        $out = ['total' => 0, 'withEvidence' => 0, 'onTime' => 0, 'onTimeBase' => 0, 'discrepancies' => 0];
        foreach ($rows as $r) {
            if (($r['declared'] ?? '') === 'cancelled') {
                continue;
            }
            $out['total']++;
            if (($r['status'] ?? '') !== 'no_work') {
                $out['withEvidence']++;
            }
            if (($r['status'] ?? '') === 'done' && ($r['onTime'] ?? null) !== null) {
                $out['onTimeBase']++;
                if (($r['onTime'] ?? null) === true) {
                    $out['onTime']++;
                }
            }
            if (array_intersect(self::DISCREPANCY_FLAGS, $r['flags'] ?? []) !== []) {
                $out['discrepancies']++;
            }
        }
        return $out;
    }

    /**
     * @return array{state:string, due:?string, closedOn:?string, unassigned:bool}
     */
    private static function link(string $state, ?string $due = null, ?string $closedOn = null, bool $unassigned = false): array
    {
        $pending = $state === 'started' || $state === 'not_started';
        $valid = $pending || $state === 'closed';
        return ['state' => $state, 'due' => $valid ? $due : null, 'closedOn' => $closedOn, 'unassigned' => $unassigned && $pending];
    }

    private static function day(string $dateTime): string
    {
        return substr($dateTime, 0, 10);
    }

    private static function date(mixed $value): ?string
    {
        $v = is_string($value) ? trim($value) : '';
        return $v === '' || str_starts_with($v, '0000-00-00') ? null : $v;
    }
}
