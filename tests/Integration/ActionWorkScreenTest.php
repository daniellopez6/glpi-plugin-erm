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
use GlpiPlugin\Erm\MySpace;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Risk;

/** Tabs, badges and list column of the work associated to actions. */
final class ActionWorkScreenTest extends IntegrationTestCase
{
    use ActionWorkFixtures;

    /** @return array{me:int, mine:int, other:int, risk:int} a user who owns one risk (and sees only its actions) */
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
        return ['me' => $me, 'mine' => $mine, 'other' => $other, 'risk' => $risk];
    }

    /** Runs the callback as administrator and goes back to the previous session. */
    private function asAdmin(callable $fn): mixed
    {
        $saved = $_SESSION;
        $this->loginAsSuperAdmin();
        $out = $fn();
        $_SESSION = $saved;
        return $out;
    }

    private function render(callable $fn): string
    {
        ob_start();
        try {
            $fn();
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    private function badgeOf(int $actionId): string
    {
        ActionExecution::resetCache();
        return ActionExecution::badge(ActionExecution::forActions([$actionId], ActionExecution::now())[$actionId]);
    }

    public function testActionTabShowsBadgeAndHiddenCount(): void
    {
        ['mine' => $a, 'me' => $me] = $this->limitedUser();
        $visibleName = '<b>Visible ' . bin2hex(random_bytes(3)) . '</b>';
        $hiddenName = 'Secret ' . bin2hex(random_bytes(4));
        [$visible, $hidden] = $this->asAdmin(function () use ($visibleName, $hiddenName): array {
            return [$this->newTicket(['status' => 2]), $this->newTicket(['status' => 2])];
        });
        global $DB;
        $DB->update('glpi_tickets', ['name' => $visibleName], ['id' => $visible]);
        $DB->update('glpi_tickets', ['name' => $hiddenName], ['id' => $hidden]);
        $DB->insert('glpi_tickets_users', ['tickets_id' => $visible, 'users_id' => $me, 'type' => 1]);
        $this->linkRaw($a, \Ticket::class, $visible);
        $this->linkRaw($a, \Ticket::class, $hidden);
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READMY;

        $adminBadge = $this->asAdmin(fn() => $this->badgeOf($a));
        ActionExecution::resetCache();
        $action = new Action();
        $action->getFromDB($a);
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($action));

        $this->assertStringContainsString($adminBadge, $html, 'same computed status as the administrator sees');
        $this->assertStringContainsString(htmlescape($visibleName), $html);
        $this->assertStringNotContainsString($visibleName, $html, 'titles are escaped');
        $this->assertStringContainsString(sprintf(_n('%d associated item you cannot see', '%d associated items you cannot see', 1, 'erm'), 1), $html);
        $this->assertStringNotContainsString($hiddenName, $html);
        $this->assertDoesNotMatchRegularExpression('/(#|id=|value="|items_id=)' . $hidden . '(?!\d)/', $html);
    }

    public function testReverseTabOnTicket(): void
    {
        ['mine' => $mine, 'other' => $other] = $this->limitedUser();
        $ticket = $this->asAdmin(fn() => $this->newTicket(['status' => 2]));
        $this->linkRaw($mine, \Ticket::class, $ticket);
        $this->linkRaw($other, \Ticket::class, $ticket);
        $mineName = (string) countElementsInTable('glpi_plugin_erm_actions') . 'x';
        global $DB;
        $DB->update(Action::getTable(), ['name' => 'Mine ' . $mineName], ['id' => $mine]);
        $DB->update(Action::getTable(), ['name' => 'Foreign ' . $mineName], ['id' => $other]);

        $t = new \Ticket();
        $t->getFromDB($ticket);
        $tab = (new Action_Item())->getTabNameForItem($t);
        $this->assertStringContainsString(__('ERM actions', 'erm'), $tab);
        $this->assertMatchesRegularExpression('/badge[^>]*>1</', $tab, 'the counter only counts what the user can see');
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($t));
        $this->assertStringContainsString('Mine ' . $mineName, $html);
        $this->assertStringNotContainsString('Foreign ' . $mineName, $html);

        // Without the right to see risks there is no tab at all
        $_SESSION['glpiactiveprofile'][Rights::RISK] = 0;
        $this->assertSame('', (new Action_Item())->getTabNameForItem($t));
        $this->assertSame('', $this->render(fn() => Action_Item::displayTabContentForItem($t)));
    }

    public function testNoTabWhenNothingVisible(): void
    {
        ['other' => $other] = $this->limitedUser();
        $t1 = $this->asAdmin(fn() => $this->newTicket());
        $t2 = $this->asAdmin(fn() => $this->newTicket());
        $this->linkRaw($other, \Ticket::class, $t1);
        $item = new Action_Item();
        foreach ([$t1, $t2] as $id) {
            $t = new \Ticket();
            $t->getFromDB($id);
            $this->assertSame('', $item->getTabNameForItem($t), 'hidden actions and no actions look the same');
        }
        $this->assertSame('', $item->getTabNameForItem(new \Ticket()), 'new item');
    }

    public function testReverseTabOnProjectTask(): void
    {
        ['mine' => $mine] = $this->limitedUser();
        $task = $this->asAdmin(fn() => $this->newProjectTask());
        $this->linkRaw($mine, \ProjectTask::class, $task);
        $t = new \ProjectTask();
        $t->getFromDB($task);
        $this->assertStringContainsString(__('ERM actions', 'erm'), (new Action_Item())->getTabNameForItem($t));
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($t));
        $this->assertStringContainsString('Action ', $html);
    }

    public function testCreateTicketButtonNeedsBothRights(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $action = new Action();
        $action->getFromDB($a);
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READALL;
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($action));
        $this->assertStringNotContainsString('name="create_ticket"', $html);

        $_SESSION['glpiactiveprofile']['ticket'] = ALLSTANDARDRIGHT | \Ticket::READALL;
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($action));
        $this->assertStringContainsString('name="create_ticket"', $html);

        $audit = $this->createUser('audit');
        $this->loginAs($audit);
        $_SESSION['glpiactiveprofile']['ticket'] = ALLSTANDARDRIGHT | \Ticket::READALL;
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($action));
        $this->assertStringNotContainsString('name="create_ticket"', $html, 'cannot edit the action');
    }

    public function testTreatmentTabLoadsInOneBatch(): void
    {
        $this->loginAsSuperAdmin();
        ['risk' => $risk] = $this->newRiskWithAction();
        for ($i = 0; $i < 9; $i++) {
            $id = (int) (new Action())->add(['name' => 'Bulk ' . $i, 'plugin_erm_risks_id' => $risk]);
            $this->linkRaw($id, \Ticket::class, $this->newTicket(['status' => 2]));
        }
        $r = new Risk();
        $r->getFromDB($risk);
        ActionExecution::resetCache();
        $before = ActionExecution::callCount();
        $html = $this->render(fn() => Action::displayTabContentForItem($r));
        $this->assertSame(1, ActionExecution::callCount() - $before, 'one batch per tab');
        $this->assertLessThanOrEqual(5, ActionExecution::lastQueryCount());
        $this->assertStringContainsString(__('Execution', 'erm'), $html);
        $this->assertSame(10, substr_count($html, 'erm-exec-badge'));
    }

    public function testSearchColumn(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $this->linkRaw($a, \Ticket::class, $this->newTicket(['status' => 2]));
        $option = (new Action())->rawSearchOptions();
        $found = array_values(array_filter($option, fn($o) => ($o['id'] ?? null) === 13));
        $this->assertCount(1, $found);
        $this->assertSame(__('Execution', 'erm'), $found[0]['name']);
        $this->assertTrue($found[0]['nosearch'] && $found[0]['nosort'] && $found[0]['massiveaction'] === false);

        ActionExecution::resetCache();
        $before = ActionExecution::callCount();
        $one = \Plugin::doOneHook('erm', 'giveItem', Action::class, 13, ['id' => $a], 'GlpiPlugin\Erm\Action_13');
        $two = plugin_erm_giveItem(Action::class, 13, ['id' => $a], 0);
        $this->assertSame($this->badgeOf($a), $one);
        $this->assertSame($one, $two);
        $this->assertSame(1, ActionExecution::callCount() - $before - 1, 'second call served from the memo');
        $this->assertSame('', plugin_erm_giveItem(Action::class, 1, ['id' => $a], 0));
    }

    public function testRiskSummaryCountsDiscrepancies(): void
    {
        ['risk' => $risk, 'action' => $a] = $this->newRiskWithAction(['status' => 'done']);
        (new Risk())->update(['id' => $risk, 'treatment' => 'mitigate']);
        $r = new Risk();
        $r->getFromDB($risk);
        $this->assertStringNotContainsString(sprintf(__('Discrepancies between declared and actual work: %d', 'erm'), 0), $r->treatmentPlanSummary());
        $this->linkRaw($a, \Ticket::class, $this->newTicket(['status' => 2]));
        $this->assertStringContainsString(sprintf(__('Discrepancies between declared and actual work: %d', 'erm'), 1), $r->treatmentPlanSummary());
    }

    public function testMySpaceShowsBadge(): void
    {
        ['action' => $a] = $this->newRiskWithAction(['users_id' => 2]);
        $this->linkRaw($a, \Ticket::class, $this->newTicket(['status' => 2]));
        $html = $this->render(fn() => MySpace::show());
        $this->assertStringContainsString($this->badgeOf($a), $html);
    }

    public function testActionFormShowsBadge(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $this->linkRaw($a, \Ticket::class, $this->newTicket(['status' => 2]));
        $action = new Action();
        $action->getFromDB($a);
        $html = $this->render(fn() => $action->showForm($a));
        $this->assertStringContainsString($this->badgeOf($a), $html);
    }

    public function testTabIsRegistered(): void
    {
        ['action' => $a] = $this->newRiskWithAction();
        $action = new Action();
        $action->getFromDB($a);
        $keys = array_keys($action->defineAllTabs());
        $this->assertSame(1, count(array_filter($keys, fn($k) => str_starts_with((string) $k, Action_Item::class))));
        $ticket = $this->newTicket();
        $t = new \Ticket();
        $t->getFromDB($ticket);
        $this->assertContains(Action_Item::class, \CommonGLPI::getOtherTabs(\Ticket::class));
    }
}
