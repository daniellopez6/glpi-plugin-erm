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
use Session;

/**
 * Neglected-risk deadlines data access: stored matrix, entity inheritance and the deadline of a risk.
 * Operations return structured results (no screen messages), so they can be used from a screen and from an API.
 */
final class NeglectConfig
{
    /** Wildcard row: applies to every root category without its own cell. */
    public const GENERAL = '*';

    /** @var array<string, array<int, array<string, int>>>|null [categoryKey|'*'][entityId][level] => days */
    private static ?array $overrides = null;

    /**
     * Stored days by root category key ('*' = general), entity and level.
     *
     * @return array<string, array<int, array<string, int>>>
     */
    public static function overrides(): array
    {
        global $DB;
        if (self::$overrides === null) {
            self::$overrides = [];
            foreach ($DB->request(['FROM' => 'glpi_plugin_erm_neglectpolicies']) as $row) {
                self::$overrides[(string) $row['category_key']][(int) $row['entities_id']][(string) $row['level']] = (int) $row['days'];
            }
        }
        return self::$overrides;
    }

    public static function resetCache(): void
    {
        self::$overrides = null;
    }

    /**
     * Days a risk may stay unattended before the first notice (needs plugin_erm_categories_id, entities_id and the
     * levels). A risk without level is treated as medium.
     *
     * @param array<string,mixed> $risk
     */
    public static function daysFor(array $risk): int
    {
        return NeglectPolicy::resolve(
            Category::rootKeyOf((int) ($risk['plugin_erm_categories_id'] ?? 0)),
            NeglectRules::effectiveLevel($risk),
            self::overrides(),
            EntityConfig::entityChain((int) ($risk['entities_id'] ?? 0))
        );
    }

    /** Whether the current user may configure the deadlines of an entity (same right as the review policy). */
    public static function canConfigure(int $entityId): bool
    {
        return ReviewPolicyConfig::canConfigure($entityId);
    }

    /** Calls with no user are internal and pass. */
    private static function writeAllowed(int $entityId): bool
    {
        return Session::getLoginUserID() === false || self::canConfigure($entityId);
    }

    /**
     * Saves the cells of an entity. Everything is rejected when any value is invalid, and the writes are atomic.
     * Error codes: not_allowed, unknown_category (cell = key), unknown_level and invalid_days (cell = key.level).
     *
     * @param array<int|string, mixed> $cells [categoryKey|'*'][level] => days; an empty value removes the cell (inherit)
     * @return array{saved:int, errors:list<array{code:string, cell:?string}>} saved = cells changed
     */
    public static function saveMatrix(int $entityId, array $cells): array
    {
        global $DB;
        if (!self::writeAllowed($entityId)) {
            return ['saved' => 0, 'errors' => [['code' => 'not_allowed', 'cell' => null]]];
        }
        $errors = [];
        $wanted = []; // key => level => ?int
        // Only the root categories the entity can use: others are unknown
        $keys = [self::GENERAL => self::GENERAL];
        foreach (EntityConfig::categoriesVisibleFrom($entityId) as $cat) {
            if ($cat['parent'] === 0 && $cat['key'] !== '') {
                $keys[$cat['key']] = $cat['key'];
            }
        }
        foreach ($cells as $key => $levels) {
            $key = (string) $key;
            if (!isset($keys[$key])) {
                $errors[] = ['code' => 'unknown_category', 'cell' => $key];
                continue;
            }
            if (!is_array($levels)) {
                continue;
            }
            foreach ($levels as $level => $value) {
                if (!array_key_exists($level, NeglectPolicy::DEFAULT_DAYS)) {
                    $errors[] = ['code' => 'unknown_level', 'cell' => $key . '.' . $level];
                    continue;
                }
                if ($value === null || $value === '') {
                    $wanted[$key][$level] = null;
                    continue;
                }
                $days = NeglectPolicy::validDays($value);
                if ($days === null) {
                    $errors[] = ['code' => 'invalid_days', 'cell' => $key . '.' . $level];
                    continue;
                }
                $wanted[$key][$level] = $days;
            }
        }
        if ($errors !== []) {
            return ['saved' => 0, 'errors' => $errors];
        }

        $DB->beginTransaction();
        try {
            $saved = self::writeCells($entityId, $wanted);
            $DB->commit();
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        } finally {
            self::resetCache();
        }
        return ['saved' => $saved, 'errors' => []];
    }

    /**
     * @param array<string, array<string, ?int>> $wanted validated cells
     * @return int cells changed
     */
    private static function writeCells(int $entityId, array $wanted): int
    {
        global $DB;
        $changed = 0;
        foreach ($wanted as $key => $levels) {
            foreach ($levels as $level => $days) {
                $where = ['entities_id' => $entityId, 'category_key' => $key, 'level' => $level];
                $old = $DB->request(['FROM' => 'glpi_plugin_erm_neglectpolicies', 'WHERE' => $where])->current();
                if (($old['days'] ?? null) === null ? $days === null : (int) $old['days'] === $days) {
                    continue;
                }
                $DB->delete('glpi_plugin_erm_neglectpolicies', $where);
                if ($days !== null) {
                    $DB->insert('glpi_plugin_erm_neglectpolicies', $where + [
                        'days' => $days, 'date_mod' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
                    ]);
                }
                $changed++;
                // Written directly to the table, so the change is recorded in the history of the entity by hand
                Log::history($entityId, \Entity::class, [0, '', sprintf(
                    __('ERM neglected-risk deadline changed for type "%1$s", level %2$s', 'erm'),
                    $key === self::GENERAL ? __('General', 'erm') : $key,
                    Scale::levels()[$level] ?? $level
                )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
            }
        }
        return $changed;
    }

    /**
     * Matrix of an entity for the screen: the general row plus a row per root category with a key, a cell per level
     * with the saved value of the entity, the effective value and its origin ('own', 'inherited' or 'starter').
     *
     * @return list<array{key:string, name:string, cells:list<array{level:string, input:string, effective:int, origin:string}>}>
     */
    public static function matrixView(int $entityId): array
    {
        $entityChain = EntityConfig::entityChain($entityId);
        $overrides = self::overrides();
        $roots = [self::GENERAL => __('General (categories without their own value)', 'erm')];
        foreach (EntityConfig::categoriesVisibleFrom($entityId) as $cat) {
            if ($cat['parent'] === 0 && $cat['key'] !== '') {
                $roots[$cat['key']] = $cat['name'];
            }
        }
        $rows = [];
        foreach ($roots as $key => $name) {
            $cells = [];
            foreach (array_keys(NeglectPolicy::DEFAULT_DAYS) as $level) {
                $effective = NeglectPolicy::defaultDays($level);
                $origin = 'starter';
                foreach (array_unique([(string) $key, self::GENERAL]) as $lookup) {
                    foreach ($entityChain as $eid) {
                        $days = NeglectPolicy::validDays($overrides[$lookup][$eid][$level] ?? null);
                        if ($days !== null) {
                            $effective = $days;
                            $origin = $eid === $entityId ? 'own' : 'inherited';
                            break 2;
                        }
                    }
                }
                $own = $overrides[(string) $key][$entityId][$level] ?? null;
                $cells[] = ['level' => $level, 'input' => $own === null ? '' : (string) $own, 'effective' => $effective, 'origin' => $origin];
            }
            $rows[] = ['key' => (string) $key, 'name' => $name, 'cells' => $cells];
        }
        return $rows;
    }
}
