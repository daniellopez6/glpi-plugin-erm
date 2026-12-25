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
use GlpiPlugin\Erm\StandardsConfig;
use GlpiPlugin\Erm\StandardsReader;

/** Evidence of the covered areas of the standards catalogue, fed by the reader. */
final class AreaEvidenceTest extends IntegrationTestCase
{
    use ActionWorkFixtures;

    private const TODAY = '2026-12-21';

    /** @var list<string> */
    private array $areas = [];

    protected function setUp(): void
    {
        parent::setUp();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
        $this->areas = array_column(StandardsConfig::catalog(0, 'en_GB')['iso9001']['areas'], 'key');
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $this->loginAsSuperAdmin();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
    }

    private function action(int $riskId, string $status = 'planned'): int
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_actions', ['plugin_erm_risks_id' => $riskId, 'entities_id' => 0, 'name' => 'a',
            'users_id' => 1, 'status' => $status, 'due_date' => '2027-06-01']);
        return (int) $DB->insertId();
    }

    /** A risk in treatment linked to the area, optionally with a current review and a ticket linked to its action. */
    private function treated(string $area, bool $review, bool $work): int
    {
        $id = $this->insertErmRisk(['status' => 'in_treatment', 'review_date' => $review ? '2027-03-01' : '2026-01-01']);
        $action = $this->action($id);
        if ($work) {
            $this->linkRaw($action, \Ticket::class, $this->newTicket());
        }
        $this->linkStandardArea($id, 'iso9001', $area);
        return $id;
    }

    /** @return array<string,mixed> */
    private function area(string $key): array
    {
        $cov = StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB');
        foreach ($cov['areas'] as $area) {
            if ($area['key'] === $key) {
                return $area;
            }
        }
        $this->fail('area not found');
    }

    /** @return array<string,mixed> */
    private function riskIn(array $area, int $id): array
    {
        foreach ($area['risks'] as $risk) {
            if ($risk['id'] === $id) {
                return $risk;
            }
        }
        $this->fail('risk not listed');
    }

    public function testClosedRiskAreaIsProven(): void
    {
        $id = $this->insertErmRisk(['status' => 'closed']);
        $this->linkStandardArea($id, 'iso9001', $this->areas[0]);
        $area = $this->area($this->areas[0]);
        $this->assertSame('covered', $area['state']);
        $this->assertSame('proven', $area['evidence']);
        $this->assertSame([], $this->riskIn($area, $id)['gaps']);
    }

    public function testInTreatmentWithoutReviewOrWorkIsUnprovenWithBothGaps(): void
    {
        $id = $this->treated($this->areas[0], false, false);
        $area = $this->area($this->areas[0]);
        $this->assertSame('unproven', $area['evidence']);
        $this->assertSame(['review', 'work'], $this->riskIn($area, $id)['gaps']);
    }

    public function testInTreatmentWithCurrentReviewAndWorkIsProven(): void
    {
        $id = $this->treated($this->areas[0], true, true);
        $area = $this->area($this->areas[0]);
        $this->assertSame('proven', $area['evidence']);
        $this->assertSame([], $this->riskIn($area, $id)['gaps']);
    }

    public function testMixedAreaIsUnprovenAndNamesTheRisk(): void
    {
        $good = $this->treated($this->areas[0], true, true);
        $bad = $this->treated($this->areas[0], true, false);
        $area = $this->area($this->areas[0]);
        $this->assertSame('unproven', $area['evidence']);
        $this->assertSame([], $this->riskIn($area, $good)['gaps']);
        $this->assertSame(['work'], $this->riskIn($area, $bad)['gaps']);
    }

    public function testOnlyPendingRisksIsUnproven(): void
    {
        $id = $this->insertErmRisk(['status' => 'assessed', 'residual_level' => 'low']);
        $this->linkStandardArea($id, 'iso9001', $this->areas[0]);
        $area = $this->area($this->areas[0]);
        $this->assertSame('covered', $area['state']);
        $this->assertSame('unproven', $area['evidence']);
        $this->assertNull($this->riskIn($area, $id)['gaps']);
    }

    public function testAtRiskAndUncoveredHaveNullEvidence(): void
    {
        $id = $this->insertErmRisk(['status' => 'in_treatment']);
        $this->linkStandardArea($id, 'iso9001', $this->areas[1]);
        $area = $this->area($this->areas[1]);
        $this->assertSame('at_risk', $area['state']);
        $this->assertNull($area['evidence']);
        $this->assertNull($this->riskIn($area, $id)['gaps']);
        foreach (StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB')['areas'] as $a) {
            if ($a['state'] === 'uncovered') {
                $this->assertNull($a['evidence']);
            }
        }
    }

    public function testEvidenceSummaryCountsCoveredAreasOnly(): void
    {
        $closed = $this->insertErmRisk(['status' => 'closed']);
        $this->linkStandardArea($closed, 'iso9001', $this->areas[0]);
        $this->treated($this->areas[1], false, false);
        $cov = StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB');
        $expected = ['proven' => 0, 'unproven' => 0];
        foreach ($cov['areas'] as $a) {
            if ($a['state'] === 'covered') {
                $this->assertContains($a['evidence'], ['proven', 'unproven']);
                $expected[$a['evidence']]++;
            } else {
                $this->assertNull($a['evidence']);
            }
        }
        $this->assertSame($expected, $cov['evidence_summary']);
        $this->assertSame($cov['summary']['covered'], $expected['proven'] + $expected['unproven']);
        $this->assertGreaterThanOrEqual(1, $expected['proven']);
        $this->assertGreaterThanOrEqual(1, $expected['unproven']);
    }

    public function testSummaryAndAreaStatesUnchanged(): void
    {
        $this->treated($this->areas[0], true, true);
        $this->treated($this->areas[1], false, false);
        $this->insertErmRisk(['status' => 'closed']);
        $cov = StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB');
        $states = array_count_values(array_column($cov['areas'], 'state')) + ['uncovered' => 0, 'at_risk' => 0, 'covered' => 0];
        $this->assertSame(['uncovered' => $states['uncovered'], 'at_risk' => $states['at_risk'], 'covered' => $states['covered']], $cov['summary']);
        $byKey = array_column($cov['areas'], 'state', 'key');
        $this->assertSame('covered', $byKey[$this->areas[0]]);
        $this->assertSame('covered', $byKey[$this->areas[1]]);
        $this->assertSame(['key', 'name', 'summary', 'state', 'risks', 'counts', 'evidence'], array_keys($cov['areas'][0]));
    }

    public function testQueryCountDoesNotGrowPerRisk(): void
    {
        for ($i = 0; $i < 2; $i++) {
            $this->treated($this->areas[2], true, true);
        }
        StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB');
        $two = StandardsReader::lastQueryCount();
        for ($i = 0; $i < 8; $i++) {
            $this->treated($this->areas[2], true, true);
        }
        StandardsReader::coverage('iso9001', [], self::TODAY, 'en_GB');
        $this->assertSame($two, StandardsReader::lastQueryCount());
    }
}
