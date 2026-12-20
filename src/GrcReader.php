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
 * The only door ERM uses to read GLPI GRC Manager data: its documented integration surface (classes, canView(),
 * can($id, READ), the class' find(), Control::getLinkedRisks(), ControlTest::getForControl()). Never its tables.
 * Read only, always inside a GLPI session. Whatever is missing or not allowed reads as empty (fail closed).
 */
final class GrcReader
{
    public const NS = 'GlpiPlugin\\Grcmanager\\';

    /** Fields of each class that GRC Manager documents as stable (the only ones ERM may read). */
    private const STABLE = [
        'Risk'                    => ['id', 'entities_id', 'title', 'users_id', 'risk_level', 'residual_level'],
        'SupplierRisk'            => ['id', 'entities_id', 'title', 'suppliers_id', 'risk_level'],
        'Control'                 => ['id', 'code'],
        'ControlTest'             => ['id', 'plugin_grcmanager_controls_id', 'test_date', 'result'],
        'BusinessProcess'         => ['id', 'entities_id', 'name', 'users_id', 'groups_id', 'businesscriticities_id',
                                      'plugin_grcmanager_businessprocesscategories_id', 'mtpd_hours', 'rto_hours', 'rpo_hours'],
        'BusinessProcessCategory' => ['id', 'name', 'comment'],
    ];

    /**
     * Requested fields that are on the stable list of the class (unknown ones are dropped).
     *
     * @param list<string> $fields
     * @return list<string>
     */
    public static function stableFields(string $class, array $fields): array
    {
        $short = ltrim(str_starts_with($class, self::NS) ? substr($class, strlen(self::NS)) : $class, '\\');
        return array_values(array_intersect($fields, self::STABLE[$short] ?? []));
    }

    /**
     * Rows of a GRC Manager class that the current user may see: the class' own find(), then can($id, READ) on each.
     *
     * @param list<string> $fields stable fields to return (the id is always kept)
     * @param list<int>|null $ids restrict to these ids (null: all)
     * @return list<array<string,mixed>>
     */
    public static function visibleRows(string $class, array $fields, ?array $ids = null): array
    {
        if (!Plugin::isPluginActive('grcmanager') || !GrcAccess::canRead($class) || !is_a($class, \CommonDBTM::class, true)) {
            return [];
        }
        $fields = array_values(array_unique(array_merge(['id'], self::stableFields($class, $fields))));
        if ($ids !== null && !$ids) {
            return [];
        }
        $obj = new $class();
        // Classes without entities (e.g. controls) are global: only the right and can() apply to them
        $where = $obj->isEntityAssign() ? getEntitiesRestrictCriteria($class::getTable(), '', '', $obj->maybeRecursive()) : [];
        if ($ids !== null) {
            $where['id'] = $ids;
        }
        $out = [];
        foreach ($obj->find($where) as $row) {
            if (!$obj->can((int) $row['id'], READ)) {
                continue;
            }
            $out[] = array_intersect_key($row, array_flip($fields));
        }
        return $out;
    }

    /**
     * GRC Manager risks linked to each control the user may see: control id => [risk id => title]. Only risks the
     * user may see; with no right on the risks, or without the method, nothing.
     *
     * @param list<int>|null $riskIds only these risks (null: all)
     * @return array<int, array<int, string>>
     */
    public static function controlRisks(?array $riskIds = null): array
    {
        $method = [self::NS . 'Control', 'getLinkedRisks'];
        if (!is_callable($method) || !GrcAccess::canRead(self::NS . 'Risk') || ($riskIds !== null && !$riskIds)) {
            return [];
        }
        $visibleRisks = array_flip(array_column(self::visibleRows(self::NS . 'Risk', ['id'], $riskIds), 'id'));
        if (!$visibleRisks) {
            return [];
        }
        $out = [];
        foreach (self::visibleRows(self::NS . 'Control', ['id']) as $control) {
            $linked = array_intersect_key($method((int) $control['id']), $visibleRisks);
            if ($linked) {
                $out[(int) $control['id']] = $linked;
            }
        }
        return $out;
    }

    /**
     * Last test of each control the user may see (getForControl() requires the right on the control, so any other
     * control is skipped).
     *
     * @param list<int> $controlIds
     * @return array<int, array{result:string, test_date:string}>
     */
    public static function lastTests(array $controlIds): array
    {
        $method = [self::NS . 'ControlTest', 'getForControl'];
        $out = [];
        if (!is_callable($method)) {
            return $out;
        }
        $control = getItemForItemtype(self::NS . 'Control');
        foreach ($controlIds as $id) {
            if (!$control || !$control->can((int) $id, READ)) {
                continue;
            }
            $latest = $method((int) $id)[0] ?? null;
            if ($latest) {
                $out[(int) $id] = ['result' => (string) $latest['result'], 'test_date' => (string) $latest['test_date']];
            }
        }
        return $out;
    }
}
