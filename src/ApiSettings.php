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

namespace GlpiPlugin\Erm;

use Log;
use Session;

/**
 * What the GLPI APIs may do with the plugin. Accepting risks through them is off by default, and the setting that
 * allows it can only be changed from the screen. It lives in a table of the plugin with no itemtype, so that no
 * generic GLPI mechanism can write it.
 */
final class ApiSettings
{
    private const TABLE = 'glpi_plugin_erm_settings';
    private const ACCEPTANCE = 'api_acceptance';

    /**
     * Whether the request reaches GLPI through apirest.php or api.php (GraphQL included). The path is normalised
     * before matching.
     */
    public static function isApiRequest(): bool
    {
        global $kernel;
        return isAPI() || preg_match('#^/+api(rest)?\.php#i', rawurldecode($kernel->getMainRequest()->getPathInfo())) === 1;
    }

    public static function acceptanceAllowed(): bool
    {
        global $DB;
        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['name' => self::ACCEPTANCE]])->current();
        return ($row['value'] ?? '') === '1';
    }

    public static function setAcceptanceAllowed(bool $allowed): bool
    {
        if (self::isApiRequest() || !Session::haveRight(Rights::CONFIG, UPDATE) || !Session::haveAccessToEntity(0)) {
            Session::addMessageAfterRedirect(__('You are not allowed to change the ERM settings of this entity.', 'erm'), false, ERROR);
            return false;
        }
        if ($allowed === self::acceptanceAllowed()) {
            return true;
        }
        global $DB;
        $DB->updateOrInsert(self::TABLE, ['value' => $allowed ? '1' : '0'], ['name' => self::ACCEPTANCE]);
        Log::history(0, \Entity::class, [0, '', $allowed
            ? __('Accepting risks through the API was allowed', 'erm')
            : __('Accepting risks through the API was forbidden', 'erm')], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        return true;
    }
}
