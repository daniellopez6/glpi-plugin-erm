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

use GlpiPlugin\Erm\NeglectPolicy;
use PHPUnit\Framework\TestCase;

final class NeglectPolicyTest extends TestCase
{
    public function testDefaultsAreTheSpecValues(): void
    {
        $this->assertSame(['critical' => 7, 'high' => 15, 'medium' => 45, 'low' => 90], NeglectPolicy::DEFAULT_DAYS);
        $this->assertSame(7, NeglectPolicy::defaultDays('critical'));
        $this->assertSame(90, NeglectPolicy::defaultDays('low'));
    }

    public function testUnknownLevelFallsBackToMedium(): void
    {
        $this->assertSame(45, NeglectPolicy::defaultDays(''));
        $this->assertSame(45, NeglectPolicy::defaultDays('bogus'));
    }

    public function testResolveWithoutOverridesUsesDefault(): void
    {
        $this->assertSame(15, NeglectPolicy::resolve('financial', 'high', []));
    }

    public function testResolveUsesRootCellThenWildcardThenDefault(): void
    {
        $overrides = ['financial' => [1 => ['high' => 5]], '*' => [1 => ['high' => 10, 'low' => 60]]];
        $this->assertSame(5, NeglectPolicy::resolve('financial', 'high', $overrides, [1]));
        $this->assertSame(10, NeglectPolicy::resolve('fraud', 'high', $overrides, [1]));
        $this->assertSame(60, NeglectPolicy::resolve('financial', 'low', $overrides, [1]));
        $this->assertSame(7, NeglectPolicy::resolve('financial', 'critical', $overrides, [1]));
    }

    public function testResolveUsesClosestEntity(): void
    {
        $overrides = ['*' => [5 => ['high' => 9], 1 => ['high' => 3]]];
        $this->assertSame(9, NeglectPolicy::resolve('x', 'high', $overrides, [5, 1]));
        $this->assertSame(3, NeglectPolicy::resolve('x', 'high', $overrides, [7, 1]));
    }

    public function testRootCategoryBeatsWildcardEvenFromFartherEntity(): void
    {
        $o = ['financial' => [1 => ['high' => 5]], '*' => [5 => ['high' => 9]]];
        $this->assertSame(5, NeglectPolicy::resolve('financial', 'high', $o, [5, 1]));
        $this->assertSame(9, NeglectPolicy::resolve('fraud', 'high', $o, [5, 1]));
    }

    public function testInvalidCellInClosestEntityFallsThroughToFartherOne(): void
    {
        $o = ['financial' => [5 => ['high' => 0], 1 => ['high' => 6]], '*' => [5 => ['high' => 9]]];
        $this->assertSame(6, NeglectPolicy::resolve('financial', 'high', $o, [5, 1]));
        $o = ['financial' => [5 => ['high' => 'x']], '*' => [5 => ['high' => 9]]];
        $this->assertSame(9, NeglectPolicy::resolve('financial', 'high', $o, [5, 1]));
    }

    public function testResolveIgnoresInvalidCells(): void
    {
        $overrides = ['*' => [1 => ['high' => 0, 'medium' => 400, 'low' => 'abc']]];
        $this->assertSame(15, NeglectPolicy::resolve('x', 'high', $overrides, [1]));
        $this->assertSame(45, NeglectPolicy::resolve('x', 'medium', $overrides, [1]));
        $this->assertSame(90, NeglectPolicy::resolve('x', 'low', $overrides, [1]));
    }

    public function testValidDaysRange(): void
    {
        $this->assertSame(1, NeglectPolicy::validDays(1));
        $this->assertSame(365, NeglectPolicy::validDays('365'));
        $this->assertNull(NeglectPolicy::validDays(0));
        $this->assertNull(NeglectPolicy::validDays(366));
        $this->assertNull(NeglectPolicy::validDays('1.5'));
        $this->assertNull(NeglectPolicy::validDays([7]));
        $this->assertNull(NeglectPolicy::validDays(null));
    }
}
