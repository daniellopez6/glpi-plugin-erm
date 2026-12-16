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

namespace GlpiPlugin\Erm\Tests\Unit;

use GlpiPlugin\Erm\AcceptanceState;
use PHPUnit\Framework\TestCase;

/** Finding 5 of the security review: what changes on an accepted risk voids the acceptance. */
final class AcceptanceCoverageTest extends TestCase
{
    private const CURRENT = [
        'inherent_probability' => '3', 'inherent_impact' => '4', 'residual_probability' => '2', 'residual_impact' => '3',
        'target_probability' => '1', 'target_impact' => '2', 'economic_impact_min' => '1000.00', 'economic_impact_max' => null,
        'treatment' => 'accept', 'users_id' => '7', 'groups_id' => '3', 'name' => 'Core outage',
    ];

    public function testSameValuesInOtherTypesAreNotAChange(): void
    {
        $input = ['residual_impact' => 3, 'users_id' => 7, 'treatment' => 'accept', 'economic_impact_min' => '1000',
                  'economic_impact_max' => 'NULL', 'target_probability' => '1'];
        $this->assertSame([], AcceptanceState::coveredChanges($input, self::CURRENT));
    }

    public function testEmptyValuesAreTheSame(): void
    {
        $input = ['economic_impact_max' => '', 'economic_impact_min' => 'NULL'];
        $this->assertSame(['economic_impact_min'], AcceptanceState::coveredChanges($input, self::CURRENT));
        $this->assertSame([], AcceptanceState::coveredChanges(['economic_impact_max' => 0], self::CURRENT));
    }

    public function testAssessmentTreatmentAndOwnerAreCovered(): void
    {
        $this->assertSame(['residual_impact'], AcceptanceState::coveredChanges(['residual_impact' => 4], self::CURRENT));
        $this->assertSame(['treatment'], AcceptanceState::coveredChanges(['treatment' => 'mitigate'], self::CURRENT));
        $this->assertSame(['users_id'], AcceptanceState::coveredChanges(['users_id' => 9], self::CURRENT));
        // Changing the responsible group changes who the risk is "own" for, so it voids the acceptance too
        $this->assertSame(['groups_id'], AcceptanceState::coveredChanges(['groups_id' => 4], self::CURRENT));
        $this->assertSame([], AcceptanceState::coveredChanges(['groups_id' => '3'], self::CURRENT));
        $this->assertSame(
            ['inherent_probability', 'economic_impact_min'],
            AcceptanceState::coveredChanges(['inherent_probability' => 5, 'economic_impact_min' => '2000'], self::CURRENT)
        );
    }

    public function testOtherFieldsAndMissingKeysAreIgnored(): void
    {
        $this->assertSame([], AcceptanceState::coveredChanges(['name' => 'New name', 'comment' => 'x', 'review_date' => '2027-01-01'], self::CURRENT));
        $this->assertSame([], AcceptanceState::coveredChanges([], self::CURRENT));
    }
}
