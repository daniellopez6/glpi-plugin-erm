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

use GlpiPlugin\Erm\ActionExecution;

/** Batch loading of the work linked to actions from tickets and project tasks. */
final class ActionExecutionLoadTest extends IntegrationTestCase
{
    use ActionWorkFixtures;

    private const NOW = '2026-12-17 10:00:00';

    /** @return array<string,mixed> */
    private function exec(int $actionId): array
    {
        $r = ActionExecution::forActions([$actionId], self::NOW);
        $this->assertArrayHasKey($actionId, $r);
        return $r[$actionId];
    }

    /** Ticket assigned to somebody, so that "unassigned" does not interfere. */
    private function assignedTicket(array $fields = []): int
    {
        global $DB;
        $id = $this->newTicket($fields);
        $DB->insert('glpi_tickets_users', ['tickets_id' => $id, 'users_id' => 2, 'type' => 2]);
        return $id;
    }

    public function testConstantQueriesForOneAndFiftyActions(): void
    {
        ['action' => $first] = $this->newRiskWithAction();
        $this->linkRaw($first, \Ticket::class, $this->newTicket(['status' => 2]));
        $this->linkRaw($first, \ProjectTask::class, $this->newProjectTask());
        ActionExecution::forActions([$first], self::NOW);
        $one = ActionExecution::lastQueryCount();

        $ids = [];
        for ($i = 0; $i < 50; $i++) {
            ['action' => $a] = $this->newRiskWithAction();
            $ids[] = $a;
            if ($i % 2 === 0) {
                $this->linkRaw($a, \Ticket::class, $this->newTicket(['status' => 1 + ($i % 3)]));
            }
            if ($i % 3 !== 1) {
                $this->linkRaw($a, \ProjectTask::class, $this->newProjectTask());
            }
        }
        $result = ActionExecution::forActions($ids, self::NOW);
        $this->assertCount(50, $result);
        $fifty = ActionExecution::lastQueryCount();
        $this->assertSame($one, $fifty);
        $this->assertLessThanOrEqual(5, $fifty);
        $this->assertGreaterThan(0, $one);

        $this->assertSame([], ActionExecution::forActions([], self::NOW));
        $this->assertSame(0, ActionExecution::lastQueryCount());
        $this->assertSame([], ActionExecution::loadLinks([], self::NOW));
        $this->assertSame(0, ActionExecution::lastQueryCount());
    }

    public function testLoadLinksShapeAndEmptyLists(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        ['action' => $empty] = $this->newRiskWithAction();
        $t = $this->assignedTicket(['status' => 2, 'time_to_resolve' => '2027-01-01 00:00:00']);
        $link = $this->linkRaw($a, \Ticket::class, $t);
        $links = ActionExecution::loadLinks([$a, $empty], self::NOW);
        $this->assertSame([], $links[$empty]);
        $this->assertCount(1, $links[$a]);
        $l = $links[$a][0];
        $this->assertSame($link, $l['id']);
        $this->assertSame(\Ticket::class, $l['itemtype']);
        $this->assertSame($t, $l['items_id']);
        $this->assertSame('started', $l['state']);
        $this->assertSame('2027-01-01 00:00:00', $l['due']);
        $this->assertFalse($l['unassigned']);
    }

    public function testNonexistentActionIsOmitted(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $r = ActionExecution::forActions([$a, 999999999], self::NOW);
        $this->assertSame([$a], array_keys($r));
    }

    public function testTrashAndRestoreTicket(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $t = $this->assignedTicket(['status' => 2]);
        $this->linkRaw($a, \Ticket::class, $t);
        $this->assertSame('in_progress', $this->exec($a)['status']);

        $this->assertTrue((new \Ticket())->delete(['id' => $t]));
        $r = $this->exec($a);
        $this->assertSame('no_work', $r['status']);
        $this->assertContains('work_removed', $r['flags']);
        $this->assertSame(1, $r['counts']['removed']);

        $this->assertTrue((new \Ticket())->restore(['id' => $t]));
        $r = $this->exec($a);
        $this->assertSame('in_progress', $r['status']);
        $this->assertSame(0, $r['counts']['removed']);
    }

    public function testReopenedTicketLeavesDone(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $t = $this->assignedTicket(['status' => 5, 'solvedate' => '2026-12-10 09:00:00']);
        $this->linkRaw($a, \Ticket::class, $t);
        $this->assertSame('done', $this->exec($a)['status']);

        $this->assertTrue((new \Ticket())->update(['id' => $t, 'status' => 2]));
        $this->assertSame('in_progress', $this->exec($a)['status']);
        $this->assertSame('planned', \GlpiPlugin\Erm\Action::getById($a)->fields['status']);
    }

    public function testMissingTarget(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $this->linkRaw($a, \Ticket::class, 987654321);
        $r = $this->exec($a);
        $this->assertSame(1, $r['counts']['removed']);
        $this->assertSame(1, $r['counts']['total']);
        $this->assertContains('work_removed', $r['flags']);
        $this->assertSame('no_work', $r['status']);
    }

    public function testWaitingTicketUsesStoredTimeToResolve(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $this->linkRaw($a, \Ticket::class, $this->assignedTicket(['status' => 4, 'time_to_resolve' => '2026-12-01 00:00:00']));
        $r = $this->exec($a);
        $this->assertSame('delayed', $r['status']);
        $this->assertSame(1, $r['counts']['overdue']);
    }

    public function testUnassignedPendingTicket(): void
    {
        global $DB;
        ['action' => $a] = $this->newRiskWithAction();
        $t = $this->newTicket(['status' => 1]);
        $this->linkRaw($a, \Ticket::class, $t);
        $this->assertSame(1, $this->exec($a)['counts']['unassigned']);

        $DB->insert('glpi_groups_tickets', ['tickets_id' => $t, 'groups_id' => $this->createGroup([]), 'type' => 2]);
        $this->assertSame(0, $this->exec($a)['counts']['unassigned']);
    }

    public function testRequesterOnlyDoesNotCountAsAssigned(): void
    {
        global $DB;
        ['action' => $a] = $this->newRiskWithAction();
        $t = $this->newTicket(['status' => 2]);
        $DB->insert('glpi_tickets_users', ['tickets_id' => $t, 'users_id' => 2, 'type' => 1]);
        $this->linkRaw($a, \Ticket::class, $t);
        $this->assertSame(1, $this->exec($a)['counts']['unassigned']);
    }

    public function testFinishedStateTaskWithoutEndDate(): void
    {
        global $DB;
        $state = (int) (new \ProjectState())->add(['name' => 'Finished ' . bin2hex(random_bytes(3)), 'is_finished' => 1]);
        $this->assertGreaterThan(0, $state);
        $task = $this->newProjectTask(['projectstates_id' => $state, 'percent_done' => 50]);
        $DB->update('glpi_projecttasks', ['real_end_date' => null], ['id' => $task]);
        ['action' => $a] = $this->newRiskWithAction();
        $this->linkRaw($a, \ProjectTask::class, $task);
        $r = $this->exec($a);
        $this->assertSame('done', $r['status']);
        $this->assertSame(1, $r['counts']['closed']);
        $this->assertContains('close_date_unknown', $r['flags']);
    }

    public function testTaskStartedByPercentAndTemplateFields(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $this->linkRaw($a, \ProjectTask::class, $this->newProjectTask(['percent_done' => 30, 'plan_end_date' => '2026-12-01 00:00:00']));
        $r = $this->exec($a);
        $this->assertSame('delayed', $r['status']);
        $this->assertSame(1, $r['counts']['started']);
    }

    public function testSameTicketInTwoActionsIsEvaluatedSeparately(): void
    {
        ['action' => $a] = $this->newRiskWithAction(['status' => 'done']);
        ['action' => $b] = $this->newRiskWithAction(['status' => 'planned']);
        $t = $this->assignedTicket(['status' => 5, 'solvedate' => '2026-12-10 09:00:00']);
        $this->linkRaw($a, \Ticket::class, $t);
        $this->linkRaw($b, \Ticket::class, $t);
        $r = ActionExecution::forActions([$a, $b], self::NOW);
        $this->assertSame('done', $r[$a]['status']);
        $this->assertSame([], $r[$a]['flags']);
        $this->assertSame(['work_done_not_declared'], $r[$b]['flags']);
    }

    public function testComputedWithDataTheUserCannotSee(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        // The user will only reach this child entity; the work lives in the root entity
        $child = (int) (new \Entity())->add(['name' => 'it-child', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $child);
        ['action' => $a] = $this->newRiskWithAction();
        $t = $this->newTicket(['status' => 2, 'time_to_resolve' => '2026-12-01 00:00:00']);
        $task = $this->newProjectTask(['percent_done' => 20]);
        $this->linkRaw($a, \Ticket::class, $t);
        $this->linkRaw($a, \ProjectTask::class, $task);
        $admin = $this->exec($a);
        $this->assertSame('delayed', $admin['status']);

        $uid = $this->createUser('manager');
        $DB->update('glpi_profiles_users', ['entities_id' => $child, 'is_recursive' => 0], ['users_id' => $uid]);
        $this->loginAs($uid);
        $ticket = new \Ticket();
        $this->assertFalse($ticket->can($t, READ), 'the user cannot see the ticket');
        $this->assertSame($admin, $this->exec($a));
    }
}
