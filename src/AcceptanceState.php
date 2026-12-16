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

use DateTimeImmutable;

/**
 * Validity of the formal acceptance of a risk. An accepted risk must be accepted again before its validity ends.
 * Pure logic.
 */
final class AcceptanceState
{
    public const VALIDITY_MONTHS = 12;
    public const NOTICE_DAYS = 30;

    /** What the Risk Committee accepted: the assessment, the treatment decision and who owns the risk (owner and group). */
    public const COVERED_FIELDS = [
        'inherent_probability', 'inherent_impact', 'residual_probability', 'residual_impact',
        'target_probability', 'target_impact', 'economic_impact_min', 'economic_impact_max', 'treatment', 'users_id', 'groups_id',
    ];

    /**
     * Covered fields that the update changes. Empty values (null, '', 'NULL', 0) are the same "not set".
     *
     * @param array<string,mixed> $input values being saved
     * @param array<string,mixed> $current values stored
     * @return list<string>
     */
    public static function coveredChanges(array $input, array $current): array
    {
        $changed = [];
        foreach (self::COVERED_FIELDS as $field) {
            if (array_key_exists($field, $input) && self::normalize($input[$field]) !== self::normalize($current[$field] ?? null)) {
                $changed[] = $field;
            }
        }
        return $changed;
    }

    private static function normalize(mixed $value): string
    {
        if ($value === null || $value === '' || $value === 'NULL') {
            return '0';
        }
        return is_numeric($value) ? (string) (float) $value : (string) $value;
    }

    /**
     * @return string none (not accepted) | valid | expiring | expired | no_date
     */
    public static function state(string $status, ?string $validUntil, string $today): string
    {
        if ($status !== 'accepted') {
            return 'none';
        }
        if ($validUntil === null || $validUntil === '') {
            return 'no_date';
        }
        return match (Schedule::state($validUntil, $today, self::NOTICE_DAYS)) {
            'overdue' => 'expired',
            'soon'    => 'expiring',
            default   => 'valid',
        };
    }

    /** Default end of validity of a new acceptance. */
    public static function defaultUntil(string $today): string
    {
        return (new DateTimeImmutable($today))->modify('+' . self::VALIDITY_MONTHS . ' months')->format('Y-m-d');
    }
}
