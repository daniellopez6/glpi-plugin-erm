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
 * Evidence rules of the standards catalogue: what a treated risk still lacks to be demonstrable, and whether a covered
 * area can be proven. Pure logic (no GLPI, no database) so it can be unit tested.
 */
final class AreaEvidence
{
    /**
     * Evidence gaps of a risk.
     *
     * Only treated risks are assessed (null otherwise). Closed and accepted risks already have a dated record, so they
     * have no gaps. A risk in treatment lacks a recorded review whose next date has not passed ('review') and/or
     * registered work ('work': a non-cancelled action with a started or closed linked ticket or project task), in that
     * order. The reader computes both booleans.
     *
     * @return list<string>|null null when the risk is not treated, else the missing items (review, work)
     */
    public static function riskGaps(string $riskState, string $status, bool $reviewCurrent, bool $hasWork): ?array
    {
        if ($riskState !== 'treated') {
            return null;
        }
        if ($status !== 'in_treatment') {
            return [];
        }
        $gaps = [];
        if (!$reviewCurrent) {
            $gaps[] = 'review';
        }
        if (!$hasWork) {
            $gaps[] = 'work';
        }
        return $gaps;
    }

    /**
     * Evidence of an area, only for covered areas.
     *
     * An area with no treated risk (nothing to demonstrate) is unproven; null entries (risks without assessment) next
     * to treated ones are ignored.
     *
     * @param list<list<string>|null> $riskGaps riskGaps() of each risk linked to the area
     * @return string|null proven | unproven, null when the area is not covered
     */
    public static function areaEvidence(string $areaState, array $riskGaps): ?string
    {
        if ($areaState !== 'covered') {
            return null;
        }
        $treated = 0;
        foreach ($riskGaps as $gaps) {
            if (!is_array($gaps)) {
                continue;
            }
            $treated++;
            if ($gaps !== []) {
                return 'unproven';
            }
        }
        return $treated > 0 ? 'proven' : 'unproven';
    }

    /**
     * Number of areas proven and unproven; areas without evidence value are not counted.
     *
     * @param array<array-key, string|null> $areaEvidence areaEvidence() of each area
     * @return array{proven:int, unproven:int}
     */
    public static function summarize(array $areaEvidence): array
    {
        $counts = ['proven' => 0, 'unproven' => 0];
        foreach ($areaEvidence as $value) {
            if ($value === 'proven' || $value === 'unproven') {
                $counts[$value]++;
            }
        }
        return $counts;
    }
}
