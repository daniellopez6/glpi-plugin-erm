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

use GlpiPlugin\Erm\ControlFeed;
use PHPUnit\Framework\TestCase;

final class ControlFeedTest extends TestCase
{
    /** Finding 1 of the security review: controls the viewer cannot see must not reach the risk form. */
    public function testRestrictToVisibleKeepsOnlyVisibleControls(): void
    {
        $controls = [10 => [1 => true, 2 => true], 11 => [2 => true], 12 => [3 => true]];
        $this->assertSame(
            [10 => [1 => true], 12 => [3 => true]],
            ControlFeed::restrictToVisible($controls, [1, 3])
        );
    }

    public function testRestrictToVisibleWithNothingVisibleReturnsNothing(): void
    {
        $this->assertSame([], ControlFeed::restrictToVisible([10 => [1 => true]], []));
        $this->assertSame([], ControlFeed::restrictToVisible([], [1, 2]));
    }
}
