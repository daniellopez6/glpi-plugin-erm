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
use GlpiPlugin\Erm\Dashboard;
use GlpiPlugin\Erm\MethodChecks;
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Risk;

/** Quality warning for review dates further away than the policy: only after a policy was saved. */
final class ReviewPolicyQualityTest extends IntegrationTestCase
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

    private function entity(): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => 'quality' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /** @return array<string,mixed> complete risk row (no other quality issue) with a high level and the given review date */
    private function riskFar(int $entityId, string $reviewDate): array
    {
        global $DB;
        $id = (new Risk())->add([
            'name' => 'Failure of the core provider that stops collections', 'entities_id' => $entityId,
            'plugin_erm_categories_id' => Category::idByKey('financial'),
            'causes' => 'Single provider', 'consequences' => 'Loss of income', 'users_id' => \Session::getLoginUserID(),
            'inherent_probability' => 4, 'inherent_impact' => 4, 'residual_probability' => 4, 'residual_impact' => 4,
        ]);
        $this->assertGreaterThan(0, $id);
        $DB->update(Risk::getTable(), ['review_date' => $reviewDate . ' 00:00:00'], ['id' => $id]);
        return $DB->request(['FROM' => Risk::getTable(), 'WHERE' => ['id' => $id]])->current();
    }

    public function testNoWarningWhileTheEntityHasNeverSavedAPolicy(): void
    {
        $entity = $this->entity();
        $row = $this->riskFar($entity, date('Y-m-d', strtotime('+3 years')));
        $this->assertFalse(ReviewPolicyConfig::hasPolicy($entity));
        $this->assertSame([], Dashboard::qualityIssues([$row]));
    }

    public function testWarningAppearsAfterSavingAPolicyForRisksBeyondIt(): void
    {
        $entity = $this->entity();
        $far = $this->riskFar($entity, date('Y-m-d', strtotime('+3 years')));
        $near = $this->riskFar($entity, date('Y-m-d', strtotime('+1 month')));

        $res = ReviewPolicyConfig::saveMatrix($entity, [Category::idByKey('financial') => ['high' => 6]], null);
        $this->assertTrue($res['ok']);
        ReviewPolicyConfig::resetCache();

        $this->assertTrue(ReviewPolicyConfig::hasPolicy($entity));
        $this->assertContains((int) $far['id'], Dashboard::qualityIssues([$far, $near]));
        $this->assertNotContains((int) $near['id'], Dashboard::qualityIssues([$near]));

        $unlevelled = array_merge($far, ['inherent_level' => '', 'residual_level' => '',
            'inherent_score' => 0, 'residual_score' => 0]);
        $months = ReviewPolicyConfig::monthsFor($unlevelled);
        $this->assertNotContains('review_beyond_policy', MethodChecks::check($unlevelled, 0, '', date('Y-m-d'), $months));
    }
}
