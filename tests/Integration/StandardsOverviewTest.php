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

use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\GrcReader;
use GlpiPlugin\Erm\StandardsConfig;
use GlpiPlugin\Erm\StandardsReader;

/** Coverage per standard (overview) and GRC controls by last effectiveness test. */
final class StandardsOverviewTest extends IntegrationTestCase
{
    private const TODAY = '2026-12-23';
    private const NS = 'GlpiPlugin\\Grcmanager\\';

    /** @var list<string> */
    private array $areas = [];

    protected function setUp(): void
    {
        parent::setUp();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
        GrcReader::resetCache();
        $this->areas = array_column(StandardsConfig::catalog(0, 'en_GB')['iso9001']['areas'], 'key');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
        GrcReader::resetCache();
    }

    private function requireGrc(): void
    {
        if (!\Plugin::isPluginActive('grcmanager')) {
            $this->markTestSkipped('GLPI GRC Manager is not installed');
        }
    }

    private function risk(array $o = []): int
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks', $o + [
            'name' => 'ovw-' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'is_deleted' => 0,
            'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => 0, 'status' => 'identified',
            'residual_level' => 'medium', 'inherent_level' => 'medium',
        ]);
        return (int) $DB->insertId();
    }

    private function link(int $riskId, string $standard, string $area): void
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskId, 'standard_key' => $standard, 'area_key' => $area]);
    }

    /** @param list<string> $results test results, oldest first */
    private function grcControl(string $code, array $results = [], array $risks = []): int
    {
        global $DB;
        $DB->insert((self::NS . 'Control')::getTable(), ['code' => $code, 'theme' => 'organizational']);
        $id = (int) $DB->insertId();
        foreach ($risks as $riskId) {
            $DB->insert('glpi_plugin_grcmanager_controls_risks', ['plugin_grcmanager_controls_id' => $id, 'plugin_grcmanager_risks_id' => $riskId]);
        }
        foreach ($results as $i => $result) {
            $DB->insert((self::NS . 'ControlTest')::getTable(), ['plugin_grcmanager_controls_id' => $id,
                'test_date' => '2026-01-' . sprintf('%02d', $i + 1), 'result' => $result]);
        }
        return $id;
    }

    private function grcRisk(string $title): int
    {
        global $DB;
        $DB->insert((self::NS . 'Risk')::getTable(), ['title' => $title, 'entities_id' => 0, 'is_recursive' => 1]);
        return (int) $DB->insertId();
    }

    private function rightOf(string $class): string
    {
        return (self::NS . $class)::$rightname;
    }

    /** User of the audit role whose profile reads exactly the given GRC Manager classes. */
    private function userReading(array $classes): int
    {
        global $DB;
        $uid = $this->createUser('audit');
        $DB->update('glpi_profiles_users', ['entities_id' => 0, 'is_recursive' => 1], ['users_id' => $uid]);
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

    /** Difference of two summaries (the lab may already hold other controls). */
    private function delta(array $after, array $before): array
    {
        $out = [];
        foreach (['total', 'full', 'partial', 'none'] as $k) {
            $out[$k] = $after[$k] - $before[$k];
        }
        foreach ($after['themes'] as $theme => $t) {
            foreach ($t as $k => $v) {
                $out['themes'][$theme][$k] = $v - $before['themes'][$theme][$k];
            }
        }
        return $out;
    }

    private function active(array $keys): void
    {
        StandardsConfig::setActive(0, array_fill_keys($keys, true));
    }

    public function testGrcCoverageFullPartialNoneByLastTest(): void
    {
        $this->requireGrc();
        $this->loginAsSuperAdmin();
        $before = StandardsReader::grcCoverage();
        $this->assertNotSame([], $before);
        $this->grcControl('ZZ-1', ['ineffective', 'effective']);  // newest effective: full
        $this->grcControl('ZZ-2', ['effective', 'partial']);      // partial
        $this->grcControl('ZZ-3', ['effective', 'ineffective']);  // partial
        $this->grcControl('ZZ-4');                                // no test: none
        GrcReader::resetCache();
        $d = $this->delta(StandardsReader::grcCoverage(), $before);
        $this->assertSame(['total' => 4, 'full' => 1, 'partial' => 2, 'none' => 1], array_intersect_key($d, array_flip(['total', 'full', 'partial', 'none'])));
    }

    public function testGrcCoverageGroupsByAnnexTheme(): void
    {
        $this->requireGrc();
        $this->loginAsSuperAdmin();
        $before = StandardsReader::grcCoverage();
        $r1 = $this->grcRisk('ovw-r1');
        $r2 = $this->grcRisk('ovw-r2');
        $n = random_int(1000, 9998); // control codes are unique and the lab may keep old ones
        $this->grcControl("A.5.$n", ['effective'], [$r1, $r2]);
        $this->grcControl('A.5.' . ($n + 1), ['partial'], [$r1]);
        $this->grcControl("A.8.$n");
        $this->grcControl('', ['effective']);       // empty code: total only
        $this->grcControl("A.9.$n", ['effective']);  // outside A.5..A.8: total only
        GrcReader::resetCache();
        $after = StandardsReader::grcCoverage();
        $this->assertSame(['A.5', 'A.6', 'A.7', 'A.8'], array_keys($after['themes']));
        $d = $this->delta($after, $before);
        $this->assertSame(5, $d['total']);
        $this->assertSame(['total' => 2, 'full' => 1, 'partial' => 1, 'none' => 0, 'risks' => 3], $d['themes']['A.5']);
        $this->assertSame(['total' => 1, 'full' => 0, 'partial' => 0, 'none' => 1, 'risks' => 0], $d['themes']['A.8']);
        $this->assertSame(0, $d['themes']['A.6']['total']);
    }

    public function testGrcCoverageEmptyWithoutControlRight(): void
    {
        $this->requireGrc();
        $this->grcControl('A.5.' . random_int(1000, 9998), ['effective']);
        $this->loginAs($this->userReading(['Risk']));
        $this->assertSame([], StandardsReader::grcCoverage(), 'No right on controls: no figures');
    }

    public function testGrcCoverageNeedsBothControlAndControlTestRights(): void
    {
        $this->requireGrc();
        if ($this->rightOf('Control') === $this->rightOf('ControlTest')) {
            $this->markTestSkipped('This GRC Manager protects controls and tests with one right');
        }
        $this->grcControl('A.5.' . random_int(1000, 9998), ['effective']);
        $this->loginAs($this->userReading(['Risk', 'Control']));
        $this->assertSame([], StandardsReader::grcCoverage());
        GrcReader::resetCache();
        $this->loginAs($this->userReading(['Risk', 'ControlTest']));
        $this->assertSame([], StandardsReader::grcCoverage());
        GrcReader::resetCache();
        $this->loginAs($this->userReading(['Risk', 'Control', 'ControlTest']));
        $this->assertNotSame([], StandardsReader::grcCoverage());
    }

    public function testGrcCoverageWithoutRisksLeavesRiskFiguresAtZero(): void
    {
        $this->requireGrc();
        $this->loginAsSuperAdmin();
        $r = $this->grcRisk('ovw-nr');
        $this->grcControl('A.5.' . random_int(1000, 9998), ['effective'], [$r]);
        GrcReader::resetCache();
        $with = StandardsReader::grcCoverage();
        $without = StandardsReader::grcCoverage(false);
        $this->assertGreaterThan(0, $with['themes']['A.5']['risks']);
        $this->assertSame(0, $without['themes']['A.5']['risks']);
        $this->assertSame($with['total'], $without['total']);
    }

    public function testOverviewWithoutThemesHasNoThemesKey(): void
    {
        $this->requireGrc();
        $this->active(['iso27001']);
        $this->loginAsSuperAdmin();
        $row = StandardsReader::overview(0, self::TODAY, 'en_GB', false)[0];
        $this->assertSame('grc', $row['basis']);
        $this->assertArrayNotHasKey('themes', $row);
        $this->assertArrayHasKey('themes', StandardsReader::overview(0, self::TODAY, 'en_GB')[0]);
    }

    public function testOverviewCountsAreasWithTheThreeStates(): void
    {
        [$a, $b] = $this->areas;
        $this->active(['iso9001']);
        $this->loginAsSuperAdmin();
        $this->link($this->risk(['status' => 'closed']), 'iso9001', $a);                            // covered
        $this->link($this->risk(['status' => 'identified', 'residual_level' => 'high']), 'iso9001', $b); // at risk
        $rows = StandardsReader::overview(0, self::TODAY, 'en_GB');
        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame('iso9001', $row['key']);
        $this->assertSame('areas', $row['basis']);
        $this->assertSame([1, 1, count($this->areas) - 2], [$row['full'], $row['partial'], $row['none']]);
        $this->assertSame(count($this->areas), $row['total']);
        $this->assertArrayNotHasKey('themes', $row);
    }

    public function testOverviewListsGrcStandardWithThemesWhenThereAreFigures(): void
    {
        $this->requireGrc();
        $this->active(['iso9001', 'iso27001']);
        $this->loginAsSuperAdmin();
        $rows = array_column(StandardsReader::overview(0, self::TODAY, 'en_GB'), null, 'key');
        $this->assertSame('areas', $rows['iso9001']['basis']);
        $this->assertSame('grc', $rows['iso27001']['basis']);
        $this->assertSame(['A.5', 'A.6', 'A.7', 'A.8'], array_keys($rows['iso27001']['themes']));
    }

    public function testOverviewOmitsGrcStandardWithoutGrcFigures(): void
    {
        $this->active(['iso9001', 'iso27001']);
        $this->loginAs($this->userReading(['Risk']));
        $keys = array_column(StandardsReader::overview(0, self::TODAY, 'en_GB'), 'key');
        $this->assertNotContains('iso27001', $keys, 'No right on controls: no figures, no row');
        $this->assertContains('iso9001', $keys);
    }

    public function testOverviewEmptyForInaccessibleEntity(): void
    {
        $this->loginAsSuperAdmin();
        $other = (int) (new \Entity())->add(['name' => 'ovw-' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $other);
        StandardsConfig::setActive($other, ['iso9001' => true]);
        $this->assertNotSame([], StandardsReader::overview($other, self::TODAY, 'en_GB'));
        $uid = $this->createUser('manager');
        global $DB;
        $mine = (int) (new \Entity())->add(['name' => 'ovw-' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->loginAsSuperAdmin();
        $DB->update('glpi_profiles_users', ['entities_id' => $mine, 'is_recursive' => 0], ['users_id' => $uid]);
        $this->loginAs($uid);
        $this->assertSame([], StandardsReader::overview($other, self::TODAY, 'en_GB'));
    }
}
