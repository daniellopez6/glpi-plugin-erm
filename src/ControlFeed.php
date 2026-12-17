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

    /** GRC Manager is installed with the tables this feed reads (says nothing about who may see its data). */
    public static function available(): bool
    {
        global $DB;
        if (!Plugin::isPluginActive('grcmanager')) {
            return false;
        }
        $needed = [
            'glpi_plugin_grcmanager_controltests'   => ['id', 'plugin_grcmanager_controls_id', 'test_date', 'result'],
            'glpi_plugin_grcmanager_controls_risks' => ['plugin_grcmanager_controls_id', 'plugin_grcmanager_risks_id'],
            'glpi_plugin_grcmanager_controls'       => ['id', 'code'],
        ];
        foreach ($needed as $table => $fields) {
            if (!$DB->tableExists($table)) {
                return false;
            }
            foreach ($fields as $field) {
                if (!$DB->fieldExists($table, $field)) {
                    return false;
                }
            }
        }
        return true;
    }

    /** GRC Manager lets the current user view its controls (the right is the one GRC Manager requires for them). */
    public static function viewerCanRead(): bool
    {
        return GrcAccess::canRead(self::GRC_CONTROL);
    }

    /** The current user may see this GRC Manager control (entity and rights of GRC Manager itself). */
    private static function canViewControl(int $id): bool
    {
        $control = getItemForItemtype(self::GRC_CONTROL);
        return $control && $control->can($id, READ);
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
     * Controls of each risk with their last test.
     *
     * @param list<int> $riskIds
     * @param bool $asViewer true (default) shows only what the current user may see in GRC Manager (right and
     *                       visibility of each control); false is for system code without a user (cron alerts)
     *                       and must never feed anything shown to a person.
     * @return array<int, list<array{id:int, code:string, result:?string, test_date:?string}>>
     */
    public static function controlsByRisk(array $riskIds, bool $asViewer = true): array
    {
        global $DB;
        $out = [];
        if (!$riskIds || !self::available() || ($asViewer && !self::viewerCanRead())) {
            return $out;
        }
        $controls = [];
        // Controls linked directly to the corporate risk
        foreach ($DB->request(['FROM' => Risk_Item::getTable(), 'WHERE' => ['plugin_erm_risks_id' => $riskIds, 'itemtype' => self::GRC_CONTROL]]) as $l) {
            $controls[(int) $l['plugin_erm_risks_id']][(int) $l['items_id']] = true;
        }
        // Controls of the ISMS risks linked to the corporate risk
        $iter = $DB->request([
            'SELECT'     => ['l.plugin_erm_risks_id', 'cr.plugin_grcmanager_controls_id'],
            'FROM'       => Risk_Item::getTable() . ' AS l',
            'INNER JOIN' => ['glpi_plugin_grcmanager_controls_risks AS cr' => ['ON' => ['l' => 'items_id', 'cr' => 'plugin_grcmanager_risks_id']]],
            'WHERE'      => ['l.plugin_erm_risks_id' => $riskIds, 'l.itemtype' => Consolidated::GRC_RISK],
        ]);
        foreach ($iter as $row) {
            $controls[(int) $row['plugin_erm_risks_id']][(int) $row['plugin_grcmanager_controls_id']] = true;
        }
        $ids = array_keys(array_replace(...array_values($controls ?: [[]])));
        if ($asViewer) {
            $ids = array_values(array_filter($ids, fn($id) => self::canViewControl((int) $id)));
            $controls = self::restrictToVisible($controls, $ids);
        }
        if (!$ids) {
            return $out;
        }
        $codes = [];
        foreach ($DB->request(['SELECT' => ['id', 'code'], 'FROM' => 'glpi_plugin_grcmanager_controls', 'WHERE' => ['id' => $ids]]) as $c) {
            $codes[(int) $c['id']] = (string) $c['code'];
        }
        $last = [];
        $tests = $DB->request(['FROM' => 'glpi_plugin_grcmanager_controltests', 'WHERE' => ['plugin_grcmanager_controls_id' => $ids],
                               'ORDER' => ['test_date DESC', 'id DESC']]);
        foreach ($tests as $t) {
            $last[(int) $t['plugin_grcmanager_controls_id']] ??= ['result' => $t['result'], 'test_date' => $t['test_date']];
        }
        foreach ($controls as $riskId => $set) {
            foreach (array_keys($set) as $cid) {
                if (!isset($codes[$cid])) {
                    continue;
                }
                $out[$riskId][] = ['id' => $cid, 'code' => $codes[$cid], 'result' => $last[$cid]['result'] ?? null,
                                   'test_date' => $last[$cid]['test_date'] ?? null];
            }
            usort($out[$riskId], fn($a, $b) => strnatcmp($a['code'], $b['code']));
        }
        return $out;
    }

    /**
     * @param list<int> $riskIds
     * @param bool $asViewer see controlsByRisk()
     * @return array<int, array<string,mixed>> ControlEval summary per risk, with the failing controls
     */
    public static function summaryByRisk(array $riskIds, bool $asViewer = true): array
    {
        $out = [];
        foreach (self::controlsByRisk($riskIds, $asViewer) as $riskId => $controls) {
            $out[$riskId] = ControlEval::summarize(array_column($controls, 'result')) + [
                'failing_codes' => array_column(array_filter($controls, fn($c) => $c['result'] === 'ineffective'), 'code'),
                'partial_codes' => array_column(array_filter($controls, fn($c) => $c['result'] === 'partial'), 'code'),
            ];
        }
        return $out;
    }
}
