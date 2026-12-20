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

use GlpiPlugin\Erm\GrcReader;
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

    /** User of the audit role whose profile has exactly these GRC Manager rights (class short name => rights). */
    private function userWith(array $rights): int
    {
        global $DB;
        $uid = $this->createUser('audit');
        $pid = (int) $DB->request(['SELECT' => 'profiles_id', 'FROM' => 'glpi_profiles_users', 'WHERE' => ['users_id' => $uid]])->current()['profiles_id'];
        // ::$rightname is not listed as stable by GRC Manager: read only to build test profiles
        foreach ($rights as $class => $value) {
            $name = (self::NS . $class)::$rightname;
            $DB->delete('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name]);
            $DB->insert('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name, 'rights' => $value]);
        }
        return $uid;
    }

    public function testWithoutContinuityRightTheLinkIsNotListed(): void
    {
        [$risk, $process] = $this->linkedProcess(['rto_hours' => 4]);
        $details = Risk_Item::continuityDetails($this->process($process));
        $this->assertNotSame([], $details);
        $this->loginAs($this->userWith(['BusinessProcess' => 0, 'BusinessProcessCategory' => 0]));
        $html = $this->tabHtml($risk);
        $this->assertStringContainsString('<table', $html, 'The tab itself must still be drawn for this user, otherwise the test proves nothing');
        $this->assertStringNotContainsString('Tab process', $html);
        foreach ($details as $line) {
            $this->assertStringNotContainsString($line, $html);
        }
    }

    public function testCategoryIsHiddenWhenTheReaderCannotSeeCategories(): void
    {
        $process = self::NS . 'BusinessProcess';
        $category = self::NS . 'BusinessProcessCategory';
        if ($process::$rightname === $category::$rightname) {
            $this->markTestSkipped('Same GRC Manager right for processes and categories: the case cannot happen');
        }
        [$risk, $id] = $this->linkedProcess(['rto_hours' => 4]);
        $this->loginAsSuperAdmin();
        $this->assertStringContainsString('Continuity category', implode('|', Risk_Item::continuityDetails($this->process($id))));
        $this->loginAs($this->userWith(['BusinessProcess' => READ, 'BusinessProcessCategory' => 0]));
        $details = Risk_Item::continuityDetails($this->process($id));
        $this->assertCount(1, $details, 'Only the RTO line is left');
        $html = $this->tabHtml($risk);
        $this->assertStringContainsString('Tab process', $html, 'The process is still listed');
        $this->assertStringContainsString($details[0], $html);
        $this->assertStringNotContainsString('Continuity category', $html);
    }

    public function testCategoryNameIsEscaped(): void
    {
        [$risk] = $this->linkedProcess(['rto_hours' => 4], '<b>bold</b><script>x</script>');
        $html = $this->tabHtml($risk);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
        $this->assertStringNotContainsString('<script>x</script>', $html);
        $this->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $html);
    }

    public function testCategoryAndNotSetTogether(): void
    {
        [$risk, $id] = $this->linkedProcess([]);
        $details = Risk_Item::continuityDetails($this->process($id));
        $this->assertCount(2, $details, 'category, then Not set');
        $html = $this->tabHtml($risk);
        foreach ($details as $line) {
            $this->assertStringContainsString($line, $html);
        }
    }

    public function testCategoryNameIsMemoizedButNeverGivenToWhoCannotSeeIt(): void
    {
        $category = self::NS . 'BusinessProcessCategory';
        [, $id] = $this->linkedProcess([]);
        global $DB;
        $catId = (int) $this->process($id)->fields['plugin_grcmanager_businessprocesscategories_id'];
        $this->loginAsSuperAdmin();
        $this->assertSame('Continuity category', GrcReader::categoryName($catId));
        $DB->update($category::getTable(), ['name' => 'Renamed'], ['id' => $catId]);
        $this->assertSame('Continuity category', GrcReader::categoryName($catId), 'Second read in the request comes from the cache');
        $this->loginAs($this->userWith(['BusinessProcess' => 0, 'BusinessProcessCategory' => 0]));
        $this->assertNull(GrcReader::categoryName($catId), 'A user without the category right never gets the cached name');
        GrcReader::resetCache();
        $this->loginAsSuperAdmin();
        $this->assertSame('Renamed', GrcReader::categoryName($catId));
    }
}
