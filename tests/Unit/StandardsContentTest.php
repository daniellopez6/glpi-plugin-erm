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

namespace GlpiPlugin\Erm\Tests\Unit;

use GlpiPlugin\Erm\StandardsLibrary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Shipped standards content (data/standards/{en,es,pt}.json): structure, parity across languages, own-words limits. */
final class StandardsContentTest extends TestCase
{
    private const WITH_AREAS = ['iso9001', 'iso37001', 'iso37301', 'iso26000'];

    /** @return array<string, array{string}> */
    public static function languages(): array
    {
        return ['en' => ['en'], 'es' => ['es'], 'pt' => ['pt']];
    }

    /**
     * Category keys declared by Category::TAXONOMY. Read from the source text so the unit suite does not need GLPI
     * classes; if the constant is renamed or moves, this fails loudly instead of validating against nothing.
     *
     * @return list<string>
     */
    private static function categoryKeys(): array
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Category.php');
        self::assertSame(1, preg_match('/public const TAXONOMY = \[(.*?)\n    \];/s', $src, $block), 'Category::TAXONOMY not found');
        preg_match_all("/^\s*'([a-z_]+(?:\.[a-z_]+)?)' => \[/m", $block[1], $m);
        self::assertGreaterThan(20, count($m[1]));
        return $m[1];
    }

    #[DataProvider('languages')]
    public function testFileAndContentHaveNoProblems(string $lang): void
    {
        $file = StandardsLibrary::path($lang);
        $this->assertSame([], StandardsLibrary::fileProblems($file));
        $this->assertSame([], StandardsLibrary::problems(StandardsLibrary::load($lang)));
    }

    #[DataProvider('languages')]
    public function testStandardsPresentAndShaped(string $lang): void
    {
        $data = StandardsLibrary::load($lang);
        $this->assertSame(['iso9001', 'iso37001', 'iso37301', 'iso26000', 'iso27001'], array_keys($data));
        $this->assertTrue($data['iso27001']['managed_in_grc']);
        $this->assertSame([], $data['iso27001']['areas']);
        foreach (self::WITH_AREAS as $key) {
            $s = $data[$key];
            $this->assertFalse($s['managed_in_grc'], $key);
            $this->assertGreaterThanOrEqual(8, count($s['areas']), $key);
            $this->assertLessThanOrEqual(12, count($s['areas']), $key);
        }
        foreach ($data as $key => $s) {
            $this->assertMatchesRegularExpression('/^ISO(\/IEC)? \d{4,5}$/', $s['number'], $key);
            $this->assertNotSame('', trim($s['title']), $key);
            foreach ($s['areas'] as $a) {
                $this->assertMatchesRegularExpression('/^[a-z]+(_[a-z]+)*$/', $a['key']);
                $this->assertNotSame('', trim($a['name']));
                $this->assertNotSame('', trim($a['summary']));
                $this->assertLessThanOrEqual(StandardsLibrary::MAX_SUMMARY, mb_strlen($a['summary']), "$key/{$a['key']}");
            }
        }
    }

    public function testAreaKeysAndOrderMatchAcrossLanguages(): void
    {
        $keys = static function (string $lang): array {
            $out = [];
            foreach (StandardsLibrary::load($lang) as $k => $s) {
                $out[$k] = array_column($s['areas'], 'key');
            }
            return $out;
        };
        $this->assertSame($keys('en'), $keys('es'));
        $this->assertSame($keys('en'), $keys('pt'));
    }

    public function testSuggestedCategoriesAreTheSameAcrossLanguagesAndExist(): void
    {
        $known = self::categoryKeys();
        $cats = static function (string $lang): array {
            $out = [];
            foreach (StandardsLibrary::load($lang) as $k => $s) {
                foreach ($s['areas'] as $a) {
                    $out["$k/{$a['key']}"] = $a['suggest_categories'];
                }
            }
            return $out;
        };
        $en = $cats('en');
        $this->assertSame($en, $cats('es'));
        $this->assertSame($en, $cats('pt'));
        foreach ($en as $where => $list) {
            foreach ($list as $c) {
                $this->assertContains($c, $known, "$where suggests unknown category $c");
            }
        }
    }
}
