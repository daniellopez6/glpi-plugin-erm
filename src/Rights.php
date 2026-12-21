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

use Glpi\DBAL\QuerySubQuery;
use Session;

/**
 * Rights model of the ERM plugin.
 *
 * - plugin_erm            Risk register: READ (all) or READ_OWNED (own only), UPDATE / UPDATE_OWNED,
 *                         CREATE, DELETE, PURGE, notes.
 * - plugin_erm_treatment  Treatment and monitoring: actions and KRI measurements (CREATE, UPDATE, PURGE).
 * - plugin_erm_config     Category taxonomy, appetite and tolerance.
 * - plugin_erm_accept     Formal risk acceptance (UPDATE). Nobody the risk is "own" for can accept it.
 * - plugin_erm_event      Loss event database: READ, CREATE, UPDATE, DELETE, PURGE, notes.
 * - plugin_erm_ai         AI systems and impact assessments: READ, CREATE, UPDATE, DELETE, PURGE, notes and
 *                         APPROVE (approve impact assessments, never one's own).
 *
 * A risk is "own" when the user is its owner, belongs to its responsible group or is responsible for
 * one of its actions or indicators.
 */
final class Rights
{
    public const RISK      = 'plugin_erm';
    public const TREATMENT = 'plugin_erm_treatment';
    public const CONFIG    = 'plugin_erm_config';
    public const ACCEPT    = 'plugin_erm_accept';
    public const EVENT     = 'plugin_erm_event';
    public const AI        = 'plugin_erm_ai';

    /** Specific bit of plugin_erm_ai: approve AI impact assessments. */
    public const APPROVE   = 4096;

    public static function all(): array
    {
        return [self::RISK, self::TREATMENT, self::CONFIG, self::ACCEPT, self::EVENT, self::AI];
    }

    public static function canReadAll(): bool
    {
        return Session::haveRight(self::RISK, READ);
    }

    public static function canReadSome(): bool
    {
        return Session::haveRightsOr(self::RISK, [READ, READ_OWNED]);
    }

    /** The user can only see own risks. */
    public static function onlyOwn(): bool
    {
        return !self::canReadAll() && Session::haveRight(self::RISK, READ_OWNED);
    }

    public static function canAccept(): bool
    {
        return Session::haveRight(self::ACCEPT, UPDATE);
    }

    /**
     * Active users who can formally accept risks of an entity (profile with the "Accept risks" right on the entity or,
     * recursively, on an ancestor), excluding some users (those the risk is "own" for, see ownersOf()) and, when
     * others exist, Super-Admin profiles.
     *
     * @param int|list<int> $exclude
     * @param bool $superAdminFallback false: only users with a non-Super-Admin profile (no fallback when there are none)
     * @return list<int>
     */
    public static function acceptorsOf(int $entityId, int|array $exclude = 0, bool $superAdminFallback = true): array
    {
        global $DB;
        $excluded = array_map('intval', (array) $exclude);
        $ancestors = array_map('intval', array_values(getAncestorsOf('glpi_entities', $entityId)));
        $rows = $DB->request([
            'SELECT'     => ['glpi_profiles_users.users_id', 'glpi_profiles_users.profiles_id'],
            'DISTINCT'   => true,
            'FROM'       => 'glpi_profilerights',
            'INNER JOIN' => [
                'glpi_profiles'       => ['ON' => ['glpi_profilerights' => 'profiles_id', 'glpi_profiles' => 'id']],
                'glpi_profiles_users' => ['ON' => ['glpi_profilerights' => 'profiles_id', 'glpi_profiles_users' => 'profiles_id']],
                'glpi_users'          => ['ON' => ['glpi_profiles_users' => 'users_id', 'glpi_users' => 'id']],
            ],
            'WHERE'      => [
                'glpi_profilerights.name' => self::ACCEPT,
                new \Glpi\DBAL\QueryExpression($DB->quoteName('glpi_profilerights.rights') . ' & ' . UPDATE . ' > 0'),
                'glpi_users.is_active'    => 1,
                'glpi_users.is_deleted'   => 0,
                'OR' => array_filter([
                    ['glpi_profiles_users.entities_id' => $entityId],
                    $ancestors ? ['glpi_profiles_users.entities_id' => $ancestors, 'glpi_profiles_users.is_recursive' => 1] : null,
                ]),
            ],
        ]);
        // Profiles with the configuration right of GLPI itself (identified by right, not by a name that can be renamed)
        $superAdmins = array_map('intval', \Profile::getSuperAdminProfilesId());
        $all = [];
        $named = [];
        foreach ($rows as $r) {
            $uid = (int) $r['users_id'];
            if (in_array($uid, $excluded, true)) {
                continue;
            }
            $all[$uid] = true;
            if (!in_array((int) $r['profiles_id'], $superAdmins, true)) {
                $named[$uid] = true;
            }
        }
        return array_keys($superAdminFallback ? ($named ?: $all) : $named);
    }

    /**
     * Users for whom the risk is "own" (same definition as isOwn()): the owner, the members of the responsible group
     * and the responsibles of its actions and KRIs. None of them can formally accept the risk.
     *
     * @param array<string,mixed> $fields risk fields: id, users_id, groups_id
     * @return list<int>
     */
    public static function ownersOf(array $fields): array
    {
        global $DB;
        $ids = [];
        if ((int) ($fields['users_id'] ?? 0) > 0) {
            $ids[(int) $fields['users_id']] = true;
        }
        $groupId = (int) ($fields['groups_id'] ?? 0);
        if ($groupId > 0) {
            foreach ($DB->request(['SELECT' => 'users_id', 'FROM' => 'glpi_groups_users', 'WHERE' => ['groups_id' => $groupId]]) as $r) {
                $ids[(int) $r['users_id']] = true;
            }
        }
        $riskId = (int) ($fields['id'] ?? 0);
        if ($riskId > 0) {
            foreach ([Action::getTable(), Indicator::getTable()] as $table) {
                foreach ($DB->request(['SELECT' => 'users_id', 'FROM' => $table, 'WHERE' => ['plugin_erm_risks_id' => $riskId]]) as $r) {
                    if ((int) $r['users_id'] > 0) {
                        $ids[(int) $r['users_id']] = true;
                    }
                }
            }
        }
        return array_keys($ids);
    }

    /** SQL criteria (DBmysqlIterator) restricting to own risks. */
    public static function ownCriteria(string $table = 'glpi_plugin_erm_risks'): array
    {
        $uid = (int) Session::getLoginUserID();
        $groups = array_map('intval', $_SESSION['glpigroups'] ?? []);
        $or = [
           "$table.users_id" => $uid,
           "$table.id" => new QuerySubQuery(['SELECT' => 'plugin_erm_risks_id', 'FROM' => Action::getTable(), 'WHERE' => ['users_id' => $uid]]),
        ];
        $or[] = ["$table.id" => new QuerySubQuery(['SELECT' => 'plugin_erm_risks_id', 'FROM' => Indicator::getTable(), 'WHERE' => ['users_id' => $uid]])];
        if ($groups) {
            $or["$table.groups_id"] = $groups;
        }
        return ['OR' => $or];
    }

    /** Sub-query of the ids of the risks the user can see (active entities and, for "see own" profiles, own risks). */
    public static function visibleRisksSubQuery(): QuerySubQuery
    {
        $table = Risk::getTable();
        $where = getEntitiesRestrictCriteria($table, '', '', true);
        if (self::onlyOwn()) {
            $where[] = self::ownCriteria($table);
        }
        return new QuerySubQuery(['SELECT' => "$table.id", 'FROM' => $table, 'WHERE' => $where]);
    }

    /**
     * An item may only be moved to an entity the user has access to.
     *
     * @param array<string,mixed> $input
     * @param array<string,mixed> $fields
     */
    public static function entityChangeAllowed(array $input, array $fields): bool
    {
        if (!array_key_exists('entities_id', $input) || (int) $input['entities_id'] === (int) ($fields['entities_id'] ?? -1)) {
            return true;
        }
        if (Session::getLoginUserID() === false || Session::haveAccessToEntity((int) $input['entities_id'])) {
            return true;
        }
        Issues::error('entity_not_allowed', 'entities_id', __('You cannot move this item to an entity you have no access to.', 'erm'));
        return false;
    }

    public static function isOwn(array $fields): bool
    {
        $uid = (int) Session::getLoginUserID();
        if ((int) ($fields['users_id'] ?? 0) === $uid) {
            return true;
        }
        if (in_array((int) ($fields['groups_id'] ?? 0), array_map('intval', $_SESSION['glpigroups'] ?? []), true)) {
            return true;
        }
        $rid = (int) ($fields['id'] ?? 0);
        return $rid > 0 && (countElementsInTable(Action::getTable(), ['plugin_erm_risks_id' => $rid, 'users_id' => $uid]) > 0
           || countElementsInTable(Indicator::getTable(), ['plugin_erm_risks_id' => $rid, 'users_id' => $uid]) > 0);
    }

    /** Default values at install/update time, by profile name. */
    public static function defaults(string $profile): array
    {
        $own = READ_OWNED | UPDATE_OWNED;
        return match ($profile) {
            'Super-Admin' => [self::RISK => ALLSTANDARDRIGHT | READNOTE | UPDATENOTE, self::TREATMENT => ALLSTANDARDRIGHT,
                             self::CONFIG => ALLSTANDARDRIGHT, self::ACCEPT => UPDATE,
                             self::EVENT => ALLSTANDARDRIGHT | READNOTE | UPDATENOTE,
                             self::AI => ALLSTANDARDRIGHT | READNOTE | UPDATENOTE | self::APPROVE],
            'Admin'       => [self::RISK => ALLSTANDARDRIGHT | READNOTE | UPDATENOTE, self::TREATMENT => ALLSTANDARDRIGHT,
                             self::CONFIG => ALLSTANDARDRIGHT, self::ACCEPT => 0,
                             self::EVENT => ALLSTANDARDRIGHT | READNOTE | UPDATENOTE, self::AI => ALLSTANDARDRIGHT | READNOTE | UPDATENOTE],
            'Supervisor'  => [self::RISK => READ | UPDATE | CREATE, self::TREATMENT => READ | UPDATE | CREATE, self::CONFIG => READ, self::ACCEPT => 0,
                             self::EVENT => READ | UPDATE | CREATE, self::AI => READ | UPDATE | CREATE],
            'Technician'  => [self::RISK => $own, self::TREATMENT => READ | UPDATE | CREATE, self::CONFIG => 0, self::ACCEPT => 0,
                             self::EVENT => READ | CREATE, self::AI => READ],
            'Observer', 'Read-Only' => [self::RISK => READ, self::TREATMENT => 0, self::CONFIG => 0, self::ACCEPT => 0, self::EVENT => READ, self::AI => READ],
            default       => [self::RISK => 0, self::TREATMENT => 0, self::CONFIG => 0, self::ACCEPT => 0, self::EVENT => 0, self::AI => 0],
        };
    }
}
