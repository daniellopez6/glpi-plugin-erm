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
 * Coverage rules of the standards catalogue: is a risk treated, what state an area is in, which areas to suggest for a
 * risk category. Pure logic (no GLPI, no database) so it can be unit tested.
 */
final class StandardsCoverage
{
    public const RISK_STATES = ['treated', 'untreated', 'pending'];
    public const AREA_STATES = ['uncovered', 'at_risk', 'covered'];

    /** Effective levels that make an unaddressed risk count as untreated. */
    private const SERIOUS_LEVELS = ['high', 'critical'];

    /**
     * Treatment state of a risk for coverage purposes.
     *
     * closed and validly accepted (valid or expiring) are treated; an expired or undated acceptance is untreated;
     * in treatment is treated with at least one action and untreated without; identified or assessed is untreated when
     * its effective level (DrillFilter::level) is high or critical and pending otherwise; anything else is pending.
     *
     * @param array<string,mixed> $risk status, residual_level, inherent_level, acceptance_valid_until
     * @return string treated | untreated | pending
     */
    public static function riskState(array $risk, int $actionCount, string $today): string
    {
        $status = (string) ($risk['status'] ?? '');
        switch ($status) {
            case 'closed':
                return 'treated';
            case 'accepted':
                $until = $risk['acceptance_valid_until'] ?? null;
                $state = AcceptanceState::state($status, is_string($until) ? $until : null, $today);
                return in_array($state, ['valid', 'expiring'], true) ? 'treated' : 'untreated';
            case 'in_treatment':
                return $actionCount > 0 ? 'treated' : 'untreated';
            case 'identified':
            case 'assessed':
                return in_array(DrillFilter::level($risk), self::SERIOUS_LEVELS, true) ? 'untreated' : 'pending';
            default:
                return 'pending';
        }
    }

    /**
     * @param list<string> $riskStates states returned by riskState() for the risks linked to the area
     * @return string uncovered | at_risk | covered
     */
    public static function areaState(array $riskStates): string
    {
        if ($riskStates === []) {
            return 'uncovered';
        }
        return in_array('untreated', $riskStates, true) ? 'at_risk' : 'covered';
    }

    /**
     * Number of areas in each state.
     *
     * @param array<array-key, list<string>> $areasRiskStates risk states of each area
     * @return array{uncovered:int, at_risk:int, covered:int}
     */
    public static function summary(array $areasRiskStates): array
    {
        $counts = ['uncovered' => 0, 'at_risk' => 0, 'covered' => 0];
        foreach ($areasRiskStates as $states) {
            $counts[self::areaState(array_values((array) $states))]++;
        }
        return $counts;
    }

    /**
     * Keys of the areas that list the category (or its root) in suggest_categories. A category without key gives no
     * suggestion. Suggestions are only proposals; nothing is linked from here.
     *
     * @param list<array<string,mixed>> $areas areas with key and suggest_categories
     * @return list<string>
     */
    public static function suggest(string $categoryKey, array $areas): array
    {
        if ($categoryKey === '') {
            return [];
        }
        $wanted = [$categoryKey, RiskLibrary::rootOf($categoryKey)];
        $out = [];
        foreach ($areas as $area) {
            $key = $area['key'] ?? null;
            if (!is_string($key) || $key === '' || in_array($key, $out, true)) {
                continue;
            }
            foreach ((array) ($area['suggest_categories'] ?? []) as $candidate) {
                if (is_string($candidate) && in_array($candidate, $wanted, true)) {
                    $out[] = $key;
                    break;
                }
            }
        }
        return $out;
    }

    /** Key of a custom standard or area: lowercase letters, digits, _ and -, optional "custom:" prefix, 2 to 60 characters. */
    public static function validKey(string $key): bool
    {
        return preg_match('/^(?:custom:)?[a-z0-9_-]{2,}$/D', $key) === 1 && strlen($key) <= 60;
    }
}
