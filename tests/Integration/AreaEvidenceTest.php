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

use GlpiPlugin\Erm\ActionExecution;
use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\StandardsConfig;
use GlpiPlugin\Erm\StandardsReader;

/** Evidence of the covered areas of the standards catalogue, fed by the reader. Runs in a fresh entity (independent of other data). */
final class AreaEvidenceTest extends IntegrationTestCase
{
    use ActionWorkFixtures;

    private const TODAY = '2026-12-21';

    /** @var list<string> */
    private array $areas = [];

    private int $eid = 0;

    protected function setUp(): void
    {
        parent::setUp();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
        $this->areas = array_column(StandardsConfig::catalog(0, 'en_GB')['iso9001']['areas'], 'key');
        $this->loginAsSuperAdmin();
        $this->eid = (int) (new \Entity())->add(['name' => 'ev' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $this->eid);
        StandardsConfig::setActive(0, ['iso9001' => true]);
        StandardsConfig::setActive($this->eid, ['iso9001' => true]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
    }

    /** @return array<string,mixed> */
    private function cov(bool $withEvidence = true): array
    {
        return StandardsReader::coverage('iso9001', ['entities_id' => $this->eid], self::TODAY, 'en_GB', $withEvidence);
    }

    private function risk(array $o = []): int
    {
        return $this->insertErmRisk($o + ['entities_id' => $this->eid]);
    }

    private function action(int $riskId, string $status = 'planned'): int
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_actions', ['plugin_erm_risks_id' => $riskId, 'entities_id' => $this->eid, 'name' => 'a',
            'users_id' => 1, 'status' => $status, 'due_date' => '2027-06-01']);
        return (int) $DB->insertId();
    }

    /**
     * A risk in treatment linked to the area. $review: true = recorded review with a future next date, 'never' = no
     * recorded review but a future next date (filled from the policy), false = recorded review with a past next date.
     * $work: ticket status of the linked ticket (2 started, 1 not started, 6 closed) or null for no link.
     *
     * @param bool|string $review
     */
    private function treated(string $area, $review, ?int $work): int
    {
        $fields = ['status' => 'in_treatment'];
        if ($review === 'never') {
            $fields += ['review_date' => '2027-03-01', 'last_review_date' => null];
        } else {
            $fields += ['review_date' => $review ? '2027-03-01' : '2026-01-01', 'last_review_date' => '2025-12-01'];
        }
        $id = $this->risk($fields);
        $action = $this->action($id);
        if ($work !== null) {
            $this->linkRaw($action, \Ticket::class, $this->newTicket(['status' => $work]));
        }
        $this->linkStandardArea($id, 'iso9001', $area);
        return $id;
    }

    /** @return array<string,mixed> */
    private function area(string $key): array
    {
        foreach ($this->cov()['areas'] as $area) {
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
        $id = $this->risk(['status' => 'closed']);
        $this->linkStandardArea($id, 'iso9001', $this->areas[0]);
        $area = $this->area($this->areas[0]);
        $this->assertSame('covered', $area['state']);
        $this->assertSame('proven', $area['evidence']);
        $this->assertSame([], $this->riskIn($area, $id)['gaps']);
    }

    public function testAcceptedRiskWithValidAcceptanceIsProvenThroughTheReader(): void
    {
        $id = $this->risk(['status' => 'accepted', 'acceptance_valid_until' => '2027-12-31']);
        $this->linkStandardArea($id, 'iso9001', $this->areas[0]);
        $area = $this->area($this->areas[0]);
        $this->assertSame('covered', $area['state']);
        $this->assertSame('proven', $area['evidence']);
        $this->assertSame([], $this->riskIn($area, $id)['gaps']);
    }

    public function testClosedAndAcceptedRisksLoadNoActions(): void
    {
        $this->linkStandardArea($this->risk(['status' => 'closed']), 'iso9001', $this->areas[0]);
        $this->linkStandardArea($this->risk(['status' => 'accepted', 'acceptance_valid_until' => '2027-12-31']), 'iso9001', $this->areas[0]);
        $before = ActionExecution::callCount();
        $this->assertSame('proven', $this->area($this->areas[0])['evidence']);
        $this->assertSame($before, ActionExecution::callCount());
    }

    public function testInTreatmentWithoutReviewOrWorkIsUnprovenWithBothGaps(): void
    {
        $id = $this->treated($this->areas[0], false, null);
        $area = $this->area($this->areas[0]);
        $this->assertSame('unproven', $area['evidence']);
        $this->assertSame(['review', 'work'], $this->riskIn($area, $id)['gaps']);
    }

    public function testInTreatmentWithRecordedCurrentReviewAndStartedWorkIsProven(): void
    {
        $id = $this->treated($this->areas[0], true, 2);
        $area = $this->area($this->areas[0]);
        $this->assertSame('proven', $area['evidence']);
        $this->assertSame([], $this->riskIn($area, $id)['gaps']);
    }

    public function testClosedLinkedWorkCountsAsWork(): void
    {
        $id = $this->treated($this->areas[0], true, 6);
        $this->assertSame([], $this->riskIn($this->area($this->areas[0]), $id)['gaps']);
    }

    public function testNeverReviewedRiskWithFutureReviewDateHasReviewGap(): void
    {
        $id = $this->treated($this->areas[0], 'never', 2);
        $area = $this->area($this->areas[0]);
        $this->assertSame(['review'], $this->riskIn($area, $id)['gaps']);
        $this->assertSame('unproven', $area['evidence']);
    }

    public function testActionWithOnlyANotStartedLinkHasWorkGap(): void
    {
        $id = $this->treated($this->areas[0], true, 1);
        $this->assertSame(['work'], $this->riskIn($this->area($this->areas[0]), $id)['gaps']);
    }

    public function testLinkOnACancelledActionDoesNotCountNextToAPlannedActionWithoutWork(): void
    {
        $id = $this->risk(['status' => 'in_treatment', 'review_date' => '2027-03-01', 'last_review_date' => '2025-12-01']);
        $cancelled = $this->action($id, 'cancelled');
        $this->linkRaw($cancelled, \Ticket::class, $this->newTicket(['status' => 2]));
        $this->action($id);
        $this->linkStandardArea($id, 'iso9001', $this->areas[0]);
        $this->assertSame(['work'], $this->riskIn($this->area($this->areas[0]), $id)['gaps']);
    }

    public function testMixedAreaIsUnprovenAndNamesTheRisk(): void
    {
        $good = $this->treated($this->areas[0], true, 2);
        $bad = $this->treated($this->areas[0], true, null);
        $area = $this->area($this->areas[0]);
        $this->assertSame('unproven', $area['evidence']);
        $this->assertSame([], $this->riskIn($area, $good)['gaps']);
        $this->assertSame(['work'], $this->riskIn($area, $bad)['gaps']);
    }

    public function testOnlyPendingRisksIsUnproven(): void
    {
        $id = $this->risk(['status' => 'assessed', 'residual_level' => 'low']);
        $this->linkStandardArea($id, 'iso9001', $this->areas[0]);
        $area = $this->area($this->areas[0]);
        $this->assertSame('covered', $area['state']);
        $this->assertSame('unproven', $area['evidence']);
        $this->assertNull($this->riskIn($area, $id)['gaps']);
    }

    public function testAtRiskAndUncoveredHaveNullEvidence(): void
    {
        $id = $this->risk(['status' => 'in_treatment']);
        $this->linkStandardArea($id, 'iso9001', $this->areas[1]);
        $area = $this->area($this->areas[1]);
        $this->assertSame('at_risk', $area['state']);
        $this->assertNull($area['evidence']);
        $this->assertNull($this->riskIn($area, $id)['gaps']);
        foreach ($this->cov()['areas'] as $a) {
            if ($a['state'] === 'uncovered') {
                $this->assertNull($a['evidence']);
            }
        }
    }

    public function testEvidenceSummaryCountsCoveredAreasOnly(): void
    {
        $this->linkStandardArea($this->risk(['status' => 'closed']), 'iso9001', $this->areas[0]);
        $this->treated($this->areas[1], false, null);
        $cov = $this->cov();
        $this->assertSame(['proven' => 1, 'unproven' => 1], $cov['evidence_summary']);
        $this->assertSame($cov['summary']['covered'], 2);
    }

    public function testSummaryAndAreaStatesUnchanged(): void
    {
        $this->treated($this->areas[0], true, 2);
        $this->treated($this->areas[1], false, null);
        $cov = $this->cov();
        $states = array_count_values(array_column($cov['areas'], 'state')) + ['uncovered' => 0, 'at_risk' => 0, 'covered' => 0];
        $this->assertSame(['uncovered' => $states['uncovered'], 'at_risk' => $states['at_risk'], 'covered' => $states['covered']], $cov['summary']);
        $byKey = array_column($cov['areas'], 'state', 'key');
        $this->assertSame('covered', $byKey[$this->areas[0]]);
        $this->assertSame('covered', $byKey[$this->areas[1]]);
        $this->assertSame(['key', 'name', 'summary', 'state', 'risks', 'counts', 'evidence'], array_keys($cov['areas'][0]));
    }

    public function testQueryCountDoesNotGrowPerRiskOrAction(): void
    {
        for ($i = 0; $i < 2; $i++) {
            $this->treated($this->areas[2], true, 2);
        }
        $this->cov();
        $two = StandardsReader::lastQueryCount();
        for ($i = 0; $i < 8; $i++) {
            $id = $this->treated($this->areas[2], true, 2);
            $this->linkRaw($this->action($id), \Ticket::class, $this->newTicket(['status' => 2]));
            $this->action($id);
        }
        $this->cov();
        $this->assertSame($two, StandardsReader::lastQueryCount());
    }

    public function testWithoutEvidenceTheReaderLoadsNoWorkAndOmitsTheKeys(): void
    {
        $id = $this->treated($this->areas[0], true, 2);
        $before = ActionExecution::callCount();
        $cov = $this->cov(false);
        $this->assertSame($before, ActionExecution::callCount());
        $this->assertArrayNotHasKey('evidence_summary', $cov);
        $this->assertArrayNotHasKey('evidence', $cov['areas'][0]);
        $this->assertArrayNotHasKey('gaps', $this->riskIn($cov['areas'][array_search($this->areas[0], array_column($cov['areas'], 'key'), true)], $id));
        $this->assertSame('covered', $cov['areas'][array_search($this->areas[0], array_column($cov['areas'], 'key'), true)]['state']);

        $with = $this->cov();
        $this->assertGreaterThan($before, ActionExecution::callCount());
        $this->assertSame('proven', $with['areas'][array_search($this->areas[0], array_column($with['areas'], 'key'), true)]['evidence']);
    }

    public function testOverviewDoesNotLoadWork(): void
    {
        $this->treated($this->areas[0], true, 2);
        $before = ActionExecution::callCount();
        $rows = StandardsReader::overview($this->eid, self::TODAY, 'en_GB');
        $this->assertSame($before, ActionExecution::callCount());
        $iso = array_values(array_filter($rows, fn($r) => $r['key'] === 'iso9001'));
        $this->assertSame(1, $iso[0]['full']);
    }
}
