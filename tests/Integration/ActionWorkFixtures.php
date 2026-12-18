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

/** Test data for the work associated to actions: a risk with an action, tickets, project tasks and raw links. */
trait ActionWorkFixtures
{
    /** @return array{risk:int, action:int} */
    protected function newRiskWithAction(array $action = []): array
    {
        $this->loginAsSuperAdmin();
        $risk = (int) (new Risk())->add(['name' => 'Risk ' . bin2hex(random_bytes(3)), 'entities_id' => 0,
            'plugin_erm_categories_id' => $this->categoryId()]);
        $this->assertGreaterThan(0, $risk);
        $id = (int) (new Action())->add($action + ['name' => 'Action ' . bin2hex(random_bytes(3)), 'plugin_erm_risks_id' => $risk]);
        $this->assertGreaterThan(0, $id);
        return ['risk' => $risk, 'action' => $id];
    }

    /** Created through Ticket::add, then adjusted in the database so that business rules do not interfere. */
    protected function newTicket(array $fields = []): int
    {
        global $DB;
        $id = (int) (new \Ticket())->add(['name' => 'Ticket ' . bin2hex(random_bytes(3)), 'content' => 'x', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $raw = array_intersect_key($fields, array_flip(['status', 'date', 'solvedate', 'closedate', 'time_to_resolve', 'is_deleted']));
        if ($raw) {
            $DB->update('glpi_tickets', $raw, ['id' => $id]);
        }
        return $id;
    }

    protected function newProjectTask(array $fields = []): int
    {
        if (empty($fields['projects_id'])) {
            $fields['projects_id'] = (int) (new \Project())->add(['name' => 'Project ' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
            $this->assertGreaterThan(0, $fields['projects_id']);
        }
        $id = (int) (new \ProjectTask())->add($fields + ['name' => 'Task ' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /** Inserts a link bypassing every check. */
    protected function linkRaw(int $actionId, string $itemtype, int $itemsId): int
    {
        global $DB;
        $DB->insert(Action_Item::getTable(), ['plugin_erm_actions_id' => $actionId, 'itemtype' => $itemtype,
            'items_id' => $itemsId, 'date_creation' => date('Y-m-d H:i:s')]);
        return (int) $DB->insertId();
    }
}
