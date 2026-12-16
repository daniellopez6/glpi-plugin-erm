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
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Scale;

/** Explanation of a review interval: structured source plus a plain-text sentence. */
final class ReviewPolicyExplainTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ReviewPolicyConfig::resetCache();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ReviewPolicyConfig::resetCache();
    }

    /** @return array{0:int,1:string} */
    private function entity(string $name, int $parent): array
    {
        $this->loginAsSuperAdmin();
        $full = $name . bin2hex(random_bytes(3));
        $id = (new \Entity())->add(['name' => $full, 'entities_id' => $parent]);
        $this->assertGreaterThan(0, $id);
        return [$id, $full];
    }

    /** @return array<string,mixed> */
    private function riskRow(string $rootKey, string $level, int $entityId = 0): array
    {
        return ['plugin_erm_categories_id' => Category::idByKey($rootKey), 'entities_id' => $entityId,
            'residual_level' => $level, 'inherent_level' => ''];
    }

    public function testExplainReturnsStructuredDataAndText(): void
    {
        [$parent, $parentName] = $this->entity('parent', 0);
        [$child] = $this->entity('child', $parent);
        $cat = Category::idByKey('financial');
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($parent, [$cat => ['high' => 2]], null)['ok']);

        // Own entity
        $own = ReviewPolicyConfig::explain($this->riskRow('financial', 'high', $parent));
        $this->assertSame('high', $own['level']);
        $this->assertSame('financial', $own['root_key']);
        $this->assertSame(2, $own['months']);
        $this->assertSame(['type' => 'entity', 'entity_id' => $parent, 'category_id' => $cat], $own['source']);
        $this->assertStringContainsString($parentName, $own['text']);
        $this->assertStringContainsString('2', $own['text']);
        $this->assertStringContainsString(EntityConfig::categories()[$cat]['name'], $own['text']);
        $this->assertStringContainsString(Scale::levels()['high'], $own['text']);

        // Inherited from the parent entity: the source is the parent, not the risk entity
        $inherited = ReviewPolicyConfig::explain($this->riskRow('financial', 'high', $child));
        $this->assertSame(2, $inherited['months']);
        $this->assertSame('entity', $inherited['source']['type']);
        $this->assertSame($parent, $inherited['source']['entity_id']);
        $this->assertStringContainsString($parentName, $inherited['text']);

        // Starter values: nothing saved for this level
        $starter = ReviewPolicyConfig::explain($this->riskRow('financial', 'medium', $child));
        $this->assertSame('medium', $starter['level']);
        $this->assertSame('financial', $starter['root_key']);
        $this->assertSame(6, $starter['months']);
        $this->assertSame(['type' => 'default', 'entity_id' => 0, 'category_id' => 0], $starter['source']);
        $this->assertStringContainsString('6', $starter['text']);
        $this->assertStringContainsString(Scale::levels()['medium'], $starter['text']);
        $this->assertStringNotContainsString($parentName, $starter['text']);

        // The explanation never disagrees with the months used to date reviews
        foreach ([[$parent, 'high'], [$child, 'high'], [$child, 'medium'], [0, 'critical']] as [$entityId, $level]) {
            $risk = $this->riskRow('financial', $level, $entityId);
            $this->assertSame(ReviewPolicyConfig::monthsFor($risk), ReviewPolicyConfig::explain($risk)['months']);
        }
    }

    public function testExplainIsEmptyWithoutLevel(): void
    {
        $risk = $this->riskRow('financial', '');
        $explained = ReviewPolicyConfig::explain($risk);
        $this->assertNull($explained['months']);
        $this->assertSame('', $explained['text']);
        $this->assertSame('', $explained['level']);
        $this->assertNull(ReviewPolicyConfig::monthsFor($risk));
    }
}
