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

use CommonDBTM;
use Log;

/**
 * Link between a treatment action and the GLPI work that carries it out (a ticket or a project task).
 */
class Action_Item extends CommonDBTM
{
    public static string $rightname = Rights::TREATMENT;
    public bool $dohistory = false;

    public static function getTypeName($nb = 0)
    {
        return __('Associated work', 'erm');
    }

    /** @return list<class-string<CommonDBTM>> */
    public static function getLinkableItemtypes(): array
    {
        return [\Ticket::class, \ProjectTask::class];
    }

    /** Neutral label of a linked item for the history: type and id, never the title. */
    public static function label(string $itemtype, int $itemsId): string
    {
        return $itemtype::getTypeName(1) . ' #' . $itemsId;
    }

    /** One line in the history of an action. */
    public static function logOnAction(int $actionId, string $format, string $label): void
    {
        Log::history($actionId, Action::class, [0, '', sprintf($format, $label)], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }
}
