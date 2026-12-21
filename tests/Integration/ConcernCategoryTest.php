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

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- small stand-ins for GRC Manager's class

namespace GlpiPlugin\Erm\Tests\Integration;

use GlpiPlugin\Erm\Category;
use GlpiPlugin\Erm\Concern;

/** Stand-in for GRC Manager's ReportedRisk: the right and a failure are set by the test. */
class GrcStubReport
{
    public static bool $right = true;
    public static bool $throw = false;

    public static function canReportRisk(): bool
    {
        if (self::$throw) {
            throw new \RuntimeException('boom');
        }
        return self::$right;
    }

    public static function getMineURL(): string
    {
        return '/plugins/grcmanager/front/reportedrisk.mine.php';
    }
}

/** Stand-in that lacks getMineURL (a GRC version that changed the page). */
class GrcStubNoUrl
{
    public static function canReportRisk(): bool
    {
        return true;
    }
}

/** Stand-in whose URL method throws. */
class GrcStubUrlThrows
{
    public static function canReportRisk(): bool
    {
        return true;
    }

    public static function getMineURL(): string
    {
        throw new \RuntimeException('boom');
    }
}

/** Type of risk in the self-service report: storage, validation per GRC situation, hint, pre-fill, migration. */
final class ConcernCategoryTest extends IntegrationTestCase
{
    private const GRC_URL = '/plugins/grcmanager/front/reportedrisk.mine.php';

    protected function tearDown(): void
    {
        Concern::useGrcForTests();
        GrcStubReport::$right = true;
        GrcStubReport::$throw = false;
        parent::tearDown();
    }

    /** The real detection and right check of Concern, against a stand-in class (or an absent one). */
    private function grc(bool $active, bool $canReport = true): void
    {
        GrcStubReport::$right = $canReport;
        Concern::useGrcForTests($active ? GrcStubReport::class : 'No\\Such\\ReportedRisk', true);
    }

    private function submit(string $key): int
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $this->assertTrue(Concern::submit(['name' => 'T ' . $key, 'description' => 'd', 'report_type' => 'risk', 'category_key' => $key]));
        return (int) $DB->request(['SELECT' => 'id', 'FROM' => Concern::getTable(), 'WHERE' => ['name' => 'T ' . $key], 'ORDER' => 'id DESC', 'LIMIT' => 1])->current()['id'];
    }

    private function keyOf(int $id): ?string
    {
        global $DB;
        return $DB->request(['SELECT' => 'category_key', 'FROM' => Concern::getTable(), 'WHERE' => ['id' => $id]])->current()['category_key'];
    }

    public function testOfferedKeysAreTheRootsAndOperationalChildrenOfTheTaxonomy(): void
    {
        $expected = array_keys(array_filter(Category::TAXONOMY, static fn($v, $k) => !str_contains($k, '.') || str_starts_with($k, 'operational.'), ARRAY_FILTER_USE_BOTH));
        $this->assertSame($expected, \GlpiPlugin\Erm\ConcernCategories::OFFERED);
    }

    public function testWithoutGrcInformationSecurityIsStored(): void
    {
        $this->grc(false);
        $this->assertArrayHasKey('operational.technology', Concern::categoryOptions());
        $this->assertSame('operational.technology', $this->keyOf($this->submit('operational.technology')));
    }

    public function testWithGrcInformationSecurityIsNotOfferedAndStoredEmpty(): void
    {
        $this->grc(true);
        $options = Concern::categoryOptions();
        $this->assertArrayNotHasKey('operational.technology', $options);
        $this->assertArrayHasKey('operational.people', $options);
        $this->assertSame('', array_key_first($options), 'I do not know comes first');
        $this->assertSame('', (string) $this->keyOf($this->submit('operational.technology')));
        $this->assertSame('operational.people', $this->keyOf($this->submit('operational.people')));
    }

    public function testUnknownValueIsStoredEmptyWithoutError(): void
    {
        $this->grc(false);
        $this->assertSame('', (string) $this->keyOf($this->submit('<script>x')));
        $this->assertSame('', (string) $this->keyOf($this->submit('fraud.internal')));
    }

    public function testHintOnlyWithGrcActiveAndTheRight(): void
    {
        $this->grc(true, true);
        $this->assertSame(self::GRC_URL, Concern::grcReportUrl());
        $this->grc(true, false);
        $this->assertNull(Concern::grcReportUrl());
        $this->grc(false, true);
        $this->assertNull(Concern::grcReportUrl());
    }

    public function testWithoutTheRightInformationSecurityIsNeitherOfferedNorLinked(): void
    {
        $this->grc(true, false);
        $this->assertNull(Concern::grcReportUrl());
        $this->assertTrue(Concern::grcActive());
        $this->assertArrayNotHasKey('operational.technology', Concern::categoryOptions());
    }

    public function testPluginInactiveMeansGrcAbsentEvenIfTheClassExists(): void
    {
        Concern::useGrcForTests(GrcStubReport::class, false);
        $this->assertFalse(Concern::grcActive());
        $this->assertNull(Concern::grcReportUrl());
        $this->assertArrayHasKey('operational.technology', Concern::categoryOptions());
    }

    public function testClassMissingAMethodReadsAsNoGrc(): void
    {
        Concern::useGrcForTests(GrcStubNoUrl::class, true);
        $this->assertNull(Concern::grcReportUrl());
        $this->assertFalse(Concern::grcActive());
        $this->assertArrayHasKey('operational.technology', Concern::categoryOptions());
    }

    public function testAThrowingGrcMethodNeverReachesThePage(): void
    {
        GrcStubReport::$throw = true;
        Concern::useGrcForTests(GrcStubReport::class, true);
        $this->assertNull(Concern::grcReportUrl());
        Concern::useGrcForTests(GrcStubUrlThrows::class, true);
        $this->assertNull(Concern::grcReportUrl());
        $this->loginAsSuperAdmin();
        ob_start();
        Concern::show();
        $this->assertStringNotContainsString('reportedrisk', (string) ob_get_clean());
    }

    public function testFormShowsTheHintOnlyWhenAllowedAndEscapesLabels(): void
    {
        $this->loginAsSuperAdmin();
        $html = fn() => (function () {
            ob_start();
            Concern::show();
            return (string) ob_get_clean();
        })();
        $this->grc(true, true);
        $withHint = $html();
        $this->assertStringContainsString(self::GRC_URL, $withHint);
        $this->assertStringNotContainsString('value="operational.technology"', $withHint);
        $this->grc(true, false);
        $this->assertStringNotContainsString(self::GRC_URL, $html());
        $this->grc(false, true);
        $without = $html();
        $this->assertStringNotContainsString(self::GRC_URL, $without);
        $this->assertStringContainsString('value="operational.technology"', $without);
        $this->assertStringContainsString(' &gt; ', $without, 'labels are HTML escaped');
    }

    public function testEveryLabelOfTheFormPointsToAControlWithThatId(): void
    {
        $this->loginAsSuperAdmin();
        $this->grc(true, true);
        ob_start();
        Concern::show();
        $html = (string) ob_get_clean();
        // The report form only (the inbox forms have no labels)
        preg_match_all('/<label\b[^>]*\bfor="([^"]+)"/', $html, $labels);
        $this->assertGreaterThanOrEqual(6, count($labels[1]));
        foreach ($labels[1] as $for) {
            $this->assertSame(1, preg_match_all('/<(?:input|select|textarea)\b[^>]*\bid="' . preg_quote($for, '/') . '"/', $html), "control with id $for");
        }
        $this->assertSame(count($labels[1]), count(array_unique($labels[1])), 'ids are unique');
        // No bare label without control: the radio labels wrap their input, the group is named by aria-labelledby
        preg_match_all('/<label\b(?![^>]*\bfor=)[^>]*>(.*?)<\/label>/s', $html, $bare);
        foreach ($bare[1] as $inner) {
            $this->assertStringContainsString('<input', $inner, 'a label without for wraps its input');
        }
        $this->assertStringContainsString('aria-labelledby="erm-concern-type-label"', $html);
        $this->assertStringContainsString('id="erm-concern-type-label"', $html);
    }

    public function testToRiskPrefillsTheCategory(): void
    {
        $this->grc(false);
        $id = $this->submit('fraud');
        $url = Concern::toRisk($id);
        $this->assertNotSame('', $url);
        global $DB;
        $risk = $DB->request(['FROM' => 'glpi_plugin_erm_risks', 'WHERE' => ['name' => 'T fraud'], 'LIMIT' => 1])->current();
        $this->assertSame(Category::idByKey('fraud'), (int) $risk['plugin_erm_categories_id']);
    }

    public function testToRiskWithoutTypeLeavesCategoryAsBefore(): void
    {
        $this->grc(false);
        $id = $this->submit('');
        $this->assertNotSame('', Concern::toRisk($id));
    }

    public function testColumnMigrationIsIdempotent(): void
    {
        global $DB;
        if (!function_exists('plugin_erm_install')) {
            require_once dirname(__DIR__, 2) . '/hook.php';
        }
        $DB->rollBack(); // GLPI refuses DDL inside a transaction
        try {
            $DB->doQuery('ALTER TABLE `glpi_plugin_erm_concerns` DROP COLUMN `category_key`');
            $this->assertFalse($DB->fieldExists('glpi_plugin_erm_concerns', 'category_key', false));
            plugin_erm_install();
            $this->assertTrue($DB->fieldExists('glpi_plugin_erm_concerns', 'category_key', false));
            plugin_erm_install();
            $this->assertTrue($DB->fieldExists('glpi_plugin_erm_concerns', 'category_key', false));
        } finally {
            plugin_erm_install();
            $DB->beginTransaction();
        }
    }
}
