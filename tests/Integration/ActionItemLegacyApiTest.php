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
        $this->assertArrayHasKey($s['hiddenLink'], $byId);
        $this->assertArrayHasKey($s['taskLink'], $byId);

        $hidden = $byId[$s['hiddenLink']];
        foreach (['itemtype', 'items_id', 'comment'] as $key) {
            $this->assertArrayNotHasKey($key, $hidden, $key);
        }
        $this->assertArrayNotHasKey('items_id', $hidden['_keys_names'] ?? []);
        $this->assertArrayNotHasKey('itemtype', $hidden['_keys_names'] ?? []);
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($rows));

        $one = $this->item($s['hiddenLink'], ['expand_dropdowns' => true, 'add_keys_names' => ['items_id']]);
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($one));
        foreach (['itemtype', 'items_id', 'comment'] as $key) {
            $this->assertArrayNotHasKey($key, $one, $key);
        }
        $this->assertArrayNotHasKey('items_id', $one['_keys_names'] ?? []);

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
    }

    public function testSearchCannotFilterHiddenLinksByComment(): void
    {
        global $DB;
        $s = $this->scenario();
        $DB->update(Action_Item::getTable(), ['comment' => 'zeta-note'], ['id' => $s['hiddenLink']]);
        $hit = $this->items(['searchText' => ['comment' => 'zeta-note'], 'range' => '0-49']);
        $miss = $this->items(['searchText' => ['comment' => 'no-such-note'], 'range' => '0-49']);
        $this->assertSame(array_column($hit, 'id'), array_column($miss, 'id'), 'a hidden comment cannot be matched');
        $this->assertContains($s['hiddenLink'], array_column($hit, 'id'));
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
        $pair = fn(array $search): array => [
            $ids($this->items(['searchText' => $search + ['comment' => 'zeta-note'], 'range' => '0-49'])),
            $ids($this->items(['searchText' => $search + ['comment' => 'no-such-note'], 'range' => '0-49'])),
        ];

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

    private function asAdminTicket(): int
    {
        $saved = $_SESSION;
        $this->loginAsSuperAdmin();
        $id = $this->newTicket();
        $_SESSION = $saved;
        return $id;
    }
}
