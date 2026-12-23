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

    /**
     * Names equal to well-known headings shared by ISO management system standards (or the 26000 subjects) are
     * forbidden: area names must be our own theme wording. Compared exactly after lowercasing and removing accents.
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function forbiddenNames(): array
    {
        return [
            'en' => ['en', ['Leadership', 'Leadership and commitment', 'Context of the organization', 'Planning', 'Support', 'Operation', 'Performance evaluation', 'Improvement', 'Continual improvement', 'Competence', 'Awareness', 'Awareness and training', 'Raising concerns', 'Due diligence', 'Ethical behaviour', 'Human rights', 'Labour practices', 'Transparency', 'Accountability', 'Fair operating practices', 'Consumer issues', 'The environment', 'Community involvement and development']],
            'es' => ['es', ['Liderazgo', 'Liderazgo y compromiso', 'Contexto de la organización', 'Planificación', 'Apoyo', 'Soporte', 'Operación', 'Evaluación del desempeño', 'Mejora', 'Mejora continua', 'Competencia', 'Toma de conciencia', 'Concienciación', 'Sensibilización', 'Concientización', 'Toma de conciencia y capacitación', 'Planteamiento de inquietudes', 'Debida diligencia', 'Comportamiento ético', 'Derechos humanos', 'Prácticas laborales', 'Transparencia', 'Rendición de cuentas', 'Prácticas justas de operación', 'Asuntos de consumidores', 'El medio ambiente']],
            'pt' => ['pt', ['Liderança', 'Liderança e comprometimento', 'Contexto da organização', 'Planejamento', 'Apoio', 'Suporte', 'Operação', 'Avaliação de desempenho', 'Melhoria', 'Melhoria contínua', 'Competência', 'Conscientização', 'Conscientização e treinamento', 'Levantamento de preocupações', 'Devida diligência', 'Comportamento ético', 'Direitos humanos', 'Práticas de trabalho', 'Transparência', 'Responsabilização', 'Práticas leais de operação', 'Questões relativas ao consumidor', 'O meio ambiente']],
        ];
    }

    private static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        return (string) preg_replace('/\p{Mn}/u', '', \Normalizer::normalize($s, \Normalizer::FORM_D));
    }

    /** @param list<string> $forbidden */
    #[DataProvider('forbiddenNames')]
    public function testNoAreaNameIsAWellKnownSharedHeading(string $lang, array $forbidden): void
    {
        $bad = array_map(self::norm(...), $forbidden);
        foreach (StandardsLibrary::load($lang) as $key => $s) {
            foreach ($s['areas'] as $a) {
                $this->assertNotContains(self::norm($a['name']), $bad, "$lang $key/{$a['key']} name is a shared heading: {$a['name']}");
            }
        }
    }

    public function testForbiddenListCatchesAccentAndCaseVariants(): void
    {
        $this->assertSame(self::norm('Planificación'), self::norm('  PLANIFICACION '));
    }
}
