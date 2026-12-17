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
 * Review policy data access: stored matrix overrides, entity inheritance and bring-forward of review dates.
 * Operations return structured results (no screen messages), so they can be used from the screen and from an API.
 */
final class ReviewPolicyConfig
{
    /** @var array<int, array<int, array<string, int>>>|null [categoryId][entityId][level] => months */
    private static ?array $overrides = null;

    /**
     * Stored months by category (0 = general), entity and level.
     *
     * @return array<int, array<int, array<string, int>>>
     */
    public static function overrides(): array
    {
        global $DB;
        if (self::$overrides === null) {
            self::$overrides = [];
            foreach ($DB->request(['FROM' => 'glpi_plugin_erm_reviewpolicies']) as $row) {
                self::$overrides[(int) $row['plugin_erm_categories_id']][(int) $row['entities_id']][(string) $row['level']] = (int) $row['months'];
            }
        }
        return self::$overrides;
    }

    public static function resetCache(): void
    {
        self::$overrides = null;
    }

    /**
     * Months between reviews for a risk row (needs plugin_erm_categories_id, entities_id and the levels);
     * null when the risk has no level yet.
     *
     * @param array<string,mixed> $risk
     */
    public static function monthsFor(array $risk): ?int
    {
        return self::lookup($risk)['months'] ?? null;
    }

    /**
     * Single resolution shared by monthsFor() and explain(): level, root key, months and the saved cell they came from.
     *
     * @param array<string,mixed> $risk
     * @return array{level:string, root_key:string, months:int, source:array{category_id:int, entity_id:int}|null}|null null without a level
     */
    private static function lookup(array $risk): ?array
    {
        $level = DrillFilter::level($risk);
        if ($level === '') {
            return null;
        }
        $categoryId = (int) ($risk['plugin_erm_categories_id'] ?? 0);
        // Category 0 holds the general overrides and is the last resort before the starter matrix
        $categoryChain = array_merge(EntityConfig::categoryChain($categoryId), [0]);
        $rootKey = Category::rootKeyOf($categoryId);
        $found = ReviewPolicy::resolveWithSource(
            $level,
            $categoryChain,
            $rootKey,
            EntityConfig::entityChain((int) ($risk['entities_id'] ?? 0)),
            self::overrides()
        );
        return ['level' => $level, 'root_key' => $rootKey] + $found;
    }

    /**
     * Why a risk has the review interval it has, for the screen and for an API: structured data first, then a sentence.
     * `source.type` is 'entity' (a saved cell, with its entity and category; category 0 = general) or 'default'
     * (starter values, ids 0). Without a level: null months and empty text. `text` is PLAIN text (names are not
     * escaped here): the template prints it with Twig, which escapes it once.
     *
     * @param array<string,mixed> $risk
     * @return array{level:string, root_key:string, months:?int, source:array{type:string, entity_id:int, category_id:int}, text:string}
     */
    public static function explain(array $risk): array
    {
        $found = self::lookup($risk);
        if ($found === null) {
            return ['level' => '', 'root_key' => '', 'months' => null,
                'source' => ['type' => 'default', 'entity_id' => 0, 'category_id' => 0], 'text' => ''];
        }
        $src = $found['source'];
        $source = $src === null
            ? ['type' => 'default', 'entity_id' => 0, 'category_id' => 0]
            : ['type' => 'entity', 'entity_id' => $src['entity_id'], 'category_id' => $src['category_id']];

        // Type shown: the root category of the risk, or "General" for a risk without category
        $chain = EntityConfig::categoryChain((int) ($risk['plugin_erm_categories_id'] ?? 0));
        $type = $chain === [] ? __('General', 'erm') : (EntityConfig::categories()[end($chain)]['name'] ?? __('General', 'erm'));
        $levelName = Scale::levels()[$found['level']] ?? $found['level'];
        $months = $found['months'];

        if ($src === null) {
            $text = sprintf(
                _n('%1$s + %2$s: every %3$d month (starter value)', '%1$s + %2$s: every %3$d months (starter value)', $months, 'erm'),
                $levelName,
                $type,
                $months
            );
        } else {
            $text = sprintf(
                _n('%1$s + %2$s: every %3$d month (policy of entity %4$s)', '%1$s + %2$s: every %3$d months (policy of entity %4$s)', $months, 'erm'),
                $levelName,
                $type,
                $months,
                \Dropdown::getDropdownName('glpi_entities', $src['entity_id'])
            );
        }
        return ['level' => $found['level'], 'root_key' => $found['root_key'], 'months' => $months, 'source' => $source, 'text' => $text];
    }

    /**
     * Review due date counted from a date (a datetime is accepted); null when the risk has no level.
     *
     * @param array<string,mixed> $risk
     */
    public static function dueDateFor(array $risk, string $from): ?string
    {
        $months = self::monthsFor($risk);
        return $months === null ? null : ReviewPolicy::nextDate(substr($from, 0, 10), $months);
    }

    /** True when the entity or one of its ancestors has at least one saved cell. */
    public static function hasPolicy(int $entityId): bool
    {
        $chain = EntityConfig::entityChain($entityId);
        foreach (self::overrides() as $byEntity) {
            if (array_intersect_key($byEntity, array_flip($chain)) !== []) {
                return true;
            }
        }
        return false;
    }

    /** Days an event counts for bringing a review forward: closest entity with a value, else the default. */
    public static function eventDays(int $entityId): int
    {
        global $DB;
        foreach (EntityConfig::entityChain($entityId) as $id) {
            $row = $DB->request(['SELECT' => 'event_review_days', 'FROM' => EntityConfig::getTable(),
                'WHERE' => ['entities_id' => $id], 'LIMIT' => 1])->current();
            $days = ReviewPolicy::validDays($row['event_review_days'] ?? null);
            if ($days !== null) {
                return $days;
            }
        }
        return ReviewPolicy::DEFAULT_EVENT_DAYS;
    }

    /** Whether the current user may configure the review policy of an entity. */
    public static function canConfigure(int $entityId): bool
    {
        return Session::haveRight(Rights::CONFIG, UPDATE) && Session::haveAccessToEntity($entityId);
    }

    /** Calls with no user are internal and pass. */
    private static function writeAllowed(int $entityId): bool
    {
        return Session::getLoginUserID() === false || self::canConfigure($entityId);
    }

    /**
     * Saves the cells of an entity. Everything is rejected when any value is invalid, and the writes are atomic.
     * Error codes: not_allowed, unknown_category (cell = category), unknown_level, invalid_months (cell =
     * category.level) and invalid_days.
     *
     * @param array<int|string, mixed> $cells     [categoryId][level] => months; 0 = general; empty value = inherit
     * @param int|null                 $eventDays null = inherit
     * @param bool                     $keepDays  leave the event days as they are, whatever $eventDays says
     * @return array{ok:bool, changed:int, errors:list<array{code:string, cell:?string}>}
     */
    public static function saveMatrix(int $entityId, array $cells, ?int $eventDays, bool $keepDays = false): array
    {
        global $DB;
        if (!self::writeAllowed($entityId)) {
            return ['ok' => false, 'changed' => 0, 'errors' => [['code' => 'not_allowed', 'cell' => null]]];
        }
        $errors = [];
        $wanted = []; // categoryId => level => ?int
        // Only the categories the entity can use: others are unknown, and their names are not looked up
        $categories = EntityConfig::categoriesVisibleFrom($entityId);
        foreach ($cells as $categoryId => $levels) {
            // A key that is not an integer would otherwise be cast to 0, the general row
            if ($categoryId !== 0 && (!is_int($categoryId) || !isset($categories[$categoryId]))) {
                $errors[] = ['code' => 'unknown_category', 'cell' => (string) $categoryId];
                continue;
            }
            if (!is_array($levels)) {
                continue;
            }
            foreach ($levels as $level => $value) {
                if (!in_array($level, ReviewPolicy::LEVELS, true)) {
                    $errors[] = ['code' => 'unknown_level', 'cell' => $categoryId . '.' . $level];
                    continue;
                }
                if ($value === null || $value === '') {
                    $wanted[$categoryId][$level] = null;
                    continue;
                }
                $months = ReviewPolicy::validMonths($value);
                if ($months === null) {
                    $errors[] = ['code' => 'invalid_months', 'cell' => $categoryId . '.' . $level];
                    continue;
                }
                $wanted[$categoryId][$level] = $months;
            }
        }
        if (!$keepDays && $eventDays !== null && ReviewPolicy::validDays($eventDays) === null) {
            $errors[] = ['code' => 'invalid_days', 'cell' => null];
        }
        if ($errors !== []) {
            return ['ok' => false, 'changed' => 0, 'errors' => $errors];
        }

        $DB->beginTransaction();
        try {
            $changed = self::writeCells($entityId, $wanted);
            if (!$keepDays) {
                $changed += self::writeEventDays($entityId, $eventDays);
            }
            $DB->commit();
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        } finally {
            self::resetCache();
            EntityConfig::resetCache();
        }
        return ['ok' => true, 'changed' => $changed, 'errors' => []];
    }

    /**
     * @param array<int, array<string, ?int>> $wanted validated cells
     * @return int cells changed
     */
    private static function writeCells(int $entityId, array $wanted): int
    {
        global $DB;
        $changed = 0;
        $names = EntityConfig::categories();
        foreach ($wanted as $categoryId => $levels) {
            foreach ($levels as $level => $months) {
                $where = ['entities_id' => $entityId, 'plugin_erm_categories_id' => $categoryId, 'level' => $level];
                $old = $DB->request(['FROM' => 'glpi_plugin_erm_reviewpolicies', 'WHERE' => $where])->current();
                if (($old['months'] ?? null) === null ? $months === null : (int) $old['months'] === $months) {
                    continue;
                }
                $DB->delete('glpi_plugin_erm_reviewpolicies', $where);
                if ($months !== null) {
                    $DB->insert('glpi_plugin_erm_reviewpolicies', $where + [
                        'months' => $months, 'date_mod' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
                    ]);
                }
                $changed++;
                // Written directly to the table, so the change is recorded in the history of the entity by hand
                Log::history($entityId, \Entity::class, [0, '', sprintf(
                    __('ERM review policy changed for category "%1$s", level %2$s', 'erm'),
                    $categoryId === 0 ? __('General', 'erm') : ($names[$categoryId]['name'] ?? (string) $categoryId),
                    Scale::levels()[$level] ?? $level
                )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
            }
        }
        return $changed;
    }

    /** @return int 1 when the days changed */
    private static function writeEventDays(int $entityId, ?int $eventDays): int
    {
        global $DB;
        $config = new EntityConfig();
        $found = $config->getFromDBByCrit(['entities_id' => $entityId]);
        $current = $found && $config->fields['event_review_days'] !== null ? (int) $config->fields['event_review_days'] : null;
        if ($current === $eventDays) {
            return 0;
        }
        if ($found) {
            $DB->update(EntityConfig::getTable(), ['event_review_days' => $eventDays], ['id' => $config->getID()]);
        } elseif (!$config->add(['entities_id' => $entityId, 'event_review_days' => $eventDays])) {
            throw new \RuntimeException('The review policy of the entity could not be saved.');
        }
        Log::history($entityId, \Entity::class, [0, '', __('ERM days for events to bring a review forward changed', 'erm')], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        return 1;
    }

    /**
     * Moves the review date of a risk earlier, never later.
     *
     * @return bool true when the date was changed
     */
    public static function bringForward(int $riskId, string $candidate, string $reason): bool
    {
        global $DB;
        $row = $DB->request(['SELECT' => 'review_date', 'FROM' => Risk::getTable(), 'WHERE' => ['id' => $riskId], 'LIMIT' => 1])->current();
        if ($row === null) {
            return false;
        }
        $candidate = substr($candidate, 0, 10);
        // Written straight to the table: only a real calendar date in Y-m-d is accepted
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $candidate);
        if ($parsed === false || $parsed->format('Y-m-d') !== $candidate) {
            return false;
        }
        $current = $row['review_date'] === null ? null : substr((string) $row['review_date'], 0, 10);
        $new = ReviewPolicy::bringForward($current, $candidate);
        if ($new === null) {
            return false;
        }
        $DB->update(Risk::getTable(), ['review_date' => $new], ['id' => $riskId]);
        Log::history($riskId, Risk::class, [0, '', sprintf(
            __('Next review brought forward to %s: %s', 'erm'),
            $candidate,
            $reason
        )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        return true;
    }

    /**
     * Cells of a wizard starting point for every root category of the installation plus the general row (id 0):
     * [categoryId][level] => months. Roots without an internal key take the general values.
     *
     * @return array<int, array<string, int>>
     * @param int $entityId only the categories this entity can use are included
     * @throws \InvalidArgumentException for an unknown preset name
     */
    public static function presetCells(string $name, int $entityId): array
    {
        $roots = [];
        foreach (EntityConfig::categoriesVisibleFrom($entityId) as $id => $cat) {
            if ($cat['parent'] === 0) {
                $roots[$id] = Category::rootKeyOf($id);
            }
        }
        $preset = ReviewPolicy::preset($name, array_values(array_filter($roots, fn($k) => $k !== '')));
        $cells = [0 => $preset['*']];
        foreach ($roots as $id => $key) {
            $cells[$id] = $preset[$key === '' ? '*' : $key];
        }
        return $cells;
    }

    /**
     * Active risks (not closed, not deleted) of the entity and its sub-entities with a review date beyond the policy
     * that applies to them, as id and months. Nothing while the entities have no saved policy (the starter matrix
     * is only a suggestion), and nothing for risks without a level or without a review date.
     *
     * @return list<array{id:int, months:int}>
     */
    private static function beyondRows(int $entityId): array
    {
        global $DB;
        $entities = array_values(array_map('intval', getSonsOf('glpi_entities', $entityId)));
        if ($entities === []) {
            return [];
        }
        $today = date('Y-m-d');
        $hasPolicy = [];
        $months = [];
        $out = [];
        $iter = $DB->request([
            'FROM'  => Risk::getTable(),
            'WHERE' => ['is_deleted' => 0, 'NOT' => ['status' => 'closed'], 'entities_id' => $entities],
            'ORDER' => 'id',
        ]);
        foreach ($iter as $row) {
            if ($row['review_date'] === null) {
                continue;
            }
            $eid = (int) $row['entities_id'];
            $hasPolicy[$eid] ??= self::hasPolicy($eid);
            if (!$hasPolicy[$eid]) {
                continue;
            }
            $level = DrillFilter::level($row);
            if ($level === '') {
                continue;
            }
            $key = (int) $row['plugin_erm_categories_id'] . '|' . $eid . '|' . $level;
            $months[$key] ??= self::monthsFor($row);
            if ($months[$key] !== null && ReviewPolicy::isBeyond(substr((string) $row['review_date'], 0, 10), $today, $months[$key])) {
                $out[] = ['id' => (int) $row['id'], 'months' => $months[$key]];
            }
        }
        return $out;
    }

    /**
     * Active risks of the entity and its sub-entities whose review date is beyond their policy.
     *
     * @return array{count:int, ids:list<int>}
     */
    public static function previewBeyond(int $entityId): array
    {
        $ids = array_column(self::beyondRows($entityId), 'id');
        return ['count' => count($ids), 'ids' => $ids];
    }

    /**
     * Brings the review date of every risk in the preview forward to today plus its policy months. Only dry run by
     * default: it then reports what it would do. Real mode moves the risks the current user can update and reports
     * the rest as skipped; it never moves a date later and leaves one history line per moved risk. Real mode needs
     * the configuration right (error not_allowed). `skipped` counts every skipped risk, `skippedIds` only lists the
     * ones the user can see.
     *
     * @return array{ok:bool, dryRun:bool, moved:int, skipped:int, ids:list<int>, skippedIds:list<int>,
     *               errors:list<array{code:string, cell:?string}>}
     */
    public static function applyBringForward(int $entityId, bool $dryRun = true): array
    {
        if (!$dryRun && !self::writeAllowed($entityId)) {
            return ['ok' => false, 'dryRun' => false, 'moved' => 0, 'skipped' => 0, 'ids' => [], 'skippedIds' => [],
                'errors' => [['code' => 'not_allowed', 'cell' => null]]];
        }
        $today = date('Y-m-d');
        $ids = [];
        $skipped = 0;
        $skippedIds = [];
        foreach (self::beyondRows($entityId) as $row) {
            $risk = new Risk();
            if (!$risk->getFromDB($row['id']) || !$risk->can($row['id'], UPDATE)) {
                $skipped++;
                if ($risk->can($row['id'], READ)) {
                    $skippedIds[] = $row['id'];
                }
                continue;
            }
            if ($dryRun) {
                $ids[] = $row['id'];
                continue;
            }
            $moved = self::bringForward(
                $row['id'],
                ReviewPolicy::nextDate($today, $row['months']),
                __('review policy applied to the risks beyond it', 'erm')
            );
            if ($moved) {
                $ids[] = $row['id'];
            } else {
                // The user can update it, so it is visible
                $skipped++;
                $skippedIds[] = $row['id'];
            }
        }
        return ['ok' => true, 'dryRun' => $dryRun, 'moved' => count($ids), 'skipped' => $skipped, 'ids' => $ids,
            'skippedIds' => $skippedIds, 'errors' => []];
    }

    /**
     * Matrix of an entity for the screen: a row per root category plus the general row, a cell per level with the saved
     * value of the entity, the effective value and where it comes from ('own', 'inherited' or 'starter').
     * With a pending wizard starting point the inputs show its values instead of the saved ones.
     *
     * @param array<int, array<string, int>>|null $pending Cells of a starting point ([categoryId][level] => months)
     * @return list<array{id:int, name:string, cells:list<array{level:string, input:string, effective:int, origin:string}>}>
     */
    public static function matrixView(int $entityId, ?array $pending = null): array
    {
        $entityChain = EntityConfig::entityChain($entityId);
        $overrides = self::overrides();
        $roots = [0 => ['name' => __('General (categories without their own value)', 'erm'), 'key' => '*']];
        foreach (EntityConfig::categoriesVisibleFrom($entityId) as $id => $cat) {
            if ($cat['parent'] === 0) {
                $roots[$id] = ['name' => $cat['name'], 'key' => Category::rootKeyOf($id) ?: '*'];
            }
        }
        $rows = [];
        foreach ($roots as $id => $root) {
            $chain = $id === 0 ? [0] : [$id, 0];
            $cells = [];
            foreach (ReviewPolicy::LEVELS as $level) {
                $effective = ReviewPolicy::defaultMonths($root['key'], $level);
                $origin = 'starter';
                foreach ($chain as $categoryId) {
                    foreach ($entityChain as $eid) {
                        if (ReviewPolicy::validMonths($overrides[$categoryId][$eid][$level] ?? null) !== null) {
                            $effective = $overrides[$categoryId][$eid][$level];
                            $origin = $eid === $entityId ? 'own' : 'inherited';
                            break 2;
                        }
                    }
                }
                $own = $overrides[$id][$entityId][$level] ?? null;
                $input = $pending !== null ? (string) ($pending[$id][$level] ?? '') : ($own === null ? '' : (string) $own);
                $cells[] = ['level' => $level, 'input' => $input, 'effective' => $effective, 'origin' => $origin];
            }
            $rows[] = ['id' => $id, 'name' => $root['name'], 'cells' => $cells];
        }
        return $rows;
    }
}
