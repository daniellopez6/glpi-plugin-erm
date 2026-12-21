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
 * Neglected-risk deadlines: days a risk may stay unattended before the first notice, by level and root category.
 * Pure logic (no GLPI, no database) so it can be unit tested.
 */
final class NeglectPolicy
{
    private const MIN_DAYS = 1;
    private const MAX_DAYS = 365;

    /** Starter deadline, in days, by risk level. */
    public const DEFAULT_DAYS = ['critical' => 7, 'high' => 15, 'medium' => 45, 'low' => 90];

    /** Starter days for a level; an unknown or empty level counts as medium. */
    public static function defaultDays(string $level): int
    {
        return self::DEFAULT_DAYS[$level] ?? self::DEFAULT_DAYS['medium'];
    }

    /**
     * Deadline in days. A cell for the root category wins, then the wildcard '*' row; inside each, the closest entity.
     * With no valid cell the starter value applies.
     *
     * @param array<string, array<int, array<string, mixed>>> $overrides [rootKey|'*'][entityId][level] = days
     * @param array<int, int>                                $entityChain Entity ids, closest first
     */
    public static function resolve(string $rootKey, string $level, array $overrides, array $entityChain = []): int
    {
        foreach (array_unique([$rootKey, '*']) as $key) {
            foreach ($entityChain as $entityId) {
                $days = self::validDays($overrides[$key][$entityId][$level] ?? null);
                if ($days !== null) {
                    return $days;
                }
            }
        }
        return self::defaultDays($level);
    }

    /** Days as an integer from 1 to 365, or null (arrays, decimals, text and out of range are invalid). */
    public static function validDays(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = trim($value);
            if (preg_match('/^\d+$/', $value) !== 1) {
                return null;
            }
            $value = (int) $value;
        }
        if (!is_int($value) || $value < self::MIN_DAYS || $value > self::MAX_DAYS) {
            return null;
        }
        return $value;
    }
}
