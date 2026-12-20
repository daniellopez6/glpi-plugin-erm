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

use GlpiPlugin\Erm\Risk;
use GlpiPlugin\Erm\Risk_Item;

/** The related items tab shows the category and recovery objectives of a linked GRC Manager business process. */
final class GrcContinuityTabTest extends IntegrationTestCase
{
    private const NS = 'GlpiPlugin\\Grcmanager\\';

    protected function setUp(): void
    {
        parent::setUp();
        if (!\Plugin::isPluginActive('grcmanager') || !class_exists(self::NS . 'BusinessProcessCategory')) {
            $this->markTestSkipped('GLPI GRC Manager with business process categories is not installed');
        }
    }

    /** @return array{0:int, 1:int} ERM risk id and linked process id */
    private function linkedProcess(array $process, ?string $category = 'Continuity category'): array
    {
        global $DB;
        $categoryId = 0;
        if ($category !== null) {
            $DB->insert((self::NS . 'BusinessProcessCategory')::getTable(), ['name' => $category]);
            $categoryId = (int) $DB->insertId();
        }
        $DB->insert((self::NS . 'BusinessProcess')::getTable(), $process + ['name' => 'Tab process', 'entities_id' => 0, 'is_recursive' => 1,
            'plugin_grcmanager_businessprocesscategories_id' => $categoryId]);
        $processId = (int) $DB->insertId();
        $this->loginAsSuperAdmin();
        $risk = (int) (new Risk())->add(['name' => 'Tab risk', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId()]);
        $DB->insert(Risk_Item::getTable(), ['plugin_erm_risks_id' => $risk, 'itemtype' => self::NS . 'BusinessProcess', 'items_id' => $processId]);
        return [$risk, $processId];
    }

    private function tabHtml(int $riskId): string
    {
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        ob_start();
        Risk_Item::displayTabContentForItem($risk);
        return (string) ob_get_clean();
    }

    private function process(int $id): \CommonDBTM
    {
        $p = new (self::NS . 'BusinessProcess')();
        $this->assertTrue($p->getFromDB($id));
        return $p;
    }

    public function testCategoryAndObjectivesAreShownUnderTheProcess(): void
    {
        [$risk, $process] = $this->linkedProcess(['rto_hours' => 4, 'rpo_hours' => 2, 'mtpd_hours' => 0]);
        $details = Risk_Item::continuityDetails($this->process($process));
        $this->assertCount(3, $details, 'category, RTO and RPO (MTPD is 0 and omitted)');
        $html = $this->tabHtml($risk);
        foreach ($details as $line) {
            $this->assertStringContainsString($line, $html);
        }
        $this->assertStringContainsString('Continuity category', $details[0]);
    }

    public function testNothingSetShowsNotSet(): void
    {
        [$risk, $process] = $this->linkedProcess([], null);
        $details = Risk_Item::continuityDetails($this->process($process));
        $this->assertCount(1, $details);
        $this->assertStringContainsString($details[0], $this->tabHtml($risk));
    }

    public function testOtherObjectsHaveNoDetails(): void
    {
        $this->assertSame([], Risk_Item::continuityDetails(new Risk()));
    }

    public function testWithoutContinuityRightTheLinkIsNotListed(): void
    {
        global $DB;
        [$risk, $process] = $this->linkedProcess(['rto_hours' => 4]);
        $details = Risk_Item::continuityDetails($this->process($process));
        $uid = $this->createUser('audit');
        $pid = (int) $DB->request(['SELECT' => 'profiles_id', 'FROM' => 'glpi_profiles_users', 'WHERE' => ['users_id' => $uid]])->current()['profiles_id'];
        $name = (self::NS . 'BusinessProcess')::$rightname;
        $DB->delete('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name]);
        $DB->insert('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name, 'rights' => 0]);
        $this->loginAs($uid);
        $html = $this->tabHtml($risk);
        $this->assertStringNotContainsString('Tab process', $html);
        foreach ($details as $line) {
            $this->assertStringNotContainsString($line, $html);
        }
    }

    public function testCategoryIsHiddenWhenTheReaderCannotSeeCategories(): void
    {
        [, $process] = $this->linkedProcess(['rto_hours' => 4]);
        $this->loginAsSuperAdmin();
        $with = Risk_Item::continuityDetails($this->process($process));
        $this->assertStringContainsString('Continuity category', $with[0]);
        $this->loginAs($this->createUser('audit'));
        $this->assertSame(
            (self::NS . 'BusinessProcessCategory')::canView(),
            (bool) array_filter(Risk_Item::continuityDetails($this->process($process)), fn($l) => str_contains($l, 'Continuity category'))
        );
    }
}
