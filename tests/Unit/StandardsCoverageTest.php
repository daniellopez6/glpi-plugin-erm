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

use GlpiPlugin\Erm\StandardsCoverage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StandardsCoverageTest extends TestCase
{
    private const TODAY = '2026-12-21';

    /** @return array<string, mixed> */
    private function risk(array $over = []): array
    {
        return $over + ['status' => 'identified', 'residual_level' => '', 'inherent_level' => 'low', 'acceptance_valid_until' => null];
    }

    /** @return array<string, array{array<string,mixed>, int, string}> */
    public static function riskStates(): array
    {
        return [
            'closed'                         => [['status' => 'closed', 'inherent_level' => 'critical'], 0, 'treated'],
            'accepted valid'                 => [['status' => 'accepted', 'inherent_level' => 'critical', 'acceptance_valid_until' => '2027-12-01'], 0, 'treated'],
            'accepted expiring'              => [['status' => 'accepted', 'acceptance_valid_until' => '2026-12-30'], 0, 'treated'],
            'accepted expired'               => [['status' => 'accepted', 'acceptance_valid_until' => '2026-12-20'], 0, 'untreated'],
            'accepted without date'          => [['status' => 'accepted', 'acceptance_valid_until' => null], 0, 'untreated'],
            'treatment with action'          => [['status' => 'in_treatment', 'inherent_level' => 'critical'], 1, 'treated'],
            'treatment without actions'      => [['status' => 'in_treatment', 'inherent_level' => 'low'], 0, 'untreated'],
            'identified high'                => [['status' => 'identified', 'inherent_level' => 'high'], 0, 'untreated'],
            'identified critical'            => [['status' => 'identified', 'inherent_level' => 'critical'], 2, 'untreated'],
            'identified medium'              => [['status' => 'identified', 'inherent_level' => 'medium'], 0, 'pending'],
            'identified low'                 => [['status' => 'identified', 'inherent_level' => 'low'], 0, 'pending'],
            'assessed high'                  => [['status' => 'assessed', 'inherent_level' => 'high'], 0, 'untreated'],
            'assessed low'                   => [['status' => 'assessed', 'inherent_level' => 'low'], 0, 'pending'],
            'residual wins over inherent'    => [['status' => 'assessed', 'residual_level' => 'low', 'inherent_level' => 'critical'], 0, 'pending'],
            'residual high over low inherent' => [['status' => 'assessed', 'residual_level' => 'high', 'inherent_level' => 'low'], 0, 'untreated'],
            'no level at all'                => [['status' => 'assessed', 'residual_level' => '', 'inherent_level' => ''], 0, 'pending'],
            'unknown status'                 => [['status' => 'weird', 'inherent_level' => 'critical'], 0, 'pending'],
            'missing status'                 => [['status' => '', 'inherent_level' => 'critical'], 0, 'pending'],
        ];
    }

    /** @param array<string,mixed> $over */
    #[DataProvider('riskStates')]
    public function testRiskState(array $over, int $actions, string $expected): void
    {
        $this->assertSame($expected, StandardsCoverage::riskState($this->risk($over), $actions, self::TODAY));
    }

    public function testRiskStateToleratesMissingKeysAndNegativeActions(): void
    {
        $this->assertSame('pending', StandardsCoverage::riskState([], 0, self::TODAY));
        $this->assertSame('untreated', StandardsCoverage::riskState(['status' => 'in_treatment'], -1, self::TODAY));
    }

    public function testAreaState(): void
    {
        $this->assertSame('uncovered', StandardsCoverage::areaState([]));
        $this->assertSame('covered', StandardsCoverage::areaState(['treated']));
        $this->assertSame('covered', StandardsCoverage::areaState(['treated', 'pending']));
        $this->assertSame('covered', StandardsCoverage::areaState(['pending']));
        $this->assertSame('at_risk', StandardsCoverage::areaState(['treated', 'untreated', 'pending']));
        $this->assertSame('at_risk', StandardsCoverage::areaState(['untreated']));
    }

    public function testSummaryCountsEveryStateAndKeepsAllKeys(): void
    {
        $this->assertSame(['uncovered' => 0, 'at_risk' => 0, 'covered' => 0], StandardsCoverage::summary([]));
        $summary = StandardsCoverage::summary(['a' => [], 'b' => ['untreated'], 'c' => ['treated'], 'd' => ['pending', 'treated'], 'e' => []]);
        $this->assertSame(['uncovered' => 2, 'at_risk' => 1, 'covered' => 2], $summary);
    }

    public function testSuggestMatchesExactKeyAndRoot(): void
    {
        $areas = [
            ['key' => 'tech', 'suggest_categories' => ['operational.technology']],
            ['key' => 'ops', 'suggest_categories' => ['operational']],
            ['key' => 'fin', 'suggest_categories' => ['financial', 'legal']],
            ['key' => 'none', 'suggest_categories' => []],
        ];
        $this->assertSame(['tech', 'ops'], StandardsCoverage::suggest('operational.technology', $areas));
        $this->assertSame(['ops'], StandardsCoverage::suggest('operational.people', $areas));
        $this->assertSame(['ops'], StandardsCoverage::suggest('operational', $areas));
        $this->assertSame(['fin'], StandardsCoverage::suggest('legal.privacy', $areas));
    }

    public function testSuggestIsNotAPrefixMatchAndIgnoresUnknownAndEmpty(): void
    {
        $areas = [['key' => 'ops', 'suggest_categories' => ['operational']], ['key' => 'x', 'suggest_categories' => ['operational.technology']]];
        $this->assertSame([], StandardsCoverage::suggest('operationalx', $areas));
        $this->assertSame([], StandardsCoverage::suggest('operational.tech', [['key' => 'x', 'suggest_categories' => ['operational.technology']]]));
        $this->assertSame([], StandardsCoverage::suggest('unknown.thing', $areas));
        $this->assertSame([], StandardsCoverage::suggest('', $areas));
        $this->assertSame([], StandardsCoverage::suggest('operational', [['key' => 'bad'], ['suggest_categories' => ['operational']]]));
    }

    public function testSuggestDoesNotRepeatAnArea(): void
    {
        $areas = [['key' => 'a', 'suggest_categories' => ['operational.technology', 'operational']]];
        $this->assertSame(['a'], StandardsCoverage::suggest('operational.technology', $areas));
    }

    /** @return array<string, array{string, bool}> */
    public static function keys(): array
    {
        return [
            'simple' => ['quality', true], 'digits' => ['area-2_b', true], 'custom' => ['custom:ohs-risk', true],
            'min length' => ['ab', true], 'too short' => ['a', false], 'empty' => ['', false],
            '60 chars' => [str_repeat('a', 60), true], '61 chars' => [str_repeat('a', 61), false],
            'uppercase' => ['Quality', false], 'space' => ['a b', false], 'dot' => ['a.b', false],
            'two prefixes' => ['custom:custom:x', false], 'prefix only' => ['custom:', false], 'prefix short body' => ['custom:a', false],
            'accent' => ['calidad-ñ', false], 'newline' => ["abc\n", false],
        ];
    }

    #[DataProvider('keys')]
    public function testValidKey(string $key, bool $valid): void
    {
        $this->assertSame($valid, StandardsCoverage::validKey($key));
    }

    /** @return array<string, array{mixed, string}> */
    public static function acceptanceDates(): array
    {
        return [
            'garbage' => ['garbage', 'untreated'], 'empty' => ['', 'untreated'], 'null' => [null, 'untreated'], 'array' => [['2027-01-01'], 'untreated'],
            'impossible date' => ['2027-02-30', 'untreated'], 'wrong format' => ['21/12/2027', 'untreated'], 'zero date' => ['0000-00-00', 'untreated'],
            'datetime valid' => ['2027-06-01 00:00:00', 'treated'], 'datetime today' => ['2026-12-21 00:00:00', 'treated'],
            'today is valid' => ['2026-12-21', 'treated'], 'yesterday expired' => ['2026-12-20', 'untreated'],
            'expiring boundary' => ['2027-01-20', 'treated'], 'just beyond notice' => ['2027-01-21', 'treated'],
        ];
    }

    #[DataProvider('acceptanceDates')]
    public function testAcceptanceDateIsValidatedStrictly(mixed $until, string $expected): void
    {
        $risk = ['status' => 'accepted', 'acceptance_valid_until' => $until];
        $this->assertSame($expected, StandardsCoverage::riskState($risk, 0, self::TODAY));
    }

    public function testInvalidTodayIsPendingInsteadOfThrowing(): void
    {
        $this->assertSame('pending', StandardsCoverage::riskState(['status' => 'accepted', 'acceptance_valid_until' => '2027-01-01'], 0, 'garbage'));
        $this->assertSame('pending', StandardsCoverage::riskState(['status' => 'closed'], 0, ''));
        $this->assertSame('treated', StandardsCoverage::riskState(['status' => 'closed'], 0, '2026-12-21 10:00:00'));
    }

    public function testSuggestWorksOnOneStandardAtATime(): void
    {
        $a = [['key' => 'shared', 'suggest_categories' => ['operational']]];
        $b = [['key' => 'shared', 'suggest_categories' => ['operational']], ['key' => 'other', 'suggest_categories' => ['operational.technology']]];
        $this->assertSame(['shared'], StandardsCoverage::suggest('operational.technology', $a));
        $this->assertSame(['shared', 'other'], StandardsCoverage::suggest('operational.technology', $b));
    }

    public function testSuggestIgnoresARootlessKey(): void
    {
        $this->assertSame([], StandardsCoverage::suggest('.x', [['key' => 'a', 'suggest_categories' => ['']]]));
    }

    public function testCoverageStateMapsAreaStates(): void
    {
        $this->assertSame('full', StandardsCoverage::coverageState('covered'));
        $this->assertSame('partial', StandardsCoverage::coverageState('at_risk'));
        $this->assertSame('none', StandardsCoverage::coverageState('uncovered'));
        $this->assertSame('none', StandardsCoverage::coverageState('bogus'));
    }
}
