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

use GlpiPlugin\Erm\GrcAccess;
use PHPUnit\Framework\TestCase;

/** The decision that gates GRC Manager data: the class must exist and its own canView() must say yes. */
final class GrcAccessTest extends TestCase
{
    public function testGrantedOnlyWhenTheClassOwnCanViewSaysYes(): void
    {
        $this->assertTrue(GrcAccess::decide(static fn() => true));
        $this->assertFalse(GrcAccess::decide(static fn() => false));
    }

    public function testMissingClassOrMethodFailsClosed(): void
    {
        $this->assertFalse(GrcAccess::decide(null));
        $this->assertFalse(GrcAccess::canRead('GlpiPlugin\\Grcmanager\\DoesNotExist'));
        $this->assertFalse(GrcAccess::canRead(\stdClass::class));
    }
}
