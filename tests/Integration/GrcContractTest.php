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

    /** ERM files that read each class (named in the failure messages). */
    private const USED_BY = [
        'Risk'                    => 'src/GrcReader.php, src/Consolidated.php, src/ControlFeed.php',
        'SupplierRisk'            => 'src/GrcReader.php, src/Consolidated.php',
        'Control'                 => 'src/GrcReader.php, src/ControlFeed.php',
        'ControlTest'             => 'src/GrcReader.php, src/ControlFeed.php',
        'BusinessProcess'         => 'src/Risk_Item.php',
        'BusinessProcessCategory' => 'src/Risk_Item.php',
    ];

    /** Stable fields of the documented surface, per class. */
    private const FIELDS = [
        'Risk'                    => ['id', 'entities_id', 'title', 'users_id', 'risk_level', 'residual_level'],
        'SupplierRisk'            => ['id', 'entities_id', 'title', 'suppliers_id', 'risk_level'],
        'Control'                 => ['id', 'code'],
        'ControlTest'             => ['id', 'plugin_grcmanager_controls_id', 'test_date', 'result'],
        'BusinessProcess'         => ['id', 'entities_id', 'name', 'users_id', 'groups_id', 'businesscriticities_id',
                                      'plugin_grcmanager_businessprocesscategories_id', 'mtpd_hours', 'rto_hours', 'rpo_hours'],
        'BusinessProcessCategory' => ['id', 'name', 'comment'],
    ];

    public function testPluginKey(): void
    {
        $this->assertTrue(\Plugin::isPluginActive('grcmanager'), 'ERM looks GRC Manager up by the plugin key grcmanager (src/ControlFeed.php, src/Consolidated.php)');
    }

    public function testLinkableClassesExist(): void
    {
        foreach (['Risk', 'BusinessProcess', 'SupplierRisk', 'ComplianceObligation', 'Control', 'Objective', 'ControlTest', 'BusinessProcessCategory'] as $c) {
            $this->assertTrue(class_exists(self::NS . $c), "GRC Manager {$this->version()} no longer has class " . self::NS . "$c, which ERM reads or offers as a link target and stores by name (src/Risk_Item.php, " . (self::USED_BY[$c] ?? 'src/Risk_Item.php') . ')');
        }
    }

    public function testEveryReadClassOffersAStaticPublicCanView(): void
    {
        foreach (array_keys(self::FIELDS) as $c) {
            $class = self::NS . $c;
            $this->assertTrue(is_subclass_of($class, \CommonDBTM::class), "GRC Manager {$this->version()}: $class is no longer a CommonDBTM, which ERM instantiates and asks can(\$id, READ) (" . self::USED_BY[$c] . ')');
            $ok = method_exists($class, 'canView') && (new \ReflectionMethod($class, 'canView'))->isStatic() && (new \ReflectionMethod($class, 'canView'))->isPublic();
            $this->assertTrue($ok, "GRC Manager {$this->version()} no longer offers a public static $c::canView(), which src/GrcAccess.php asks for the section right (" . self::USED_BY[$c] . ')');
        }
    }

    /** @return array<string, int> id of one seeded object per class */
    private function seedAll(): array
    {
        global $DB;
        $ids = [];
        $insert = function (string $c, array $row) use (&$ids, $DB): void {
            $DB->insert((self::NS . $c)::getTable(), $row);
            $ids[$c] = (int) $DB->insertId();
        };
        $insert('Risk', ['title' => 'ERM contract risk', 'entities_id' => 0, 'is_recursive' => 1, 'risk_level' => 'high']);
        $insert('SupplierRisk', ['title' => 'ERM contract supplier risk', 'entities_id' => 0, 'is_recursive' => 1, 'risk_level' => 'low']);
        $insert('Control', ['code' => 'ERM-C1', 'theme' => 'organizational']);
        $insert('ControlTest', ['plugin_grcmanager_controls_id' => $ids['Control'], 'test_date' => '2026-02-01', 'result' => 'partial']);
        $insert('BusinessProcessCategory', ['name' => 'ERM contract category']);
        $insert('BusinessProcess', ['name' => 'ERM contract process', 'entities_id' => 0, 'is_recursive' => 1,
            'plugin_grcmanager_businessprocesscategories_id' => $ids['BusinessProcessCategory'], 'mtpd_hours' => 8, 'rto_hours' => 4, 'rpo_hours' => 2]);
        return $ids;
    }

    public function testStableFieldsArePresentOnALoadedObject(): void
    {
        $ids = $this->seedAll();
        foreach (self::FIELDS as $c => $fields) {
            $obj = new (self::NS . $c)();
            $this->assertTrue($obj->getFromDB($ids[$c]), "A seeded $c could not be loaded");
            foreach ($fields as $f) {
                $this->assertArrayHasKey($f, $obj->fields, "GRC Manager {$this->version()} no longer gives $c the stable field $f, which ERM reads (" . self::USED_BY[$c] . ')');
            }
        }
    }

    public function testContinuityObjectivesAndCategoryAreReadable(): void
    {
        $ids = $this->seedAll();
        $this->loginAsSuperAdmin();
        $process = new (self::NS . 'BusinessProcess')();
        $this->assertTrue($process->can($ids['BusinessProcess'], READ), 'A super-admin can no longer read a process (src/Risk_Item.php)');
        $hours = [(int) $process->fields['mtpd_hours'], (int) $process->fields['rto_hours'], (int) $process->fields['rpo_hours']];
        $message = 'GRC Manager ' . $this->version() . ' no longer gives MTPD, RTO and RPO as integer hours in BusinessProcess fields (src/Risk_Item.php)';
        $this->assertSame([8, 4, 2], $hours, $message);
        $this->assertTrue((self::NS . 'BusinessProcessCategory')::canView(), 'BusinessProcessCategory::canView() is false for a super-admin (src/Risk_Item.php)');
        $category = new (self::NS . 'BusinessProcessCategory')();
        $this->assertTrue($category->getFromDB((int) $process->fields['plugin_grcmanager_businessprocesscategories_id']));
        $this->assertSame('ERM contract category', $category->fields['name'], 'The category of a process is no longer read with getFromDB() (src/Risk_Item.php)');
    }

    /** Both read methods must stay static, public, take the control id and return a list. */
    public function testReadMethodSignatures(): void
    {
        foreach ([['Control', 'getLinkedRisks'], ['ControlTest', 'getForControl']] as [$c, $m]) {
            $class = self::NS . $c;
            $this->assertTrue(method_exists($class, $m), "GRC Manager {$this->version()} no longer has $c::$m(), which src/GrcReader.php and src/ControlFeed.php call; ERM hides the controls without it");
            $ref = new \ReflectionMethod($class, $m);
            $this->assertTrue($ref->isStatic() && $ref->isPublic(), "$c::$m() is no longer public static (src/GrcReader.php)");
            $this->assertGreaterThanOrEqual(1, $ref->getNumberOfParameters(), "$c::$m() no longer takes the control id (src/GrcReader.php)");
            $this->assertSame(1, $ref->getNumberOfRequiredParameters(), "$c::$m() needs more than the control id (src/GrcReader.php)");
            $type = $ref->getParameters()[0]->getType();
            $this->assertSame('int', $type instanceof \ReflectionNamedType ? $type->getName() : null, "$c::$m() no longer takes an int control id (src/GrcReader.php)");
            $ret = $ref->getReturnType();
            $this->assertSame('array', $ret instanceof \ReflectionNamedType ? $ret->getName() : null, "$c::$m() no longer returns an array (src/GrcReader.php)");
        }
    }

    public function testReadMethodResults(): void
    {
        $ids = $this->seedAll();
        global $DB;
        $DB->insert('glpi_plugin_grcmanager_controls_risks', ['plugin_grcmanager_controls_id' => $ids['Control'], 'plugin_grcmanager_risks_id' => $ids['Risk']]);
        $this->loginAsSuperAdmin();
        $linked = (self::NS . 'Control')::getLinkedRisks($ids['Control']);
        $this->assertSame([$ids['Risk'] => 'ERM contract risk'], $linked, 'Control::getLinkedRisks() no longer returns [risk id => title] (src/GrcReader.php)');
        $tests = (self::NS . 'ControlTest')::getForControl($ids['Control']);
        $this->assertCount(1, $tests);
        $this->assertSame('partial', $tests[0]['result'], 'ControlTest::getForControl() rows no longer carry result (src/GrcReader.php)');
        $this->assertSame('2026-02-01', $tests[0]['test_date'], 'ControlTest::getForControl() rows no longer carry test_date (src/GrcReader.php)');
        $this->assertTrue(ControlFeed::available(), 'ControlFeed::available() is false against this GRC Manager (src/ControlFeed.php)');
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
