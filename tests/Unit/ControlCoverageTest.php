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

use GlpiPlugin\Erm\ControlCoverage;
use PHPUnit\Framework\TestCase;

final class ControlCoverageTest extends TestCase
{
    public function testStateMapsEveryResult(): void
    {
        $this->assertSame('full', ControlCoverage::state('effective'));
        $this->assertSame('partial', ControlCoverage::state('partial'));
        $this->assertSame('partial', ControlCoverage::state('ineffective'));
        $this->assertSame('none', ControlCoverage::state(null));
        $this->assertSame('none', ControlCoverage::state(''));
        $this->assertSame('none', ControlCoverage::state('weird'));
    }

    public function testThemeRecognisesAnnexCodesOnly(): void
    {
        $this->assertSame('A.5', ControlCoverage::theme('A.5.1'));
        $this->assertSame('A.8', ControlCoverage::theme(' a.8.34 '));
        $this->assertSame('A.6', ControlCoverage::theme('A.6.3'));
        $this->assertSame('A.7', ControlCoverage::theme('A.7.14'));
        $this->assertNull(ControlCoverage::theme('A.9.1'));
        $this->assertNull(ControlCoverage::theme('ISO-1'));
        $this->assertNull(ControlCoverage::theme(''));
    }

    public function testSummarizeCountsTotalsAndThemes(): void
    {
        $s = ControlCoverage::summarize([
            ['code' => 'A.5.1', 'last' => 'effective', 'risks' => 2],
            ['code' => 'A.5.2', 'last' => 'partial', 'risks' => 1],
            ['code' => 'A.8.1', 'last' => null, 'risks' => 0],
            ['code' => 'A.8.2', 'last' => 'ineffective', 'risks' => 3],
            ['code' => 'ISO-1', 'last' => 'effective', 'risks' => 5],
        ]);
        $this->assertSame(5, $s['total']);
        $this->assertSame(2, $s['full']);
        $this->assertSame(2, $s['partial']);
        $this->assertSame(1, $s['none']);
        $this->assertSame(['A.5', 'A.6', 'A.7', 'A.8'], array_keys($s['themes']));
        $this->assertSame(['total' => 2, 'full' => 1, 'partial' => 1, 'none' => 0, 'risks' => 3], $s['themes']['A.5']);
        $this->assertSame(['total' => 0, 'full' => 0, 'partial' => 0, 'none' => 0, 'risks' => 0], $s['themes']['A.6']);
        $this->assertSame(['total' => 2, 'full' => 0, 'partial' => 1, 'none' => 1, 'risks' => 3], $s['themes']['A.8']);
    }

    public function testSummarizeEmptyListGivesZerosForFourThemes(): void
    {
        $zero = ['total' => 0, 'full' => 0, 'partial' => 0, 'none' => 0, 'risks' => 0];
        $this->assertSame(
            ['total' => 0, 'full' => 0, 'partial' => 0, 'none' => 0, 'themes' => ['A.5' => $zero, 'A.6' => $zero, 'A.7' => $zero, 'A.8' => $zero]],
            ControlCoverage::summarize([])
        );
    }
}
