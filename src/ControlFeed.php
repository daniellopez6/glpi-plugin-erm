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

use Plugin;

/**
 * Effectiveness of the GLPI GRC Manager controls that protect a corporate risk: controls linked directly to the
 * risk and controls of the ISMS risks linked to it, with the result of their last test. Read only.
 */
final class ControlFeed
{
    public const GRC_CONTROL = 'GlpiPlugin\\Grcmanager\\Control';
    public const GRC_CONTROL_TEST = 'GlpiPlugin\\Grcmanager\\ControlTest';

    /**
     * GRC Manager is active and offers the methods this feed reads (says nothing about who may see its data).
     * An older GRC Manager without them leaves the feed closed.
     */
    public static function available(): bool
    {
        return Plugin::isPluginActive('grcmanager')
            && self::hasMethod(self::GRC_CONTROL, 'getLinkedRisks')
            && self::hasMethod(self::GRC_CONTROL_TEST, 'getForControl');
    }

    /** Optional GRC Manager classes are resolved at runtime (static analysis does not know them). */
    private static function hasMethod(string $class, string $method): bool
    {
        return class_exists($class) && method_exists($class, $method);
    }

    /** GRC Manager lets the current user view its controls (the right is the one GRC Manager requires for them). */
    public static function viewerCanRead(): bool
    {
        return GrcAccess::canRead(self::GRC_CONTROL);
    }

    /**
     * Keep only the controls that are in $visible; risks left without controls disappear.
     *
     * @param array<int, array<int, bool>> $controls risk id => [control id => true]
     * @param list<int> $visible
     * @return array<int, array<int, bool>>
     */
    public static function restrictToVisible(array $controls, array $visible): array
    {
        $allowed = array_flip($visible);
        $out = [];
        foreach ($controls as $riskId => $set) {
            $kept = array_intersect_key($set, $allowed);
            if ($kept) {
                $out[$riskId] = $kept;
            }
        }
        return $out;
    }

    /**
     * Controls of each risk with their last test, only those the current user may see in GRC Manager (its right and
     * the visibility of each control, and of the ISMS risks that link controls). Code that has no user (cron) must
     * run inside the session of the person it works for.
     *
     * @param list<int> $riskIds
     * @return array<int, list<array{id:int, code:string, result:?string, test_date:?string}>>
     */
    public static function controlsByRisk(array $riskIds): array
    {
        global $DB;
        $out = [];
        if (!$riskIds || !self::available() || !self::viewerCanRead()) {
            return $out;
        }
        $controls = [];
        // Controls linked directly to the corporate risk
        foreach ($DB->request(['FROM' => Risk_Item::getTable(), 'WHERE' => ['plugin_erm_risks_id' => $riskIds, 'itemtype' => self::GRC_CONTROL]]) as $l) {
            $controls[(int) $l['plugin_erm_risks_id']][(int) $l['items_id']] = true;
        }
        // Controls of the ISMS risks linked to the corporate risk
        $ismsToErm = [];
        $iter = $DB->request(['FROM' => Risk_Item::getTable(), 'WHERE' => ['plugin_erm_risks_id' => $riskIds, 'itemtype' => Consolidated::GRC_RISK]]);
        foreach ($iter as $l) {
            $ismsToErm[(int) $l['items_id']][] = (int) $l['plugin_erm_risks_id'];
        }
        if ($ismsToErm) {
            foreach (GrcReader::controlRisks(array_keys($ismsToErm)) as $controlId => $grcRisks) {
                foreach (array_keys($grcRisks) as $grcRiskId) {
                    foreach ($ismsToErm[$grcRiskId] ?? [] as $ermRiskId) {
                        $controls[$ermRiskId][$controlId] = true;
                    }
                }
            }
        }
        if (!$controls) {
            return $out;
        }
        $wanted = array_keys(array_replace(...array_values($controls)));
        $codes = [];
        foreach (GrcReader::visibleRows(self::GRC_CONTROL, ['id', 'code'], array_map('intval', $wanted)) as $c) {
            $codes[(int) $c['id']] = (string) $c['code'];
        }
        $controls = self::restrictToVisible($controls, array_keys($codes));
        $last = GrcReader::lastTests(array_keys($codes));
        foreach ($controls as $riskId => $set) {
            foreach (array_keys($set) as $cid) {
                $out[$riskId][] = ['id' => $cid, 'code' => $codes[$cid], 'result' => $last[$cid]['result'] ?? null,
                                   'test_date' => $last[$cid]['test_date'] ?? null];
            }
            usort($out[$riskId], fn($a, $b) => strnatcmp($a['code'], $b['code']));
        }
        return $out;
    }

    /**
     * @param list<int> $riskIds
     * @return array<int, array<string,mixed>> ControlEval summary per risk, with the failing controls
     */
    public static function summaryByRisk(array $riskIds): array
    {
        $out = [];
        foreach (self::controlsByRisk($riskIds) as $riskId => $controls) {
            $out[$riskId] = ControlEval::summarize(array_column($controls, 'result')) + [
                'failing_codes' => array_column(array_filter($controls, fn($c) => $c['result'] === 'ineffective'), 'code'),
                'partial_codes' => array_column(array_filter($controls, fn($c) => $c['result'] === 'partial'), 'code'),
            ];
        }
        return $out;
    }
}
