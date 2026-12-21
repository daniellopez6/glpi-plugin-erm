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

use Glpi\DBAL\QueryExpression;

/**
 * Reads the risks that responsible people leave untreated: reasons, age, deadline and escalation level reached.
 * Ageing is computed on every call; the state-entry date comes from the history of GLPI in one query per batch.
 */
final class NeglectedRisks
{
    private const EXCLUDED_STATUSES = ['closed', 'accepted'];

    private static ?int $statusOption = null;

    /**
     * Neglected risks visible to the current session, most urgent first. A risk appears when at least one reason
     * reached its deadline; `reasons` lists only those. Fixed number of queries whatever the number of risks.
     *
     * @param array{entities_id?:int, level?:string, reason?:string} $filters entity (and its sub-entities), effective level, reason
     * @return list<array{risk_id:int, name:string, entities_id:int, level:string, owner_id:int,
     *     reasons:list<array{reason:string, since:string, days:int}>, escalation_level:int, deadline:int, urgency:float}>
     */
    public static function list(array $filters = [], ?string $today = null): array
    {
        if (!Rights::canReadSome()) {
            return [];
        }
        return self::read($filters, $today, true);
    }

    /**
     * Every neglected risk of every entity, with no rights check: only for the automatic action, which runs without
     * a user (Escalation::plan with $system = true).
     *
     * @internal Never call it from a screen, an endpoint or the API. Whoever is told about each risk is decided (and checked against their rights) by the escalation.
     *
     * @param array{entities_id?:int, level?:string, reason?:string} $filters
     * @return list<array{risk_id:int, name:string, entities_id:int, level:string, owner_id:int,
     *     reasons:list<array{reason:string, since:string, days:int}>, escalation_level:int, deadline:int, urgency:float}>
     */
    public static function listForSystem(array $filters = [], ?string $today = null): array
    {
        return self::read($filters, $today, false);
    }

    /**
     * @param array{entities_id?:int, level?:string, reason?:string} $filters
     * @return list<array{risk_id:int, name:string, entities_id:int, level:string, owner_id:int,
     *     reasons:list<array{reason:string, since:string, days:int}>, escalation_level:int, deadline:int, urgency:float}>
     */
    private static function read(array $filters, ?string $today, bool $restricted): array
    {
        global $DB;
        $today ??= date('Y-m-d');
        $where = [
            'is_deleted' => 0,
            'NOT'        => ['status' => self::EXCLUDED_STATUSES],
        ];
        if ($restricted) {
            $where['id'] = Rights::visibleRisksSubQuery();
        }
        if (!empty($filters['entities_id'])) {
            $where['entities_id'] = array_values(array_map('intval', getSonsOf('glpi_entities', (int) $filters['entities_id'])));
        }
        $risks = [];
        foreach ($DB->request(['FROM' => Risk::getTable(), 'WHERE' => $where, 'ORDER' => 'id']) as $row) {
            $risks[(int) $row['id']] = $row;
        }
        if ($risks === []) {
            return [];
        }
        $ids = array_keys($risks);

        $actions = array_fill_keys($ids, []);
        $actionRows = $DB->request([
            'SELECT' => ['plugin_erm_risks_id', 'status', 'due_date', 'users_id'],
            'FROM'   => Action::getTable(),
            'WHERE'  => ['plugin_erm_risks_id' => $ids],
        ]);
        foreach ($actionRows as $action) {
            $actions[(int) $action['plugin_erm_risks_id']][] = $action;
        }
        $since = self::stateSince($ids);

        $rows = [];
        foreach ($risks as $id => $risk) {
            $level = NeglectRules::effectiveLevel($risk);
            if (!empty($filters['level']) && $filters['level'] !== $level) {
                continue;
            }
            $deadline = NeglectConfig::daysFor($risk);
            $reasons = [];
            $reached = 0;
            $urgency = 0.0;
            foreach (NeglectRules::reasons($risk, $actions[$id], $today, $since[$id] ?? null) as $reason) {
                $step = NeglectRules::level($reason['days'], $deadline);
                if ($step === 0 || (!empty($filters['reason']) && $filters['reason'] !== $reason['reason'])) {
                    continue;
                }
                $reasons[] = $reason;
                $reached = max($reached, $step);
                $urgency = max($urgency, NeglectRules::urgency($level, $reason['days'], $deadline));
            }
            if ($reasons === []) {
                continue;
            }
            $rows[] = [
                'risk_id'          => $id,
                'name'             => (string) $risk['name'],
                'entities_id'      => (int) $risk['entities_id'],
                'level'            => $level,
                'owner_id'         => (int) $risk['users_id'],
                'reasons'          => $reasons,
                'escalation_level' => $reached,
                'deadline'         => $deadline,
                'urgency'          => $urgency,
            ];
        }
        // Most urgent first; the risk id keeps the order stable between equal urgencies
        usort($rows, fn(array $a, array $b) => [$b['urgency'], $a['risk_id']] <=> [$a['urgency'], $b['risk_id']]);
        return $rows;
    }

    /**
     * Date each risk entered its current status, from the history (newest status change), in one query.
     * null when the history has no status change: callers fall back to the creation date.
     *
     * @param list<int> $riskIds
     * @return array<int, ?string> riskId => 'Y-m-d' or null
     */
    public static function stateSince(array $riskIds): array
    {
        global $DB;
        $riskIds = array_values(array_unique(array_map('intval', $riskIds)));
        $out = array_fill_keys($riskIds, null);
        if ($riskIds === []) {
            return $out;
        }
        $logRows = $DB->request([
            'SELECT'  => ['items_id', new QueryExpression('MAX(' . $DB::quoteName('date_mod') . ') AS ' . $DB::quoteName('since'))],
            'FROM'    => 'glpi_logs',
            'WHERE'   => ['itemtype' => Risk::class, 'items_id' => $riskIds, 'id_search_option' => self::statusOption(), 'linked_action' => 0],
            'GROUPBY' => 'items_id',
        ]);
        foreach ($logRows as $row) {
            $day = substr((string) $row['since'], 0, 10);
            $out[(int) $row['items_id']] = $day === '' ? null : $day;
        }
        return $out;
    }

    /** Search option id of the status field of a risk, as the history of GLPI records it. */
    private static function statusOption(): int
    {
        if (self::$statusOption === null) {
            self::$statusOption = 12;
            foreach ((new Risk())->searchOptions() as $id => $option) {
                if (is_array($option) && ($option['table'] ?? '') === Risk::getTable() && ($option['field'] ?? '') === 'status') {
                    self::$statusOption = (int) $id;
                    break;
                }
            }
        }
        return self::$statusOption;
    }
}
