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
 * evaluate() and the link builders are pure logic (no database) so they can be unit tested; loadLinks() and
 * forActions() read the linked tickets and tasks in a fixed number of queries, without entity or rights
 * restrictions: the computed status uses the real data whoever looks at it, and visibility is handled by the callers.
 */
final class ActionExecution
{
    /** Computed statuses, in the order the rules are applied. */
    public const STATUSES = ['no_work', 'done', 'delayed', 'in_progress', 'planned'];

    /** Warnings, in the order they are reported. */
    public const FLAGS = ['declared_done_work_pending', 'work_done_not_declared', 'overdue_without_work', 'work_removed', 'close_date_unknown'];

    /** Warnings that mean the declared status and the work disagree. */
    public const DISCREPANCY_FLAGS = ['declared_done_work_pending', 'work_done_not_declared', 'overdue_without_work'];

    private static int $queryCount = 0;

    private static int $calls = 0;

    /** @var array<int, array<string,mixed>> */
    private static array $cache = [];

    /** Current time as the session sees it. */
    public static function now(): string
    {
        return $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
    }

    /** How many times the work was loaded (loadLinks() and forActions() calls), to check that a screen loads it in one batch. */
    public static function callCount(): int
    {
        return self::$calls;
    }

    /** @return array<string,string> */
    public static function statusLabels(): array
    {
        return [
            'planned'     => __('Planned', 'erm'),
            'in_progress' => __('In progress', 'erm'),
            'delayed'     => __('Delayed', 'erm'),
            'done'        => __('Done', 'erm'),
            'no_work'     => __('No evidence', 'erm'),
        ];
    }

    /** @return array<string,string> */
    public static function flagLabels(): array
    {
        return [
            'declared_done_work_pending' => __('Declared done, but linked work is still open', 'erm'),
            'work_done_not_declared'     => __('All linked work is closed, but the action is not marked done', 'erm'),
            'overdue_without_work'       => __('Overdue and without linked work', 'erm'),
            'work_removed'               => __('Some linked work was deleted or is in the trash', 'erm'),
            'close_date_unknown'         => __('Some work was closed without a recorded date', 'erm'),
        ];
    }

    /**
     * Escaped HTML: the computed status, whether the work closed on time, and the warnings as help text.
     *
     * @param array<string,mixed> $execution result of evaluate()
     */
    public static function badge(array $execution): string
    {
        $status = (string) ($execution['status'] ?? '');
        if (!in_array($status, self::STATUSES, true)) {
            return '';
        }
        $colors = ['planned' => 'bg-secondary-lt', 'in_progress' => 'bg-blue-lt', 'delayed' => 'bg-red-lt',
            'done' => 'bg-green-lt', 'no_work' => 'bg-yellow-lt'];
        $out = '<span class="badge ' . $colors[$status] . ' erm-exec-badge">' . htmlescape(self::statusLabels()[$status]) . '</span>';
        if (($execution['onTime'] ?? null) !== null) {
            $out .= $execution['onTime']
                ? ' <span class="badge bg-green-lt">' . htmlescape(__('On time', 'erm')) . '</span>'
                : ' <span class="badge bg-red-lt">' . htmlescape(__('Late', 'erm')) . '</span>';
        }
        $labels = self::flagLabels();
        foreach ($execution['flags'] ?? [] as $flag) {
            if (isset($labels[$flag])) {
                $out .= '<div class="form-text text-warning"><i class="ti ti-alert-triangle me-1"></i>' . htmlescape($labels[$flag]) . '</div>';
            }
        }
        return $out;
    }

    /**
     * Execution of one action, loaded at most once per request: for screens that cannot load a whole page at once
     * (the column of the GLPI search is painted row by row). Empty array when the action does not exist.
     *
     * @return array<string,mixed>
     */
    public static function cachedFor(int $actionId): array
    {
        if (!isset(self::$cache[$actionId])) {
            self::$cache[$actionId] = self::forActions([$actionId], self::now())[$actionId] ?? [];
        }
        return self::$cache[$actionId];
    }

    public static function resetCache(): void
    {
        self::$cache = [];
    }

    /** Queries made by the last loadLinks() / forActions() call. */
    public static function lastQueryCount(): int
    {
        return self::$queryCount;
    }

    /**
     * Links of each action with the state of the work they point to. Every requested id is present in the result
     * (empty list when it has no links or does not exist).
     *
     * @param list<int> $actionIds
     * @param string $now Y-m-d H:i:s
     * @return array<int, list<array{id:int, itemtype:string, items_id:int, users_id:int, comment:string,
     *     date_creation:?string, state:string, due:?string, closedOn:?string, unassigned:bool}>>
     */
    public static function loadLinks(array $actionIds, string $now): array
    {
        self::$queryCount = 0;
        self::$calls++;
        return self::load($actionIds)[1];
    }

    /**
     * Evaluated execution of each action; ids that do not exist are omitted.
     *
     * @param list<int> $actionIds
     * @param string $now Y-m-d H:i:s
     * @return array<int, array<string,mixed>> result of evaluate() by action id
     */
    public static function forActions(array $actionIds, string $now): array
    {
        self::$queryCount = 0;
        self::$calls++;
        [$actions, $links] = self::load($actionIds);
        $out = [];
        foreach ($actions as $id => $action) {
            $out[$id] = self::evaluate($action, $links[$id], $now);
        }
        return $out;
    }

    /**
     * @param list<int> $actionIds
     * @return array{0: array<int, array{status:string, due_date:?string}>, 1: array<int, list<array<string,mixed>>>}
     */
    private static function load(array $actionIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $actionIds)));
        $actions = [];
        $links = [];
        foreach ($ids as $id) {
            $links[$id] = [];
        }
        if ($ids === []) {
            return [$actions, $links];
        }

        $at = Action::getTable();
        $lt = Action_Item::getTable();
        $rows = self::query([
            'SELECT'    => ["$at.id AS action_id", "$at.status AS action_status", "$at.due_date AS action_due_date",
                "$lt.id AS link_id", "$lt.itemtype", "$lt.items_id", "$lt.users_id", "$lt.comment", "$lt.date_creation"],
            'FROM'      => $at,
            'LEFT JOIN' => [$lt => ['ON' => [$at => 'id', $lt => 'plugin_erm_actions_id']]],
            'WHERE'     => ["$at.id" => $ids],
            'ORDER'     => ["$at.id", "$lt.id"],
        ]);
        $raw = [];
        $ticketIds = [];
        $taskIds = [];
        foreach ($rows as $r) {
            $aid = (int) $r['action_id'];
            $actions[$aid] = ['status' => (string) $r['action_status'], 'due_date' => $r['action_due_date']];
            if ($r['link_id'] === null) {
                continue;
            }
            $raw[$aid][] = $r;
            if ($r['itemtype'] === \Ticket::class) {
                $ticketIds[(int) $r['items_id']] = true;
            } elseif ($r['itemtype'] === \ProjectTask::class) {
                $taskIds[(int) $r['items_id']] = true;
            }
        }

        $tickets = [];
        if ($ticketIds !== []) {
            $found = self::query(['SELECT' => ['id', 'status', 'is_deleted', 'solvedate', 'closedate', 'time_to_resolve'],
                'FROM' => 'glpi_tickets', 'WHERE' => ['id' => array_keys($ticketIds)]]);
            foreach ($found as $t) {
                $tickets[(int) $t['id']] = $t;
            }
        }
        $tasks = [];
        if ($taskIds !== []) {
            $found = self::query([
                'SELECT'    => ['glpi_projecttasks.id', 'glpi_projecttasks.is_deleted', 'glpi_projecttasks.percent_done',
                    'glpi_projecttasks.real_start_date', 'glpi_projecttasks.real_end_date', 'glpi_projecttasks.plan_end_date',
                    'glpi_projectstates.is_finished'],
                'FROM'      => 'glpi_projecttasks',
                'LEFT JOIN' => ['glpi_projectstates' => ['ON' => ['glpi_projecttasks' => 'projectstates_id', 'glpi_projectstates' => 'id']]],
                'WHERE'     => ['glpi_projecttasks.id' => array_keys($taskIds)],
            ]);
            foreach ($found as $t) {
                $tasks[(int) $t['id']] = $t;
            }
        }

        // Pending tickets (open and not in the trash) are the ones where "unassigned" matters
        $pending = [];
        foreach ($tickets as $tid => $t) {
            if ((int) $t['is_deleted'] === 0 && !in_array((int) $t['status'], [5, 6], true)) {
                $pending[] = $tid;
            }
        }
        $assigned = [];
        if ($pending !== []) {
            foreach (['glpi_tickets_users', 'glpi_groups_tickets'] as $table) {
                $found = self::query(['SELECT' => ['tickets_id'], 'FROM' => $table,
                    'WHERE' => ['tickets_id' => $pending, 'type' => 2]]);
                foreach ($found as $a) {
                    $assigned[(int) $a['tickets_id']] = true;
                }
            }
        }

        foreach ($raw as $aid => $list) {
            foreach ($list as $r) {
                $itemsId = (int) $r['items_id'];
                if ($r['itemtype'] === \Ticket::class) {
                    $state = self::ticketLink($tickets[$itemsId] ?? null, isset($assigned[$itemsId]));
                } elseif ($r['itemtype'] === \ProjectTask::class) {
                    $state = self::taskLink($tasks[$itemsId] ?? null);
                } else {
                    $state = self::link('missing');
                }
                $links[$aid][] = [
                    'id'            => (int) $r['link_id'],
                    'itemtype'      => (string) $r['itemtype'],
                    'items_id'      => $itemsId,
                    'users_id'      => (int) $r['users_id'],
                    'comment'       => (string) $r['comment'],
                    'date_creation' => $r['date_creation'],
                ] + $state;
            }
        }
        return [$actions, $links];
    }

    /**
     * The only door to the database: counts each query.
     *
     * @param array<string,mixed> $criteria
     * @return list<array<string,mixed>>
     */
    private static function query(array $criteria): array
    {
        global $DB;
        self::$queryCount++;
        return iterator_to_array($DB->request($criteria), false);
    }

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
     * Risks behind the drill-down of the execution card: at least one action (not declared cancelled) without
     * work, finished late, or with a discrepancy between what is declared and the work.
     *
     * @param array<int, array<string,mixed>> $executions results of forActions() by action id
     * @param array<int,int> $riskOfAction risk id by action id; actions without risk are ignored
     * @return array{noevidence:list<int>, latework:list<int>, discrepancy:list<int>}
     */
    public static function riskSets(array $executions, array $riskOfAction): array
    {
        $sets = ['noevidence' => [], 'latework' => [], 'discrepancy' => []];
        foreach ($executions as $actionId => $x) {
            if (($x['declared'] ?? '') === 'cancelled' || !isset($riskOfAction[$actionId])) {
                continue;
            }
            $risk = (int) $riskOfAction[$actionId];
            if (($x['status'] ?? '') === 'no_work') {
                $sets['noevidence'][$risk] = $risk;
            }
            if (($x['status'] ?? '') === 'done' && ($x['onTime'] ?? null) === false) {
                $sets['latework'][$risk] = $risk;
            }
            if (array_intersect(self::DISCREPANCY_FLAGS, $x['flags'] ?? []) !== []) {
                $sets['discrepancy'][$risk] = $risk;
            }
        }
        return array_map(static fn(array $ids): array => array_values($ids), $sets);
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
