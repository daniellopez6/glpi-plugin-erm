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

/** Storage for the review policy: matrix table and the two new columns. */
final class ReviewPolicySchemaTest extends IntegrationTestCase
{
    public function testSchemaHasPolicyTableAndNewColumns(): void
    {
        global $DB;
        $this->assertTrue($DB->tableExists('glpi_plugin_erm_reviewpolicies'));
        foreach (['entities_id', 'plugin_erm_categories_id', 'level', 'months', 'date_mod'] as $field) {
            $this->assertTrue($DB->fieldExists('glpi_plugin_erm_reviewpolicies', $field), "reviewpolicies.$field");
        }
        $this->assertFalse($DB->fieldExists('glpi_plugin_erm_reviewpolicies', 'is_recursive'));
        $this->assertTrue($DB->fieldExists('glpi_plugin_erm_entityconfigs', 'event_review_days'));
        $this->assertTrue($DB->fieldExists('glpi_plugin_erm_reviews', 'due_date'));
    }

    public function testUniqueKeyRejectsDuplicateCells(): void
    {
        global $DB;
        $cell = ['entities_id' => 0, 'plugin_erm_categories_id' => 0, 'level' => 'high', 'months' => 3];
        $DB->insert('glpi_plugin_erm_reviewpolicies', $cell);

        $rejected = false;
        try {
            $DB->insert('glpi_plugin_erm_reviewpolicies', $cell);
        } catch (\Throwable $e) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'a second row for the same cell is rejected');
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_reviewpolicies', ['level' => 'high', 'entities_id' => 0]));
    }

    public function testUpgradeAddsMissingColumnsToAnExistingInstallation(): void
    {
        global $DB;
        if (!function_exists('plugin_erm_install')) {
            require_once dirname(__DIR__, 2) . '/hook.php';
        }
        // GLPI refuses DDL inside a transaction and DDL commits implicitly: leave the setUp transaction (nothing
        // to keep in it), and make sure the schema ends in its final state even if an assertion fails.
        $DB->rollBack();
        try {
            $DB->doQuery('ALTER TABLE `glpi_plugin_erm_reviews` DROP COLUMN `due_date`');
            $DB->doQuery('ALTER TABLE `glpi_plugin_erm_entityconfigs` DROP COLUMN `event_review_days`');
            $this->assertFalse($DB->fieldExists('glpi_plugin_erm_reviews', 'due_date', false));
            $this->assertFalse($DB->fieldExists('glpi_plugin_erm_entityconfigs', 'event_review_days', false));

            plugin_erm_install();

            $this->assertTrue($DB->fieldExists('glpi_plugin_erm_reviews', 'due_date', false));
            $this->assertTrue($DB->fieldExists('glpi_plugin_erm_entityconfigs', 'event_review_days', false));
        } finally {
            plugin_erm_install();
            $DB->beginTransaction(); // tearDown rolls back
        }
    }
}
