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

    public function testTreatmentPlanNamesOpenTheAction(): void
    {
        ['risk' => $riskId, 'action' => $a] = $this->newRiskWithAction();
        $this->loginAsSuperAdmin();
        $risk = new Risk();
        $risk->getFromDB($riskId);
        $html = $this->render(fn() => Action::displayTabContentForItem($risk));
        $this->assertMatchesRegularExpression('#<a href="[^"]*front/action\.form\.php\?id=' . $a . '">#', $html);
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

    public function testEveryLabelOfTheActionTabNamesAControl(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $_SESSION['glpiactiveprofile']['ticket'] = ALLSTANDARDRIGHT | \Ticket::READALL;
        $this->linkRaw($a, \Ticket::class, $this->asAdmin(fn() => $this->newTicket()));
        $action = new Action();
        $action->getFromDB($a);
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($action));
        $this->assertGreaterThan(4, preg_match_all('/<label[^>]*\sfor="([^"]+)"/', $html, $m), 'the forms are rendered');
        foreach ($m[1] as $for) {
            $this->assertMatchesRegularExpression('/\sid="' . preg_quote($for, '/') . '"/', $html, "label for=$for has a control");
        }
        // Every label of the forms has a "for"
        $this->assertSame(0, preg_match_all('/<label class="form-label">/', $html));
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

        $expected = $this->badgeOf($a);
        ActionExecution::resetCache();
        $before = ActionExecution::callCount();
        $one = \Plugin::doOneHook('erm', 'giveItem', Action::class, 13, ['id' => $a], 'GlpiPlugin\Erm\Action_13');
        $two = plugin_erm_giveItem(Action::class, 13, ['id' => $a], 0);
        $this->assertSame($expected, $one);
        $this->assertSame($expected, $two);
        $this->assertSame(1, ActionExecution::callCount() - $before, 'two calls for the same action load it once');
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

    public function testActionTabLoadsWorkOnce(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $this->linkRaw($a, \Ticket::class, $this->asAdmin(fn() => $this->newTicket(['status' => 2])));
        $this->linkRaw($a, \ProjectTask::class, $this->asAdmin(fn() => $this->newProjectTask()));
        $action = new Action();
        $action->getFromDB($a);
        $before = ActionExecution::callCount();
        $this->render(fn() => Action_Item::displayTabContentForItem($action));
        $this->assertSame(1, ActionExecution::callCount() - $before);
    }

    /** Names the dropdown of the given itemtype would offer to the current user (through the same code as the ajax page). */
    private function dropdownOffers(string $itemtype, string $search = ''): string
    {
        $_SESSION['glpiidortokens'] = [];
        Action_Item::pickers();
        $post = null;
        foreach ($_SESSION['glpiidortokens'] as $token => $data) {
            // Dropdown::show() registers two tokens; the one with the condition is the one the page uses
            if ($data['itemtype'] === $itemtype && array_key_exists('condition', $data)) {
                $post = ['_idor_token' => $token, 'itemtype' => $itemtype, 'page' => 1, 'page_limit' => 100, 'searchText' => $search,
                    'display_emptychoice' => 0] + $data;
            }
        }
        $this->assertNotNull($post, "a picker exists for $itemtype");
        return (string) \Dropdown::getDropdownValue($post, true);
    }

    public function testProjectTaskPickerHidesUnreadableTasks(): void
    {
        global $DB;
        ['me' => $me] = $this->limitedUser();
        [$mine, $foreign, $template] = $this->asAdmin(fn() => [$this->newProjectTask(), $this->newProjectTask(), $this->newProjectTask(['is_template' => 1])]);
        $DB->update('glpi_projecttasks', ['name' => 'OwnTask' . $mine, 'users_id' => $me], ['id' => $mine]);
        $DB->update('glpi_projecttasks', ['name' => 'SecretTask' . $foreign], ['id' => $foreign]);
        $DB->update('glpi_projecttasks', ['name' => 'TemplateTask' . $template], ['id' => $template]);
        $_SESSION['glpiactiveprofile']['project'] = \Project::READMY;
        $_SESSION['glpiactiveprofile']['projecttask'] = \ProjectTask::READMY;
        $this->assertTrue((new \ProjectTask())->can($mine, READ));
        $this->assertFalse((new \ProjectTask())->can($foreign, READ));

        $json = $this->dropdownOffers(\ProjectTask::class);
        $this->assertStringContainsString('OwnTask' . $mine, $json);
        $this->assertStringNotContainsString('SecretTask' . $foreign, $json);
        $this->assertStringNotContainsString('TemplateTask' . $template, $json);
        $this->assertStringNotContainsString('"id":' . $foreign . ',', $json);

        // A task of a project the user belongs to (team) is offered too
        $DB->insert('glpi_projectteams', ['projects_id' => (int) $DB->request(['SELECT' => 'projects_id', 'FROM' => 'glpi_projecttasks', 'WHERE' => ['id' => $foreign]])->current()['projects_id'],
            'itemtype' => 'User', 'items_id' => $me]);
        $this->assertStringContainsString('SecretTask' . $foreign, $this->dropdownOffers(\ProjectTask::class));

        // Without any right on projects nothing is offered
        $_SESSION['glpiactiveprofile']['project'] = 0;
        $_SESSION['glpiactiveprofile']['projecttask'] = 0;
        $this->assertStringNotContainsString('OwnTask', $this->dropdownOffers(\ProjectTask::class));
    }

    public function testTicketPickerHidesUnreadableTickets(): void
    {
        global $DB;
        ['me' => $me] = $this->limitedUser();
        [$mine, $foreign] = $this->asAdmin(fn() => [$this->newTicket(), $this->newTicket()]);
        $DB->update('glpi_tickets', ['name' => 'OwnTicket' . $mine], ['id' => $mine]);
        $DB->update('glpi_tickets', ['name' => 'SecretTicket' . $foreign], ['id' => $foreign]);
        $DB->insert('glpi_tickets_users', ['tickets_id' => $mine, 'users_id' => $me, 'type' => 1]);
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READMY;
        $json = $this->dropdownOffers(\Ticket::class);
        $this->assertStringContainsString('OwnTicket' . $mine, $json);
        $this->assertStringNotContainsString('SecretTicket' . $foreign, $json);
    }

    public function testHiddenProjectTaskIsOnlyCounted(): void
    {
        global $DB;
        ['mine' => $a, 'me' => $me] = $this->limitedUser();
        [$visible, $hidden] = $this->asAdmin(fn() => [$this->newProjectTask(), $this->newProjectTask()]);
        $DB->update('glpi_projecttasks', ['name' => 'VisibleTask' . $visible, 'users_id' => $me], ['id' => $visible]);
        $DB->update('glpi_projecttasks', ['name' => 'HiddenTask' . $hidden], ['id' => $hidden]);
        $this->linkRaw($a, \ProjectTask::class, $visible);
        $this->linkRaw($a, \ProjectTask::class, $hidden);
        $_SESSION['glpiactiveprofile']['project'] = \Project::READMY;
        $_SESSION['glpiactiveprofile']['projecttask'] = \ProjectTask::READMY;
        $action = new Action();
        $action->getFromDB($a);
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($action));
        $this->assertStringContainsString('VisibleTask' . $visible, $html);
        $this->assertStringContainsString(sprintf(_n('%d associated item you cannot see', '%d associated items you cannot see', 1, 'erm'), 1), $html);
        $this->assertStringNotContainsString('HiddenTask' . $hidden, $html);
        $this->assertDoesNotMatchRegularExpression('/(#|id=|value="|items_id=)' . $hidden . '(?!\d)/', $html);
    }

    public function testReverseTabHidesRiskOfAnotherEntity(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $e1 = (int) (new \Entity())->add(['name' => 'it-e1-' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $e2 = (int) (new \Entity())->add(['name' => 'it-e2-' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $ticket = (int) (new \Ticket())->add(['name' => 'T', 'content' => 'x', 'entities_id' => $e1]);
        $risk = (int) (new Risk())->add(['name' => 'Foreign risk', 'entities_id' => $e2, 'plugin_erm_categories_id' => $this->categoryId()]);
        $action = (int) (new Action())->add(['name' => 'Foreign action', 'plugin_erm_risks_id' => $risk]);
        $this->assertGreaterThan(0, $ticket * $risk * $action);
        $this->linkRaw($action, \Ticket::class, $ticket);
        $me = $this->createUser('owner');
        $DB->update('glpi_profiles_users', ['entities_id' => $e1, 'is_recursive' => 0], ['users_id' => $me]);
        (new Risk())->update(['id' => $risk, 'users_id' => $me]);
        $this->loginAs($me);
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READALL;
        $t = new \Ticket();
        $this->assertTrue($t->getFromDB($ticket));
        $this->assertSame('', (new Action_Item())->getTabNameForItem($t));
        $this->assertSame('', $this->render(fn() => Action_Item::displayTabContentForItem($t)));
    }

    public function testMarkupInNamesIsEscaped(): void
    {
        global $DB;
        ['mine' => $a, 'risk' => $risk] = $this->limitedUser();
        $DB->update(Action::getTable(), ['name' => '<img src=x onerror=alert(1)>Act'], ['id' => $a]);
        $DB->update(Risk::getTable(), ['name' => '<script>alert(2)</script>Rsk'], ['id' => $risk]);
        $ticket = $this->asAdmin(fn() => $this->newTicket());
        $this->linkRaw($a, \Ticket::class, $ticket);
        $t = new \Ticket();
        $t->getFromDB($ticket);
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($t));
        $this->assertStringContainsString('Act', $html);
        $this->assertStringContainsString('Rsk', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<script>alert(2)', $html);
    }

    /** Everything the page could post for the itemtype: every registered token, bare or not, and the conditioned one without its condition. */
    private function allDropdownResponses(string $itemtype): string
    {
        $_SESSION['glpiidortokens'] = [];
        Action_Item::pickers();
        $out = '';
        $count = 0;
        foreach ($_SESSION['glpiidortokens'] as $token => $data) {
            if ($data['itemtype'] !== $itemtype) {
                continue;
            }
            $count++;
            $post = ['_idor_token' => $token, 'itemtype' => $itemtype, 'page' => 1, 'page_limit' => 500, 'searchText' => '',
                'display_emptychoice' => 0] + $data;
            $out .= (string) \Dropdown::getDropdownValue($post, true);
            unset($post['condition']);
            $out .= (string) \Dropdown::getDropdownValue($post, true);
        }
        $this->assertSame(1, $count, "exactly one token is registered for $itemtype, and it carries the condition");
        return $out;
    }

    public function testNoUnconditionedTokenForTheProjectTaskPicker(): void
    {
        global $DB;
        ['me' => $me] = $this->limitedUser();
        [$mine, $foreign] = $this->asAdmin(fn() => [$this->newProjectTask(), $this->newProjectTask()]);
        $DB->update('glpi_projecttasks', ['name' => 'OwnTask' . $mine, 'users_id' => $me], ['id' => $mine]);
        $DB->update('glpi_projecttasks', ['name' => 'SecretTask' . $foreign], ['id' => $foreign]);
        $_SESSION['glpiactiveprofile']['project'] = \Project::READMY;
        $_SESSION['glpiactiveprofile']['projecttask'] = \ProjectTask::READMY;
        $all = $this->allDropdownResponses(\ProjectTask::class);
        $this->assertStringNotContainsString('SecretTask' . $foreign, $all);
        $this->assertStringNotContainsString('"id":' . $foreign . ',', $all);
    }

    /** @return array{me:int, foreign:int, projects_id:int} a task the user does not own, in a project that is not the user's */
    private function foreignTask(): array
    {
        global $DB;
        ['me' => $me] = $this->limitedUser();
        $foreign = $this->asAdmin(fn() => $this->newProjectTask());
        $DB->update('glpi_projecttasks', ['name' => 'SecretTask' . $foreign], ['id' => $foreign]);
        $project = (int) $DB->request(['SELECT' => 'projects_id', 'FROM' => 'glpi_projecttasks', 'WHERE' => ['id' => $foreign]])->current()['projects_id'];
        return ['me' => $me, 'foreign' => $foreign, 'projects_id' => $project];
    }

    public function testPickerReadAllShowsEveryTask(): void
    {
        ['foreign' => $f] = $this->foreignTask();
        $_SESSION['glpiactiveprofile']['project'] = \Project::READALL;
        $this->assertStringContainsString('SecretTask' . $f, $this->dropdownOffers(\ProjectTask::class, 'SecretTask'));
    }

    public function testPickerProjectManagerGroupAndTeamGroup(): void
    {
        global $DB;
        ['me' => $me, 'foreign' => $f, 'projects_id' => $project] = $this->foreignTask();
        $group = $this->createGroup([$me]);
        \Session::loadGroups();
        $_SESSION['glpiactiveprofile']['project'] = \Project::READMY;
        $_SESSION['glpiactiveprofile']['projecttask'] = 0;
        $this->assertStringNotContainsString('SecretTask' . $f, $this->dropdownOffers(\ProjectTask::class));

        // The group manages the project
        $DB->update('glpi_projects', ['groups_id' => $group], ['id' => $project]);
        $this->assertStringContainsString('SecretTask' . $f, $this->dropdownOffers(\ProjectTask::class));
        $DB->update('glpi_projects', ['groups_id' => 0], ['id' => $project]);
        $this->assertStringNotContainsString('SecretTask' . $f, $this->dropdownOffers(\ProjectTask::class));

        // The group is in the team of the project
        $DB->insert('glpi_projectteams', ['projects_id' => $project, 'itemtype' => 'Group', 'items_id' => $group]);
        $this->assertStringContainsString('SecretTask' . $f, $this->dropdownOffers(\ProjectTask::class));
    }

    public function testPickerTaskTeam(): void
    {
        global $DB;
        ['me' => $me, 'foreign' => $f] = $this->foreignTask();
        $group = $this->createGroup([$me]);
        \Session::loadGroups();
        $_SESSION['glpiactiveprofile']['project'] = 0;
        $_SESSION['glpiactiveprofile']['projecttask'] = \ProjectTask::READMY;
        $this->assertStringNotContainsString('SecretTask' . $f, $this->dropdownOffers(\ProjectTask::class));
        $DB->insert('glpi_projecttaskteams', ['projecttasks_id' => $f, 'itemtype' => 'Group', 'items_id' => $group]);
        $this->assertStringContainsString('SecretTask' . $f, $this->dropdownOffers(\ProjectTask::class));
        $DB->delete('glpi_projecttaskteams', ['projecttasks_id' => $f]);
        $DB->insert('glpi_projecttaskteams', ['projecttasks_id' => $f, 'itemtype' => 'User', 'items_id' => $me]);
        $this->assertStringContainsString('SecretTask' . $f, $this->dropdownOffers(\ProjectTask::class));
    }

    /** A risk with one action (declared done) whose only ticket is still open: discrepancy. */
    private function riskWith(string $declared, ?array $ticket, ?string $due = null): array
    {
        ['risk' => $risk, 'action' => $action] = $this->newRiskWithAction(['status' => $declared] + ($due ? ['due_date' => $due] : []));
        if ($ticket !== null) {
            $this->linkRaw($action, \Ticket::class, $this->newTicket($ticket));
        }
        return ['risk' => $risk, 'action' => $action];
    }

    public function testContextualHelpOnTheActionTabAndTheModal(): void
    {
        ['mine' => $a] = $this->limitedUser();
        $_SESSION['glpiactiveprofile']['ticket'] = ALLSTANDARDRIGHT | \Ticket::READALL;
        $action = new Action();
        $action->getFromDB($a);
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($action));
        $this->assertStringContainsString(htmlescape(__('How associated work works', 'erm')), $html);
        $lines = ['No evidence: no work is linked.', 'Planned: the linked work has not started.',
            'In progress: some linked work is being done.', 'Delayed: the due date has passed and the linked work is not finished.',
            'Done: all the linked work is closed.'];
        foreach ($lines as $line) {
            $this->assertStringContainsString(htmlescape(__($line, 'erm')), $html);
        }
        $this->assertStringContainsString(htmlescape(__('The requester is you and the assignee is the action owner (left out, with a warning, if they cannot be assigned). The ticket takes the action\'s entity. The ticket and the link are created together or not at all.', 'erm')), $html);
    }

    public function testContextualHelpOnTheReverseTabs(): void
    {
        ['mine' => $mine] = $this->limitedUser();
        $ticket = $this->asAdmin(fn() => $this->newTicket(['status' => 2]));
        $this->linkRaw($mine, \Ticket::class, $ticket);
        $t = new \Ticket();
        $t->getFromDB($ticket);
        $html = $this->render(fn() => Action_Item::displayTabContentForItem($t));
        $this->assertStringContainsString(htmlescape(__('Actions of corporate risk treatment plans that this ticket carries out. Informational only: nothing here changes the ticket.', 'erm')), $html);
        $this->assertStringNotContainsString(htmlescape(__('that this project task carries out', 'erm')), $html);
    }

    public function testDashboardCardExplainsItsFigures(): void
    {
        $this->loginAsSuperAdmin();
        $card = $this->render(fn() => \GlpiPlugin\Erm\Dashboard::show());
        $this->assertStringContainsString(htmlescape(__('How to read this card', 'erm')), $card);
        $this->assertStringContainsString(htmlescape(__('Click: risks with actions without evidence', 'erm')), $card);
        $this->assertStringContainsString('noevidence=1', $card);
    }

    public function testDashboardCardAndDrillDown(): void
    {
        $this->loginAsSuperAdmin();
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $lastWeek = date('Y-m-d', strtotime('-7 days'));
        $discrepancy = $this->riskWith('done', ['status' => 2]);
        $late = $this->riskWith('done', ['status' => 5, 'solvedate' => date('Y-m-d H:i:s')], $lastWeek);
        $onTime = $this->riskWith('done', ['status' => 5, 'solvedate' => $lastWeek . ' 10:00:00'], $yesterday);
        $none = $this->riskWith('planned', null);
        $cancelled = $this->riskWith('cancelled', null);

        $risks = array_values(array_filter(Risk::activeRisks(), fn($r) => in_array((int) $r['id'], [
            $discrepancy['risk'], $late['risk'], $onTime['risk'], $none['risk'], $cancelled['risk']], true)));
        $this->assertCount(5, $risks);
        $x = \GlpiPlugin\Erm\Dashboard::execution($risks);
        $this->assertSame(['total' => 4, 'withEvidence' => 3, 'onTime' => 1, 'onTimeBase' => 2, 'discrepancies' => 1], $x['summary']);
        $this->assertSame([$none['risk']], $x['sets']['noevidence']);
        $this->assertSame([$late['risk']], $x['sets']['latework']);
        $this->assertSame([$discrepancy['risk']], $x['sets']['discrepancy']);

        // One batch for the whole dashboard, however many risks there are
        $before = ActionExecution::callCount();
        \GlpiPlugin\Erm\Dashboard::execution($risks);
        $this->assertSame($before + 1, ActionExecution::callCount());
        $fiveQueries = ActionExecution::lastQueryCount();
        \GlpiPlugin\Erm\Dashboard::execution(array_slice($risks, 0, 1));
        $this->assertSame($fiveQueries, ActionExecution::lastQueryCount(), 'same queries for 1 risk as for 5');
        $before = ActionExecution::callCount();
        $this->assertSame(['summary' => ['total' => 0, 'withEvidence' => 0, 'onTime' => 0, 'onTimeBase' => 0, 'discrepancies' => 0],
            'sets' => ['noevidence' => [], 'latework' => [], 'discrepancy' => []]], \GlpiPlugin\Erm\Dashboard::execution([]));
        $this->assertSame($before, ActionExecution::callCount(), 'no risks, no queries');

        $card = $this->render(fn() => \GlpiPlugin\Erm\Dashboard::show());
        $this->assertStringContainsString(__('Verified execution', 'erm'), $card);
        $this->assertStringContainsString(__('With evidence', 'erm'), $card);
        $this->assertStringContainsString(__('Discrepancies', 'erm'), $card);
        $this->assertStringContainsString('discrepancy=1', $card);
        $all = \GlpiPlugin\Erm\Dashboard::execution(Risk::activeRisks())['summary'];
        $this->assertStringContainsString((int) round($all['withEvidence'] * 100 / $all['total']) . '%', $card);
        $this->assertStringContainsString(sprintf(__('On time (%1$d of %2$d)', 'erm'), $all['onTime'], $all['onTimeBase']), $card);

        $html = $this->render(fn() => \GlpiPlugin\Erm\Dashboard::showList(['discrepancy' => 1]));
        $this->assertStringContainsString(__('With discrepancies between declared and actual work', 'erm'), $html);
        $this->assertStringContainsString('Risk', $html);
        $names = [];
        foreach ([$discrepancy, $late, $none] as $k => $row) {
            $r = new Risk();
            $r->getFromDB($row['risk']);
            $names[$k] = (string) $r->fields['name'];
        }
        $this->assertStringContainsString($names[0], $html);
        $this->assertStringNotContainsString($names[1], $html);
        $this->assertStringNotContainsString($names[2], $html);
        $html = $this->render(fn() => \GlpiPlugin\Erm\Dashboard::showList(['latework' => 1]));
        $this->assertStringContainsString(__('With work finished late', 'erm'), $html);
        $this->assertStringContainsString($names[1], $html);
        $html = $this->render(fn() => \GlpiPlugin\Erm\Dashboard::showList(['noevidence' => 1]));
        $this->assertStringContainsString(__('With actions without evidence', 'erm'), $html);
        $this->assertStringContainsString($names[2], $html);
        $this->assertStringNotContainsString($names[0], $html);
    }

    public function testDashboardExecutionOnlyCountsVisibleRisks(): void
    {
        ['risk' => $risk, 'mine' => $mine] = $this->limitedUser();
        $hidden = $this->asAdmin(function (): int {
            ['action' => $a] = $this->newRiskWithAction();
            return $a;
        });
        $this->asAdmin(fn() => $this->linkRaw($hidden, \Ticket::class, $this->newTicket(['status' => 2])));
        $this->asAdmin(function () use ($mine): void {
            $this->linkRaw($mine, \Ticket::class, $this->newTicket(['status' => 2]));
        });
        $risks = Risk::activeRisks();
        $this->assertSame([$risk], array_map('intval', array_column($risks, 'id')));
        $x = \GlpiPlugin\Erm\Dashboard::execution($risks);
        $this->assertSame(1, $x['summary']['total'], 'the hidden action is not counted');
        $this->assertSame(['noevidence' => [], 'latework' => [], 'discrepancy' => []], $x['sets']);
    }

    public function testDashboardCardWithoutDenominators(): void
    {
        ['mine' => $mine] = $this->limitedUser();
        $this->asAdmin(fn() => $this->linkRaw($mine, \Ticket::class, $this->newTicket(['status' => 2])));
        $card = $this->render(fn() => \GlpiPlugin\Erm\Dashboard::show());
        $this->assertStringContainsString('100%', $card);
        $this->assertStringContainsString(sprintf(__('On time (%1$d of %2$d)', 'erm'), 0, 0), $card);
        $this->assertMatchesRegularExpression('/<div class="h2 m-0 ">-<\/div><div class="small text-muted">' . preg_quote(sprintf(__('On time (%1$d of %2$d)', 'erm'), 0, 0), '/') . '/', $card);
    }

    public function testReportLine(): void
    {
        $this->loginAsSuperAdmin();
        $this->riskWith('done', ['status' => 2]);
        $d = \GlpiPlugin\Erm\Report::data('');
        $this->assertSame(['total', 'withEvidence', 'onTime', 'onTimeBase', 'discrepancies'], array_keys($d['execution']));
        $this->assertGreaterThanOrEqual(1, $d['execution']['discrepancies']);
        $html = \GlpiPlugin\Erm\Report::html($d, 'T');
        $this->assertStringContainsString(htmlescape(__('Verified execution', 'erm')), $html);
        $this->assertStringContainsString(htmlescape(\GlpiPlugin\Erm\Report::executionLine($d['execution'])), $html);
    }

    public function testReportLineSentence(): void
    {
        $line = fn(array $x) => \GlpiPlugin\Erm\Report::executionLine($x);
        $sentence = __('%1$s of the actions with evidence, %2$s on time (%3$d of %4$d), %5$s.', 'erm');
        $one = sprintf(_n('%d discrepancy between declared and actual work', '%d discrepancies between declared and actual work', 1, 'erm'), 1);
        $none = sprintf(_n('%d discrepancy between declared and actual work', '%d discrepancies between declared and actual work', 0, 'erm'), 0);
        $this->assertSame(
            sprintf($sentence, '100%', '-', 0, 0, $one),
            $line(['total' => 1, 'withEvidence' => 1, 'onTime' => 0, 'onTimeBase' => 0, 'discrepancies' => 1])
        );
        $this->assertSame(
            sprintf($sentence, '-', '-', 0, 0, $none),
            $line(['total' => 0, 'withEvidence' => 0, 'onTime' => 0, 'onTimeBase' => 0, 'discrepancies' => 0])
        );
        $this->assertStringContainsString('75%', $line(['total' => 4, 'withEvidence' => 3, 'onTime' => 1, 'onTimeBase' => 2, 'discrepancies' => 2]));
        $this->assertStringContainsString('50%', $line(['total' => 4, 'withEvidence' => 3, 'onTime' => 1, 'onTimeBase' => 2, 'discrepancies' => 2]));
    }
}
