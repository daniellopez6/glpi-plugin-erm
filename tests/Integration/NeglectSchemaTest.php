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

/** Storage for neglected-risk deadlines and notices sent. */
final class NeglectSchemaTest extends IntegrationTestCase
{
    public function testSchemaHasBothTables(): void
    {
        global $DB;
        $this->assertTrue($DB->tableExists('glpi_plugin_erm_neglectpolicies'));
        foreach (['entities_id', 'category_key', 'level', 'days', 'date_mod'] as $field) {
            $this->assertTrue($DB->fieldExists('glpi_plugin_erm_neglectpolicies', $field), "neglectpolicies.$field");
        }
        $this->assertFalse($DB->fieldExists('glpi_plugin_erm_neglectpolicies', 'is_recursive'));
        $this->assertTrue($DB->tableExists('glpi_plugin_erm_escalations'));
        foreach (['plugin_erm_risks_id', 'level', 'reason', 'date_sent', 'recipients'] as $field) {
            $this->assertTrue($DB->fieldExists('glpi_plugin_erm_escalations', $field), "escalations.$field");
        }
    }

    public function testUniqueKeyRejectsDuplicateCells(): void
    {
        global $DB;
        $cell = ['entities_id' => 0, 'category_key' => '*', 'level' => 'high', 'days' => 3];
        $DB->insert('glpi_plugin_erm_neglectpolicies', $cell);
        $rejected = false;
        try {
            $DB->insert('glpi_plugin_erm_neglectpolicies', $cell);
        } catch (\Throwable $e) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'a second row for the same cell is rejected');
    }

    public function testEscalationsKeepSeveralNoticesPerRisk(): void
    {
        global $DB;
        foreach ([1, 2] as $level) {
            $DB->insert('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => 7, 'level' => $level,
                'reason' => 'stalled_state', 'date_sent' => '2026-12-20 10:00:00', 'recipients' => '[1,2]']);
        }
        $this->assertSame(2, countElementsInTable('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => 7]));
    }

    public function testPurgingARiskRemovesItsNotices(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $risk = new \GlpiPlugin\Erm\Risk();
        $id = $risk->add(['name' => 'purge me', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId()]);
        $this->assertGreaterThan(0, $id);
        $DB->insert('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => $id, 'level' => 1, 'reason' => 'stalled_state']);
        $risk->delete(['id' => $id], true);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => $id]));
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
            $DB->clearSchemaCache(); // the table list is cached, and install() relies on it
            $this->assertFalse($DB->tableExists('glpi_plugin_erm_neglectpolicies', false));
            $this->assertFalse($DB->tableExists('glpi_plugin_erm_escalations', false));
        } finally {
            $DB->clearSchemaCache();
            plugin_erm_install();
            $DB->beginTransaction(); // tearDown rolls back
        }
        $this->assertTrue($DB->tableExists('glpi_plugin_erm_neglectpolicies', false));
        $this->assertTrue($DB->tableExists('glpi_plugin_erm_escalations', false));
    }
}
