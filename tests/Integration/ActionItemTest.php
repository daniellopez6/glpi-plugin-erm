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
use GlpiPlugin\Erm\Risk;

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
        $this->expectException(\Throwable::class);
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
        $rows = $DB->request(['FROM' => Action_Item::getTable(), 'WHERE' => plugin_erm_addDefaultWhere(Action_Item::class)]);
        $this->assertSame([$aMine], array_map(fn($r) => (int) $r['plugin_erm_actions_id'], iterator_to_array($rows, false)));
    }
}
