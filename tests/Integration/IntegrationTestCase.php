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

use GlpiPlugin\Erm\Profile as ErmProfile;
use PHPUnit\Framework\TestCase;

/**
 * Base class: every test runs in a transaction that is rolled back, with users created on the fly and a real GLPI
 * session (profile rights, groups, entities) so that the access rules are exercised end to end.
 */
abstract class IntegrationTestCase extends TestCase
{
    private int $seq = 0;

    protected function setUp(): void
    {
        global $DB;
        $DB->beginTransaction();
        $_SESSION = [];
        \GlpiPlugin\Erm\Consolidated::resetCache();
    }

    protected function tearDown(): void
    {
        global $DB;
        $DB->rollBack();
        $_SESSION = [];
        \GlpiPlugin\Erm\Consolidated::resetCache();
    }

    /** Profile id of an ERM role profile (manager, owner, treatment, committee, audit, ai). */
    protected function roleProfile(string $key): int
    {
        global $DB;
        $row = $DB->request(['SELECT' => 'id', 'FROM' => 'glpi_profiles',
            'WHERE' => ['comment' => ['LIKE', '%' . ErmProfile::marker($key) . '%']], 'LIMIT' => 1])->current();
        $this->assertNotNull($row, "role profile $key exists after installation");
        return (int) $row['id'];
    }

    /** Creates a user with a profile on the root entity (recursive) and returns its id. */
    protected function createUser(string $role): int
    {
        global $DB;
        $name = 'it-' . $role . '-' . (++$this->seq) . '-' . bin2hex(random_bytes(3));
        $DB->insert('glpi_users', ['name' => $name, 'is_active' => 1, 'authtype' => 1]);
        $uid = (int) $DB->insertId();
        $DB->insert('glpi_profiles_users', ['users_id' => $uid, 'profiles_id' => $this->roleProfile($role),
            'entities_id' => 0, 'is_recursive' => 1, 'is_dynamic' => 0]);
        return $uid;
    }

    /** User of the audit role who reads ERM risks and holds no right on the GRC Manager controls or their tests. */
    protected function userWithoutGrcControlRights(): int
    {
        global $DB;
        $uid = $this->createUser('audit');
        $pid = $this->roleProfile('audit');
        foreach (['Control', 'ControlTest'] as $class) {
            $fqcn = 'GlpiPlugin\\Grcmanager\\' . $class;
            if (class_exists($fqcn)) {
                $DB->delete('glpi_profilerights', ['profiles_id' => $pid, 'name' => $fqcn::$rightname]);
                $DB->insert('glpi_profilerights', ['profiles_id' => $pid, 'name' => $fqcn::$rightname, 'rights' => 0]);
            }
        }
        return $uid;
    }

    protected const GRC_NS = 'GlpiPlugin\\Grcmanager\\';

    /** Inserts an ERM risk row (identified, medium, root entity by default); $o overrides any column. */
    protected function insertErmRisk(array $o = []): int
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks', $o + [
            'name' => 'it-risk-' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'is_deleted' => 0,
            'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => 0, 'status' => 'identified',
            'residual_level' => 'medium', 'inherent_level' => 'medium',
        ]);
        return (int) $DB->insertId();
    }

    protected function linkStandardArea(int $riskId, string $standard, string $area): void
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId, 'standard_key' => $standard, 'area_key' => $area]);
    }

    protected function requireGrc(): void
    {
        if (!\Plugin::isPluginActive('grcmanager')) {
            $this->markTestSkipped('GLPI GRC Manager is not installed');
        }
    }

    /** Rights field name of a GRC Manager class (only call when GRC Manager is installed). */
    protected function rightOf(string $class): string
    {
        return (self::GRC_NS . $class)::$rightname;
    }

    /** User of the audit role whose profile reads exactly the given GRC Manager classes (GRC Manager must be installed). */
    protected function userReadingGrc(array $classes, int $entity = 0, bool $recursive = true): int
    {
        global $DB;
        $uid = $this->createUser('audit');
        $DB->update('glpi_profiles_users', ['entities_id' => $entity, 'is_recursive' => (int) $recursive], ['users_id' => $uid]);
        $pid = (int) $DB->request(['SELECT' => 'profiles_id', 'FROM' => 'glpi_profiles_users', 'WHERE' => ['users_id' => $uid]])->current()['profiles_id'];
        $rights = [];
        foreach (['Risk', 'Control', 'ControlTest'] as $c) {
            $rights[$this->rightOf($c)] = ($rights[$this->rightOf($c)] ?? 0) | (in_array($c, $classes, true) ? READ : 0);
        }
        foreach ($rights as $name => $value) {
            $DB->delete('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name]);
            $DB->insert('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name, 'rights' => $value]);
        }
        return $uid;
    }

    /**
     * GRC Manager control with its tests and linked GRC risks (GRC Manager must be installed). Controls are global in
     * GRC Manager: they carry no entity, the entity of a link is the one of its risk.
     * @param list<string> $results test results, oldest first
     * @param list<int> $risks
     */
    protected function grcControl(string $code, array $results = [], array $risks = []): int
    {
        global $DB;
        $DB->insert((self::GRC_NS . 'Control')::getTable(), ['code' => $code, 'theme' => 'organizational']);
        $id = (int) $DB->insertId();
        foreach ($risks as $riskId) {
            $DB->insert('glpi_plugin_grcmanager_controls_risks', ['plugin_grcmanager_controls_id' => $id, 'plugin_grcmanager_risks_id' => $riskId]);
        }
        foreach ($results as $i => $result) {
            $DB->insert((self::GRC_NS . 'ControlTest')::getTable(), ['plugin_grcmanager_controls_id' => $id,
                'test_date' => '2026-01-' . sprintf('%02d', $i + 1), 'result' => $result]);
        }
        return $id;
    }

    protected function createGroup(array $memberIds): int
    {
        global $DB;
        $DB->insert('glpi_groups', ['name' => 'it-group-' . (++$this->seq), 'entities_id' => 0, 'is_recursive' => 1]);
        $gid = (int) $DB->insertId();
        foreach ($memberIds as $uid) {
            $DB->insert('glpi_groups_users', ['users_id' => $uid, 'groups_id' => $gid]);
        }
        return $gid;
    }

    /** Logs in with the first profile of the user (or the given one), the way a login does. */
    protected function loginAs(int $uid, ?int $profileId = null): void
    {
        $user = new \User();
        $user->getFromDB($uid);
        $_SESSION = [];
        $_SESSION['glpiID'] = $uid;
        $_SESSION['glpiname'] = $user->fields['name'];
        $_SESSION['glpiactive'] = 1;
        $_SESSION['glpi_use_mode'] = \Session::NORMAL_MODE;
        $_SESSION['glpilanguage'] = 'en_GB';
        \Session::initEntityProfiles($uid);
        \Session::changeProfile($profileId ?? (int) array_key_first($_SESSION['glpiprofiles']));
        \Session::loadGroups();
    }

    /** The default administrator of a GLPI installation (user "glpi", profile Super-Admin). */
    protected function loginAsSuperAdmin(): void
    {
        $this->loginAs(2, 4);
    }

    protected function categoryId(): int
    {
        global $DB;
        return (int) $DB->request(['SELECT' => 'id', 'FROM' => 'glpi_plugin_erm_categories', 'LIMIT' => 1])->current()['id'];
    }

    /** Messages queued for the user since the last call (errors and warnings of a rejected change). */
    protected function messages(): string
    {
        $m = json_encode($_SESSION['MESSAGE_AFTER_REDIRECT'] ?? []);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        return (string) $m;
    }
}
