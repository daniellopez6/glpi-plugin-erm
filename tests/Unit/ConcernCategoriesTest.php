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

use GlpiPlugin\Erm\ConcernCategories;
use PHPUnit\Framework\TestCase;

/** Which categories the "Report a concern" form offers, depending on GRC Manager. */
final class ConcernCategoriesTest extends TestCase
{
    public function testWithoutGrcEveryCategoryIncludingInformationSecurityIsOffered(): void
    {
        $keys = ConcernCategories::allowedKeys(false);
        $this->assertContains('operational.technology', $keys);
        $this->assertContains('strategic', $keys);
        $this->assertContains('ai', $keys);
        $this->assertContains('operational.continuity', $keys);
    }

    public function testWithGrcInformationSecurityIsLeftOut(): void
    {
        $with = ConcernCategories::allowedKeys(true);
        $this->assertNotContains('operational.technology', $with);
        $this->assertSame(['operational.technology'], array_values(array_diff(ConcernCategories::allowedKeys(false), $with)));
    }

    public function testOffersRootsAndOperationalChildrenOnly(): void
    {
        foreach (ConcernCategories::allowedKeys(false) as $key) {
            $this->assertTrue(!str_contains($key, '.') || str_starts_with($key, 'operational.'), $key);
        }
    }

    public function testSanitizeKeepsAllowedAndEmptiesTheRest(): void
    {
        $this->assertSame('fraud', ConcernCategories::sanitize('fraud', false));
        $this->assertSame('operational.technology', ConcernCategories::sanitize('operational.technology', false));
        $this->assertSame('', ConcernCategories::sanitize('operational.technology', true));
        $this->assertSame('', ConcernCategories::sanitize('nonsense', false));
        $this->assertSame('', ConcernCategories::sanitize('', true));
        $this->assertSame('', ConcernCategories::sanitize('fraud.internal', false));
    }

    public function testHintOnlyWhenGrcActiveAndUserHasTheRight(): void
    {
        $url = '/plugins/grcmanager/front/reportedrisk.mine.php';
        $this->assertSame($url, ConcernCategories::hintUrl(true, true, $url));
        $this->assertNull(ConcernCategories::hintUrl(true, false, $url));
        $this->assertNull(ConcernCategories::hintUrl(false, true, $url));
        $this->assertNull(ConcernCategories::hintUrl(true, true, null));
        $this->assertNull(ConcernCategories::hintUrl(true, true, ''));
    }
}
