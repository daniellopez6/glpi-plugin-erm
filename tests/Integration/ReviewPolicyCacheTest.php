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

namespace GlpiPlugin\Erm\Tests\Integration;

use GlpiPlugin\Erm\Category;
use GlpiPlugin\Erm\EntityConfig;

/** The request caches behind the review policy lookup must see entity and category changes. */
final class ReviewPolicyCacheTest extends IntegrationTestCase
{
    private function entity(int $parent): int
    {
        $id = (new \Entity())->add(['name' => 'cache' . bin2hex(random_bytes(3)), 'entities_id' => $parent]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    public function testEntityChainIsCachedAndInvalidatedWhenTheEntityChanges(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $a = $this->entity(0);
        $b = $this->entity(0);
        $child = $this->entity($a);
        $this->assertSame([$child, $a, 0], EntityConfig::entityChain($child));

        // Written behind GLPI's back: still served from the cache
        $DB->update('glpi_entities', ['entities_id' => $b], ['id' => $child]);
        $this->assertSame([$child, $a, 0], EntityConfig::entityChain($child));
        EntityConfig::resetCache();
        $this->assertSame([$child, $b, 0], EntityConfig::entityChain($child));

        // Changed through GLPI: the hook clears the cache
        $this->assertTrue((new \Entity())->update(['id' => $child, 'entities_id' => $a]));
        $this->assertSame([$child, $a, 0], EntityConfig::entityChain($child));
    }

    public function testRootKeyFollowsCategoryChanges(): void
    {
        $this->loginAsSuperAdmin();
        $this->assertSame('financial', Category::rootKeyOf(Category::idByKey('financial')));

        $root = (new Category())->add(['name' => 'Cache root', 'entities_id' => 0, 'is_recursive' => 1]);
        $this->assertGreaterThan(0, $root);
        $this->assertSame('', Category::rootKeyOf($root));
        $this->assertTrue((new Category())->update(['id' => $root, 'erm_key' => 'cachekey']));
        $this->assertSame('cachekey', Category::rootKeyOf($root));
    }
}
