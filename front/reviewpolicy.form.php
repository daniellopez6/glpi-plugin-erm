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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Erm\ReviewPolicy;
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Rights;

// Review policy actions of the entity tab: wizard starting point and bring-forward (CSRF is checked by GLPI on POST)
$entityId = (int) ($_POST['entities_id'] ?? -1);
if ($entityId < 0) {
    Html::back();
}
if (!Session::haveRight(Rights::CONFIG, UPDATE) || !Session::haveAccessToEntity($entityId)) {
    throw new AccessDeniedHttpException();
}

$preset = (string) ($_POST['preset'] ?? '');
$action = (string) ($_POST['action'] ?? '');

if ($preset !== '') {
    // Only fills the form: nothing is saved until the person presses Save
    if (in_array($preset, ReviewPolicy::PRESET_NAMES, true)) {
        $_SESSION['erm_review_policy_ui'][$entityId] = ['preset' => $preset];
    } else {
        Session::addMessageAfterRedirect(__('Unknown starting point.', 'erm'), false, ERROR);
    }
} elseif ($action === 'bring_review') {
    // First step: the screen shows what would happen (dry run) and asks for confirmation
    $_SESSION['erm_review_policy_ui'][$entityId] = ['confirm' => true];
} elseif ($action === 'bring_confirm') {
    $result = ReviewPolicyConfig::applyBringForward($entityId, false);
    unset($_SESSION['erm_review_policy_ui'][$entityId]);
    Session::addMessageAfterRedirect(sprintf(
        __('Review dates brought forward: %1$d. Risks left as they were (you cannot update them or they were already up to date): %2$d.', 'erm'),
        $result['moved'],
        $result['skipped']
    ));
} elseif ($action === 'bring_cancel') {
    unset($_SESSION['erm_review_policy_ui'][$entityId]);
}
Html::back();
