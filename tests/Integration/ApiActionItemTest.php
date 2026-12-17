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

use GlpiPlugin\Erm\Action;
use GlpiPlugin\Erm\Action_Item;
use GlpiPlugin\Erm\ActionExecution;
use GlpiPlugin\Erm\Risk;

/** The work associated to actions and the execution status, through the high-level API. */
final class ApiActionItemTest extends ApiTestCase
{
    use ActionWorkFixtures;

    private const EXECUTION_KEYS = ['status', 'declared', 'flags', 'counts', 'workClosedOn', 'onTime', 'nextDue'];
    private const COUNT_KEYS = ['total', 'closed', 'started', 'notStarted', 'removed', 'overdue', 'unassigned'];

    /** A user with the treatment right and "see own" risks, one action of an own risk and one of a foreign risk. */
    private function limitedUser(): array
    {
        $me = $this->createUser('owner');
        ['risk' => $risk, 'action' => $mine] = $this->newRiskWithAction();
        (new Risk())->update(['id' => $risk, 'users_id' => $me]);
        ['action' => $other] = $this->newRiskWithAction();
        $this->loginAs($me);
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READALL;
        $_SESSION['glpiactiveprofile']['project'] = \Project::READALL;
        $_SESSION['glpiactiveprofile']['projecttask'] = ALLSTANDARDRIGHT;
        return ['me' => $me, 'mine' => $mine, 'other' => $other];
    }

    private function asAdmin(callable $fn): mixed
    {
        $saved = $_SESSION;
        $this->loginAsSuperAdmin();
        $out = $fn();
        $_SESSION = $saved;
        return $out;
    }

    private function assertStatus(int $status, array $response): void
    {
        $this->assertSame($status, $response['status'], (string) json_encode($response['body']));
    }

    /** @return list<string> */
    private function codes(array $response): array
    {
        return array_column($response['body']['errors'] ?? [], 'code');
    }

    /** @return array<string,int> */
    private function footprint(): array
    {
        $out = [];
        foreach ([Action_Item::getTable(), 'glpi_logs', 'glpi_tickets', 'glpi_queuednotifications'] as $table) {
            $out[$table] = countElementsInTable($table);
        }
        return $out;
    }

    public function testExecutionInListAndDetail(): void
    {
        ['action' => $action] = $this->newRiskWithAction();
        $this->linkRaw($action, \Ticket::class, $this->newTicket(['status' => 2]));
        $this->linkRaw($action, \ProjectTask::class, $this->newProjectTask());
        $this->newRiskWithAction();

        $list = $this->call('GET', '/ERM/Action', [], ['limit' => 1]);
        $this->assertStatus(206, $list);
        $this->assertCount(1, $list['body']);
        $detail = $this->call('GET', '/ERM/Action/' . $action);
        $this->assertStatus(200, $detail);
        foreach ([$list['body'][0], $detail['body']] as $row) {
            $this->assertArrayHasKey('execution', $row);
            $this->assertSame(self::EXECUTION_KEYS, array_keys($row['execution']));
            $this->assertSame(self::COUNT_KEYS, array_keys($row['execution']['counts']));
            $this->assertContains($row['execution']['status'], ActionExecution::STATUSES);
        }
        $this->assertSame($action, $detail['body']['id']);
        $this->assertSame(2, $detail['body']['execution']['counts']['total']);
        $this->assertSame('in_progress', $detail['body']['execution']['status']);
        // Nothing of the work itself: no ids, no titles
        $this->assertStringNotContainsString('items_id', json_encode($detail['body']['execution']));

        $header = $this->callHeaders('/ERM/Action', ['limit' => 1]);
        $this->assertMatchesRegularExpression('#^0-0/\d+$#', $header);
        // The rest of the response is untouched
        $this->assertSame('Action', substr($detail['body']['name'], 0, 6));
    }

    /** Content-Range of a list, as the router sends it. */
    private function callHeaders(string $path, array $query): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? null;
        $_SERVER['REQUEST_URI'] = '/api.php' . $path;
        try {
            \Glpi\Api\HL\Router::resetInstance();
            $router = \Glpi\Api\HL\Router::getInstance();
            $router->registerAuthMiddleware(new \Glpi\Api\HL\Middleware\InternalAuthMiddleware());
            $request = (new \Glpi\Http\Request('GET', $path))->withQueryParams($query);
            foreach ($query as $name => $value) {
                $request->setParameter($name, $value);
            }
            return $router->handleRequest($request)->getHeaderLine('Content-Range');
        } finally {
            if ($uri === null) {
                unset($_SERVER['REQUEST_URI']);
            } else {
                $_SERVER['REQUEST_URI'] = $uri;
            }
        }
    }

    public function testExecutionOfAListIsOneBatch(): void
    {
        $ids = [];
        for ($i = 0; $i < 3; $i++) {
            ['action' => $a] = $this->newRiskWithAction();
            $this->linkRaw($a, \Ticket::class, $this->newTicket());
            $ids[] = $a;
        }
        $this->loginAsSuperAdmin();
        $before = ActionExecution::callCount();
        $list = $this->call('GET', '/ERM/Action', [], ['limit' => 3]);
        $this->assertContains($list['status'], [200, 206]);
        $this->assertSame($before + 1, ActionExecution::callCount());
        $this->assertCount(3, $list['body']);
        foreach ($list['body'] as $row) {
            $this->assertArrayHasKey('execution', $row);
        }
    }

    public function testEmptyPageRunsNoExecutionQueries(): void
    {
        $this->newRiskWithAction();
        $this->loginAsSuperAdmin();
        ActionExecution::forActions([], ActionExecution::now());
        $calls = ActionExecution::callCount();
        $response = $this->call('GET', '/ERM/Action', [], ['filter' => 'name=like=*no-such-action-anywhere*']);
        $this->assertStatus(200, $response);
        $this->assertSame([], $response['body']);
        $this->assertSame($calls, ActionExecution::callCount());
        $this->assertSame(0, ActionExecution::lastQueryCount());
    }

    public function testOwnOnlyUserListsOnlyVisibleActions(): void
    {
        ['mine' => $mine, 'other' => $other] = $this->limitedUser();
        $this->asAdmin(function () use ($mine, $other): void {
            $this->linkRaw($mine, \Ticket::class, $this->newTicket());
            $this->linkRaw($other, \Ticket::class, $this->newTicket());
        });
        $list = $this->call('GET', '/ERM/Action', [], ['limit' => 100]);
        $this->assertStatus(200, $list);
        $this->assertSame([$mine], array_column($list['body'], 'id'));
        $this->assertSame(1, $list['body'][0]['execution']['counts']['total']);
        $this->assertStringNotContainsString((string) $other, json_encode(array_column($list['body'], 'id')));

        $hidden = $this->call('GET', '/ERM/Action/' . $other . '/Item');
        $this->assertStatus(404, $hidden);
        $this->assertSame($hidden['body'], $this->call('GET', '/ERM/Action/999999/Item')['body']);
        $this->assertStatus(404, $this->call('GET', '/ERM/Action/' . $other));
    }

    public function testListItemsHidesInvisibleWork(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $ticketTitle = 'Secret ticket ' . bin2hex(random_bytes(3));
        [$ticket, $task, $gone] = $this->asAdmin(function () use ($a, $ticketTitle): array {
            $ticket = (int) (new \Ticket())->add(['name' => $ticketTitle, 'content' => 'x', 'entities_id' => 0]);
            $task = $this->newProjectTask();
            $this->linkRaw($a, \Ticket::class, $ticket);
            $this->linkRaw($a, \ProjectTask::class, $task);
            // Work deleted from GLPI has nothing left to hide
            return [$ticket, $task, $this->linkRaw($a, \Ticket::class, 987654)];
        });
        $_SESSION['glpiactiveprofile']['ticket'] = 0;

        $response = $this->call('GET', '/ERM/Action/' . $a . '/Item');
        $this->assertStatus(200, $response);
        $items = $response['body']['items'];
        $this->assertSame(['hiddenCount', 'items'], $this->sorted(array_keys($response['body'])));
        $this->assertSame(1, $response['body']['hiddenCount']);
        $this->assertCount(2, $items);
        $this->assertSame([\ProjectTask::class, \Ticket::class], $this->sorted(array_column($items, 'itemtype')));
        foreach ($items as $item) {
            $this->assertSame(['id', 'itemtype', 'items_id', 'state', 'dueDate', 'closedOn', 'comment'], array_keys($item));
        }
        $body = json_encode($response['body']);
        $this->assertStringNotContainsString($ticketTitle, $body);
        $this->assertStringNotContainsString('"items_id":' . $ticket . ',', $body . ',');
        $this->assertContains($task, array_column($items, 'items_id'));
        $this->assertContains($gone, array_column($items, 'id'));
        // Execution counts everything, whatever the viewer sees
        $this->assertSame(3, $this->call('GET', '/ERM/Action/' . $a)['body']['execution']['counts']['total']);
    }

    /** @return list<string> */
    private function sorted(array $values): array
    {
        sort($values);
        return $values;
    }

    public function testItemDatesAreDays(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $this->asAdmin(function () use ($a): void {
            $this->linkRaw($a, \Ticket::class, $this->newTicket(['status' => 5, 'solvedate' => '2026-03-04 15:00:00', 'time_to_resolve' => '2026-03-01 10:30:00']));
        });
        $item = $this->call('GET', '/ERM/Action/' . $a . '/Item')['body']['items'][0];
        $this->assertSame(['2026-03-01', '2026-03-04', 'closed'], [$item['dueDate'], $item['closedOn'], $item['state']]);
    }

    public function testListItemsNeedsTheRightToView(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $this->loginAs($this->createUser('manager'));
        $_SESSION['glpiactiveprofile'][\GlpiPlugin\Erm\Rights::RISK] = 0;
        $this->assertStatus(403, $this->call('GET', '/ERM/Action/' . $a . '/Item'));
    }

    public function testPostLinksAndCodes(): void
    {
        ['mine' => $a, 'other' => $other, 'me' => $me] = $this->limitedUser();
        $ticket = $this->asAdmin(fn(): int => $this->newTicket());
        $hiddenTicket = $this->asAdmin(fn(): int => $this->newTicket());
        $template = $this->asAdmin(fn(): int => $this->newProjectTask(['is_template' => 1]));
        $path = '/ERM/Action/' . $a . '/Item';

        $created = $this->call('POST', $path, ['itemtype' => 'Ticket', 'items_id' => $ticket, 'comment' => 'via api']);
        $this->assertStatus(201, $created);
        $this->assertTrue($created['body']['ok']);
        $row = (new Action_Item());
        $this->assertTrue($row->getFromDB($created['body']['id']));
        $this->assertSame([$a, \Ticket::class, $ticket, $me, 'via api'], [(int) $row->fields['plugin_erm_actions_id'],
            $row->fields['itemtype'], (int) $row->fields['items_id'], (int) $row->fields['users_id'], $row->fields['comment']]);

        $this->assertStatus(422, $dup = $this->call('POST', $path, ['itemtype' => 'Ticket', 'items_id' => $ticket]));
        $this->assertSame(['already_linked'], $this->codes($dup));
        $this->assertStatus(422, $bad = $this->call('POST', $path, ['itemtype' => 'Computer', 'items_id' => 1]));
        $this->assertSame(['invalid_itemtype'], $this->codes($bad));
        foreach ([[], ['itemtype' => ['x']], ['itemtype' => 'User', 'items_id' => 2]] as $body) {
            $this->assertSame(['invalid_itemtype'], $this->codes($this->call('POST', $path, $body ?: ['items_id' => 1])));
        }

        $_SESSION['glpiactiveprofile']['ticket'] = 0;
        $missing = $this->call('POST', $path, ['itemtype' => 'Ticket', 'items_id' => 987654321]);
        $hidden = $this->call('POST', $path, ['itemtype' => 'Ticket', 'items_id' => $hiddenTicket]);
        $isTemplate = $this->call('POST', $path, ['itemtype' => 'ProjectTask', 'items_id' => $template]);
        $this->assertStatus(422, $missing);
        $this->assertSame(['invalid_target'], $this->codes($missing));
        $this->assertSame($missing['body'], $hidden['body'], 'hidden answers exactly like missing');
        $this->assertStatus(422, $isTemplate);
        $this->assertSame($missing['body'], $isTemplate['body'], 'template answers exactly like missing');
        foreach (['abc', '1.5', -1, [1], null, true] as $junk) {
            $r = $this->call('POST', $path, ['itemtype' => 'Ticket', 'items_id' => $junk]);
            $this->assertSame($missing['body'], $r['body'], json_encode($junk));
        }
        $this->assertSame(1, countElementsInTable(Action_Item::getTable(), ['plugin_erm_actions_id' => $a]));

        // Rest of the body
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READALL;
        $this->assertSame(['unknown_field'], $this->codes($this->call('POST', $path, ['itemtype' => 'Ticket', 'items_id' => $hiddenTicket, 'users_id' => 2])));
        $this->assertSame(['invalid_value'], $this->codes($this->call('POST', $path, ['itemtype' => 'Ticket', 'items_id' => $hiddenTicket, 'comment' => str_repeat('x', 256)])));
        $this->assertSame(1, countElementsInTable(Action_Item::getTable(), ['plugin_erm_actions_id' => $a]));

        // The action of a risk that is not theirs does not exist for them
        $notFound = $this->call('POST', '/ERM/Action/' . $other . '/Item', ['itemtype' => 'Ticket', 'items_id' => $hiddenTicket]);
        $this->assertStatus(404, $notFound);
        $this->assertSame(['not_found'], $this->codes($notFound));
        $this->assertSame($notFound['body'], $this->call('POST', '/ERM/Action/999999/Item', ['itemtype' => 'Ticket', 'items_id' => $hiddenTicket])['body']);

        // Without the right to change actions
        $this->loginAs($this->createUser('audit'));
        $denied = $this->call('POST', '/ERM/Action/' . $a . '/Item', ['itemtype' => 'Ticket', 'items_id' => $hiddenTicket]);
        $this->assertStatus(403, $denied);
        $this->assertSame(['not_allowed'], $this->codes($denied));
        $this->assertSame(1, countElementsInTable(Action_Item::getTable(), ['plugin_erm_actions_id' => $a]));
    }

    public function testDryRunLeavesNoTrace(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $ticket = $this->asAdmin(fn(): int => $this->newTicket());
        $linked = $this->asAdmin(fn(): int => $this->linkRaw($a, \Ticket::class, $this->newTicket()));
        $before = $this->footprint();

        $post = $this->call('POST', '/ERM/Action/' . $a . '/Item', ['itemtype' => 'Ticket', 'items_id' => $ticket], ['dry_run' => 'true']);
        $this->assertStatus(200, $post);
        $this->assertTrue($post['body']['dryRun']);
        $this->assertNull($post['body']['id']);
        $delete = $this->call('DELETE', '/ERM/Action/' . $a . '/Item/' . $linked, [], ['dry_run' => 'true']);
        $this->assertStatus(200, $delete);
        $this->assertNull($delete['body']['id']);
        $this->assertSame($before, $this->footprint());
        // A refusal is a refusal also as a simulation
        $this->assertStatus(422, $this->call('POST', '/ERM/Action/' . $a . '/Item', ['itemtype' => 'Computer', 'items_id' => 1], ['dry_run' => 'true']));
        $this->assertStatus(422, $this->call('POST', '/ERM/Action/' . $a . '/Item', ['itemtype' => 'Ticket', 'items_id' => $ticket], ['dry_run' => 'maybe']));
        $this->assertSame($before, $this->footprint());

        // And for real
        $this->assertStatus(200, $this->call('DELETE', '/ERM/Action/' . $a . '/Item/' . $linked));
        $this->assertSame(0, countElementsInTable(Action_Item::getTable(), ['id' => $linked]));
    }

    public function testDeleteForeignLinkIsNotFound(): void
    {
        ['mine' => $a, 'other' => $other] = $this->limitedUser();
        $foreign = $this->asAdmin(fn(): int => $this->linkRaw($other, \Ticket::class, $this->newTicket()));
        $sibling = $this->asAdmin(function () use ($a): int {
            ['action' => $second] = $this->newRiskWithAction();
            return $this->linkRaw($second, \Ticket::class, $this->newTicket());
        });
        $before = $this->footprint();
        $bodies = [];
        foreach ([$foreign, $sibling, 987654] as $linkId) {
            $r = $this->call('DELETE', '/ERM/Action/' . $a . '/Item/' . $linkId);
            $this->assertStatus(404, $r);
            $this->assertSame(['not_found'], $this->codes($r));
            $bodies[] = $r['body'];
        }
        $this->assertSame($bodies[0], $bodies[1], 'foreign and sibling links answer alike');
        $this->assertSame($bodies[0], $bodies[2], 'and like one that does not exist');
        // The action itself is not theirs
        $this->assertStatus(404, $this->call('DELETE', '/ERM/Action/' . $other . '/Item/' . $foreign));
        $this->assertSame($before, $this->footprint());
    }

    public function testDeleteNeedsRightsAndSeeingTheWork(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $ticket = $this->asAdmin(fn(): int => $this->newTicket());
        $link = $this->asAdmin(fn(): int => $this->linkRaw($a, \Ticket::class, $ticket));
        $gone = $this->asAdmin(fn(): int => $this->linkRaw($a, \Ticket::class, 987654));
        $_SESSION['glpiactiveprofile']['ticket'] = 0;
        $r = $this->call('DELETE', '/ERM/Action/' . $a . '/Item/' . $link);
        $this->assertStatus(403, $r);
        $this->assertSame(['not_allowed'], $this->codes($r));
        $this->assertSame(1, countElementsInTable(Action_Item::getTable(), ['id' => $link]));
        // Work that no longer exists can be unlinked without seeing it
        $this->assertStatus(200, $this->call('DELETE', '/ERM/Action/' . $a . '/Item/' . $gone));

        $this->loginAs($this->createUser('audit'));
        $this->assertStatus(403, $this->call('DELETE', '/ERM/Action/' . $a . '/Item/' . $link));
        $this->assertSame(1, countElementsInTable(Action_Item::getTable(), ['id' => $link]));
    }

    public function testDryRunWithoutRightsIsForbiddenAndLeavesNoTrace(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $ticket = $this->asAdmin(fn(): int => $this->newTicket());
        $link = $this->asAdmin(fn(): int => $this->linkRaw($a, \Ticket::class, $this->newTicket()));
        $this->loginAs($this->createUser('audit'));
        $before = $this->footprint();
        $post = $this->call('POST', '/ERM/Action/' . $a . '/Item', ['itemtype' => 'Ticket', 'items_id' => $ticket], ['dry_run' => 'true']);
        $this->assertStatus(403, $post);
        $this->assertSame(['not_allowed'], $this->codes($post));
        $this->assertStatus(403, $this->call('DELETE', '/ERM/Action/' . $a . '/Item/' . $link, [], ['dry_run' => 'true']));
        $this->assertSame($before, $this->footprint());
    }

    public function testDeleteRefusesABodyField(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $link = $this->asAdmin(fn(): int => $this->linkRaw($a, \Ticket::class, $this->newTicket()));
        $r = $this->call('DELETE', '/ERM/Action/' . $a . '/Item/' . $link, ['comment' => 'x']);
        $this->assertStatus(422, $r);
        $this->assertSame(['unknown_field'], $this->codes($r));
        $this->assertSame(1, countElementsInTable(Action_Item::getTable(), ['id' => $link]));
    }

    public function testServiceAccountFollowsTheSameRights(): void
    {
        // The AI officer role (the one an agent or service account gets) is no different from a person
        $me = $this->createUser('ai');
        ['risk' => $risk, 'action' => $mine] = $this->newRiskWithAction();
        (new Risk())->update(['id' => $risk, 'users_id' => $me]);
        ['action' => $other] = $this->newRiskWithAction();
        $ticket = $this->newTicket();
        $this->loginAs($me);
        $_SESSION['glpiactiveprofile']['ticket'] = 0;

        $path = '/ERM/Action/' . $mine . '/Item';
        $hidden = $this->call('POST', $path, ['itemtype' => 'Ticket', 'items_id' => $ticket]);
        $this->assertStatus(422, $hidden);
        $this->assertSame(['invalid_target'], $this->codes($hidden));
        $this->assertStatus(404, $this->call('POST', '/ERM/Action/' . $other . '/Item', ['itemtype' => 'Ticket', 'items_id' => $ticket]));
        $this->assertStatus(404, $this->call('GET', '/ERM/Action/' . $other . '/Item'));
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READALL;
        $this->assertStatus(201, $this->call('POST', $path, ['itemtype' => 'Ticket', 'items_id' => $ticket]));
        $this->assertSame(0, countElementsInTable(Action_Item::getTable(), ['plugin_erm_actions_id' => $other]));
    }

    public function testOpenApiListsRoutes(): void
    {
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', '/doc.json');
        $this->assertSame(200, $r['status']);
        $paths = $r['body']['paths'];
        $this->assertArrayHasKey('get', $paths['/ERM/Action/{id}/Item']);
        $this->assertArrayHasKey('post', $paths['/ERM/Action/{id}/Item']);
        $this->assertArrayHasKey('delete', $paths['/ERM/Action/{id}/Item/{linkId}']);
        $this->assertArrayHasKey('ERMActionExecution', $r['body']['components']['schemas']);
        $this->assertStringContainsString('execution', $r['body']['components']['schemas']['ERMAction']['description']);
        $this->assertStringNotContainsString('x-itemtype', json_encode($r['body']['components']['schemas']['ERMActionExecution']));
    }

    public function testExecutionSchemaIsNotSearchable(): void
    {
        $this->assertArrayNotHasKey('x-itemtype', \GlpiPlugin\Erm\Api\Schemas::actionExecution());
        $this->assertArrayNotHasKey('execution', \GlpiPlugin\Erm\Api\Schemas::action()['properties']);
    }
}
