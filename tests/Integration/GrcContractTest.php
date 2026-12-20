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
        'ComplianceObligation'    => 'src/Risk_Item.php',
        'Objective'               => 'src/Risk_Item.php',
    ];

    /**
     * Used by ERM but NOT listed as stable on the GRC Manager integration page (documented here so nobody takes them
     * for contract): getTypeName(), getLink() and getIcon() of GRC objects (src/Risk_Item.php) and the static
     * $rightname of its classes (only the split-rights tests below read it, to build profiles).
     */
    private const NOT_LISTED_AS_STABLE = ['getTypeName', 'getLink', 'getIcon', '$rightname'];

    /** Stable fields of the documented surface, per class. */
    private const FIELDS = [
        'Risk'                    => ['id', 'entities_id', 'title', 'users_id', 'risk_level', 'residual_level'],
        'SupplierRisk'            => ['id', 'entities_id', 'title', 'suppliers_id', 'risk_level'],
        'Control'                 => ['id', 'code'],
        'ControlTest'             => ['id', 'plugin_grcmanager_controls_id', 'test_date', 'result'],
        'BusinessProcess'         => ['id', 'entities_id', 'name', 'users_id', 'groups_id', 'businesscriticities_id',
                                      'plugin_grcmanager_businessprocesscategories_id', 'mtpd_hours', 'rto_hours', 'rpo_hours'],
        'BusinessProcessCategory' => ['id', 'name', 'comment'],
        'ComplianceObligation'    => ['id', 'entities_id', 'title'],
        'Objective'               => ['id', 'entities_id', 'title'],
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

    /**
     * @return array<string, int> id of one seeded object per class
     *
     * NOT STABLE, seeding only: the inserts below use GRC Manager columns and tables that its integration page does not
     * list (e.g. Control.theme, the control-risk link table). A failure here is NOT a break of the documented
     * surface, only of this test's seed: fix the seed.
     */
    private function seedAll(): array
    {
        global $DB;
        $ids = [];
        $insert = function (string $c, array $row) use (&$ids, $DB): void {
            try {
                $DB->insert((self::NS . $c)::getTable(), $row);
            } catch (\Throwable $e) {
                $this->fail("Could not seed a $c for the contract test (this is NOT a break of the documented GRC Manager surface, the seed uses internals): " . $e->getMessage());
            }
            $ids[$c] = (int) $DB->insertId();
        };
        $insert('Risk', ['title' => 'ERM contract risk', 'entities_id' => 0, 'is_recursive' => 1, 'risk_level' => 'high']);
        $insert('SupplierRisk', ['title' => 'ERM contract supplier risk', 'entities_id' => 0, 'is_recursive' => 1, 'risk_level' => 'low']);
        $insert('Control', ['code' => 'ERM-C1', 'theme' => 'organizational']);
        $insert('ControlTest', ['plugin_grcmanager_controls_id' => $ids['Control'], 'test_date' => '2026-02-01', 'result' => 'partial']);
        $insert('BusinessProcessCategory', ['name' => 'ERM contract category']);
        $insert('BusinessProcess', ['name' => 'ERM contract process', 'entities_id' => 0, 'is_recursive' => 1,
            'plugin_grcmanager_businessprocesscategories_id' => $ids['BusinessProcessCategory'], 'mtpd_hours' => 8, 'rto_hours' => 4, 'rpo_hours' => 2]);
        $insert('ComplianceObligation', ['title' => 'ERM contract obligation', 'entities_id' => 0, 'is_recursive' => 1]);
        $insert('Objective', ['title' => 'ERM contract objective', 'entities_id' => 0, 'is_recursive' => 1]);
        return $ids;
    }

    /** Link row between a control and a risk. Not stable, seeding only (see seedAll()). */
    private function linkControlToRisk(int $controlId, int $riskId): void
    {
        global $DB;
        try {
            $DB->insert('glpi_plugin_grcmanager_controls_risks', ['plugin_grcmanager_controls_id' => $controlId, 'plugin_grcmanager_risks_id' => $riskId]);
        } catch (\Throwable $e) {
            $this->fail('Could not link a control to a risk for the contract test (this is NOT a break of the documented GRC Manager surface, the seed uses internals): ' . $e->getMessage());
        }
    }

    public function testStableFieldsArePresentOnALoadedObject(): void
    {
        $ids = $this->seedAll();
        foreach (self::FIELDS as $c => $fields) {
            $obj = new (self::NS . $c)();
            $this->assertTrue($obj->getFromDB($ids[$c]), "A seeded $c could not be loaded back with getFromDB(): the seed or the class changed, not necessarily the documented surface (" . self::USED_BY[$c] . ')');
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
        $this->assertTrue($process->can($ids['BusinessProcess'], READ), 'GRC Manager ' . $this->version() . ': can($id, READ) on a business process is now false for a super-admin, so ERM would not list it (src/Risk_Item.php)');
        $hours = [(int) $process->fields['mtpd_hours'], (int) $process->fields['rto_hours'], (int) $process->fields['rpo_hours']];
        $message = 'GRC Manager ' . $this->version() . ' no longer gives MTPD, RTO and RPO as integer hours in BusinessProcess fields (src/Risk_Item.php)';
        $this->assertSame([8, 4, 2], $hours, $message);
        $this->assertTrue((self::NS . 'BusinessProcessCategory')::canView(), 'GRC Manager ' . $this->version() . ': BusinessProcessCategory::canView() is now false for a super-admin, so ERM would hide the category (src/Risk_Item.php)');
        $category = new (self::NS . 'BusinessProcessCategory')();
        $this->assertTrue($category->getFromDB((int) $process->fields['plugin_grcmanager_businessprocesscategories_id']), 'GRC Manager ' . $this->version() . ': the category of a process can no longer be loaded with getFromDB() from plugin_grcmanager_businessprocesscategories_id (src/Risk_Item.php)');
        $this->assertSame('ERM contract category', $category->fields['name'], 'GRC Manager ' . $this->version() . ': the category name is no longer in the name field (src/Risk_Item.php)');
    }

    /**
     * The page promises two public static methods that take the control id. It does not promise declared types, so
     * only existence, visibility and an int-or-untyped first parameter are required.
     */
    public function testReadMethodSignatures(): void
    {
        foreach ([['Control', 'getLinkedRisks'], ['ControlTest', 'getForControl']] as [$c, $m]) {
            $class = self::NS . $c;
            $this->assertTrue(method_exists($class, $m), "GRC Manager {$this->version()} no longer has $c::$m(), which src/GrcReader.php and src/ControlFeed.php call; ERM hides the controls without it");
            $ref = new \ReflectionMethod($class, $m);
            $this->assertTrue($ref->isStatic() && $ref->isPublic(), "GRC Manager {$this->version()}: $c::$m() is no longer public static, which src/GrcReader.php calls");
            $this->assertGreaterThanOrEqual(1, $ref->getNumberOfParameters(), "GRC Manager {$this->version()}: $c::$m() no longer takes the control id (src/GrcReader.php)");
            $this->assertSame(1, $ref->getNumberOfRequiredParameters(), "GRC Manager {$this->version()}: $c::$m() needs more than the control id (src/GrcReader.php)");
            $type = $ref->getParameters()[0]->getType();
            $typeName = $type instanceof \ReflectionNamedType ? $type->getName() : ($type === null ? 'int' : 'other');
            $this->assertSame('int', $typeName, "GRC Manager {$this->version()}: the control id of $c::$m() is no longer an int (src/GrcReader.php)");
        }
    }

    public function testReadMethodResults(): void
    {
        $ids = $this->seedAll();
        $this->linkControlToRisk($ids['Control'], $ids['Risk']);
        $this->loginAsSuperAdmin();
        $linked = (self::NS . 'Control')::getLinkedRisks($ids['Control']);
        $this->assertSame([$ids['Risk'] => 'ERM contract risk'], $linked, 'Control::getLinkedRisks() no longer returns [risk id => title] (src/GrcReader.php)');
        $tests = (self::NS . 'ControlTest')::getForControl($ids['Control']);
        $this->assertCount(1, $tests, 'ControlTest::getForControl() no longer returns the rows of the control, which src/GrcReader.php reads for the last test');
        $this->assertSame('partial', $tests[0]['result'], 'ControlTest::getForControl() rows no longer carry result (src/GrcReader.php)');
        $this->assertSame('2026-02-01', $tests[0]['test_date'], 'ControlTest::getForControl() rows no longer carry test_date (src/GrcReader.php)');
        $this->assertTrue(ControlFeed::available(), 'ControlFeed::available() is false against this GRC Manager: a read method it needs is gone (src/ControlFeed.php)');
    }

    /** The page promises "most recent first"; ERM takes the first row as the last test (src/GrcReader.php). */
    public function testTestsComeMostRecentFirst(): void
    {
        global $DB;
        $ids = $this->seedAll();
        // inserted out of order on purpose; seed uses the test table directly (not stable, seeding only)
        foreach (['2026-03-01' => 'ineffective', '2025-12-01' => 'effective', '2026-05-01' => 'effective'] as $date => $result) {
            $DB->insert((self::NS . 'ControlTest')::getTable(), ['plugin_grcmanager_controls_id' => $ids['Control'], 'test_date' => $date, 'result' => $result]);
        }
        $this->loginAsSuperAdmin();
        $rows = (self::NS . 'ControlTest')::getForControl($ids['Control']);
        $this->assertSame(
            ['2026-05-01', '2026-03-01', '2026-02-01', '2025-12-01'],
            array_column($rows, 'test_date'),
            'GRC Manager ' . $this->version() . ': ControlTest::getForControl() no longer returns the most recent test first; src/GrcReader.php takes the first row as the last test'
        );
    }

    /**
     * getLinkedRisks() is limited to the session entities (page). Not covered: the documented precondition
     * Risk::canView() (the page says to check it before calling, it does not promise what the method returns without
     * it); ERM checks it itself in GrcReader::controlRisks and src tests cover that.
     */
    public function testLinkedRisksFollowTheSessionEntities(): void
    {
        global $DB;
        $ids = $this->seedAll();
        $DB->insert('glpi_entities', ['name' => 'Contract mine', 'entities_id' => 0, 'completename' => 'Contract mine', 'level' => 2]);
        $mine = (int) $DB->insertId();
        $DB->insert('glpi_entities', ['name' => 'Contract other', 'entities_id' => 0, 'completename' => 'Contract other', 'level' => 2]);
        $other = (int) $DB->insertId();
        $DB->insert((self::NS . 'Risk')::getTable(), ['title' => 'Risk mine', 'entities_id' => $mine, 'is_recursive' => 0]);
        $inMine = (int) $DB->insertId();
        $DB->insert((self::NS . 'Risk')::getTable(), ['title' => 'Risk other', 'entities_id' => $other, 'is_recursive' => 0]);
        $inOther = (int) $DB->insertId();
        $this->linkControlToRisk($ids['Control'], $inMine);
        $this->linkControlToRisk($ids['Control'], $inOther);
        $uid = $this->userReading(['Risk', 'Control'], $mine, false);
        $this->loginAs($uid);
        $control = new (self::NS . 'Control')();
        $this->assertTrue($control->can($ids['Control'], READ) && (self::NS . 'Risk')::canView(), 'The contract user can no longer read controls and risks: fix the profile of this test');
        $this->assertSame(
            [$inMine => 'Risk mine'],
            (self::NS . 'Control')::getLinkedRisks($ids['Control']),
            'GRC Manager ' . $this->version() . ': Control::getLinkedRisks() is no longer limited to the entities of the session; src/GrcReader.php relies on that'
        );
    }

    public function testEnumerationMethodsMatchTheStableValues(): void
    {
        $this->assertSame(
            Scale::LEVELS,
            array_keys((self::NS . 'Risk')::getRiskLevels()),
            'GRC Manager ' . $this->version() . ': the keys of Risk::getRiskLevels() differ from low, medium, high, critical (src/Consolidation.php, src/Scale.php)'
        );
        $this->assertEqualsCanonicalizing(
            ControlEval::RESULTS,
            array_keys((self::NS . 'ControlTest')::getResults()),
            'GRC Manager ' . $this->version() . ': the keys of ControlTest::getResults() differ from effective, partial, ineffective (src/ControlEval.php, src/ControlFeed.php)'
        );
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
        $this->assertSame(['low', 'medium', 'high', 'critical'], Scale::LEVELS, 'ERM changed its own Scale::LEVELS: the contract with GRC Manager level names (src/Scale.php, src/Consolidation.php) must be revisited');
        $scale = self::NS . 'Services\\Risk\\RiskScale';
        $this->assertTrue(defined($scale . '::LEVELS'), 'GRC Manager ' . $this->version() . ' no longer exposes RiskScale::LEVELS, where ERM reads the risk level names from (src/Consolidation.php, src/Scale.php)');
        $message = 'GRC Manager ' . $this->version() . ' changed its risk level names; src/Consolidation.php and src/Scale.php '
            . 'only know low, medium, high and critical';
        $this->assertSame(Scale::LEVELS, constant($scale . '::LEVELS'), $message);
    }

    /** Profile of a user with the given GRC Manager classes readable and the others not; returns the user id. */
    private function userReading(array $classes, int $entity = 0, bool $recursive = true): int
    {
        global $DB;
        $uid = $this->createUser('audit');
        $DB->update('glpi_profiles_users', ['entities_id' => $entity, 'is_recursive' => (int) $recursive], ['users_id' => $uid]);
        $pid = (int) $DB->request(['SELECT' => 'profiles_id', 'FROM' => 'glpi_profiles_users', 'WHERE' => ['users_id' => $uid]])->current()['profiles_id'];
        $rights = [];
        foreach (['Risk', 'SupplierRisk', 'Control'] as $c) {
            // ::$rightname is not listed as stable by GRC Manager: read only to build test profiles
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
