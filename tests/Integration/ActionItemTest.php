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
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\Risk;
use Glpi\Plugin\Hooks;

/** The table of work associated to actions, and what happens to its rows when something is purged. */
final class ActionItemTest extends IntegrationTestCase
{
    use ActionWorkFixtures;

    private function linkCount(int $actionId): int
    {
        return countElementsInTable(Action_Item::getTable(), ['plugin_erm_actions_id' => $actionId]);
    }

    /** The line the purge leaves in the action history (in the language of the session). */
    private function logged(int $actionId, string $label): bool
    {
        global $DB;
        $text = sprintf(__('Associated work: %s deleted from GLPI', 'erm'), $label);
        return count($DB->request(['FROM' => 'glpi_logs', 'WHERE' => ['itemtype' => Action::class, 'items_id' => $actionId,
            'new_value' => $text]])) === 1;
    }

    public function testTableExistsWithUniqueKey(): void
    {
        global $DB;
        $this->assertTrue($DB->tableExists('glpi_plugin_erm_actions_items'));
        ['action' => $a] = $this->newRiskWithAction();
        $this->linkRaw($a, \Ticket::class, 1);
        $this->expectException(\Glpi\Exception\Database\StatementException::class);
        $this->linkRaw($a, \Ticket::class, 1);
    }

    public function testActionPurgeRemovesItsLinks(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $this->linkRaw($a, \Ticket::class, $this->newTicket());
        $this->linkRaw($a, \ProjectTask::class, $this->newProjectTask());
        $this->assertSame(2, $this->linkCount($a));
        $this->assertTrue((new Action())->delete(['id' => $a], true));
        $this->assertSame(0, countElementsInTable(Action_Item::getTable()));
    }

    public function testRiskPurgeRemovesActionLinks(): void
    {
        ['risk' => $r, 'action' => $a] = $this->newRiskWithAction();
        $this->linkRaw($a, \Ticket::class, $this->newTicket());
        $this->assertTrue((new Risk())->delete(['id' => $r], true));
        $this->assertSame(0, countElementsInTable(Action_Item::getTable()));
    }

    public function testTicketPurgeRemovesLinkAndLogs(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $t = $this->newTicket();
        $this->linkRaw($a, \Ticket::class, $t);
        $this->assertTrue((new \Ticket())->delete(['id' => $t], true));
        $this->assertSame(0, $this->linkCount($a));
        $this->assertTrue($this->logged($a, Action_Item::label(\Ticket::class, $t)));
    }

    public function testProjectTaskPurgeRemovesLinkAndLogs(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $t = $this->newProjectTask();
        $this->linkRaw($a, \ProjectTask::class, $t);
        $this->assertTrue((new \ProjectTask())->delete(['id' => $t], true));
        $this->assertSame(0, $this->linkCount($a));
        $this->assertTrue($this->logged($a, Action_Item::label(\ProjectTask::class, $t)));
    }

    public function testPurgeTicketLinkedToTwoActionsLogsBoth(): void
    {
        ['action' => $a1] = $this->newRiskWithAction();
        ['action' => $a2] = $this->newRiskWithAction();
        $t = $this->newTicket();
        $this->linkRaw($a1, \Ticket::class, $t);
        $this->linkRaw($a2, \Ticket::class, $t);
        $this->assertTrue((new \Ticket())->delete(['id' => $t], true));
        $this->assertSame(0, countElementsInTable(Action_Item::getTable(), ['itemtype' => \Ticket::class, 'items_id' => $t]));
        foreach ([$a1, $a2] as $a) {
            $this->assertTrue($this->logged($a, Action_Item::label(\Ticket::class, $t)), "history of action $a");
        }
    }

    public function testDefaultWhereHidesLinksOfInvisibleRisks(): void
    {
        global $DB;
        $me = $this->createUser('owner');
        ['risk' => $mine, 'action' => $aMine] = $this->newRiskWithAction();
        ['action' => $aOther] = $this->newRiskWithAction();
        (new Risk())->update(['id' => $mine, 'users_id' => $me]);
        $t = $this->newTicket();
        $this->linkRaw($aMine, \Ticket::class, $t);
        $this->linkRaw($aOther, \Ticket::class, $t);

        $this->loginAs($me);
        $_SESSION['glpiactiveprofile'][\GlpiPlugin\Erm\Rights::RISK] = READ_OWNED;
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READALL; // the legacy listing also needs to read the work
        $rows = $DB->request(['FROM' => Action_Item::getTable(), 'WHERE' => plugin_erm_addDefaultWhere(Action_Item::class)]);
        $this->assertSame([$aMine], array_map(fn($r) => (int) $r['plugin_erm_actions_id'], iterator_to_array($rows, false)));
    }

    // ---- Linking, unlinking and creating a ticket from the action (object-level authorization) ----

    /** @return array{0:mixed, 1:list<array{code:string, field:?string, message:string}>} */
    private function tryAdd(array $input): array
    {
        Issues::reset();
        $id = (new Action_Item())->add($input);
        return [$id, Issues::drain()['errors']];
    }

    /**
     * A user with the treatment right and "see own" risks, one action of an own risk and one of a foreign risk.
     *
     * @return array{me:int, mine:int, other:int}
     */
    private function limitedUser(): array
    {
        $me = $this->createUser('owner');
        ['risk' => $risk, 'action' => $mine] = $this->newRiskWithAction();
        (new Risk())->update(['id' => $risk, 'users_id' => $me]);
        ['action' => $other] = $this->newRiskWithAction();
        $this->loginAs($me);
        // What the role profile grants in a real installation: tickets and project tasks are readable
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READALL;
        $_SESSION['glpiactiveprofile']['project'] = \Project::READALL;
        $_SESSION['glpiactiveprofile']['projecttask'] = ALLSTANDARDRIGHT;
        return ['me' => $me, 'mine' => $mine, 'other' => $other];
    }

    private function hideTickets(): void
    {
        $_SESSION['glpiactiveprofile']['ticket'] = 0;
    }

    /** Count of history lines of the action about associated work. */
    private function workLog(int $actionId): array
    {
        global $DB;
        $lines = [];
        $rows = $DB->request(['FROM' => 'glpi_logs', 'WHERE' => ['itemtype' => Action::class, 'items_id' => $actionId,
            'linked_action' => \Log::HISTORY_LOG_SIMPLE_MESSAGE]]);
        foreach ($rows as $row) {
            $lines[] = $row['new_value'];
        }
        return $lines;
    }

    public function testLinkNeedsActionRight(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $t = $this->newTicket();
        $user = $this->createUser('audit');
        $this->loginAs($user);
        [$id, $errors] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $t]);
        $this->assertFalse($id);
        $this->assertSame(['not_allowed'], array_column($errors, 'code'));
        $this->assertSame(0, $this->linkCount($a));
    }

    public function testLinkNeedsToSeeTheWork(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        $this->hideTickets();
        [$id, $hidden] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $t]);
        [, $missing] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => 987654321]);
        $this->assertFalse($id);
        $this->assertSame('invalid_target', $hidden[0]['code']);
        $this->assertSame('items_id', $hidden[0]['field']);
        $this->assertSame($hidden, $missing, 'a hidden target answers exactly like a missing one');
        $this->assertSame(0, $this->linkCount($a));
    }

    /** A ticket created as administrator, then back to the previous session. */
    private function newTicketAsAdmin(): int
    {
        $saved = $_SESSION;
        $this->loginAsSuperAdmin();
        $t = $this->newTicket();
        $_SESSION = $saved;
        return $t;
    }

    private function newTaskAsAdmin(array $fields = []): int
    {
        $saved = $_SESSION;
        $this->loginAsSuperAdmin();
        $t = $this->newProjectTask($fields);
        $_SESSION = $saved;
        return $t;
    }

    public function testOwnOnlyProjectsCannotLinkForeignTask(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $task = $this->newTaskAsAdmin();
        $_SESSION['glpiactiveprofile']['project'] = \Project::READMY;
        $_SESSION['glpiactiveprofile']['projecttask'] = \ProjectTask::READMY;
        [$id, $errors] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \ProjectTask::class, 'items_id' => $task]);
        $this->assertFalse($id);
        $this->assertSame('invalid_target', $errors[0]['code']);
        $this->assertSame(0, $this->linkCount($a));
    }

    public function testCrossEntityWorkIsAccepted(): void
    {
        $this->loginAsSuperAdmin();
        $entity = (int) (new \Entity())->add(['name' => 'it-child-' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $entity);
        $t = (int) (new \Ticket())->add(['name' => 'Cross ' . bin2hex(random_bytes(3)), 'content' => 'x', 'entities_id' => $entity]);
        $this->assertGreaterThan(0, $t);
        ['mine' => $a] = $this->limitedUser();
        [$id] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $t]);
        $this->assertGreaterThan(0, (int) $id);
    }

    public function testDuplicateAndTemplate(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        [$first] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $t]);
        $this->assertGreaterThan(0, (int) $first);
        [$dup, $errors] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $t]);
        $this->assertFalse($dup);
        $this->assertSame('already_linked', $errors[0]['code']);
        $this->assertSame('items_id', $errors[0]['field']);

        $template = $this->newTaskAsAdmin(['is_template' => 1]);
        [$tpl, $tplErrors] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \ProjectTask::class, 'items_id' => $template]);
        [, $missing] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \ProjectTask::class, 'items_id' => 987654321]);
        $this->assertFalse($tpl);
        $this->assertSame('invalid_target', $tplErrors[0]['code']);
        $this->assertSame($missing, $tplErrors, 'a template answers exactly like a missing task');

        foreach ([\Computer::class, \User::class, Action_Item::class, 'Nope', ''] as $type) {
            [$bad, $badErrors] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => $type, 'items_id' => 1]);
            $this->assertFalse($bad, $type);
            $this->assertSame('invalid_itemtype', $badErrors[0]['code'], $type);
            $this->assertSame('itemtype', $badErrors[0]['field']);
        }
        $this->assertSame(1, $this->linkCount($a));
    }

    public function testLinkAndUnlinkLogLabelsWithoutTitle(): void
    {
        global $DB;
        ['mine' => $a] = $this->limitedUser();
        $title = 'Secret title ' . bin2hex(random_bytes(4));
        $t = $this->newTicketAsAdmin();
        $DB->update('glpi_tickets', ['name' => $title], ['id' => $t]);
        $this->assertSame([], $this->workLog($a));
        [$id] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $t]);
        $this->assertGreaterThan(0, (int) $id);
        $label = Action_Item::label(\Ticket::class, $t);
        $this->assertSame([sprintf(__('Associated work: %s linked', 'erm'), $label)], $this->workLog($a));
        $this->assertStringContainsString('#' . $t, $this->workLog($a)[0]);
        $this->assertTrue((new Action_Item())->delete(['id' => $id], true));
        $lines = $this->workLog($a);
        $this->assertSame([sprintf(__('Associated work: %s linked', 'erm'), $label), sprintf(__('Associated work: %s unlinked', 'erm'), $label)], $lines);
        $this->assertStringNotContainsString($title, implode(' ', $lines));
    }

    public function testUnlinkInvisibleWorkNeedsToSeeIt(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        $id = $this->linkRaw($a, \Ticket::class, $t);
        $link = new Action_Item();
        $this->assertTrue($link->getFromDB($id));
        $this->assertTrue($link->canPurgeItem(), 'work visible');
        $this->hideTickets();
        $this->assertFalse($link->canPurgeItem(), 'work not visible');
        $this->assertFalse($link->can($id, PURGE));
        $this->assertFalse((new Action_Item())->delete(['id' => $id], true));
        $this->assertSame(1, $this->linkCount($a));

        global $DB;
        $DB->update('glpi_tickets', ['is_deleted' => 1], ['id' => $t]);
        $this->assertTrue($link->canPurgeItem(), 'work in the trash');
        $DB->update('glpi_tickets', ['is_deleted' => 0], ['id' => $t]);
        $gone = $this->linkRaw($a, \Ticket::class, 987654321);
        $this->assertTrue($link->getFromDB($gone));
        $this->assertTrue($link->canPurgeItem(), 'work that does not exist');
        $this->assertTrue((new Action_Item())->delete(['id' => $gone], true));
        $this->assertSame(1, $this->linkCount($a));
    }

    public function testReadingNeedsTheRiskOfTheAction(): void
    {
        ['mine' => $mine, 'other' => $other] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        $own = $this->linkRaw($mine, \Ticket::class, $t);
        $foreign = $this->linkRaw($other, \Ticket::class, $t);
        $this->assertTrue((new Action_Item())->can($own, READ));
        $this->assertFalse((new Action_Item())->can($foreign, READ));
        $link = new Action_Item();
        $this->assertTrue($link->getFromDB($foreign));
        $this->assertFalse($link->canViewItem(), 'legacy style: load, then ask');
    }

    public function testCreatingNeedsAVisibleActionAndWork(): void
    {
        ['mine' => $mine, 'other' => $other] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        $mineInput = ['plugin_erm_actions_id' => $mine, 'itemtype' => \Ticket::class, 'items_id' => $t];
        $otherInput = ['plugin_erm_actions_id' => $other] + $mineInput;
        $this->assertFalse((new Action_Item())->can(-1, CREATE, $otherInput));
        $this->assertTrue((new Action_Item())->can(-1, CREATE, $mineInput));
        [$id, $errors] = $this->tryAdd($otherInput);
        $this->assertFalse($id);
        $this->assertSame('not_allowed', $errors[0]['code']);
        $this->assertSame(0, $this->linkCount($other));
    }

    public function testAddIgnoresAuthorAndDateFromTheInput(): void
    {
        ['me' => $me, 'mine' => $a] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        [$id] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $t,
            'users_id' => 2, 'date_creation' => '2001-01-01 00:00:00', 'comment' => 'note']);
        $this->assertGreaterThan(0, (int) $id);
        $link = new Action_Item();
        $link->getFromDB((int) $id);
        $this->assertSame($me, (int) $link->fields['users_id']);
        $this->assertNotSame('2001-01-01 00:00:00', $link->fields['date_creation']);
        $this->assertSame('note', $link->fields['comment']);
    }

    public function testUpdateChangesOnlyTheComment(): void
    {
        ['mine' => $a, 'other' => $other] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        $id = $this->linkRaw($a, \Ticket::class, $t);
        $before = (new Action_Item());
        $before->getFromDB($id);
        $this->assertTrue((new Action_Item())->can($id, UPDATE));
        $this->assertTrue((new Action_Item())->update(['id' => $id, 'comment' => 'new', 'plugin_erm_actions_id' => $other,
            'itemtype' => \ProjectTask::class, 'items_id' => 99, 'users_id' => 2]));
        $after = new Action_Item();
        $after->getFromDB($id);
        $this->assertSame('new', $after->fields['comment']);
        foreach (['plugin_erm_actions_id', 'itemtype', 'items_id', 'users_id'] as $field) {
            $this->assertEquals($before->fields[$field], $after->fields[$field], $field);
        }
    }

    public function testUpdateAndDeleteAreDeniedOnInvisibleRiskActions(): void
    {
        ['other' => $other] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        $id = $this->linkRaw($other, \Ticket::class, $t);
        $this->assertFalse((new Action_Item())->can($id, UPDATE));
        $this->assertFalse((new Action_Item())->can($id, PURGE));
        $this->assertFalse((new Action_Item())->update(['id' => $id, 'comment' => 'x']));
        $this->assertFalse((new Action_Item())->delete(['id' => $id], true));
        $row = (new Action_Item());
        $row->getFromDB($id);
        $this->assertSame('', (string) $row->fields['comment']);
        $this->assertSame(1, $this->linkCount($other));
    }

    public function testReadOnlyUserCannotWrite(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $t = $this->newTicket();
        $id = $this->linkRaw($a, \Ticket::class, $t);
        $t2 = $this->newTicket();
        $this->loginAs($this->createUser('audit'));
        $this->assertTrue((new Action_Item())->can($id, READ));
        [$new] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $t2]);
        $this->assertFalse($new);
        $this->assertFalse((new Action_Item())->update(['id' => $id, 'comment' => 'x']));
        $this->assertFalse((new Action_Item())->delete(['id' => $id], true));
        $input = ['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $t2];
        $this->assertFalse((new Action_Item())->can(-1, CREATE, $input));
        $this->assertSame(1, $this->linkCount($a));
    }

    public function testTicketDefaults(): void
    {
        ['risk' => $r, 'action' => $a] = $this->newRiskWithAction(['comment' => 'Do the thing', 'users_id' => 2]);
        $action = new Action();
        $action->getFromDB($a);
        $risk = new Risk();
        $risk->getFromDB($r);
        $d = Action_Item::ticketDefaults($action);
        $this->assertSame($action->fields['name'], $d['name']);
        $this->assertSame(2, $d['users_id_assign']);
        $this->assertStringContainsString($risk->fields['code'], $d['content']);
        $this->assertStringContainsString($risk->fields['name'], $d['content']);
        $this->assertStringContainsString('action.form.php?id=' . $a, $d['content']);
        $this->assertStringContainsString('http', $d['content']);
    }

    public function testCreateTicketFromAction(): void
    {
        global $DB;
        $owner = $this->createUser('manager');
        ['action' => $a] = $this->newRiskWithAction(['users_id' => $owner]);
        $this->loginAsSuperAdmin();
        $tickets = countElementsInTable('glpi_tickets');
        $r = Action_Item::createTicket($a, ['name' => 'From action ' . bin2hex(random_bytes(3)), 'content' => 'Body', 'users_id_assign' => $owner]);
        $this->assertTrue($r['ok'], json_encode($r));
        $this->assertSame($tickets + 1, countElementsInTable('glpi_tickets'));
        $ticket = new \Ticket();
        $this->assertTrue($ticket->getFromDB((int) $r['id']));
        $this->assertSame(0, (int) $ticket->fields['entities_id']);
        $this->assertNull($ticket->fields['time_to_resolve']);
        $this->assertSame(1, countElementsInTable('glpi_tickets_users', ['tickets_id' => $ticket->getID(), 'users_id' => 2, 'type' => \CommonITILActor::REQUESTER]));
        $this->assertSame(1, countElementsInTable('glpi_tickets_users', ['tickets_id' => $ticket->getID(), 'users_id' => $owner, 'type' => \CommonITILActor::ASSIGN]));
        $this->assertSame(1, $this->linkCount($a));
        $label = Action_Item::label(\Ticket::class, $ticket->getID());
        $this->assertSame([sprintf(__('Associated work: %s created from the action', 'erm'), $label)], $this->workLog($a));
    }

    public function testCreateTicketIsAllOrNothing(): void
    {
        global $PLUGIN_HOOKS;
        ['action' => $a] = $this->newRiskWithAction();
        $tickets = countElementsInTable('glpi_tickets');
        $previous = $PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['erm'] ?? null;
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['erm'] = [Action_Item::class => static function (Action_Item $item): void {
            $item->input = false;
        }];
        try {
            $r = Action_Item::createTicket($a, ['name' => 'Never', 'content' => 'x', 'users_id_assign' => 0]);
        } finally {
            $PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['erm'] = $previous;
        }
        $this->assertFalse($r['ok']);
        $this->assertNull($r['id']);
        $this->assertSame($tickets, countElementsInTable('glpi_tickets'));
        $this->assertSame(0, $this->linkCount($a));
        $this->assertSame([], $this->workLog($a));
    }

    /** Spec point 4: a default ticket template with a mandatory field; the behaviour observed is recorded in the report. */
    public function testCreateTicketWithMandatoryTemplateField(): void
    {
        global $DB;
        ['action' => $a] = $this->newRiskWithAction();
        $DB->insert('glpi_tickettemplates', ['name' => 'it-mandatory-' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'is_recursive' => 1]);
        $template = (int) $DB->insertId();
        $DB->insert('glpi_tickettemplatemandatoryfields', ['tickettemplates_id' => $template, 'num' => 7]);
        $DB->update('glpi_entities', ['tickettemplates_id' => $template], ['id' => 0]);
        $this->loginAsSuperAdmin();
        $_SESSION['glpiactiveprofile']['tickettemplates_id'] = $template;
        $used = (new \Ticket())->getITILTemplateToUse(0, \Ticket::INCIDENT_TYPE, 0, 0);
        $this->assertSame($template, (int) $used->getID(), 'the template with the mandatory field is the one in force');
        $tickets = countElementsInTable('glpi_tickets');
        $links = $this->linkCount($a);
        $r = Action_Item::createTicket($a, ['name' => 'Template ' . bin2hex(random_bytes(3)), 'content' => 'x', 'users_id_assign' => 0]);
        $this->assertSame($tickets + (int) $r['ok'], countElementsInTable('glpi_tickets'));
        $this->assertSame($links + (int) $r['ok'], $this->linkCount($a));
        if (!$r['ok']) {
            $this->assertSame('ticket_rejected', $r['errors'][0]['code']);
        }
    }

    public function testCreateTicketNeedsTicketRight(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READALL; // sees tickets but cannot create them
        $tickets = countElementsInTable('glpi_tickets');
        $r = Action_Item::createTicket($a, ['name' => 'No', 'content' => 'x', 'users_id_assign' => 0]);
        $this->assertFalse($r['ok']);
        $this->assertSame('not_allowed', $r['errors'][0]['code']);
        $this->assertSame($tickets, countElementsInTable('glpi_tickets'));
        $this->assertSame(0, $this->linkCount($a));
    }

    public function testCreateTicketNeedsTheActionRight(): void
    {
        ['other' => $other] = $this->limitedUser();
        $_SESSION['glpiactiveprofile']['ticket'] = ALLSTANDARDRIGHT | \Ticket::READALL;
        $r = Action_Item::createTicket($other, ['name' => 'No', 'content' => 'x', 'users_id_assign' => 0]);
        $this->assertFalse($r['ok']);
        $this->assertSame('not_allowed', $r['errors'][0]['code']);
        $this->assertSame(0, $this->linkCount($other));
    }

    public function testStrictItemsId(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        [, $missing] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => 987654321]);
        foreach ([[$t], "$t abc", '1e2', -3, 0, '', null, 1.5] as $bad) {
            [$id, $errors] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $bad]);
            $this->assertFalse($id, var_export($bad, true));
            $this->assertSame($missing, $errors, var_export($bad, true));
        }
        [$ok] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => (string) $t]);
        $this->assertGreaterThan(0, (int) $ok);
    }

    public function testInvisibleDuplicateAnswersLikeAMissingTarget(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        $this->linkRaw($a, \Ticket::class, $t);
        $this->hideTickets();
        [$id, $dup] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => $t]);
        [, $missing] = $this->tryAdd(['plugin_erm_actions_id' => $a, 'itemtype' => \Ticket::class, 'items_id' => 987654321]);
        $this->assertFalse($id);
        $this->assertSame($missing, $dup);
        $this->assertSame(1, $this->linkCount($a));
    }

    public function testDeleteWorksWhenTheWorkIsTrashedOrMissing(): void
    {
        global $DB;
        ['mine' => $a] = $this->limitedUser();
        $t = $this->newTicketAsAdmin();
        $trashed = $this->linkRaw($a, \Ticket::class, $t);
        $DB->update('glpi_tickets', ['is_deleted' => 1], ['id' => $t]);
        $this->hideTickets();
        $this->assertTrue((new Action_Item())->delete(['id' => $trashed], true));
        $gone = $this->linkRaw($a, \Ticket::class, 987654321);
        $this->assertTrue((new Action_Item())->delete(['id' => $gone], true));
        $this->assertSame(0, $this->linkCount($a));
    }

    /** A user who creates tickets (own only) but cannot assign them. */
    private function ticketCreator(): array
    {
        $users = $this->limitedUser();
        $_SESSION['glpiactiveprofile']['ticket'] = CREATE | \Ticket::READMY;
        return $users;
    }

    public function testLimitedUserCreatesTicketWithoutAssignee(): void
    {
        ['me' => $me, 'mine' => $a] = $this->ticketCreator();
        $action = new Action();
        $action->getFromDB($a);
        $responsible = $this->createUser('manager');
        $r = Action_Item::createTicket($a, ['name' => 'Limited', 'content' => 'x', 'users_id_assign' => $responsible]);
        $this->assertTrue($r['ok'], json_encode($r));
        $this->assertSame(['assign_dropped'], array_column($r['warnings'], 'code'));
        $ticket = new \Ticket();
        $this->assertTrue($ticket->getFromDB((int) $r['id']));
        $this->assertSame((int) $action->fields['entities_id'], (int) $ticket->fields['entities_id']);
        $this->assertSame(1, countElementsInTable('glpi_tickets_users', ['tickets_id' => $ticket->getID(), 'users_id' => $me, 'type' => \CommonITILActor::REQUESTER]));
        $this->assertSame(0, countElementsInTable('glpi_tickets_users', ['tickets_id' => $ticket->getID(), 'type' => \CommonITILActor::ASSIGN]));
        $this->assertSame(1, $this->linkCount($a));
    }

    public function testAssigneeIsDroppedWhenInvalid(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        ['action' => $a] = $this->newRiskWithAction();
        $inactive = $this->createUser('manager');
        $DB->update('glpi_users', ['is_active' => 0], ['id' => $inactive]);
        foreach ([$inactive, 987654321] as $bad) {
            $this->loginAsSuperAdmin();
            $r = Action_Item::createTicket($a, ['name' => 'Bad assignee', 'content' => 'x', 'users_id_assign' => $bad]);
            $this->assertTrue($r['ok'], json_encode($r));
            $this->assertSame(['assign_dropped'], array_column($r['warnings'], 'code'), (string) $bad);
            $this->assertSame(0, countElementsInTable('glpi_tickets_users', ['tickets_id' => $r['id'], 'type' => \CommonITILActor::ASSIGN]));
        }
    }

    public function testChildEntityUserCannotCreateTicketInParentEntity(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $child = (int) (new \Entity())->add(['name' => 'it-child-' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        ['risk' => $risk, 'action' => $a] = $this->newRiskWithAction();
        $DB->update('glpi_plugin_erm_risks', ['is_recursive' => 1], ['id' => $risk]);
        $DB->update('glpi_plugin_erm_actions', ['is_recursive' => 1], ['id' => $a]);
        $DB->insert('glpi_users', ['name' => 'it-child-user-' . bin2hex(random_bytes(3)), 'is_active' => 1, 'authtype' => 1]);
        $uid = (int) $DB->insertId();
        $DB->insert('glpi_profiles_users', ['users_id' => $uid, 'profiles_id' => $this->roleProfile('owner'),
            'entities_id' => $child, 'is_recursive' => 0, 'is_dynamic' => 0]);
        (new Risk())->update(['id' => $risk, 'users_id' => $uid]);
        $this->loginAs($uid);
        $_SESSION['glpiactiveprofile']['ticket'] = ALLSTANDARDRIGHT | \Ticket::READALL;
        $tickets = countElementsInTable('glpi_tickets');
        $r = Action_Item::createTicket($a, ['name' => 'Parent', 'content' => 'x', 'users_id_assign' => 0]);
        $this->assertFalse($r['ok'], json_encode($r));
        $this->assertSame('not_allowed', $r['errors'][0]['code']);
        $this->assertSame($tickets, countElementsInTable('glpi_tickets'));
        $this->assertSame(0, $this->linkCount($a));
    }
}
