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

use GlpiPlugin\Erm\Escalation;
use GlpiPlugin\Erm\NeglectConfig;
use GlpiPlugin\Erm\Notifier;
use GlpiPlugin\Erm\Risk;
use GlpiPlugin\Erm\Rights;

/** Escalation of neglected risks: plan, dry run, real run, recipients and rights. */
final class EscalationTest extends IntegrationTestCase
{
    /** @var array<string,mixed> */
    private array $cfg = [];

    protected function setUp(): void
    {
        global $CFG_GLPI;
        foreach (['use_notifications', 'notifications_mailing'] as $name) {
            $this->cfg[$name] = $CFG_GLPI[$name] ?? 0;
        }
        parent::setUp();
        NeglectConfig::resetCache();
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;
        parent::tearDown();
        foreach ($this->cfg as $name => $value) {
            $CFG_GLPI[$name] = $value;
        }
        NeglectConfig::resetCache();
    }

    private function notificationsOn(bool $on = true): void
    {
        global $CFG_GLPI;
        $CFG_GLPI['use_notifications'] = $on ? 1 : 0;
        $CFG_GLPI['notifications_mailing'] = $on ? 1 : 0;
    }

    private function user(string $role): int
    {
        global $DB;
        $uid = $this->createUser($role);
        $DB->insert('glpi_useremails', ['users_id' => $uid, 'email' => "u$uid@example.com", 'is_default' => 1]);
        return $uid;
    }

    private function today(): string
    {
        return date('Y-m-d');
    }

    private function ago(int $days): string
    {
        return date('Y-m-d', strtotime("-$days days"));
    }

    /** Raw insert: medium risk (deadline 45 days) stuck in its status since $stalledDays days. */
    private function risk(int $stalledDays, array $o = []): int
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks', $o + [
            'name' => 'esc-' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'is_deleted' => 0,
            'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => 0, 'status' => 'identified',
            'residual_level' => 'medium', 'inherent_level' => 'medium', 'date_creation' => $this->ago($stalledDays) . ' 00:00:00',
        ]);
        return (int) $DB->insertId();
    }

    /** @return list<array<string,mixed>> */
    private function planOf(int $riskId, ?string $today = null): array
    {
        return array_values(array_filter(Escalation::plan($today ?? $this->today()), fn($n) => $n['risk_id'] === $riskId));
    }

    private function rows(int $riskId): int
    {
        return countElementsInTable('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => $riskId]);
    }

    private function footprint(): array
    {
        return [countElementsInTable('glpi_plugin_erm_escalations'), countElementsInTable('glpi_queuednotifications'),
                countElementsInTable('glpi_logs')];
    }

    public function testDryRunSendsAndWritesNothing(): void
    {
        $this->notificationsOn();
        $owner = $this->user('owner');
        $id = $this->risk(50, ['users_id' => $owner]);
        $this->loginAsSuperAdmin();
        $before = $this->footprint();
        $result = Escalation::run($this->today());
        $this->assertArrayNotHasKey('sent', $result);
        $this->assertSame($before, $this->footprint());
        $mine = array_values(array_filter($result['plan'], fn($n) => $n['risk_id'] === $id));
        $this->assertSame([['risk_id' => $id, 'level' => 1, 'reason' => 'stalled_state', 'days' => 50, 'recipients' => [$owner]]], $mine);
    }

    public function testRealRunWritesOneRowPerNoticeAndAHistoryLineThenNothingTheSameDay(): void
    {
        $this->notificationsOn();
        $owner = $this->user('owner');
        $id = $this->risk(50, ['users_id' => $owner, 'review_date' => $this->ago(60)]);
        $this->loginAsSuperAdmin();
        $queued = countElementsInTable('glpi_queuednotifications');

        $result = Escalation::run($this->today(), false);
        $this->assertGreaterThanOrEqual(2, $result['sent']);
        $this->assertSame(2, $this->rows($id), 'stalled_state and overdue_review');
        $this->assertGreaterThan($queued, countElementsInTable('glpi_queuednotifications'));
        $row = getAllDataFromTable('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => $id, 'reason' => 'stalled_state']);
        $row = reset($row);
        $this->assertSame([1, [$owner]], [(int) $row['level'], json_decode($row['recipients'], true)]);
        $this->assertSame(2, countElementsInTable('glpi_logs', ['itemtype' => Risk::class, 'items_id' => $id,
            'linked_action' => \Log::HISTORY_LOG_SIMPLE_MESSAGE, 'id_search_option' => 0]));

        $after = $this->footprint();
        $second = Escalation::run($this->today(), false);
        $this->assertSame([], array_values(array_filter($second['plan'], fn($n) => $n['risk_id'] === $id)));
        $this->assertSame($after, $this->footprint());
        $this->assertSame(2, $this->rows($id));
    }

    public function testClosedAndAcceptedRisksProduceNothing(): void
    {
        $owner = $this->user('owner');
        $closed = $this->risk(500, ['users_id' => $owner, 'status' => 'closed']);
        $accepted = $this->risk(500, ['users_id' => $owner, 'status' => 'accepted']);
        $this->loginAsSuperAdmin();
        $this->assertSame([], $this->planOf($closed));
        $this->assertSame([], $this->planOf($accepted));
    }

    public function testLevelTwoCallsTheOwnerPlusGroupMembersElseSupervisorElseCommittee(): void
    {
        global $DB;
        $owner = $this->user('owner');
        $member = $this->user('owner');
        $supervisor = $this->user('manager');
        $committee = $this->user('committee');
        $group = $this->createGroup([$member]);
        $DB->update('glpi_users', ['users_id_supervisor' => $supervisor], ['id' => $owner]);
        $withGroup = $this->risk(100, ['users_id' => $owner, 'groups_id' => $group]);
        $withSupervisor = $this->risk(100, ['users_id' => $owner]);
        $noSupervisor = $this->risk(100, ['users_id' => $member]);
        $this->loginAsSuperAdmin();
        $this->assertSame([$owner, $member], $this->planOf($withGroup)[0]['recipients']);
        $this->assertSame([$owner, $supervisor], $this->planOf($withSupervisor)[0]['recipients']);
        $fallback = $this->planOf($noSupervisor)[0]['recipients'];
        $this->assertSame($member, $fallback[0]);
        $this->assertContains($committee, $fallback);
        $this->assertSame(2, $this->planOf($withGroup)[0]['level']);
    }

    public function testLevelThreeGoesToTheCommittee(): void
    {
        $owner = $this->user('owner');
        $committee = $this->user('committee');
        $id = $this->risk(150, ['users_id' => $owner]);
        $this->loginAsSuperAdmin();
        $notice = $this->planOf($id)[0];
        $this->assertSame(3, $notice['level']);
        $this->assertContains($committee, $notice['recipients']);
        $this->assertNotContains($owner, $notice['recipients']);
    }

    public function testUserWithoutReadRightOnTheRiskIsNeverARecipient(): void
    {
        global $DB;
        $blind = $this->user('treatment');
        $DB->update('glpi_profilerights', ['rights' => 0], ['profiles_id' => $this->roleProfile('treatment'), 'name' => Rights::RISK]);
        $committee = $this->user('committee');
        $id = $this->risk(50, ['users_id' => $blind]);
        $this->loginAsSuperAdmin();
        $recipients = $this->planOf($id)[0]['recipients'];
        $this->assertNotContains($blind, $recipients);
        $this->assertContains($committee, $recipients, 'nobody left at level 1: the Committee is told');
    }

    public function testPlanOnlyShowsRisksTheCurrentUserCanSee(): void
    {
        $mine = $this->user('owner');
        $other = $this->user('owner');
        $visible = $this->risk(50, ['users_id' => $mine]);
        $hidden = $this->risk(50, ['users_id' => $other]);
        $this->loginAs($mine);
        $ids = array_column(Escalation::plan($this->today()), 'risk_id');
        $this->assertContains($visible, $ids);
        $this->assertNotContains($hidden, $ids);
    }

    public function testReasonThatDisappearsBetweenRunsGivesNoMoreNotices(): void
    {
        $this->notificationsOn();
        $owner = $this->user('owner');
        $id = $this->risk(50, ['users_id' => $owner]);
        $this->loginAsSuperAdmin();
        Escalation::run($this->today(), false);
        $this->assertSame(1, $this->rows($id));
        global $DB;
        $DB->update('glpi_plugin_erm_risks', ['status' => 'closed'], ['id' => $id]);
        $this->assertSame([], $this->planOf($id, date('Y-m-d', strtotime('+30 days'))));
    }

    public function testRepeatsAfterSevenDays(): void
    {
        $this->notificationsOn();
        $owner = $this->user('owner');
        $id = $this->risk(50, ['users_id' => $owner]);
        $this->loginAsSuperAdmin();
        Escalation::run($this->today(), false);
        $this->assertSame([], $this->planOf($id, date('Y-m-d', strtotime('+6 days'))));
        $this->assertCount(1, $this->planOf($id, date('Y-m-d', strtotime('+7 days'))));
    }

    public function testNotificationsDisabledSendsNothingAndDoesNotFail(): void
    {
        $this->notificationsOn(false);
        $owner = $this->user('owner');
        $id = $this->risk(50, ['users_id' => $owner]);
        $this->loginAsSuperAdmin();
        $queued = countElementsInTable('glpi_queuednotifications');
        $result = Escalation::run($this->today(), false);
        $this->assertSame(0, $result['sent']);
        $this->assertSame(0, $this->rows($id));
        $this->assertSame($queued, countElementsInTable('glpi_queuednotifications'));
    }

    public function testCronRunsWithoutUserInTheOwnerSessionAndRestoresIt(): void
    {
        $this->notificationsOn();
        $owner = $this->user('owner');
        $id = $this->risk(50, ['users_id' => $owner]);
        $_SESSION = [];
        $task = new class {
            public int $volume = 0;
            public function addVolume($n): void
            {
                $this->volume += $n;
            }
        };
        $this->assertSame(1, Notifier::cronErmescalate($task));
        $this->assertGreaterThanOrEqual(1, $task->volume);
        $this->assertSame(1, $this->rows($id));
        $this->assertArrayNotHasKey('glpiID', $_SESSION, 'the owner session does not leak');
        $this->assertSame(0, Notifier::cronErmescalate($task), 'second run the same day sends nothing new');
    }

    public function testRiskWithNoOwnerNoLevelNoHistoryDoesNotBreakThePlan(): void
    {
        $committee = $this->user('committee');
        $id = $this->risk(200, ['residual_level' => '', 'inherent_level' => '']);
        $this->loginAsSuperAdmin();
        $notice = $this->planOf($id)[0];
        $this->assertSame(3, $notice['level']);
        $this->assertContains($committee, $notice['recipients']);
    }

    public function testInstallRegistersTheCronAndTheEscalationNotification(): void
    {
        $this->assertSame(1, countElementsInTable('glpi_crontasks', ['itemtype' => Notifier::class, 'name' => 'ermescalate']));
        $this->assertSame(1, countElementsInTable('glpi_notifications', ['itemtype' => Risk::class, 'event' => \GlpiPlugin\Erm\NotificationTargetRisk::EVENT_ESCALATION]));
        $this->assertSame(['description' => __('Escalation of corporate risks that are not being treated', 'erm')], Notifier::cronInfo('ermescalate'));
    }
}
