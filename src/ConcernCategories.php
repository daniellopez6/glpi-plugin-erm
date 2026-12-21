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
 * Categories offered by the self-service "Report a concern" form (pure logic). The ERM taxonomy keys: the roots
 * plus the children of "Operational". When GLPI GRC Manager is active, information security is left out: GRC Manager
 * has its own self-service report for it.
 */
final class ConcernCategories
{
    /** Taxonomy key of "Technology and information security". */
    public const INFOSEC = 'operational.technology';

    /**
     * Keys offered, in taxonomy order. Listed here (not read from Category::TAXONOMY) so that this logic stays free of
     * GLPI classes; an integration test checks that every key exists in the taxonomy.
     */
    public const OFFERED = [
        'strategic', 'financial', 'operational', 'operational.processes', 'operational.people', 'operational.technology',
        'operational.third_parties', 'operational.continuity', 'compliance', 'fraud', 'reputational', 'esg', 'ai',
    ];

    /**
     * @return list<string> taxonomy keys, in taxonomy order
     */
    public static function allowedKeys(bool $grcActive): array
    {
        return array_values(array_filter(self::OFFERED, static fn(string $key): bool => !($grcActive && $key === self::INFOSEC)));
    }

    /** The submitted value when it is offered in this situation, else '' (never an error). */
    public static function sanitize(string $value, bool $grcActive): string
    {
        return in_array($value, self::allowedKeys($grcActive), true) ? $value : '';
    }

    /** The GRC link is shown only when GRC Manager is active, the user holds its report right and a URL is known. */
    public static function hintUrl(bool $grcActive, bool $canReport, ?string $url): ?string
    {
        return $grcActive && $canReport && $url !== null && $url !== '' ? $url : null;
    }
}
