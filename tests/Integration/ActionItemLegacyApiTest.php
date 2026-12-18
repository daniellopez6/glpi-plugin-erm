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

use GlpiPlugin\Erm\Action_Item;
use GlpiPlugin\Erm\Risk;
use Session;

/** What the legacy REST API returns of the links of an action to work the viewer cannot see. */
final class ActionItemLegacyApiTest extends IntegrationTestCase
{
    use ActionWorkFixtures;

    private const SECRET = 'SECRET-TITLE-LEGACY';

    private \Glpi\Api\APIRest $api;

    /** @return array{action:int, ticket:int, task:int, hiddenLink:int, taskLink:int} */
    private function scenario(): array
    {
        $me = $this->createUser('owner');
        ['risk' => $risk, 'action' => $action] = $this->newRiskWithAction();
        (new Risk())->update(['id' => $risk, 'users_id' => $me]);
        $ticket = (int) (new \Ticket())->add(['name' => self::SECRET, 'content' => 'x', 'entities_id' => 0]);
        $task = $this->newProjectTask(['name' => 'VISIBLE-TASK-LEGACY']);
        $hiddenLink = $this->linkRaw($action, \Ticket::class, $ticket);
        $taskLink = $this->linkRaw($action, \ProjectTask::class, $task);
        $this->assertGreaterThan(0, $ticket);
        $this->loginAs($me);
        $_SESSION['glpiactiveprofile']['ticket'] = 0;
        $_SESSION['glpiactiveprofile']['project'] = \Project::READALL;
        $_SESSION['glpiactiveprofile']['projecttask'] = ALLSTANDARDRIGHT;
        $this->assertFalse((new \Ticket())->can($ticket, READ));
        $this->api = (new \ReflectionClass(\Glpi\Api\APIRest::class))->newInstanceWithoutConstructor();
        return ['action' => $action, 'ticket' => $ticket, 'task' => $task, 'hiddenLink' => $hiddenLink, 'taskLink' => $taskLink];
    }

    /** @return array<array-key,mixed> */
    private function items(array $params): array
    {
        $count = 0;
        $out = (new \ReflectionMethod(\Glpi\Api\API::class, 'getItems'))->invokeArgs($this->api, [Action_Item::class, $params, &$count]);
        return (array) $out;
    }

    /** @return array<string,mixed> */
    private function item(int $id, array $params): array
    {
        return (array) (new \ReflectionMethod(\Glpi\Api\API::class, 'getItem'))->invokeArgs($this->api, [Action_Item::class, $id, $params]);
    }

    public function testHiddenWorkIsNotDisclosed(): void
    {
        $s = $this->scenario();
        $params = ['expand_dropdowns' => true, 'add_keys_names' => ['items_id'], 'range' => '0-49'];
        $rows = $this->items($params);
        $byId = array_column($rows, null, 'id');
        // The listing only has links to work the user can read
        $this->assertArrayNotHasKey($s['hiddenLink'], $byId);
        $this->assertArrayHasKey($s['taskLink'], $byId);
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($rows));

        $one = $this->item($s['hiddenLink'], ['expand_dropdowns' => true, 'add_keys_names' => ['items_id']]);
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($one));
        foreach (['itemtype', 'items_id', 'comment'] as $key) {
            $this->assertArrayNotHasKey($key, $one, $key);
        }
        $this->assertArrayNotHasKey('items_id', $one['_keys_names'] ?? []);
        $this->assertArrayNotHasKey('itemtype', $one['_keys_names'] ?? []);

        // Work that can be seen keeps its type, id and title
        $visible = $byId[$s['taskLink']];
        $this->assertSame(\ProjectTask::class, $visible['itemtype']);
        $this->assertStringContainsString('VISIBLE-TASK-LEGACY', (string) json_encode($visible));
        $this->assertSame($s['task'], (int) ($this->item($s['taskLink'], [])['items_id']));
    }

    public function testSearchCannotProbeHiddenIds(): void
    {
        $s = $this->scenario();
        $other = $this->asAdminTicket();
        $hit = $this->items(['searchText' => ['items_id' => (string) $s['ticket']], 'range' => '0-49']);
        $miss = $this->items(['searchText' => ['items_id' => (string) $other], 'range' => '0-49']);
        $this->assertSame(array_column($hit, 'id'), array_column($miss, 'id'), 'the search answers the same for a hidden id and for any other');
        $this->assertNotContains($s['hiddenLink'], array_column($hit, 'id'));
    }

    public function testSearchCannotFilterHiddenLinksByComment(): void
    {
        global $DB;
        $s = $this->scenario();
        $DB->update(Action_Item::getTable(), ['comment' => 'zeta-note'], ['id' => $s['hiddenLink']]);
        $hit = $this->items(['searchText' => ['comment' => 'zeta-note'], 'range' => '0-49']);
        $miss = $this->items(['searchText' => ['comment' => 'no-such-note'], 'range' => '0-49']);
        $this->assertSame(array_column($hit, 'id'), array_column($miss, 'id'), 'a hidden comment cannot be matched');
        $this->assertNotContains($s['hiddenLink'], array_column($hit, 'id'));
    }

    public function testSuppliedValuesNeverProveVisibility(): void
    {
        global $DB;
        $s = $this->scenario();
        // A link to work that is not visible, whose id contains the id of a task the caller can see
        $ghost = $this->linkRaw($s['action'], \ProjectTask::class, (int) ($s['task'] . '9'));
        $DB->update(Action_Item::getTable(), ['comment' => 'zeta-note'], ['id' => $ghost]);
        $DB->update(Action_Item::getTable(), ['comment' => 'zeta-note'], ['id' => $s['hiddenLink']]);
        $ids = static fn(array $rows): array => array_column($rows, 'id');
        $pair = function (array $search) use ($ids, $s, $ghost): array {
            $out = [
                $ids($this->items(['searchText' => $search + ['comment' => 'zeta-note'], 'range' => '0-49'])),
                $ids($this->items(['searchText' => $search + ['comment' => 'no-such-note'], 'range' => '0-49'])),
            ];
            foreach ($out as $list) {
                $this->assertNotContains($s['hiddenLink'], $list);
                $this->assertNotContains($ghost, $list);
            }
            return $out;
        };

        // Type and id of visible work, as criteria, do not make the stored (hidden) links visible
        [$hit, $miss] = $pair(['itemtype' => \ProjectTask::class, 'items_id' => (string) $s['task']]);
        $this->assertSame($hit, $miss);
        // A hidden link id with other fields is not taken as a row either
        [$hit, $miss] = $pair(['id' => (string) $s['hiddenLink'], 'plugin_erm_actions_id' => (string) $s['action']]);
        $this->assertSame($hit, $miss);
        [$hit, $miss] = $pair(['id' => (string) $s['hiddenLink'], 'plugin_erm_actions_id' => (string) $s['action'],
            'itemtype' => \Ticket::class, 'items_id' => (string) $s['ticket']]);
        $this->assertSame($hit, $miss);
        // Neither does the id of a link together with the values of visible work
        [$hit, $miss] = $pair(['id' => (string) $ghost, 'plugin_erm_actions_id' => (string) $s['action'],
            'itemtype' => \ProjectTask::class, 'items_id' => (string) $s['task']]);
        $this->assertSame($hit, $miss);
    }

    /** A visible link with id N and a hidden link whose id contains N: the filters of the caller reach only the first. */
    public function testIdSubstringAttackReachesNoHiddenLink(): void
    {
        global $DB;
        $s = $this->scenario();
        $DB->update(Action_Item::getTable(), ['comment' => 'own-note'], ['id' => $s['taskLink']]);
        $nested = (int) ($s['taskLink'] . '1');
        // The hidden link gets an id that contains the one of the visible link
        $DB->update(Action_Item::getTable(), ['id' => $nested, 'comment' => 'zeta-note'], ['id' => $s['hiddenLink']]);
        $s['hiddenLink'] = $nested;
        foreach (['own-note', 'zeta-note', 'zeta', 'no-such-note'] as $text) {
            $rows = $this->items(['searchText' => ['id' => (string) $s['taskLink'], 'plugin_erm_actions_id' => (string) $s['action'],
                'comment' => $text], 'range' => '0-49']);
            $this->assertNotContains($nested, array_column($rows, 'id'), $text);
            $this->assertNotContains($s['hiddenLink'], array_column($rows, 'id'), $text);
        }
        $hit = $this->items(['searchText' => ['id' => (string) $s['taskLink'], 'plugin_erm_actions_id' => (string) $s['action'], 'comment' => 'zeta-note'], 'range' => '0-49']);
        $miss = $this->items(['searchText' => ['id' => (string) $s['taskLink'], 'plugin_erm_actions_id' => (string) $s['action'], 'comment' => 'no-such-note'], 'range' => '0-49']);
        $this->assertSame(array_column($hit, 'id'), array_column($miss, 'id'));
        $own = $this->items(['searchText' => ['id' => (string) $s['taskLink'], 'plugin_erm_actions_id' => (string) $s['action'], 'comment' => 'own-note'], 'range' => '0-49']);
        $this->assertSame([$s['taskLink']], array_column($own, 'id'), 'the visible link is still found by its own data');
    }

    public function testSortCannotRevealHiddenLinks(): void
    {
        global $DB;
        $s = $this->scenario();
        $DB->update(Action_Item::getTable(), ['comment' => 'aaa'], ['id' => $s['hiddenLink']]);
        foreach (['comment', 'items_id', 'itemtype'] as $field) {
            foreach (['ASC', 'DESC'] as $order) {
                $rows = $this->items(['sort' => $field, 'order' => $order, 'range' => '0-49']);
                $this->assertNotContains($s['hiddenLink'], array_column($rows, 'id'), "$field $order");
            }
        }
    }

    public function testListedWorkFollowsRightsEntitiesAndExistence(): void
    {
        global $DB;
        $s = $this->scenario();
        $template = $this->asAdminTask(['is_template' => 1]);
        $templateLink = $this->linkRaw($s['action'], \ProjectTask::class, $template);
        $missing = $this->linkRaw($s['action'], \Ticket::class, 987654);
        $listed = fn(): array => array_column($this->items(['range' => '0-49']), 'id');
        // Visible task listed; hidden ticket, template and missing work are not
        $this->assertSame([$s['taskLink']], array_values(array_intersect($listed(), [$s['taskLink'], $s['hiddenLink'], $templateLink, $missing])));
        // With the right to read all tickets the ticket is listed, with its data
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READALL;
        $this->assertContains($s['hiddenLink'], $listed());
        $this->assertNotContains($templateLink, $listed());
        $this->assertNotContains($missing, $listed());
        $rows = array_column($this->items(['expand_dropdowns' => true, 'range' => '0-49']), null, 'id');
        $this->assertStringContainsString(self::SECRET, (string) json_encode($rows[$s['hiddenLink']]));
        // Only the active entities
        $entity = $this->asAdminEntity();
        $other = $this->asAdminTicket($entity);
        $far = $this->linkRaw($s['action'], \Ticket::class, $other);
        $_SESSION['glpishowallentities'] = 0;
        $_SESSION['glpiactiveentities'] = [0];
        $this->assertNotContains($far, $listed());
        $_SESSION['glpiactiveentities'] = [0, $entity];
        $this->assertContains($far, $listed());
        // Ticket visibility by the user's own tickets (see own)
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READMY;
        $DB->insert('glpi_tickets_users', ['tickets_id' => $s['ticket'], 'users_id' => (int) Session::getLoginUserID(), 'type' => 1]);
        $this->assertContains($s['hiddenLink'], $listed());
        $this->assertNotContains($far, $listed());
    }

    /** The SQL visibility of tickets, written by hand, answers like Ticket::can(READ) for the main profiles. */
    public function testListedTicketsMatchTheTicketReadRight(): void
    {
        global $DB;
        $s = $this->scenario();
        $me = (int) Session::getLoginUserID();
        $group = $this->createGroup([$me]);
        $entity = $this->asAdminEntity();
        $mk = function (array $f = []) use ($DB): int {
            $id = $this->asAdminTicket((int) ($f['entity'] ?? 0));
            $DB->update('glpi_tickets', ['status' => $f['status'] ?? 2] + (isset($f['recipient']) ? ['users_id_recipient' => $f['recipient']] : []), ['id' => $id]);
            return $id;
        };
        $actor = static function (int $t, string $table, array $row) use ($DB): void {
            $DB->insert($table, ['tickets_id' => $t] + $row);
        };
        $tickets = ['plain' => $mk(), 'incoming' => $mk(['status' => 1]), 'other' => $mk(['entity' => $entity]),
            'recipient' => $mk(['recipient' => $me])];
        foreach (['requester' => [1, 'u'], 'observer' => [3, 'u'], 'assigned' => [2, 'u'], 'grp_req' => [1, 'g'], 'grp_obs' => [3, 'g'], 'grp_assign' => [2, 'g']] as $k => [$type, $kind]) {
            $tickets[$k] = $mk();
            $kind === 'u' ? $actor($tickets[$k], 'glpi_tickets_users', ['users_id' => $me, 'type' => $type])
                : $actor($tickets[$k], 'glpi_groups_tickets', ['groups_id' => $group, 'type' => $type]);
        }
        $tickets['validator'] = $mk();
        $DB->insert('glpi_ticketvalidations', ['tickets_id' => $tickets['validator'], 'itemtype_target' => 'User', 'items_id_target' => $me,
            'status' => 2, 'entities_id' => 0, 'users_id' => 2, 'submission_date' => date('Y-m-d H:i:s')]);
        $links = [];
        foreach ($tickets as $k => $t) {
            $links[$k] = $this->linkRaw($s['action'], \Ticket::class, $t);
        }
        $_SESSION['glpigroups'] = [$group];
        $_SESSION['glpishowallentities'] = 0;
        $_SESSION['glpiactiveentities'] = [0];
        $validate = \TicketValidation::VALIDATEREQUEST;
        $profiles = [
            'none' => [0, 0], 'readall' => [\Ticket::READALL, 0], 'readmy' => [\Ticket::READMY, 0],
            'readgroup' => [\Ticket::READGROUP, 0], 'readassign' => [\Ticket::READASSIGN, 0],
            'readnew' => [\Ticket::READNEWTICKET, 0], 'own' => [\Ticket::OWN, 0], 'validator' => [0, $validate],
            'mixed' => [\Ticket::READMY | \Ticket::READGROUP | \Ticket::READASSIGN, 0],
        ];
        foreach ([[0], [0, $entity]] as $active) {
            $_SESSION['glpiactiveentities'] = $active;
            foreach ($profiles as $name => [$right, $validation]) {
                $_SESSION['glpiactiveprofile']['ticket'] = $right;
                $_SESSION['glpiactiveprofile']['ticketvalidation'] = $validation;
                $listed = array_column($this->items(['range' => '0-99']), 'id');
                foreach ($tickets as $k => $t) {
                    $ticket = new \Ticket();
                    $ticket->getFromDB($t);
                    $this->assertSame($ticket->canViewItem(), in_array($links[$k], $listed, true), "$name / $k / entities " . count($active));
                }
            }
        }
    }

    /** The SQL visibility of project tasks answers like ProjectTask::can(READ), and the count matches the rows. */
    public function testListedTasksMatchTheTaskReadRight(): void
    {
        global $DB;
        $s = $this->scenario();
        $me = (int) Session::getLoginUserID();
        $group = $this->createGroup([$me]);
        $child = $this->asAdminEntity();
        $saved = $_SESSION;
        $this->loginAsSuperAdmin();
        $project = function (array $f = []) use ($DB): int {
            $id = (int) (new \Project())->add(['name' => 'P' . bin2hex(random_bytes(3)), 'entities_id' => 0] + $f);
            $this->assertGreaterThan(0, $id);
            return $id;
        };
        $task = fn(int $p, array $f = []): int => $this->newProjectTask(['projects_id' => $p] + $f);
        $team = static function (string $table, string $fk, int $id, string $type, int $who) use ($DB): void {
            $DB->insert($table, [$fk => $id, 'itemtype' => $type, 'items_id' => $who]);
        };
        $c = [];
        $c['plain'] = $task($project());
        $pOwner = $project(['users_id' => $me]);
        $c['project_owner'] = $task($pOwner);
        $c['manager_group'] = $task($project(['groups_id' => $group]));
        $pTeamU = $project();
        $team('glpi_projectteams', 'projects_id', $pTeamU, 'User', $me);
        $c['project_team_user'] = $task($pTeamU);
        $pTeamG = $project();
        $team('glpi_projectteams', 'projects_id', $pTeamG, 'Group', $group);
        $c['project_team_group'] = $task($pTeamG);
        $c['task_owner'] = $task($project(), ['users_id' => $me]);
        foreach (['User' => $me, 'Group' => $group, 'Supplier' => 1] as $type => $who) {
            $t = $task($project());
            $team('glpi_projecttaskteams', 'projecttasks_id', $t, $type, $who);
            $c['task_team_' . strtolower($type)] = $t;
        }
        $c['child_entity'] = $this->newProjectTask(['projects_id' => $project(['entities_id' => $child]), 'entities_id' => $child]);
        $c['child_recursive'] = $this->newProjectTask(['projects_id' => $project(['entities_id' => $child]), 'entities_id' => $child, 'is_recursive' => 1]);
        $c['root_recursive'] = $this->newProjectTask(['projects_id' => $project(), 'is_recursive' => 1]);
        $c['no_project'] = $task($project());
        $DB->update('glpi_projecttasks', ['projects_id' => 987654], ['id' => $c['no_project']]);
        $_SESSION = $saved;

        $links = [];
        foreach ($c as $k => $t) {
            $links[$k] = $this->linkRaw($s['action'], \ProjectTask::class, $t);
        }
        $_SESSION['glpigroups'] = [$group];
        $_SESSION['glpishowallentities'] = 0;
        $profiles = [
            'none' => [0, 0], 'project_all' => [\Project::READALL, 0], 'project_my' => [\Project::READMY, 0],
            'task_my' => [0, \ProjectTask::READMY], 'both' => [\Project::READMY, \ProjectTask::READMY],
        ];
        foreach ([[0], [$child], [0, $child]] as $active) {
            $_SESSION['glpiactiveentities'] = $active;
            foreach ($profiles as $name => [$project, $taskRight]) {
                $_SESSION['glpiactiveprofile']['project'] = $project;
                $_SESSION['glpiactiveprofile']['projecttask'] = $taskRight;
                $count = 0;
                $rows = (array) (new \ReflectionMethod(\Glpi\Api\API::class, 'getItems'))
                    ->invokeArgs($this->api, [Action_Item::class, ['range' => '0-199'], &$count]);
                $listed = array_column($rows, 'id');
                foreach ($c as $k => $t) {
                    $item = new \ProjectTask();
                    $this->assertSame($item->can($t, READ), in_array($links[$k], $listed, true), "$name / $k / " . implode(',', $active));
                }
                $this->assertSame(count($rows), $count, "total count equals the rows listed ($name)");
            }
        }
    }

    /** @param array<string,mixed> $fields */
    private function asAdminTask(array $fields): int
    {
        $saved = $_SESSION;
        $this->loginAsSuperAdmin();
        $id = $this->newProjectTask($fields);
        $_SESSION = $saved;
        return $id;
    }

    private function asAdminEntity(): int
    {
        $saved = $_SESSION;
        $this->loginAsSuperAdmin();
        $id = (int) (new \Entity())->add(['name' => 'it-legacy-' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $_SESSION = $saved;
        return $id;
    }

    private function asAdminTicket(int $entity = 0): int
    {
        $saved = $_SESSION;
        $this->loginAsSuperAdmin();
        $id = (int) (new \Ticket())->add(['name' => 'Ticket ' . bin2hex(random_bytes(3)), 'content' => 'x', 'entities_id' => $entity]);
        $_SESSION = $saved;
        return $id;
    }
}
