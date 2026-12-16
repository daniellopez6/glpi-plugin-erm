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
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Risk;
use PHPUnit\Framework\Attributes\DataProvider;

/** Review policy data access: stored matrix, inheritance through entities and bring-forward. */
final class ReviewPolicyConfigTest extends IntegrationTestCase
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

    private function entity(string $name, int $parent): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => $name . bin2hex(random_bytes(3)), 'entities_id' => $parent]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /** @return array<string,mixed> */
    private function riskRow(string $rootKey, string $level, int $entityId = 0): array
    {
        return ['plugin_erm_categories_id' => Category::idByKey($rootKey), 'entities_id' => $entityId,
            'residual_level' => $level, 'inherent_level' => ''];
    }

    private function historyCount(string $itemtype, int $id): int
    {
        return countElementsInTable('glpi_logs', ['itemtype' => $itemtype, 'items_id' => $id]);
    }

    public function testRiskGetsMonthsFromShippedDefaults(): void
    {
        $this->assertSame(3, ReviewPolicyConfig::monthsFor($this->riskRow('financial', 'high')));
        $this->assertSame(12, ReviewPolicyConfig::monthsFor($this->riskRow('operational', 'medium')));
        $this->assertSame(6, ReviewPolicyConfig::monthsFor($this->riskRow('strategic', 'critical')));
        $this->assertSame('2027-04-15', ReviewPolicyConfig::dueDateFor($this->riskRow('financial', 'high'), '2027-01-15 10:30:00'));
    }

    public function testEntityOverrideBeatsDefaultAndIsInheritedBySubEntity(): void
    {
        $parent = $this->entity('parent', 0);
        $child = $this->entity('child', $parent);
        $cat = Category::idByKey('financial');

        $res = ReviewPolicyConfig::saveMatrix($parent, [$cat => ['high' => 2]], null);
        $this->assertTrue($res['ok']);
        $this->assertSame(1, $res['changed']);

        $this->assertSame(2, ReviewPolicyConfig::monthsFor($this->riskRow('financial', 'high', $parent)));
        $this->assertSame(2, ReviewPolicyConfig::monthsFor($this->riskRow('financial', 'high', $child)));
        $this->assertSame(6, ReviewPolicyConfig::monthsFor($this->riskRow('financial', 'medium', $child)));

        // The sub-entity own value wins over the inherited one
        ReviewPolicyConfig::saveMatrix($child, [$cat => ['high' => 5]], null);
        $this->assertSame(5, ReviewPolicyConfig::monthsFor($this->riskRow('financial', 'high', $child)));
        $this->assertSame(2, ReviewPolicyConfig::monthsFor($this->riskRow('financial', 'high', $parent)));
    }

    public function testSiblingEntityIsNotAffected(): void
    {
        $a = $this->entity('a', 0);
        $b = $this->entity('b', 0);
        ReviewPolicyConfig::saveMatrix($a, [Category::idByKey('financial') => ['high' => 2]], null);
        $this->assertSame(2, ReviewPolicyConfig::monthsFor($this->riskRow('financial', 'high', $a)));
        $this->assertSame(3, ReviewPolicyConfig::monthsFor($this->riskRow('financial', 'high', $b)));
        $this->assertFalse(ReviewPolicyConfig::hasPolicy($b));
    }

    public function testNoLevelMeansNoMonths(): void
    {
        $risk = $this->riskRow('financial', '');
        $this->assertNull(ReviewPolicyConfig::monthsFor($risk));
        $this->assertNull(ReviewPolicyConfig::dueDateFor($risk, '2027-01-15'));
    }

    /** @return array<string, array{mixed}> */
    public static function invalidValues(): array
    {
        return ['zero' => [0], 'too big' => [37], 'text' => ['abc'], 'array' => [['3']], 'decimal' => [2.5]];
    }

    #[DataProvider('invalidValues')]
    public function testRejectedValuesSaveNothing(mixed $bad): void
    {
        $entity = $this->entity('invalid', 0);
        $cat = Category::idByKey('financial');
        $res = ReviewPolicyConfig::saveMatrix($entity, [$cat => ['low' => 4, 'high' => $bad]], 10);

        $this->assertFalse($res['ok']);
        $this->assertSame(0, $res['changed']);
        $this->assertSame([['code' => 'invalid_months', 'cell' => $cat . '.high']], $res['errors']);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_reviewpolicies', ['entities_id' => $entity]));
        $this->assertSame(30, ReviewPolicyConfig::eventDays($entity), 'event days were not saved either');
    }

    public function testRejectedEventDays(): void
    {
        $entity = $this->entity('days', 0);
        foreach ([0, 366] as $bad) {
            $res = ReviewPolicyConfig::saveMatrix($entity, [], $bad);
            $this->assertFalse($res['ok']);
            $this->assertSame([['code' => 'invalid_days', 'cell' => null]], $res['errors']);
        }
    }

    public function testEventDaysInheritFromTheClosestEntity(): void
    {
        $parent = $this->entity('parent', 0);
        $child = $this->entity('child', $parent);
        $this->assertSame(30, ReviewPolicyConfig::eventDays($child));
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($parent, [], 45)['ok']);
        $this->assertSame(45, ReviewPolicyConfig::eventDays($child));
        ReviewPolicyConfig::saveMatrix($child, [], 10);
        $this->assertSame(10, ReviewPolicyConfig::eventDays($child));
        ReviewPolicyConfig::saveMatrix($child, [], null);
        $this->assertSame(45, ReviewPolicyConfig::eventDays($child));
    }

    public function testSaveWritesEntityHistoryOnlyForChangedCells(): void
    {
        $entity = $this->entity('history', 0);
        $cat = Category::idByKey('financial');
        $before = $this->historyCount('Entity', $entity);

        $first = ReviewPolicyConfig::saveMatrix($entity, [$cat => ['high' => 2, 'low' => 9]], null);
        $this->assertSame(2, $first['changed']);
        $this->assertSame($before + 2, $this->historyCount('Entity', $entity));

        $second = ReviewPolicyConfig::saveMatrix($entity, [$cat => ['high' => 2, 'low' => 10]], null);
        $this->assertSame(1, $second['changed']);
        $this->assertSame($before + 3, $this->historyCount('Entity', $entity));

        // Emptying a cell makes it inherit again
        $third = ReviewPolicyConfig::saveMatrix($entity, [$cat => ['high' => '', 'low' => 10]], null);
        $this->assertSame(1, $third['changed']);
        $this->assertSame(3, ReviewPolicyConfig::monthsFor($this->riskRow('financial', 'high', $entity)));
    }

    private function riskWithReview(?string $date): int
    {
        $this->loginAsSuperAdmin();
        $input = ['name' => 'Bring forward', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId()];
        if ($date !== null) {
            $input['review_date'] = $date;
        }
        $id = (new Risk())->add($input);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    private function reviewDate(int $riskId): ?string
    {
        global $DB;
        $d = $DB->request(['SELECT' => 'review_date', 'FROM' => Risk::getTable(), 'WHERE' => ['id' => $riskId]])->current()['review_date'];
        return $d === null ? null : substr((string) $d, 0, 10);
    }

    public function testBringForwardNeverMovesLater(): void
    {
        $id = $this->riskWithReview('2027-06-30');
        $this->assertFalse(ReviewPolicyConfig::bringForward($id, '2027-08-01', 'later'));
        $this->assertFalse(ReviewPolicyConfig::bringForward($id, '2027-06-30', 'same'));
        $this->assertSame('2027-06-30', $this->reviewDate($id));

        $this->assertTrue(ReviewPolicyConfig::bringForward($id, '2027-03-01 00:00:00', 'earlier'));
        $this->assertSame('2027-03-01', $this->reviewDate($id));

        $none = $this->riskWithReview(null);
        $this->assertTrue(ReviewPolicyConfig::bringForward($none, '2027-03-01', 'no date yet'));
        $this->assertSame('2027-03-01', $this->reviewDate($none));
        $this->assertFalse(ReviewPolicyConfig::bringForward(999999999, '2027-03-01', 'missing risk'));
    }

    public function testBringForwardRejectsInvalidCandidates(): void
    {
        $id = $this->riskWithReview('2027-06-30');
        $before = $this->historyCount(Risk::class, $id);
        foreach (['', '0', 'abc', '2027-02-30'] as $bad) {
            $this->assertFalse(ReviewPolicyConfig::bringForward($id, $bad, 'bad'), "candidate '$bad'");
        }
        $this->assertSame('2027-06-30', $this->reviewDate($id));
        $this->assertSame($before, $this->historyCount(Risk::class, $id));
    }

    public function testBringForwardLogsHistory(): void
    {
        global $DB;
        $id = $this->riskWithReview('2027-06-30');
        $before = $this->historyCount(Risk::class, $id);
        ReviewPolicyConfig::bringForward($id, '2027-03-01', 'Level rose to High');
        $this->assertSame($before + 1, $this->historyCount(Risk::class, $id));
        $row = $DB->request(['FROM' => 'glpi_logs', 'WHERE' => ['itemtype' => Risk::class, 'items_id' => $id],
            'ORDER' => 'id DESC', 'LIMIT' => 1])->current();
        $this->assertStringContainsString('2027-03-01', (string) $row['new_value']);
        $this->assertStringContainsString('Level rose to High', (string) $row['new_value']);

        ReviewPolicyConfig::bringForward($id, '2028-01-01', 'later');
        $this->assertSame($before + 1, $this->historyCount(Risk::class, $id), 'no history when nothing changed');
    }

    public function testHasPolicyLooksUpTheEntityChain(): void
    {
        $parent = $this->entity('parent', 0);
        $child = $this->entity('child', $parent);
        $this->assertFalse(ReviewPolicyConfig::hasPolicy($child));
        ReviewPolicyConfig::saveMatrix($parent, [Category::idByKey('fraud') => ['low' => 12]], null);
        $this->assertTrue(ReviewPolicyConfig::hasPolicy($parent));
        $this->assertTrue(ReviewPolicyConfig::hasPolicy($child));
    }
}
