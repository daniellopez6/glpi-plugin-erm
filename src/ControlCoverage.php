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
 * Coverage rules of the controls (ISO 27001 Annex A): the state a control gets from its last test and the Annex A
 * theme of a control code. Pure logic (no GLPI, no database) so it can be unit tested.
 */
final class ControlCoverage
{
    public const THEMES = ['A.5', 'A.6', 'A.7', 'A.8'];

    /**
     * @return string full | partial | none
     */
    public static function state(?string $lastResult): string
    {
        return match ($lastResult) {
            'effective' => 'full',
            'partial', 'ineffective' => 'partial',
            default => 'none',
        };
    }

    /** Annex A theme (A.5 to A.8) of a control code, null for any other code. */
    public static function theme(string $code): ?string
    {
        if (preg_match('/^A\.([5-8])\.\d+$/i', trim($code), $m) !== 1) {
            return null;
        }
        return 'A.' . $m[1];
    }

    /**
     * @param list<array{code:string, last:?string, risks:int}> $controls
     * @return array{total:int, full:int, partial:int, none:int, themes:array<string,array{total:int, full:int, partial:int, none:int, risks:int}>}
     */
    public static function summarize(array $controls): array
    {
        $zero = ['total' => 0, 'full' => 0, 'partial' => 0, 'none' => 0, 'risks' => 0];
        $out = ['total' => 0, 'full' => 0, 'partial' => 0, 'none' => 0, 'themes' => array_fill_keys(self::THEMES, $zero)];
        foreach ($controls as $control) {
            $state = self::state($control['last'] ?? null);
            $out['total']++;
            $out[$state]++;
            $theme = self::theme((string) ($control['code'] ?? ''));
            if ($theme !== null) {
                $out['themes'][$theme]['total']++;
                $out['themes'][$theme][$state]++;
                $out['themes'][$theme]['risks'] += (int) ($control['risks'] ?? 0);
            }
        }
        return $out;
    }
}
