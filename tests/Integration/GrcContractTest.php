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

use GlpiPlugin\Erm\Consolidated;
use GlpiPlugin\Erm\ControlEval;
use GlpiPlugin\Erm\ControlFeed;
use GlpiPlugin\Erm\Report;
use GlpiPlugin\Erm\Scale;

/**
 * What ERM assumes about GLPI GRC Manager (read only). Runs only when GRC Manager is active in the test GLPI; every
 * failure names the assumption, the ERM file that makes it and what GRC Manager would have changed.
 */
final class GrcContractTest extends IntegrationTestCase
{
    private const NS = 'GlpiPlugin\\Grcmanager\\';

    protected function setUp(): void
    {
        parent::setUp();
        if (!\Plugin::isPluginActive('grcmanager')) {
            $this->markTestSkipped('GLPI GRC Manager is not installed');
        }
    }

    private function version(): string
    {
        return defined('PLUGIN_GRCMANAGER_VERSION') ? PLUGIN_GRCMANAGER_VERSION : 'unknown version';
    }

    /** @param list<string> $fields */
    private function assertColumns(string $table, array $fields, string $file): void
    {
        global $DB;
        $this->assertTrue($DB->tableExists($table), "GRC Manager {$this->version()} no longer has table $table, which ERM reads ($file)");
        foreach ($fields as $f) {
            $this->assertTrue($DB->fieldExists($table, $f), "GRC Manager {$this->version()} no longer has column $table.$f, which ERM reads ($file)");
        }
    }

    public function testPluginKey(): void
    {
        $this->assertTrue(\Plugin::isPluginActive('grcmanager'), 'ERM looks GRC Manager up by the plugin key grcmanager (src/ControlFeed.php, src/Consolidated.php)');
    }

    public function testLinkableClassesExist(): void
    {
        foreach (['Risk', 'BusinessProcess', 'SupplierRisk', 'ComplianceObligation', 'Control', 'Objective'] as $c) {
            $this->assertTrue(class_exists(self::NS . $c), "GRC Manager {$this->version()} no longer has class " . self::NS . "$c, which ERM offers as a link target and stores by name (src/Risk_Item.php)");
        }
    }

    public function testTablesAndColumnsReadByConsolidated(): void
    {
        foreach (['glpi_plugin_grcmanager_risks', 'glpi_plugin_grcmanager_supplierrisks'] as $t) {
            $this->assertColumns($t, ['id', 'title', 'users_id', 'entities_id', 'risk_level'], 'src/Consolidated.php');
        }
        $this->assertSame('glpi_plugin_grcmanager_risks', (self::NS . 'Risk')::getTable(), 'Risk no longer maps to the table src/Consolidated.php reads');
        $this->assertSame('glpi_plugin_grcmanager_supplierrisks', (self::NS . 'SupplierRisk')::getTable(), 'SupplierRisk no longer maps to the table src/Consolidated.php reads');
    }

    public function testTablesAndColumnsReadByControlFeed(): void
    {
        $this->assertColumns('glpi_plugin_grcmanager_controls', ['id', 'code'], 'src/ControlFeed.php');
        $this->assertColumns('glpi_plugin_grcmanager_controls_risks', ['plugin_grcmanager_controls_id', 'plugin_grcmanager_risks_id'], 'src/ControlFeed.php');
        $this->assertColumns('glpi_plugin_grcmanager_controltests', ['id', 'plugin_grcmanager_controls_id', 'test_date', 'result'], 'src/ControlFeed.php');
        $this->assertTrue(ControlFeed::available(), 'ControlFeed::available() is false against this GRC Manager: some table or column it needs changed');
    }

    public function testTestResultValues(): void
    {
        $rules = self::NS . 'Services\\Control\\ControlTestRules';
        $this->assertTrue(defined($rules . '::RESULTS'), 'GRC Manager ' . $this->version() . ' no longer exposes ControlTestRules::RESULTS, where ERM reads the control test result values from (src/ControlEval.php, src/ControlFeed.php)');
        $message = 'The control test results of GRC Manager ' . $this->version() . ' differ from effective|partial|ineffective, '
            . 'which src/ControlEval.php and src/ControlFeed.php count; a new value would be counted as untested';
        $this->assertEqualsCanonicalizing(ControlEval::RESULTS, constant($rules . '::RESULTS'), $message);
    }

    public function testLevelNames(): void
    {
        $this->assertSame(['low', 'medium', 'high', 'critical'], Scale::LEVELS);
        $scale = self::NS . 'Services\\Risk\\RiskScale';
        $this->assertTrue(defined($scale . '::LEVELS'), 'GRC Manager ' . $this->version() . ' no longer exposes RiskScale::LEVELS, where ERM reads the risk level names from (src/Consolidation.php, src/Scale.php)');
        $message = 'GRC Manager ' . $this->version() . ' changed its risk level names; src/Consolidation.php and src/Scale.php '
            . 'only know low, medium, high and critical';
        $this->assertSame(Scale::LEVELS, constant($scale . '::LEVELS'), $message);
    }

    public function testCanViewIsAStaticCallable(): void
    {
        foreach (['Risk', 'SupplierRisk', 'Control'] as $c) {
            $class = self::NS . $c;
            $ok = method_exists($class, 'canView') && (new \ReflectionMethod($class, 'canView'))->isStatic();
            $this->assertTrue($ok, "GRC Manager {$this->version()} no longer offers a static $c::canView(), which src/GrcAccess.php asks for the right to read it");
        }
    }

    /** Profile of a user with the given GRC Manager classes readable and the others not; returns the user id. */
    private function userReading(array $classes): int
    {
        global $DB;
        $uid = $this->createUser('audit');
        $pid = (int) $DB->request(['SELECT' => 'profiles_id', 'FROM' => 'glpi_profiles_users', 'WHERE' => ['users_id' => $uid]])->current()['profiles_id'];
        $rights = [];
        foreach (['Risk', 'SupplierRisk', 'Control'] as $c) {
            // classes may share one right name: it is granted when any requested class uses it
            $name = (self::NS . $c)::$rightname;
            $rights[$name] = ($rights[$name] ?? 0) | (in_array($c, $classes, true) ? READ : 0);
        }
        foreach ($rights as $name => $value) {
            $DB->delete('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name]);
            $DB->insert('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name, 'rights' => $value]);
        }
        return $uid;
    }

    private function seedRisk(string $class, string $title): void
    {
        global $DB;
        $DB->insert((self::NS . $class)::getTable(), ['title' => $title, 'entities_id' => 0, 'is_recursive' => 1]);
    }

    public function testRiskSectionRightIsNeededForIsmsRows(): void
    {
        $risk = self::NS . 'Risk';
        $control = self::NS . 'Control';
        if ($risk::$rightname === $control::$rightname) {
            $this->markTestSkipped('This GRC Manager protects risks and controls with the same right; nothing to separate');
        }
        $this->seedRisk('Risk', 'ERM contract seed');
        $this->loginAs($this->userReading(['Control']));
        $this->assertFalse(Consolidated::grcReadable()['isms']);
        $this->assertSame([], Consolidated::grcRisks()['isms'], 'A profile with the control right but without the risk section right must see no ISMS rows');
        $this->assertTrue(ControlFeed::viewerCanRead());
    }

    public function testControlRightIsNotNeededForIsmsRows(): void
    {
        $risk = self::NS . 'Risk';
        $control = self::NS . 'Control';
        if ($risk::$rightname === $control::$rightname) {
            $this->markTestSkipped('This GRC Manager protects risks and controls with the same right; nothing to separate');
        }
        $this->seedRisk('Risk', 'ERM contract seed');
        $this->loginAs($this->userReading(['Risk']));
        $this->assertTrue(Consolidated::grcAvailable());
        $titles = array_column(Consolidated::grcRisks()['isms'], 'title');
        $this->assertContains('ERM contract seed', $titles, 'The risk section right alone must show the ISMS rows');
        $this->assertFalse(ControlFeed::viewerCanRead(), 'Without the control right the control feed stays closed');
    }

    public function testNoGrcRightShowsNothing(): void
    {
        $this->seedRisk('Risk', 'ERM contract seed');
        $this->loginAs($this->userReading([]));
        $this->assertFalse(Consolidated::grcAvailable());
        $this->assertSame(['isms' => [], 'suppliers' => []], Consolidated::grcRisks());
    }

    public function testBoardReportListsOnlyReadableGrcSources(): void
    {
        // Same data the report builds for a viewer who may read the ISMS risks but not the supplier risks
        $this->loginAsSuperAdmin();
        $d = Report::data('');
        $d['integrated']['grc'] = true;
        $d['integrated']['grc_readable'] = ['isms' => true, 'suppliers' => false];
        $html = Report::html($d, 'Board');
        $sources = $d['integrated']['sources'];
        $this->assertStringContainsString('<td>' . $sources['isms']['label'] . '</td>', $html);
        $this->assertStringNotContainsString('<td>' . $sources['suppliers']['label'] . '</td>', $html, 'The report must not list a source the viewer cannot read');
        $this->assertStringContainsString(__('You have no access to the GRC Manager supplier risks: they are not included.', 'erm'), $html);
    }
}
