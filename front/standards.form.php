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

use GlpiPlugin\Erm\Standards;

// Forms of the standards catalogue: the entity section and the tab of a risk (CSRF is checked by GLPI on POST; the
// rights are checked again on saving)
if (isset($_POST['plugin_erm_risks_id'])) {
    $result = Standards::saveLinksFromPost((int) $_POST['plugin_erm_risks_id'], $_POST);
} else {
    $entityId = (int) ($_POST['entities_id'] ?? -1);
    if ($entityId < 0) {
        Session::addMessageAfterRedirect(__('Nothing was saved: the form was incomplete.', 'erm'), false, ERROR);
        Html::back();
    }
    $result = Standards::saveConfigFromPost($entityId, $_POST);
}
foreach ($result['messages'] as $message) {
    Session::addMessageAfterRedirect($message, false, ERROR);
}
if ($result['messages'] === [] && $result['notice'] !== '') {
    Session::addMessageAfterRedirect($result['notice']);
}
Html::back();
