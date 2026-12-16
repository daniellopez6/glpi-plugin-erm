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

use GlpiPlugin\Erm\ReviewPolicy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ReviewPolicyPresetsTest extends TestCase
{
    /** Root keys of the standard taxonomy (the integration tests check this list against Category::TAXONOMY). */
    private const ROOTS = ['strategic', 'financial', 'operational', 'compliance', 'fraud', 'reputational', 'esg', 'ai'];

    public function testPresetsCoverEveryRootAndLevel(): void
    {
        foreach (ReviewPolicy::PRESET_NAMES as $name) {
            $preset = ReviewPolicy::preset($name, self::ROOTS);
            foreach (array_merge(self::ROOTS, ['*']) as $root) {
                $this->assertArrayHasKey($root, $preset, "$name has $root");
                foreach (ReviewPolicy::LEVELS as $level) {
                    $this->assertNotNull(ReviewPolicy::validMonths($preset[$root][$level] ?? null), "$name $root $level is a valid month count");
                }
            }
        }
    }

    public function testStandardIsTheStarterMatrix(): void
    {
        $preset = ReviewPolicy::preset('standard', self::ROOTS);
        foreach (self::ROOTS as $root) {
            foreach (ReviewPolicy::LEVELS as $level) {
                $this->assertSame(ReviewPolicy::defaultMonths($root, $level), $preset[$root][$level], "$root $level");
            }
        }
        $this->assertSame(ReviewPolicy::DEFAULTS['*'], $preset['*']);
    }

    public function testDemandingNeverGoesBelowOneMonth(): void
    {
        $preset = ReviewPolicy::preset('demanding', self::ROOTS);
        $this->assertSame(1, $preset['financial']['critical']);
        $this->assertSame(6, $preset['operational']['low']);
        $this->assertSame(3, $preset['financial']['medium']);
        $this->assertSame(1, $preset['operational']['critical']);
        foreach ($preset as $row) {
            foreach ($row as $months) {
                $this->assertGreaterThanOrEqual(1, $months);
            }
        }
        foreach (self::ROOTS as $root) {
            foreach (ReviewPolicy::LEVELS as $level) {
                $this->assertSame(max(1, intdiv(ReviewPolicy::defaultMonths($root, $level), 2)), $preset[$root][$level]);
            }
        }
    }

    public function testAnnualIsTwelveEverywhere(): void
    {
        foreach (ReviewPolicy::preset('annual', self::ROOTS) as $row) {
            $this->assertSame(array_fill_keys(ReviewPolicy::LEVELS, 12), $row);
        }
    }

    public function testUnknownPresetIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ReviewPolicy::preset('relaxed');
    }
}
