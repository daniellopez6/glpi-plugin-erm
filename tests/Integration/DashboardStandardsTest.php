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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Erm\Dashboard;
use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\GrcReader;
use GlpiPlugin\Erm\StandardsConfig;

/** "Coverage by standard" block of the main dashboard. */
final class DashboardStandardsTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
        GrcReader::resetCache();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
        GrcReader::resetCache();
    }

    private function dashboard(): string
    {
        ob_start();
        try {
            Dashboard::show();
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    private function card(array $rows): string
    {
        return TemplateRenderer::getInstance()->render('@erm/dashboard_standards.html.twig', ['rows' => $rows, 'standards_url' => '/std']);
    }

    private function row(array $o = []): array
    {
        return $o + ['key' => 'iso9001', 'number' => 'ISO 9001', 'title' => 'Quality', 'basis' => 'areas',
                     'full' => 1, 'partial' => 1, 'none' => 2, 'total' => 4];
    }

    public function testBlockAbsentWithoutActiveStandards(): void
    {
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive(0, []);
        $this->assertNull(Dashboard::standardsOverview());
        $this->assertStringNotContainsString('erm-standards-overview', $this->dashboard());
    }

    public function testBlockListsActiveStandardsWithCounts(): void
    {
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $n = count(array_column(StandardsConfig::catalog(0, 'en_GB')['iso9001']['areas'], 'key'));
        $rows = Dashboard::standardsOverview();
        $this->assertCount(1, $rows);
        $this->assertSame('ISO 9001', $rows[0]['name']);
        $this->assertSame($n, $rows[0]['total']);
        $this->assertSame(100, $rows[0]['none_pct']);
        $html = $this->dashboard();
        $this->assertStringContainsString('id="erm-standards-overview"', $html);
        $this->assertStringContainsString('ISO 9001', $html);
        $this->assertStringContainsString(htmlescape(sprintf(__('%1$d full, %2$d partial, %3$d not covered of %4$d', 'erm'), 0, 0, $n, $n)), $html);
        $this->assertStringContainsString(htmlescape(__('By areas linked to risks', 'erm')), $html);
        $this->assertStringContainsString(htmlescape(__('View detail in Standards', 'erm')), $html);
    }

    private function seedRisk(array $o, string $area): void
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks', $o + [
            'name' => 'dst-' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'is_deleted' => 0,
            'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => 0,
            'residual_level' => 'medium', 'inherent_level' => 'medium',
        ]);
        $DB->insert('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => (int) $DB->insertId(),
            'standard_key' => 'iso9001', 'area_key' => $area]);
    }

    public function testOverviewNumbersReachTheDashboardRows(): void
    {
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive(0, ['iso9001' => true]);
        [$a, $b] = $areas = array_column(StandardsConfig::catalog(0, 'en_GB')['iso9001']['areas'], 'key');
        $this->seedRisk(['status' => 'closed'], $a);                                  // covered
        $this->seedRisk(['status' => 'identified', 'residual_level' => 'high'], $b);  // at risk
        $total = count($areas);
        $rows = Dashboard::standardsOverview();
        $this->assertCount(1, $rows);
        $this->assertSame([1, 1, $total - 2, $total], [$rows[0]['full'], $rows[0]['partial'], $rows[0]['none'], $rows[0]['total']]);
        $this->assertStringContainsString(htmlescape(sprintf(__('%1$d full, %2$d partial, %3$d not covered of %4$d', 'erm'), 1, 1, $total - 2, $total)), $this->dashboard());
    }

    public function testGrcStandardRowIsAbsentWithoutGrcFigures(): void
    {
        StandardsConfig::setActive(0, ['iso9001' => true, 'iso27001' => true]);
        $this->loginAs($this->userWithoutGrcControlRights());
        $keys = array_column(Dashboard::standardsOverview() ?? [], 'key');
        $this->assertNotContains('iso27001', $keys);
        $this->assertContains('iso9001', $keys);
    }

    public function testRowsComputeBarWidths(): void
    {
        $rows = Dashboard::standardsRows([$this->row(['basis' => 'grc', 'full' => 1, 'partial' => 1, 'none' => 1, 'total' => 3])]);
        $this->assertSame([33, 33, 34], [$rows[0]['full_pct'], $rows[0]['partial_pct'], $rows[0]['none_pct']]);
        $this->assertSame(__('By effectiveness tests (GRC)', 'erm'), $rows[0]['basis']);
    }

    public function testCardRendersLegendBarsAndCounts(): void
    {
        $html = $this->card(Dashboard::standardsRows([$this->row()]));
        $this->assertStringContainsString('width:25%;background:#0f766e', $html);
        $this->assertStringContainsString('width:25%;background:#f59e0b', $html);
        $this->assertStringContainsString('width:50%;background:#e5e7eb', $html);
        $this->assertStringContainsString('role="img"', $html);
        $this->assertStringContainsString(htmlescape(sprintf(__('%1$d full, %2$d partial, %3$d not covered of %4$d', 'erm'), 1, 1, 2, 4)), $html);
        foreach ([__('Full coverage', 'erm'), __('Partial coverage', 'erm'), __('Not covered', 'erm')] as $label) {
            $this->assertStringContainsString(htmlescape($label), $html);
        }
        $this->assertStringContainsString('href="/std"', $html);
    }

    public function testBarsDoNotBreakWithZeroTotal(): void
    {
        $html = $this->card(Dashboard::standardsRows([$this->row(['full' => 0, 'partial' => 0, 'none' => 0, 'total' => 0])]));
        $this->assertStringContainsString(htmlescape(sprintf(__('%1$d full, %2$d partial, %3$d not covered of %4$d', 'erm'), 0, 0, 0, 0)), $html);
        $this->assertSame(3, substr_count($html, 'width:0%'));
        $this->assertStringNotContainsString('width:-', $html);
    }
}
