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

use Log;
use NotificationEvent;

/**
 * Escalation of neglected risks: who is told at each level and what has already been told. The decisions about
 * recipients and repeats are pure (recipientsFor, due); plan() reads the data and run() sends and records.
 */
final class Escalation
{
    /**
     * @internal Test seam: replaces the call that raises the notification (returns whether it was raised).
     * @var (\Closure(Risk, array<string,mixed>):bool)|null
     */
    public static ?\Closure $raiser = null;

    /**
     * Users who receive the notice of a level. Level 1: the owner. Level 2: the owner plus the members of the
     * responsible group, else the supervisor of the owner, else the Committee. Level 3: the Committee.
     * Whole numbers above zero only, no repeats.
     *
     * @param array{owner?:int, group_members?:list<int>, supervisor?:int, committee?:list<int>} $ctx
     * @return list<int>
     */
    public static function recipientsFor(int $level, array $ctx): array
    {
        $owner = (int) ($ctx['owner'] ?? 0);
        $group = array_values((array) ($ctx['group_members'] ?? []));
        $supervisor = (int) ($ctx['supervisor'] ?? 0);
        $committee = array_values((array) ($ctx['committee'] ?? []));
        $ids = match ($level) {
            1       => [$owner],
            2       => array_merge([$owner], $group !== [] ? $group : ($supervisor > 0 ? [$supervisor] : $committee)),
            3       => $committee,
            default => [],
        };
        $out = [];
        foreach ($ids as $id) {
            if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                $id = (int) $id;
                if ($id > 0 && !in_array($id, $out, true)) {
                    $out[] = $id;
                }
            }
        }
        return $out;
    }

    /**
     * Notices to send for a risk row of NeglectedRisks::list. One per reason still present, at the level its age
     * reached. Not repeated within Reminder::REPEAT_DAYS of the last one of that level, and never a level lower than
     * one already sent in the current episode (notices from before the reason began belong to an earlier episode).
     *
     * @param array<string, mixed> $row
     * @param list<array{level?:mixed, reason?:mixed, date_sent?:mixed}> $sent rows of the escalations table of that risk
     * @return list<array{level:int, reason:string}>
     */
    public static function due(array $row, array $sent, string $today): array
    {
        $deadline = (int) ($row['deadline'] ?? 0);
        if ($deadline < 1) {
            return [];
        }
        $out = [];
        foreach ((array) ($row['reasons'] ?? []) as $r) {
            $reason = (string) ($r['reason'] ?? '');
            $level = NeglectRules::level((int) ($r['days'] ?? 0), $deadline);
            if ($reason === '' || $level === 0) {
                continue;
            }
            $since = (string) ($r['since'] ?? '');
            $highest = 0;
            $last = null;
            foreach ($sent as $s) {
                $date = substr((string) ($s['date_sent'] ?? ''), 0, 10);
                if ((string) ($s['reason'] ?? '') !== $reason || $date === '' || $date < $since) {
                    continue;
                }
                $highest = max($highest, (int) $s['level']);
                if ((int) $s['level'] === $level && ($last === null || $date > $last)) {
                    $last = $date;
                }
            }
            if ($level < $highest || ($level === $highest && !Reminder::shouldSend($last, $today))) {
                continue;
            }
            $out[] = ['level' => $level, 'reason' => $reason];
        }
        return $out;
    }

    /**
     * What a run would send today. No side effects. Risks come from NeglectedRisks::list (the rights of the current
     * session); only the automatic action passes $system = true to read every entity with no rights check. Without
     * the flag a caller with no session gets nothing. Recipients are the people the level calls for,
     * minus those who cannot see the risk; when nobody is left the Committee is told.
     *
     * @param array{entities_id?:int, level?:string, reason?:string}|null $filters
     * @return list<array{risk_id:int, level:int, reason:string, days:int, recipients:list<int>}>
     */
    public static function plan(string $today, ?array $filters = null, bool $system = false): array
    {
        global $DB;
        $filters ??= [];
        $rows = $system ? NeglectedRisks::listForSystem($filters, $today) : NeglectedRisks::list($filters, $today);
        if ($rows === []) {
            return [];
        }
        $ids = array_column($rows, 'risk_id');
        $history = array_fill_keys($ids, []);
        foreach ($DB->request(['FROM' => 'glpi_plugin_erm_escalations', 'WHERE' => ['plugin_erm_risks_id' => $ids]]) as $s) {
            $history[(int) $s['plugin_erm_risks_id']][] = $s;
        }
        $notices = [];
        foreach ($rows as $row) {
            $due = self::due($row, $history[$row['risk_id']], $today);
            if ($due !== []) {
                $notices[$row['risk_id']] = ['row' => $row, 'due' => $due];
            }
        }
        if ($notices === []) {
            return [];
        }
        $contexts = self::contexts($notices);
        $visible = self::visibility($contexts);

        $plan = [];
        foreach ($notices as $riskId => $n) {
            $ctx = $contexts[$riskId];
            $ctx['group_members'] = array_values(array_filter($ctx['group_members'], fn($u) => isset($visible[$u][$riskId])));
            $ctx['committee'] = array_values(array_filter($ctx['committee'], fn($u) => isset($visible[$u][$riskId])));
            $ctx['owner'] = isset($visible[$ctx['owner']][$riskId]) ? $ctx['owner'] : 0;
            $ctx['supervisor'] = isset($visible[$ctx['supervisor']][$riskId]) ? $ctx['supervisor'] : 0;
            $days = array_column($n['row']['reasons'], 'days', 'reason');
            foreach ($n['due'] as $d) {
                // Nobody left: the Committee; at level 3 with no Committee, whoever level 2 calls (maybe nobody)
                $recipients = self::recipientsFor($d['level'], $ctx)
                    ?: self::recipientsFor($d['level'] === 3 ? 2 : 3, $ctx);
                $plan[] = ['risk_id' => $riskId, 'level' => $d['level'], 'reason' => $d['reason'],
                           'days' => (int) ($days[$d['reason']] ?? 0), 'recipients' => $recipients];
            }
        }
        return $plan;
    }

    /**
     * Sends the notices of plan() and records them. A dry run changes nothing and sends nothing. A notice is
     * recorded only when the notification was raised (with notifications disabled nothing is sent or recorded, so
     * it goes out once the administrator enables them; the same when the escalation notification is inactive or missing).
     * With $system (automatic action only) every entity is read with no rights check and each notice is raised inside
     * the session of the owner when that user can have one.
     *
     * @param array{entities_id?:int, level?:string, reason?:string}|null $filters
     * @return array{plan:list<array{risk_id:int, level:int, reason:string, days:int, recipients:list<int>}>, sent?:int}
     */
    public static function run(string $today, bool $dryRun = true, ?array $filters = null, bool $system = false): array
    {
        $plan = self::plan($today, $filters, $system);
        if ($dryRun) {
            return ['plan' => $plan];
        }
        $sent = 0;
        // NotificationEvent::raiseEvent answers true even when notifications (or this notification) are off: ask first,
        // so nothing is recorded as sent
        if (!self::notificationsEnabled()) {
            return ['plan' => $plan, 'sent' => 0];
        }
        foreach ($plan as $notice) {
            if ($notice['recipients'] === []) {
                continue;
            }
            try {
                if (self::deliver($notice, $today, $system)) {
                    $sent++;
                }
            } catch (\Throwable $e) {
                \Toolbox::logInFile('erm', 'Escalation of risk ' . $notice['risk_id'] . ' skipped: ' . $e->getMessage() . "\n");
            }
        }
        return ['plan' => $plan, 'sent' => $sent];
    }

    private static function notificationsEnabled(): bool
    {
        global $CFG_GLPI;
        return !empty($CFG_GLPI['use_notifications']) && \Notification_NotificationTemplate::hasActiveMode()
            && countElementsInTable('glpi_notifications', [
                'itemtype' => Risk::class, 'event' => NotificationTargetRisk::EVENT_ESCALATION, 'is_active' => 1,
            ]) > 0;
    }

    /** @param array{risk_id:int, level:int, reason:string, days:int, recipients:list<int>} $notice */
    private static function deliver(array $notice, string $today, bool $system): bool
    {
        global $DB;
        $risk = new Risk();
        if (!$risk->getFromDB($notice['risk_id'])) {
            return false;
        }
        $owner = (int) $risk->fields['users_id'];
        $raise = function () use ($risk, $notice, $owner): bool {
            try {
                if (self::$raiser !== null) {
                    return (bool) (self::$raiser)($risk, $notice);
                }
                return (bool) NotificationEvent::raiseEvent(NotificationTargetRisk::EVENT_ESCALATION, $risk, [
                    'alerts' => [[
                        'type' => $notice['reason'], 'label' => sprintf(__('%d days without attention', 'erm'), $notice['days']),
                        'date' => null, 'users_id' => $owner, 'itemtype' => Risk::class, 'items_id' => $risk->getID(),
                    ]],
                    'recipients'  => $notice['recipients'],
                    'level'       => $notice['level'],
                    'entities_id' => $risk->fields['entities_id'],
                ]);
            } catch (\Throwable $e) {
                \Toolbox::logInFile('erm', 'Escalation notice of risk ' . $risk->getID() . ' failed: ' . $e->getMessage() . "\n");
                return false;
            }
        };
        // null: the owner cannot have a session (missing, disabled): the notice goes out without switching it
        $raised = $system ? Notifier::asOwner($owner, $raise) : null;
        $raised ??= $raise();
        if (!$raised) {
            return false;
        }
        $DB->insert('glpi_plugin_erm_escalations', [
            'plugin_erm_risks_id' => $notice['risk_id'], 'level' => $notice['level'], 'reason' => $notice['reason'],
            'date_sent' => $today . ' ' . date('H:i:s'), 'recipients' => json_encode($notice['recipients']),
        ]);
        $label = NeglectRules::reasonLabels()[$notice['reason']] ?? $notice['reason'];
        $message = sprintf(__('Escalation notice level %1$d sent: %2$s', 'erm'), $notice['level'], $label);
        Log::history($risk->getID(), Risk::class, [0, '', $message], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        return true;
    }

    /**
     * Candidates of each risk with a notice due: owner, members of the responsible group, supervisor of the owner
     * (glpi_users.users_id_supervisor) and Committee of the entity. Fixed number of queries plus one per entity.
     *
     * @param array<int, array{row:array<string,mixed>, due:list<array{level:int, reason:string}>}> $notices
     * @return array<int, array{owner:int, group_members:list<int>, supervisor:int, committee:list<int>}>
     */
    private static function contexts(array $notices): array
    {
        global $DB;
        $ids = array_keys($notices);
        $groupOf = [];
        foreach ($DB->request(['SELECT' => ['id', 'groups_id'], 'FROM' => Risk::getTable(), 'WHERE' => ['id' => $ids]]) as $r) {
            $groupOf[(int) $r['id']] = (int) $r['groups_id'];
        }
        $groups = array_values(array_unique(array_filter($groupOf)));
        $members = [];
        if ($groups !== []) {
            foreach ($DB->request(['SELECT' => ['groups_id', 'users_id'], 'FROM' => 'glpi_groups_users', 'WHERE' => ['groups_id' => $groups], 'ORDER' => 'users_id']) as $m) {
                $members[(int) $m['groups_id']][] = (int) $m['users_id'];
            }
        }
        $owners = array_values(array_unique(array_filter(array_map(fn($n) => (int) $n['row']['owner_id'], $notices))));
        $supervisorOf = [];
        if ($owners !== []) {
            foreach ($DB->request(['SELECT' => ['id', 'users_id_supervisor'], 'FROM' => 'glpi_users', 'WHERE' => ['id' => $owners]]) as $u) {
                $supervisorOf[(int) $u['id']] = (int) $u['users_id_supervisor'];
            }
        }
        $committee = [];
        $out = [];
        foreach ($notices as $riskId => $n) {
            $entity = (int) $n['row']['entities_id'];
            // Only users who hold the accept right through a normal profile: never the Super-Admin fallback (service/AI accounts)
            $committee[$entity] ??= Rights::acceptorsOf($entity, 0, false);
            $owner = (int) $n['row']['owner_id'];
            $out[$riskId] = [
                'owner'         => $owner,
                'group_members' => $members[$groupOf[$riskId] ?? 0] ?? [],
                'supervisor'    => $supervisorOf[$owner] ?? 0,
                'committee'     => $committee[$entity],
            ];
        }
        return $out;
    }

    /**
     * Which of the candidates can see which risk: one session switch per user, one query for all their risks.
     * A user who cannot have a session (disabled, deleted) sees nothing.
     *
     * @param array<int, array{owner:int, group_members:list<int>, supervisor:int, committee:list<int>}> $contexts
     * @return array<int, array<int, true>> userId => riskId => true
     */
    private static function visibility(array $contexts): array
    {
        $risksOf = [];
        foreach ($contexts as $riskId => $c) {
            foreach (array_merge([$c['owner'], $c['supervisor']], $c['group_members'], $c['committee']) as $u) {
                if ($u > 0) {
                    $risksOf[$u][$riskId] = $riskId;
                }
            }
        }
        $visible = [];
        foreach ($risksOf as $user => $riskIds) {
            $seen = Notifier::asOwner($user, function () use ($riskIds): array {
                global $DB;
                if (!Rights::canReadSome()) {
                    return [];
                }
                $found = [];
                $rows = $DB->request(['SELECT' => 'id', 'FROM' => Risk::getTable(), 'WHERE' => [
                    'id' => array_values($riskIds),
                    ['id' => Rights::visibleRisksSubQuery()],
                ]]);
                foreach ($rows as $r) {
                    $found[(int) $r['id']] = true;
                }
                return $found;
            });
            $visible[$user] = $seen ?? [];
        }
        return $visible;
    }
}
