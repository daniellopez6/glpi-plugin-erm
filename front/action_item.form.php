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

use GlpiPlugin\Erm\Action_Item;

$link = new Action_Item();
if (isset($_POST['add'])) {
    if (!Action_Item::canEditAction((int) ($_POST['plugin_erm_actions_id'] ?? 0))) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $link->add($_POST);
} elseif (isset($_POST['purge'])) {
    if (!$link->getFromDB((int) ($_POST['id'] ?? 0)) || !$link->canPurgeItem()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $link->delete(['id' => $link->getID()], true);
} elseif (isset($_POST['create_ticket'])) {
    $actionId = (int) ($_POST['plugin_erm_actions_id'] ?? 0);
    // The entity rule of GLPI for the ticket is applied by createTicket, which answers with not_allowed
    if (!Action_Item::canEditAction($actionId) || !Ticket::canCreate()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $result = Action_Item::createTicket($actionId, [
        'name' => (string) ($_POST['name'] ?? ''),
        'content' => (string) ($_POST['content'] ?? ''),
        'users_id_assign' => (int) ($_POST['users_id_assign'] ?? 0),
    ]);
    // A warning (for instance a dropped assignee) is already queued and replaces the plain success message
    if ($result['ok'] && $result['warnings'] === []) {
        Session::addMessageAfterRedirect(__('Ticket created and linked to the action.', 'erm'));
    }
}
Html::back();
