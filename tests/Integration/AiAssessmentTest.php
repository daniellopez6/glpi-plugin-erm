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

use GlpiPlugin\Erm\AiAssessment;

/** Creating a risk from an AI assessment is enforced by the server, not only by the hidden button. */
final class AiAssessmentTest extends IntegrationTestCase
{
    private function assessment(string $status, string $level): AiAssessment
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $DB->insert('glpi_plugin_erm_aisystems', ['name' => 'Chatbot', 'entities_id' => 0, 'is_recursive' => 1]);
        $DB->insert('glpi_plugin_erm_aiassessments', ['plugin_erm_aisystems_id' => $DB->insertId(), 'status' => $status,
            'overall_level' => $level, 'entities_id' => 0, 'assessment_date' => date('Y-m-d')]);
        $a = new AiAssessment();
        $a->getFromDB((int) $DB->insertId());
        return $a;
    }

    private function riskCount(): int
    {
        return countElementsInTable('glpi_plugin_erm_risks');
    }

    public function testDraftAssessmentCreatesNoRisk(): void
    {
        $a = $this->assessment('draft', 'high');
        $before = $this->riskCount();
        $this->assertSame(0, $a->createRisk());
        $this->assertSame($before, $this->riskCount());
    }

    public function testApprovedLowImpactCreatesNoRisk(): void
    {
        $a = $this->assessment('approved', 'low');
        $before = $this->riskCount();
        $this->assertSame(0, $a->createRisk());
        $this->assertSame($before, $this->riskCount());
    }

    public function testApprovedHighImpactCreatesTheRisk(): void
    {
        $a = $this->assessment('approved', 'high');
        $before = $this->riskCount();
        $this->assertGreaterThan(0, $a->createRisk());
        $this->assertSame($before + 1, $this->riskCount());
    }
}
