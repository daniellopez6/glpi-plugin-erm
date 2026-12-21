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

use GlpiPlugin\Erm\Neglected;

// Neglected-risk deadlines of the entity tab (CSRF is checked by GLPI on POST; the right is checked on saving)
$entityId = (int) ($_POST['entities_id'] ?? -1);
if ($entityId < 0 || !isset($_POST['update'])) {
    Session::addMessageAfterRedirect(__('Nothing was saved: the form was incomplete.', 'erm'), false, ERROR);
    Html::back();
}
$result = Neglected::saveFromPost($entityId, $_POST);
foreach ($result['messages'] as $message) {
    Session::addMessageAfterRedirect($message, false, ERROR);
}
if ($result['messages'] === []) {
    Session::addMessageAfterRedirect(__('ERM settings saved.', 'erm'));
}
Html::back();
