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

use GlpiPlugin\Erm\AreaEvidence;
use PHPUnit\Framework\TestCase;

final class AreaEvidenceTest extends TestCase
{
    public function testClosedAndAcceptedNeedNothing(): void
    {
        $this->assertSame([], AreaEvidence::riskGaps('treated', 'closed', false, false));
        $this->assertSame([], AreaEvidence::riskGaps('treated', 'accepted', false, false));
    }

    public function testInTreatmentGaps(): void
    {
        $this->assertSame([], AreaEvidence::riskGaps('treated', 'in_treatment', true, true));
        $this->assertSame(['work'], AreaEvidence::riskGaps('treated', 'in_treatment', true, false));
        $this->assertSame(['review'], AreaEvidence::riskGaps('treated', 'in_treatment', false, true));
        $this->assertSame(['review', 'work'], AreaEvidence::riskGaps('treated', 'in_treatment', false, false));
    }

    public function testUntreatedAndPendingHaveNoAssessment(): void
    {
        $this->assertNull(AreaEvidence::riskGaps('untreated', 'in_treatment', false, false));
        $this->assertNull(AreaEvidence::riskGaps('pending', 'identified', true, true));
    }

    public function testAreaProvenOnlyWhenEveryTreatedRiskHasEvidence(): void
    {
        $this->assertSame('proven', AreaEvidence::areaEvidence('covered', [[], []]));
        $this->assertSame('unproven', AreaEvidence::areaEvidence('covered', [[], ['work']]));
        $this->assertSame('unproven', AreaEvidence::areaEvidence('covered', [['review', 'work']]));
    }

    public function testAreaWithOnlyPendingRisksIsUnproven(): void
    {
        $this->assertSame('unproven', AreaEvidence::areaEvidence('covered', [null, null]));
        $this->assertSame('unproven', AreaEvidence::areaEvidence('covered', []));
    }

    public function testAreaIgnoresPendingNextToTreated(): void
    {
        $this->assertSame('proven', AreaEvidence::areaEvidence('covered', [[], null]));
        $this->assertSame('unproven', AreaEvidence::areaEvidence('covered', [['work'], null]));
    }

    public function testAreaNotCoveredHasNoEvidence(): void
    {
        $this->assertNull(AreaEvidence::areaEvidence('at_risk', [[]]));
        $this->assertNull(AreaEvidence::areaEvidence('uncovered', []));
    }

    public function testSummarizeCountsOnlyNonNull(): void
    {
        $this->assertSame(
            ['proven' => 2, 'unproven' => 1],
            AreaEvidence::summarize(['a' => 'proven', 'b' => null, 'c' => 'unproven', 'd' => 'proven', 'e' => null])
        );
        $this->assertSame(['proven' => 0, 'unproven' => 0], AreaEvidence::summarize([]));
    }
}
