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
use GlpiPlugin\Erm\Event;
use GlpiPlugin\Erm\Event_Item;
use GlpiPlugin\Erm\ReviewPolicy;
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Risk;

/** Review policy triggers: new risk, worse level and linked loss event. */
final class ReviewPolicyTriggersTest extends IntegrationTestCase
{
    // Probability x impact pairs giving each level
    private const LOW = [1, 1];
    private const MEDIUM = [2, 3];
    private const HIGH = [4, 4];
    private const CRITICAL = [5, 5];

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

    private function today(): string
    {
        return date('Y-m-d');
    }

    /** @param array{0:int,1:int}|null $level residual probability and impact */
    private function newRisk(?array $level, array $extra = []): int
    {
        $this->loginAsSuperAdmin();
        $input = ['name' => 'Trigger risk', 'entities_id' => 0, 'plugin_erm_categories_id' => Category::idByKey('financial')] + $extra;
        if ($level !== null) {
            $input['residual_probability'] = $level[0];
            $input['residual_impact'] = $level[1];
        }
        $id = (new Risk())->add($input);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /** @return array<string,mixed> */
    private function row(int $riskId): array
    {
        global $DB;
        return $DB->request(['FROM' => Risk::getTable(), 'WHERE' => ['id' => $riskId]])->current();
    }

    private function reviewDate(int $riskId): ?string
    {
        $d = $this->row($riskId)['review_date'];
        return $d === null ? null : substr((string) $d, 0, 10);
    }

    private function setReviewDate(int $riskId, ?string $date, ?string $lastReview = null): void
    {
        global $DB;
        $DB->update(Risk::getTable(), ['review_date' => $date, 'last_review_date' => $lastReview], ['id' => $riskId]);
    }

    private function updateLevel(int $riskId, array $level): void
    {
        $risk = new Risk();
        $this->assertTrue($risk->update(['id' => $riskId, 'residual_probability' => $level[0], 'residual_impact' => $level[1]]));
    }

    private function newEvent(string $type, ?string $occurrence, int $entityId = 0): int
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $id = (new Event())->add(['name' => 'Trigger event', 'entities_id' => $entityId, 'event_type' => $type,
            'occurrence_date' => $occurrence ?? $this->today()]);
        $this->assertGreaterThan(0, $id);
        if ($occurrence === null) {
            $DB->update(Event::getTable(), ['occurrence_date' => null], ['id' => $id]);
        }
        return $id;
    }

    private function link(int $eventId, string $itemtype, int $itemId): void
    {
        $this->assertGreaterThan(0, (new Event_Item())->add(['plugin_erm_events_id' => $eventId, 'itemtype' => $itemtype, 'items_id' => $itemId]));
    }

    private function inDays(int $days): string
    {
        return ReviewPolicy::addDays($this->today(), $days);
    }

    private function historyCount(int $riskId): int
    {
        return countElementsInTable('glpi_logs', ['itemtype' => Risk::class, 'items_id' => $riskId]);
    }

    public function testTriggersWorkWithoutABrowserSession(): void
    {
        $this->loginAsSuperAdmin();
        // Keep only what a service user needs: identity, profile and entities (no interface data)
        $keep = ['glpiID', 'glpiactiveprofile', 'glpiactiveentities', 'glpiactiveentities_string', 'glpiparententities',
            'glpiactive_entity', 'glpiactive_entity_recursive', 'glpiprofiles'];
        $_SESSION = array_intersect_key($_SESSION, array_flip($keep));

        $risk = new Risk();
        $id = $risk->add(['name' => 'Service risk', 'entities_id' => 0, 'plugin_erm_categories_id' => Category::idByKey('financial'),
            'residual_probability' => self::HIGH[0], 'residual_impact' => self::HIGH[1]]);
        $this->assertGreaterThan(0, $id);
        $this->assertSame(ReviewPolicy::nextDate($this->today(), 3), $this->reviewDate($id));

        $this->setReviewDate($id, '2099-01-01');
        $event = (new Event())->add(['name' => 'Service event', 'entities_id' => 0, 'event_type' => 'loss', 'occurrence_date' => $this->today()]);
        $this->assertGreaterThan(0, $event);
        $this->link($event, Risk::class, $id);
        $this->assertSame($this->inDays(30), $this->reviewDate($id));
        $this->assertArrayNotHasKey('MESSAGE_AFTER_REDIRECT', $_SESSION);
    }

    public function testNewRiskWithoutReviewDateGetsOneFromThePolicy(): void
    {
        $id = $this->newRisk(self::HIGH);
        $this->assertSame(ReviewPolicy::nextDate($this->today(), 3), $this->reviewDate($id));
    }

    public function testNewRiskWithoutLevelGetsNoDate(): void
    {
        $id = $this->newRisk(null);
        $this->assertNull($this->reviewDate($id));
        $this->assertSame('[]', $this->messages());
    }

    public function testManualReviewDateOnCreationIsKept(): void
    {
        $id = $this->newRisk(self::HIGH, ['review_date' => '2031-05-20']);
        $this->assertSame('2031-05-20', $this->reviewDate($id));
    }

    public function testWorseningLevelBringsTheDateForward(): void
    {
        $id = $this->newRisk(self::LOW);
        $this->setReviewDate($id, '2099-01-01');
        $this->updateLevel($id, self::HIGH);
        $this->assertSame(ReviewPolicy::nextDate($this->today(), 3), $this->reviewDate($id));
    }

    public function testImprovingLevelChangesNothing(): void
    {
        global $DB;
        $id = $this->newRisk(self::HIGH);
        $this->setReviewDate($id, '2099-01-01');
        $this->updateLevel($id, self::LOW);
        $this->assertSame('2099-01-01', $this->reviewDate($id));
        foreach ($DB->request(['FROM' => 'glpi_logs', 'WHERE' => ['itemtype' => Risk::class, 'items_id' => $id]]) as $r) {
            $this->assertStringNotContainsString('brought forward', (string) $r['new_value']);
        }
    }

    public function testLevelChangeNeverMovesTheDateLater(): void
    {
        $id = $this->newRisk(self::LOW);
        $soon = $this->inDays(5);
        $this->setReviewDate($id, $soon);
        $this->updateLevel($id, self::CRITICAL);
        $this->assertSame($soon, $this->reviewDate($id), 'a date already earlier than the policy date stays');
    }

    public function testLossEventLinkedToRiskBringsReviewForward(): void
    {
        $id = $this->newRisk(self::LOW);
        $this->setReviewDate($id, '2099-01-01');
        $this->link($this->newEvent('loss', $this->today()), Risk::class, $id);
        $this->assertSame($this->inDays(30), $this->reviewDate($id));

        // The entity setting is honored
        $this->assertTrue(ReviewPolicyConfig::saveMatrix(0, [], 10)['ok']);
        $other = $this->newRisk(self::LOW);
        $this->setReviewDate($other, '2099-01-01');
        $this->link($this->newEvent('loss', $this->today()), Risk::class, $other);
        $this->assertSame($this->inDays(10), $this->reviewDate($other));
    }

    public function testNearMissAdvancesButGainDoesNot(): void
    {
        $near = $this->newRisk(self::LOW);
        $this->setReviewDate($near, '2099-01-01');
        $this->link($this->newEvent('near_miss', $this->today()), Risk::class, $near);
        $this->assertSame($this->inDays(30), $this->reviewDate($near));

        $gain = $this->newRisk(self::LOW);
        $this->setReviewDate($gain, '2099-01-01');
        $this->link($this->newEvent('gain', $this->today()), Risk::class, $gain);
        $this->assertSame('2099-01-01', $this->reviewDate($gain));
    }

    public function testEventBeforeLastReviewDoesNotAdvance(): void
    {
        $id = $this->newRisk(self::LOW);
        $this->setReviewDate($id, '2099-01-01', $this->today());
        $tenDaysAgo = (new \DateTimeImmutable($this->today()))->modify('-10 days')->format('Y-m-d');
        $this->link($this->newEvent('loss', $tenDaysAgo), Risk::class, $id);
        $this->assertSame('2099-01-01', $this->reviewDate($id));
    }

    public function testEventWithoutOccurrenceDateAdvances(): void
    {
        $id = $this->newRisk(self::LOW);
        $this->setReviewDate($id, '2099-01-01', $this->today());
        $this->link($this->newEvent('loss', null), Risk::class, $id);
        $this->assertSame($this->inDays(30), $this->reviewDate($id));
    }

    public function testEventLinkedWhileCreatingTheEventAdvances(): void
    {
        $id = $this->newRisk(self::LOW);
        $this->setReviewDate($id, '2099-01-01');
        $eventId = (new Event())->add(['name' => 'Linked at creation', 'entities_id' => 0, 'event_type' => 'loss',
            'occurrence_date' => $this->today(), '_link_itemtype' => Risk::class, '_link_items_id' => $id]);
        $this->assertGreaterThan(0, $eventId);
        $this->assertSame(1, countElementsInTable(Event_Item::getTable(), ['plugin_erm_events_id' => $eventId, 'items_id' => $id]));
        $this->assertSame($this->inDays(30), $this->reviewDate($id));
    }

    public function testEventLinkedToATicketDoesNothing(): void
    {
        $risk = $this->newRisk(self::LOW);
        $this->setReviewDate($risk, '2099-01-01');
        $ticket = (new \Ticket())->add(['name' => 'Ticket', 'content' => 'x', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $ticket);
        $this->link($this->newEvent('loss', $this->today()), \Ticket::class, $ticket);
        $this->assertSame('2099-01-01', $this->reviewDate($risk));
    }

    public function testAdvanceWritesHistoryLineWithReason(): void
    {
        global $DB;
        $id = $this->newRisk(self::LOW);
        $this->setReviewDate($id, '2099-01-01');
        $this->link($this->newEvent('loss', $this->today()), Risk::class, $id);
        $row = $DB->request(['FROM' => 'glpi_logs', 'WHERE' => ['itemtype' => Risk::class, 'items_id' => $id],
            'ORDER' => 'id DESC', 'LIMIT' => 1])->current();
        $this->assertStringContainsString($this->inDays(30), (string) $row['new_value']);
        $this->assertStringContainsString(sprintf(_n('loss or near miss linked: review within %d day', 'loss or near miss linked: review within %d days', 30, 'erm'), 30), (string) $row['new_value']);

        $this->updateLevel($id, self::CRITICAL);
        $this->setReviewDate($id, '2099-01-01');
        $this->updateLevel($id, self::LOW);
        $this->updateLevel($id, self::HIGH);
        $found = false;
        foreach ($DB->request(['FROM' => 'glpi_logs', 'WHERE' => ['itemtype' => Risk::class, 'items_id' => $id]]) as $r) {
            $found = $found || str_contains((string) $r['new_value'], __('level increased', 'erm'));
        }
        $this->assertTrue($found, 'a worse level also leaves its reason');
        $rule = ReviewPolicyConfig::explain((new Risk())->getById($id)->fields)['text'];
        $this->assertNotSame('', $rule);
        $this->assertGreaterThan(0, $this->countLines($id, __('level increased', 'erm') . ': ' . $rule), 'the history says which rule applied');
    }

    private function updateFields(int $riskId, array $fields): void
    {
        $this->assertTrue((new Risk())->update(['id' => $riskId] + $fields));
    }

    private function countLines(int $riskId, string $needle): int
    {
        global $DB;
        $n = 0;
        foreach ($DB->request(['FROM' => 'glpi_logs', 'WHERE' => ['itemtype' => Risk::class, 'items_id' => $riskId]]) as $r) {
            $n += str_contains((string) $r['new_value'], $needle) ? 1 : 0;
        }
        return $n;
    }

    public function testFirstEvaluationOfAnUnevaluatedRiskSetsTheDate(): void
    {
        $id = $this->newRisk(null);
        $this->assertNull($this->reviewDate($id));
        $this->updateLevel($id, self::HIGH);
        $this->assertSame(ReviewPolicy::nextDate($this->today(), 3), $this->reviewDate($id));
        $this->assertSame(1, $this->countLines($id, __('first evaluation', 'erm')));
    }

    public function testFirstEvaluationNeverMovesAManualEarlierDateLater(): void
    {
        $id = $this->newRisk(null, ['review_date' => $this->inDays(5)]);
        $this->updateLevel($id, self::HIGH);
        $this->assertSame($this->inDays(5), $this->reviewDate($id));
        $this->assertSame(0, $this->countLines($id, __('first evaluation', 'erm')));

        $later = $this->newRisk(null, ['review_date' => '2099-01-01']);
        $this->updateLevel($later, self::HIGH);
        $this->assertSame(ReviewPolicy::nextDate($this->today(), 3), $this->reviewDate($later), 'the earlier policy date wins');
    }

    public function testChangingOnlyTheInherentLevelWhileAResidualExistsChangesNothing(): void
    {
        $id = $this->newRisk(self::MEDIUM, ['inherent_probability' => 1, 'inherent_impact' => 1]);
        $this->setReviewDate($id, '2099-01-01');
        $this->updateFields($id, ['inherent_probability' => 5, 'inherent_impact' => 5]);
        $this->assertSame('2099-01-01', $this->reviewDate($id), 'the residual level is the effective one');
    }

    public function testClearingTheResidualFallsBackToTheInherentLevel(): void
    {
        // Worse effective level (medium -> critical) advances
        $worse = $this->newRisk(self::MEDIUM, ['inherent_probability' => 5, 'inherent_impact' => 5]);
        $this->setReviewDate($worse, '2099-01-01');
        $this->updateFields($worse, ['residual_probability' => 0, 'residual_impact' => 0]);
        $this->assertSame(ReviewPolicy::nextDate($this->today(), 3), $this->reviewDate($worse));

        // Better effective level (critical -> low) does not
        $better = $this->newRisk(self::CRITICAL, ['inherent_probability' => 1, 'inherent_impact' => 1]);
        $this->setReviewDate($better, '2099-01-01');
        $this->updateFields($better, ['residual_probability' => 0, 'residual_impact' => 0]);
        $this->assertSame('2099-01-01', $this->reviewDate($better));
    }
}
