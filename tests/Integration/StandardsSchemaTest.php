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

/** Storage of the standards catalogue: custom standards, activation per entity and risk to area links. */
final class StandardsSchemaTest extends IntegrationTestCase
{
    private const TABLES = [
        'glpi_plugin_erm_standards'            => ['entities_id', 'is_recursive', 'skey', 'name', 'comment'],
        'glpi_plugin_erm_standardareas'        => ['plugin_erm_standards_id', 'akey', 'name', 'summary', 'suggest_categories', 'sortorder'],
        'glpi_plugin_erm_standardsactive'      => ['entities_id', 'standard_key', 'is_active'],
        'glpi_plugin_erm_risks_standardareas'  => ['plugin_erm_risks_id', 'standard_key', 'area_key', 'users_id', 'date_creation'],
    ];

    public function testSchemaHasTablesAndFields(): void
    {
        global $DB;
        foreach (self::TABLES as $table => $fields) {
            $this->assertTrue($DB->tableExists($table), $table);
            foreach ($fields as $field) {
                $this->assertTrue($DB->fieldExists($table, $field), "$table.$field");
            }
        }
    }

    public function testUniqueKeysRejectDuplicates(): void
    {
        global $DB;
        $rows = [
            'glpi_plugin_erm_standards'           => ['entities_id' => 0, 'skey' => 'custom:dup', 'name' => 'x'],
            'glpi_plugin_erm_standardareas'       => ['plugin_erm_standards_id' => 1, 'akey' => 'a', 'name' => 'x'],
            'glpi_plugin_erm_standardsactive'     => ['entities_id' => 0, 'standard_key' => 'iso9001', 'is_active' => 1],
            'glpi_plugin_erm_risks_standardareas' => ['plugin_erm_risks_id' => 5, 'standard_key' => 'iso9001', 'area_key' => 'a'],
        ];
        foreach ($rows as $table => $row) {
            $DB->insert($table, $row);
            $rejected = false;
            try {
                $DB->insert($table, $row);
            } catch (\Throwable $e) {
                $rejected = true;
            }
            $this->assertTrue($rejected, "$table rejects a duplicate");
        }
    }

    public function testPurgingARiskRemovesItsLinks(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $risk = new \GlpiPlugin\Erm\Risk();
        $id = $risk->add(['name' => 'purge me', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId()]);
        $this->assertGreaterThan(0, $id);
        $DB->insert('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $id, 'standard_key' => 'iso9001', 'area_key' => 'a']);
        $DB->insert('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $id + 100000, 'standard_key' => 'iso9001', 'area_key' => 'a']);
        $risk->delete(['id' => $id], true);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $id]));
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $id + 100000]), 'other risks keep theirs');
    }

    public function testUninstallDropsTablesAndInstallRecreatesThem(): void
    {
        global $DB;
        if (!function_exists('plugin_erm_install')) {
            require_once dirname(__DIR__, 2) . '/hook.php';
        }
        // DDL commits implicitly and GLPI refuses it inside a transaction: leave the setUp one and restore the schema
        $DB->rollBack();
        try {
            plugin_erm_uninstall();
            $DB->clearSchemaCache();
            foreach (array_keys(self::TABLES) as $table) {
                $this->assertFalse($DB->tableExists($table, false), $table);
            }
        } finally {
            $DB->clearSchemaCache();
            plugin_erm_install();
            $DB->beginTransaction(); // tearDown rolls back
        }
        foreach (array_keys(self::TABLES) as $table) {
            $this->assertTrue($DB->tableExists($table, false), $table);
        }
    }
}
