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

final class StandardsLibraryTest extends TestCase
{
    /** @var list<string> */
    private array $tmp = [];

    protected function tearDown(): void
    {
        foreach ($this->tmp as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function fixture(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'std');
        file_put_contents($file, $content);
        $this->tmp[] = $file;
        return $file;
    }

    public function testLanguageFileFollowsRiskLibraryRule(): void
    {
        $this->assertSame('es', StandardsLibrary::languageFile('es_AR'));
        $this->assertSame('es', StandardsLibrary::languageFile('es_ES'));
        $this->assertSame('pt', StandardsLibrary::languageFile('pt_BR'));
        $this->assertSame('pt', StandardsLibrary::languageFile('PT_br'));
        $this->assertSame('en', StandardsLibrary::languageFile('pt_PT'));
        $this->assertSame('en', StandardsLibrary::languageFile('fr_FR'));
        $this->assertSame('en', StandardsLibrary::languageFile(''));
    }

    public function testPath(): void
    {
        $this->assertStringEndsWith('/data/standards/es.json', StandardsLibrary::path('es'));
    }

    public function testLoadReadsStandardsAndAreas(): void
    {
        $file = $this->fixture(json_encode(['standards' => [
            ['key' => 'iso9001', 'number' => 'ISO 9001', 'title' => 'Quality', 'managed_in_grc' => false, 'areas' => [
                ['key' => 'customers', 'name' => 'Customers', 'summary' => 'Focus on customers.', 'suggest_categories' => ['strategic', 'operational.process']],
                ['key' => 'suppliers', 'name' => 'Suppliers', 'summary' => 'Supply chain.'],
            ]],
            ['key' => 'iso27001', 'number' => 'ISO 27001', 'title' => 'ISMS', 'managed_in_grc' => true],
        ]]));
        $data = StandardsLibrary::loadFile($file);
        $this->assertSame(['iso9001', 'iso27001'], array_keys($data));
        $this->assertSame('ISO 9001', $data['iso9001']['number']);
        $this->assertFalse($data['iso9001']['managed_in_grc']);
        $this->assertSame(['customers', 'suppliers'], array_column($data['iso9001']['areas'], 'key'));
        $this->assertSame(['strategic', 'operational.process'], $data['iso9001']['areas'][0]['suggest_categories']);
        $this->assertSame([], $data['iso9001']['areas'][1]['suggest_categories']);
        $this->assertTrue($data['iso27001']['managed_in_grc']);
        $this->assertSame([], $data['iso27001']['areas']);
    }

    public function testLoadSkipsMalformedEntries(): void
    {
        $file = $this->fixture(json_encode(['standards' => [
            'not an array', ['number' => 'no key'], ['key' => ''], ['key' => 'ok', 'number' => 'N', 'title' => 'T', 'areas' => [
                'bad', ['name' => 'no key'], ['key' => 'good', 'name' => 'G', 'summary' => 'S', 'suggest_categories' => ['a', 5, '', ['x']]],
            ]],
        ]]));
        $data = StandardsLibrary::loadFile($file);
        $this->assertSame(['ok'], array_keys($data));
        $this->assertSame(['good'], array_column($data['ok']['areas'], 'key'));
        $this->assertSame(['a'], $data['ok']['areas'][0]['suggest_categories']);
    }

    #[DataProvider('brokenFiles')]
    public function testLoadIsTolerantOfBrokenFiles(string $content): void
    {
        $this->assertSame([], StandardsLibrary::loadFile($this->fixture($content)));
    }

    /** @return array<string, array{string}> */
    public static function brokenFiles(): array
    {
        return ['empty' => [''], 'not json' => ['{oops'], 'scalar' => ['5'], 'no standards' => ['{"x":1}'], 'standards not list' => ['{"standards":"a"}']];
    }

    public function testLoadMissingFileReturnsEmpty(): void
    {
        $this->assertSame([], StandardsLibrary::loadFile('/nonexistent/erm/standards.json'));
    }

    public function testLoadByLanguageNeverFailsBeforeContentExists(): void
    {
        $this->assertIsArray(StandardsLibrary::load('es'));
        $this->assertIsArray(StandardsLibrary::load('zz'));
    }

    /** @param array<string,mixed> $area */
    private function std(array $area): array
    {
        return ['s' => ['key' => 's', 'number' => 'N', 'title' => 'T', 'managed_in_grc' => false, 'areas' => [$area]]];
    }

    private function area(string $key = 'a', string $name = 'Name', string $summary = 'Plain summary.'): array
    {
        return ['key' => $key, 'name' => $name, 'summary' => $summary, 'suggest_categories' => []];
    }

    public function testProblemsIsEmptyForCleanContent(): void
    {
        $this->assertSame([], StandardsLibrary::problems($this->std($this->area())));
        $this->assertSame([], StandardsLibrary::problems([]));
    }

    /** @return array<string, array{string}> */
    public static function clauseTexts(): array
    {
        return [
            'dotted number' => ['See 4.1 for context'], 'three levels' => ['Applies 8.5.1 here'], 'annex' => ['Annex A list'], 'annexe' => ['Annexe B'],
            'anexo' => ['Anexo A'], 'clause' => ['Clause 7'], 'clausula' => ['Cláusula 7'], 'clausula plain' => ['Clausula 7'],
            'secao' => ['Seção 4'], 'secao plain' => ['Secao 4'], 'lowercase' => ['see the annex'], 'upper' => ['ANEXO B'],
        ];
    }

    #[DataProvider('clauseTexts')]
    public function testProblemsFlagsClauseNumberingInSummaryAndName(string $text): void
    {
        $this->assertNotSame([], StandardsLibrary::problems($this->std($this->area('a', 'Name', $text))), 'summary');
        $this->assertNotSame([], StandardsLibrary::problems($this->std($this->area('a', $text, 'Fine.'))), 'name');
    }

    public function testProblemsDoesNotFlagPlainNumbersAndTheStandardNumber(): void
    {
        $data = $this->std($this->area('a', 'Risks 2026', 'About 9001 and 37301 in 3 steps, 10% of cases, version 2.'));
        $data['s']['number'] = 'ISO 37001';
        $data['s']['title'] = 'Anti-bribery management systems';
        $this->assertSame([], StandardsLibrary::problems($data));
    }

    public function testProblemsFlagsLongSummary(): void
    {
        $this->assertSame([], StandardsLibrary::problems($this->std($this->area('a', 'N', str_repeat('x', 280)))));
        $this->assertNotSame([], StandardsLibrary::problems($this->std($this->area('a', 'N', str_repeat('x', 281)))));
        // Counted in characters, not bytes
        $this->assertSame([], StandardsLibrary::problems($this->std($this->area('a', 'N', str_repeat('ñ', 280)))));
    }

    public function testProblemsFlagsEmptyNameAndSummary(): void
    {
        $this->assertNotSame([], StandardsLibrary::problems($this->std($this->area('a', '', 'S'))));
        $this->assertNotSame([], StandardsLibrary::problems($this->std($this->area('a', '  ', 'S'))));
        $this->assertNotSame([], StandardsLibrary::problems($this->std($this->area('a', 'N', ''))));
    }

    public function testProblemsFlagsDuplicateAreaKeysWithinAStandardOnly(): void
    {
        $dup = ['s' => ['key' => 's', 'number' => 'N', 'title' => 'T', 'managed_in_grc' => false, 'areas' => [$this->area('a'), $this->area('a')]]];
        $this->assertNotSame([], StandardsLibrary::problems($dup));
        $two = [
            's' => ['key' => 's', 'number' => 'N', 'title' => 'T', 'managed_in_grc' => false, 'areas' => [$this->area('a')]],
            't' => ['key' => 't', 'number' => 'M', 'title' => 'U', 'managed_in_grc' => false, 'areas' => [$this->area('a')]],
        ];
        $this->assertSame([], StandardsLibrary::problems($two));
    }

    public function testProblemsNamesTheStandardAndArea(): void
    {
        $p = StandardsLibrary::problems($this->std($this->area('risky', 'Name', 'Clause 7')));
        $this->assertStringContainsString('s', $p[0]);
        $this->assertStringContainsString('risky', $p[0]);
    }
}
