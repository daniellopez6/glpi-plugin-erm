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
use GlpiPlugin\Erm\NotificationTargetRisk;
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
        Escalation::$raiser = null;
        NeglectConfig::resetCache();
    }

    private function notificationsOn(bool $on = true): void
    {
        global $CFG_GLPI;
        $CFG_GLPI['use_notifications'] = $on ? 1 : 0;
        $CFG_GLPI['notifications_mailing'] = $on ? 1 : 0;
        // Installed inactive on purpose: the administrator enables it
        $this->escalationNotification($on);
    }

    private function escalationNotification(bool $active): void
    {
        global $DB;
        $where = ['itemtype' => Risk::class, 'event' => NotificationTargetRisk::EVENT_ESCALATION];
        $DB->update('glpi_notifications', ['is_active' => $active ? 1 : 0], $where);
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

    public function testNotificationIsInstalledInactive(): void
    {
        $this->assertSame(1, countElementsInTable('glpi_notifications', ['itemtype' => Risk::class,
            'event' => NotificationTargetRisk::EVENT_ESCALATION, 'is_active' => 0]));
    }

    public function testInactiveEscalationNotificationSendsAndRecordsNothing(): void
    {
        $this->notificationsOn();
        $this->escalationNotification(false);
        $id = $this->risk(50, ['users_id' => $this->user('owner')]);
        $this->loginAsSuperAdmin();
        $this->assertSame(0, Escalation::run($this->today(), false)['sent']);
        $this->assertSame(0, $this->rows($id));
        $this->assertSame(0, countElementsInTable('glpi_logs', ['itemtype' => Risk::class, 'items_id' => $id]));
    }

    public function testPlanWithoutTheSystemFlagAndNoSessionReturnsNothingAndWithItSeesEveryRisk(): void
    {
        $id = $this->risk(50, ['users_id' => $this->user('owner')]);
        $_SESSION = [];
        $this->assertSame([], Escalation::plan($this->today()));
        $this->assertSame([], Escalation::run($this->today(), true)['plan']);
        $this->assertCount(1, array_filter(Escalation::plan($this->today(), null, true), fn($n) => $n['risk_id'] === $id));
    }

    public function testSystemFlagOffFromTheCronFormStaysWithinTheRightsOfTheUser(): void
    {
        $mine = $this->user('owner');
        $visible = $this->risk(50, ['users_id' => $mine]);
        $hidden = $this->risk(50, ['users_id' => $this->user('owner')]);
        $this->loginAs($mine);
        $ids = array_column(Escalation::plan($this->today()), 'risk_id');
        $this->assertContains($visible, $ids);
        $this->assertNotContains($hidden, $ids);
    }

    public function testCommitteeNeverFallsBackToSuperAdminAccounts(): void
    {
        global $DB;
        // Only a Super-Admin service account holds the accept right in this entity tree
        $entity = $this->entity();
        $service = $this->createUser('manager');
        $DB->update('glpi_profiles_users', ['profiles_id' => 4, 'entities_id' => $entity, 'is_recursive' => 1], ['users_id' => $service]);
        $DB->update('glpi_profilerights', ['rights' => 0], ['name' => Rights::ACCEPT, 'NOT' => ['profiles_id' => 4]]);
        $this->assertContains($service, Rights::acceptorsOf($entity), 'the general rule still has its fallback');
        $this->assertNotContains($service, Rights::acceptorsOf($entity, 0, false));

        $owner = $this->user('owner');
        $id = $this->risk(150, ['users_id' => $owner, 'entities_id' => $entity]);
        $low = $this->risk(100, ['users_id' => $owner, 'entities_id' => $entity]);
        $this->loginAsSuperAdmin();
        $level3 = $this->planOf($id)[0];
        $this->assertSame(3, $level3['level']);
        $this->assertNotContains($service, $level3['recipients']);
        // Nobody from the Committee: the owner still gets the notice (level 2 audience)
        $this->assertSame([$owner], $level3['recipients']);
        $this->assertNotContains($service, $this->planOf($low)[0]['recipients']);
    }

    private function entity(): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => 'esc' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    public function testLevelTwoLeavesOutGroupMemberSupervisorAndCommitteeWithoutReadRight(): void
    {
        global $DB;
        $owner = $this->user('owner');
        $blindMember = $this->user('treatment');
        $seeingMember = $this->user('owner');
        $blindSupervisor = $this->user('treatment');
        $blindCommittee = $this->user('committee');
        $seeingCommittee = $this->user('committee');
        // Profile "treatment": no right on risks. The second committee user keeps it through another profile.
        $DB->update('glpi_profilerights', ['rights' => 0], ['profiles_id' => $this->roleProfile('treatment'), 'name' => Rights::RISK]);
        $DB->update('glpi_profiles_users', ['profiles_id' => $this->roleProfile('audit')], ['users_id' => $seeingCommittee]);
        $DB->update('glpi_profilerights', ['rights' => 0], ['profiles_id' => $this->roleProfile('committee'), 'name' => Rights::RISK]);
        // The remaining committee user can no longer accept either with the audit profile: give the right back there
        $DB->update('glpi_profilerights', ['rights' => UPDATE], ['profiles_id' => $this->roleProfile('audit'), 'name' => Rights::ACCEPT]);

        $group = $this->createGroup([$blindMember, $seeingMember]);
        $withGroup = $this->risk(100, ['users_id' => $owner, 'groups_id' => $group]);
        $DB->update('glpi_users', ['users_id_supervisor' => $blindSupervisor], ['id' => $owner]);
        $withSupervisor = $this->risk(100, ['users_id' => $owner]);
        $this->loginAsSuperAdmin();

        $this->assertSame([$owner, $seeingMember], $this->planOf($withGroup)[0]['recipients']);
        $fallback = $this->planOf($withSupervisor)[0]['recipients'];
        $this->assertNotContains($blindSupervisor, $fallback);
        $this->assertNotContains($blindCommittee, $fallback);
        $this->assertContains($seeingCommittee, $fallback);
        $this->assertSame($owner, $fallback[0]);
    }

    public function testAReasonThatEndsWithTheRiskStillOpenStopsTheNotices(): void
    {
        $this->notificationsOn();
        $id = $this->risk(1, ['users_id' => $this->user('owner'), 'review_date' => $this->ago(60)]);
        $this->loginAsSuperAdmin();
        $this->assertSame(1, Escalation::run($this->today(), false)['sent'] > 0 ? 1 : 0);
        $this->assertSame(1, $this->rows($id));
        global $DB;
        $DB->update('glpi_plugin_erm_risks', ['review_date' => date('Y-m-d', strtotime('+90 days'))], ['id' => $id]);
        $this->assertSame([], $this->planOf($id, date('Y-m-d', strtotime('+8 days'))));
        $this->assertSame([], $this->planOf($id, date('Y-m-d', strtotime('+30 days'))));
    }

    public function testOneFailingRiskDoesNotBlockTheOthers(): void
    {
        $this->notificationsOn();
        $owner = $this->user('owner');
        $bad = $this->risk(50, ['users_id' => $owner]);
        $good = $this->risk(50, ['users_id' => $owner]);
        Escalation::$raiser = function (Risk $risk) use ($bad): bool {
            if ($risk->getID() === $bad) {
                throw new \RuntimeException('boom');
            }
            return true;
        };
        $this->loginAsSuperAdmin();
        Escalation::run($this->today(), false);
        $this->assertSame(0, $this->rows($bad));
        $this->assertSame(1, $this->rows($good));
        Escalation::$raiser = null;
        Escalation::run($this->today(), false);
        $this->assertSame(1, $this->rows($bad), 'the failed one is retried next run');
    }

    public function testAsOwnerRestoresTheSessionAndTheLanguage(): void
    {
        global $DB, $TRANSLATE;
        $owner = $this->user('owner');
        $DB->update('glpi_users', ['language' => 'pt_BR'], ['id' => $owner]);
        $this->loginAsSuperAdmin();
        \Session::loadLanguage('en_GB');
        $_SESSION['glpilanguage'] = 'en_GB';
        $_SESSION['erm_marker'] = ['x' => 1];
        $before = $_SESSION;
        $text = __('Risk owner', 'erm');
        $translator = $TRANSLATE;
        $locale = \Locale::getDefault();

        $inside = Notifier::asOwner($owner, fn() => [__('Risk owner', 'erm'), \Session::getLoginUserID()]);
        $this->assertSame($owner, $inside[1]);
        $this->assertNotSame($text, $inside[0], 'inside, the owner language');
        $this->assertSame($before, $_SESSION);
        $this->assertSame($text, __('Risk owner', 'erm'));
        $this->assertSame($translator, $TRANSLATE);
        $this->assertSame($locale, \Locale::getDefault());

        $this->assertNull(Notifier::asOwner($owner, function () {
            throw new \RuntimeException('boom');
        }));
        $this->assertSame($before, $_SESSION, 'restored after an exception too');
        $this->assertSame($text, __('Risk owner', 'erm'));
    }

    public function testPlanQueryCountDoesNotGrowWithTheNumberOfRisks(): void
    {
        global $DB;
        $owner = $this->user('owner');
        $member = $this->user('owner');
        $group = $this->createGroup([$member]);
        $this->loginAsSuperAdmin();
        $selects = function () use ($DB): int {
            $n = 0;
            foreach ($DB->doQuery("SHOW SESSION STATUS WHERE Variable_name IN ('Com_select', 'Com_stmt_execute')") as $row) {
                $n += (int) $row['Value'];
            }
            return $n;
        };
        $make = function (int $count) use ($owner, $group): void {
            for ($i = 0; $i < $count; $i++) {
                $this->risk(100, ['users_id' => $owner, 'groups_id' => $group, 'review_date' => $this->ago(150)]);
            }
        };
        $make(5);
        Escalation::plan($this->today());
        $before = $selects();
        $five = Escalation::plan($this->today());
        $withFive = $selects() - $before - 1;
        $make(15);
        $before = $selects();
        $twenty = Escalation::plan($this->today());
        $withTwenty = $selects() - $before - 1;
        $this->assertSame(count($five) + 30, count($twenty));
        $this->assertSame($withFive, $withTwenty, 'same queries for 20 risks as for 5');
    }
}
