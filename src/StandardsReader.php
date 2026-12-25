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

use Session;

/**
 * Reads the standards catalogue against the risk register: coverage per standard and area, the areas of a risk and
 * the suggestions to confirm. Only risks the current user can read are counted or listed.
 */
final class StandardsReader
{
    private static int $queryCount = 0;

    /** Queries made by the last coverage() call. */
    public static function lastQueryCount(): int
    {
        return self::$queryCount;
    }

    private static function language(?string $glpiLanguage): string
    {
        return $glpiLanguage ?? (string) ($_SESSION['glpilanguage'] ?? 'en_GB');
    }

    /**
     * Standards active for an entity, with their areas, in catalogue order. [] when the user cannot read risks or has
     * no access to the entity (the entity comes from the caller).
     */
    public static function activeStandards(int $entityId, ?string $glpiLanguage = null): array
    {
        if (!Rights::canReadSome() || !Session::haveAccessToEntity($entityId)) {
            return [];
        }
        $catalog = StandardsConfig::catalog($entityId, self::language($glpiLanguage));
        $out = [];
        foreach (StandardsConfig::activeKeys($entityId) as $key) {
            if (isset($catalog[$key])) {
                $out[] = $catalog[$key];
            }
        }
        return $out;
    }

    /**
     * Coverage of an active standard. The entity that decides which standards are active is the filter's entity or,
     * without it, the active entity of the session; the filter also limits the risks to that entity and its
     * sub-entities. An inactive or unknown standard gives []. A standard managed in GRC gives only that flag.
     * Only risks of the entity tree below that entity, and of entities where the standard is active, count. Queries do not grow with the number of risks: links, risks, action counts (cancelled actions do not count) and, only when some risk in treatment counts as treated, its actions plus the work of those actions (ActionExecution, batched). Each risk gets gaps (AreaEvidence) and each covered area an evidence value; $withEvidence false leaves all of that (and the actions and work it needs) out, for callers that only need the states.
     *
     * @param array{entities_id?:int} $filters
     * @return array<string,mixed> ['standard'=>..., 'summary'=>..., 'areas'=>[...]] or ['standard'=>..., 'managed_in_grc'=>true] or []
     */
    public static function coverage(string $standardKey, array $filters = [], ?string $today = null, ?string $glpiLanguage = null, bool $withEvidence = true): array
    {
        global $DB;
        self::$queryCount = 0;
        $today ??= date('Y-m-d');
        $entityId = isset($filters['entities_id']) ? (int) $filters['entities_id'] : (int) Session::getActiveEntity();
        // The entity may come from the caller: no access to it, no information about it
        if (!Rights::canReadSome() || !Session::haveAccessToEntity($entityId) || !in_array($standardKey, StandardsConfig::activeKeys($entityId), true)) {
            return [];
        }
        $standard = StandardsConfig::catalog($entityId, self::language($glpiLanguage))[$standardKey] ?? null;
        if ($standard === null) {
            return [];
        }
        $head = ['key' => $standard['key'], 'number' => $standard['number'], 'title' => $standard['title'],
            'custom' => $standard['custom'], 'managed_in_grc' => $standard['managed_in_grc']];
        if ($standard['managed_in_grc']) {
            return ['standard' => $head, 'managed_in_grc' => true];
        }

        // Links, restricted to the risks the user can read
        $links = [];
        self::$queryCount++;
        foreach (
            $DB->request([
                'FROM'  => 'glpi_plugin_erm_risks_standardareas',
                'WHERE' => ['standard_key' => $standardKey, 'plugin_erm_risks_id' => Rights::visibleRisksSubQuery()],
            ]) as $link
        ) {
            $links[(int) $link['plugin_erm_risks_id']][] = (string) $link['area_key'];
        }
        $risks = [];
        $actions = [];
        $actionsOf = [];
        if ($links !== []) {
            // Only the entity tree that decided the activation (the filter's entity or the active one)
            $where = [
                'id'          => array_keys($links),
                'is_deleted'  => 0,
                'entities_id' => array_values(array_map('intval', getSonsOf('glpi_entities', $entityId))),
            ];
            self::$queryCount++;
            foreach ($DB->request(['FROM' => Risk::getTable(), 'WHERE' => $where, 'ORDER' => 'id']) as $row) {
                $risks[(int) $row['id']] = $row;
            }
            if ($risks !== []) {
                self::$queryCount++;
                foreach (
                    $DB->request([
                        'SELECT'  => ['plugin_erm_risks_id', 'COUNT' => 'id AS n'],
                        'FROM'    => Action::getTable(),
                        'WHERE'   => ['plugin_erm_risks_id' => array_keys($risks), 'NOT' => ['status' => 'cancelled']],
                        'GROUPBY' => 'plugin_erm_risks_id',
                    ]) as $row
                ) {
                    $actions[(int) $row['plugin_erm_risks_id']] = (int) $row['n'];
                }
            }
        }
        // Work evidence: only risks in treatment that count as treated need their actions
        $treatedIds = [];
        foreach ($withEvidence ? $risks : [] as $id => $risk) {
            if ((string) $risk['status'] === 'in_treatment' && StandardsCoverage::riskState($risk, $actions[$id] ?? 0, $today) === 'treated') {
                $treatedIds[] = $id;
            }
        }
        $hasWork = [];
        if ($treatedIds !== []) {
            self::$queryCount++;
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'plugin_erm_risks_id'],
                    'FROM'   => Action::getTable(),
                    'WHERE'  => ['plugin_erm_risks_id' => $treatedIds, 'NOT' => ['status' => 'cancelled']],
                ]) as $row
            ) {
                $actionsOf[(int) $row['id']] = (int) $row['plugin_erm_risks_id'];
            }
            if ($actionsOf !== []) {
                $executions = ActionExecution::forActions(array_keys($actionsOf), ActionExecution::now());
                self::$queryCount += ActionExecution::lastQueryCount();
                foreach ($executions as $actionId => $execution) {
                    // Work evidence: at least one started or closed valid link (a not-started or empty ticket does not count)
                    if (((int) ($execution['counts']['started'] ?? 0)) + ((int) ($execution['counts']['closed'] ?? 0)) > 0) {
                        $hasWork[$actionsOf[$actionId]] = true;
                    }
                }
            }
        }

        $perArea = array_fill_keys(array_column($standard['areas'], 'key'), []);
        $activeIn = [];
        foreach ($risks as $id => $risk) {
            // A sub-entity may have switched the standard off (or not know a same-key custom standard of another tree)
            $eid = (int) $risk['entities_id'];
            $activeIn[$eid] ??= in_array($standardKey, StandardsConfig::activeKeys($eid), true);
            if (!$activeIn[$eid]) {
                continue;
            }
            $state = StandardsCoverage::riskState($risk, $actions[$id] ?? 0, $today);
            // A recorded review (last_review_date) whose next date has not passed; a next date filled from the policy
            // on a risk never reviewed does not count
            $gaps = $withEvidence ? AreaEvidence::riskGaps(
                $state,
                (string) $risk['status'],
                trim((string) ($risk['last_review_date'] ?? '')) !== '' && ReviewCompliance::isCurrent($risk['review_date'] ?? null, $today),
                isset($hasWork[$id])
            ) : null;
            foreach ($links[$id] as $areaKey) {
                if (isset($perArea[$areaKey])) {
                    $perArea[$areaKey][] = ['id' => $id, 'name' => (string) $risk['name'], 'state' => $state] + ($withEvidence ? ['gaps' => $gaps] : []);
                }
            }
        }
        $areas = [];
        $states = [];
        $evidence = [];
        foreach ($standard['areas'] as $area) {
            $list = $perArea[$area['key']];
            $riskStates = array_column($list, 'state');
            $states[$area['key']] = $riskStates;
            $counts = array_count_values($riskStates) + ['treated' => 0, 'untreated' => 0, 'pending' => 0];
            $areaState = StandardsCoverage::areaState($riskStates);
            $evidence[$area['key']] = $withEvidence ? AreaEvidence::areaEvidence($areaState, array_column($list, 'gaps')) : null;
            $areas[] = [
                'key'     => $area['key'],
                'name'    => $area['name'],
                'summary' => $area['summary'],
                'state'   => $areaState,
                'risks'   => $list,
                'counts'  => ['treated' => $counts['treated'], 'untreated' => $counts['untreated'], 'pending' => $counts['pending']],
            ] + ($withEvidence ? ['evidence' => $evidence[$area['key']]] : []);
        }
        return ['standard' => $head, 'summary' => StandardsCoverage::summary($states), 'areas' => $areas]
            + ($withEvidence ? ['evidence_summary' => AreaEvidence::summarize($evidence)] : []);
    }

    /**
     * Coverage of the GRC controls by effectiveness tests (ISO 27001 Annex A). [] when GRC Manager is not active or the
     * user cannot read its controls or control tests, or this GRC Manager lacks the read methods (fail closed). Read
     * only through GrcReader.
     *
     * @param bool $withRisks also count the linked risks of each control (costs one query per control); without it the
     *                        risk figures are 0
     * @return array<string,mixed> ControlCoverage::summarize() result or []
     */
    public static function grcCoverage(bool $withRisks = true): array
    {
        if (
            !ControlFeed::available()
            || !GrcAccess::canRead(GrcReader::NS . 'Control')
            || !GrcAccess::canRead(GrcReader::NS . 'ControlTest')
        ) {
            return [];
        }
        $rows = GrcReader::visibleRows(GrcReader::NS . 'Control', ['code']);
        $last = GrcReader::lastTests(array_map(static fn(array $r): int => (int) $r['id'], $rows));
        $risks = $withRisks ? GrcReader::controlRisks() : [];
        $controls = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $controls[] = ['code' => (string) ($row['code'] ?? ''), 'last' => $last[$id]['result'] ?? null,
                'risks' => count($risks[$id] ?? [])];
        }
        return ControlCoverage::summarize($controls);
    }

    /**
     * One row per active standard (catalogue order) with its full / partial / none counts. Catalogue standards count
     * their areas; the one managed in GRC counts controls by last test and is left out without GRC figures. [] when the
     * user cannot read risks or has no access to the entity. $withThemes false leaves the per-theme figures (and the
     * linked-risk reading they need) out of the GRC row.
     *
     * @return list<array<string,mixed>>
     */
    public static function overview(int $entityId, ?string $today = null, ?string $glpiLanguage = null, bool $withThemes = true): array
    {
        $rows = [];
        foreach (self::activeStandards($entityId, $glpiLanguage) as $std) {
            $row = ['key' => $std['key'], 'number' => $std['number'], 'title' => $std['title']];
            if ($std['managed_in_grc']) {
                $grc = self::grcCoverage($withThemes);
                if ($grc === []) {
                    continue;
                }
                $rows[] = $row + ['basis' => 'grc', 'full' => $grc['full'], 'partial' => $grc['partial'],
                    'none' => $grc['none'], 'total' => $grc['total']] + ($withThemes ? ['themes' => $grc['themes']] : []);
                continue;
            }
            $cov = self::coverage($std['key'], ['entities_id' => $entityId], $today, $glpiLanguage, false);
            if (!isset($cov['summary'])) {
                continue;
            }
            $counts = ['full' => 0, 'partial' => 0, 'none' => 0];
            foreach ($cov['summary'] as $areaState => $n) {
                $counts[StandardsCoverage::coverageState((string) $areaState)] += (int) $n;
            }
            $rows[] = $row + ['basis' => 'areas'] + $counts + ['total' => array_sum($counts)];
        }
        return $rows;
    }

    /**
     * Every link of a risk as stored, in creation order, with what a screen or the API prints. Links to an area that is
     * no longer in the catalog (orphan) or to a standard that is not active for the risk's entity are kept in the list so
     * that nothing is lost silently. [] when the user cannot read the risk.
     *
     * @return list<array<string,mixed>>
     */
    public static function linksOf(int $riskId, ?string $glpiLanguage = null): array
    {
        global $DB;
        $risk = $DB->request([
            'FROM'  => Risk::getTable(),
            'WHERE' => ['AND' => [['id' => $riskId], ['id' => Rights::visibleRisksSubQuery()], ['is_deleted' => 0]]],
        ])->current();
        if ($risk === null || !Rights::canReadSome()) {
            return [];
        }
        $entityId = (int) $risk['entities_id'];
        $catalog = StandardsConfig::catalog($entityId, self::language($glpiLanguage));
        $active = StandardsConfig::activeKeys($entityId);
        $rows = [];
        foreach ($DB->request(['FROM' => 'glpi_plugin_erm_risks_standardareas', 'WHERE' => ['plugin_erm_risks_id' => $riskId], 'ORDER' => 'id']) as $row) {
            $std = (string) $row['standard_key'];
            $areaName = null;
            $summary = '';
            foreach ($catalog[$std]['areas'] ?? [] as $area) {
                if ($area['key'] === $row['area_key']) {
                    $areaName = $area['name'];
                    $summary = $area['summary'];
                }
            }
            $rows[] = [
                'standard_key' => $std, 'area_key' => (string) $row['area_key'],
                'standard_title' => $catalog[$std]['title'] ?? $std, 'standard_number' => $catalog[$std]['number'] ?? '',
                'area_name' => $areaName ?? (string) $row['area_key'], 'summary' => $summary,
                'orphan' => $areaName === null, 'active' => in_array($std, $active, true),
            ];
        }
        return $rows;
    }

    /**
     * Areas linked to a risk and the areas the standards active for its entity suggest for its category (those not
     * linked yet). [] when the user cannot read the risk. Suggestions are proposals: nothing is linked from here.
     *
     * @return array{linked:list<array<string,mixed>>, suggestions:list<array<string,mixed>>}|array{}
     */
    public static function forRisk(int $riskId, ?string $glpiLanguage = null): array
    {
        global $DB;
        $risk = $DB->request([
            'FROM'  => Risk::getTable(),
            'WHERE' => ['AND' => [['id' => $riskId], ['id' => Rights::visibleRisksSubQuery()], ['is_deleted' => 0]]],
        ])->current();
        if ($risk === null || !Rights::canReadSome()) {
            return [];
        }
        $entityId = (int) $risk['entities_id'];
        $catalog = StandardsConfig::catalog($entityId, self::language($glpiLanguage));
        $active = StandardsConfig::activeKeys($entityId);

        $linkedKeys = [];
        $linked = [];
        foreach ($DB->request(['FROM' => 'glpi_plugin_erm_risks_standardareas', 'WHERE' => ['plugin_erm_risks_id' => $riskId], 'ORDER' => 'id']) as $row) {
            $std = (string) $row['standard_key'];
            $linkedKeys[$std . '/' . $row['area_key']] = true;
            foreach ($catalog[$std]['areas'] ?? [] as $area) {
                if ($area['key'] === $row['area_key']) {
                    $linked[] = [
                        'standard_key' => $std, 'standard_title' => $catalog[$std]['title'], 'standard_number' => $catalog[$std]['number'],
                        'area_key' => $area['key'], 'area_name' => $area['name'], 'summary' => $area['summary'],
                        'active' => in_array($std, $active, true),
                    ];
                }
            }
        }

        $categoryKey = (string) (EntityConfig::categories()[(int) $risk['plugin_erm_categories_id']]['key'] ?? '');
        $suggestions = [];
        foreach ($active as $std) {
            $areas = $catalog[$std]['areas'] ?? [];
            $byKey = array_column($areas, null, 'key');
            foreach (StandardsCoverage::suggest($categoryKey, $areas) as $areaKey) {
                if (!isset($linkedKeys[$std . '/' . $areaKey])) {
                    $suggestions[] = [
                        'standard_key' => $std, 'standard_title' => $catalog[$std]['title'], 'standard_number' => $catalog[$std]['number'],
                        'area_key' => $areaKey, 'area_name' => $byKey[$areaKey]['name'], 'summary' => $byKey[$areaKey]['summary'],
                    ];
                }
            }
        }
        return ['linked' => $linked, 'suggestions' => $suggestions];
    }
}
