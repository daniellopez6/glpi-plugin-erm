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

use GlpiPlugin\Erm\Consolidated;
use GlpiPlugin\Erm\Report;

/**
 * GRC Manager 2.111 gives risks and supplier risks their own section rights. With real profiles, ISMS and supplier rows
 * must follow each their own right. Skipped on a GRC Manager that still protects both with one right.
 */
final class GrcSplitRightsTest extends IntegrationTestCase
{
    private const NS = 'GlpiPlugin\\Grcmanager\\';
    private const RISK_TITLE = 'ERM split ISMS seed';
    private const SUPPLIER_TITLE = 'ERM split supplier seed';

    protected function setUp(): void
    {
        parent::setUp();
        if (!\Plugin::isPluginActive('grcmanager')) {
            $this->markTestSkipped('GLPI GRC Manager is not installed');
        }
        if ($this->riskRight() === $this->supplierRight()) {
            $this->markTestSkipped('This GRC Manager protects risks and supplier risks with one shared right (' . $this->riskRight() . '); the split arrived with section rights');
        }
        \GlpiPlugin\Erm\Consolidated::resetCache();
    }

    private function riskRight(): string
    {
        return (self::NS . 'Risk')::$rightname;
    }

    private function supplierRight(): string
    {
        return (self::NS . 'SupplierRisk')::$rightname;
    }

    /** The pre-section right of the whole ISMS, read from GRC Manager's installer. */
    private function legacyRight(): string
    {
        $installer = self::NS . 'Install\\Installer';
        $this->assertTrue(defined($installer . '::RIGHT_NAME'), 'GRC Manager no longer exposes Installer::RIGHT_NAME');
        return constant($installer . '::RIGHT_NAME');
    }

    /** User whose profile holds exactly the given rights (name => value), and no other right of the two sections. */
    private function userWith(array $rights): int
    {
        global $DB;
        $uid = $this->createUser('audit');
        $pid = (int) $DB->request(['SELECT' => 'profiles_id', 'FROM' => 'glpi_profiles_users', 'WHERE' => ['users_id' => $uid]])->current()['profiles_id'];
        foreach ([$this->riskRight(), $this->supplierRight(), $this->legacyRight()] as $name) {
            $DB->delete('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name]);
            $DB->insert('glpi_profilerights', ['profiles_id' => $pid, 'name' => $name, 'rights' => $rights[$name] ?? 0]);
        }
        return $uid;
    }

    private function seed(): void
    {
        global $DB;
        $DB->insert((self::NS . 'Risk')::getTable(), ['title' => self::RISK_TITLE, 'entities_id' => 0, 'is_recursive' => 1]);
        $DB->insert((self::NS . 'SupplierRisk')::getTable(), ['title' => self::SUPPLIER_TITLE, 'entities_id' => 0, 'is_recursive' => 1]);
    }

    /** @return array{0: list<string>, 1: list<string>} titles seen in the grcRisks() ISMS and supplier lists */
    private function seenTitles(): array
    {
        $r = Consolidated::grcRisks();
        return [array_column($r['isms'], 'title'), array_column($r['suppliers'], 'title')];
    }

    private function reportHtml(): string
    {
        $d = Report::data('');
        $d['integrated'] = Consolidated::data();
        return Report::html($d, 'Board');
    }

    public function testRiskSectionOnlySeesIsmsRowsAndNotSupplierRows(): void
    {
        $this->seed();
        $this->loginAs($this->userWith([$this->riskRight() => READ]));
        $this->assertSame(['isms' => true, 'suppliers' => false], Consolidated::grcReadable());
        [$isms, $suppliers] = $this->seenTitles();
        $this->assertContains(self::RISK_TITLE, $isms);
        $this->assertSame([], $suppliers, 'The risk section right must not open the supplier rows');

        $data = Consolidated::data();
        $this->assertContains(self::RISK_TITLE, array_column($data['sources']['isms']['rows'], 'title'));
        $this->assertSame([], $data['sources']['suppliers']['rows']);

        $html = $this->reportHtml();
        $this->assertStringContainsString('<td>' . $data['sources']['isms']['label'] . '</td>', $html);
        $this->assertStringNotContainsString('<td>' . $data['sources']['suppliers']['label'] . '</td>', $html);
        $this->assertStringContainsString(__('You have no access to the GRC Manager supplier risks: they are not included.', 'erm'), $html);
        $this->assertStringNotContainsString(__('You have no access to the GRC Manager information security risks: they are not included.', 'erm'), $html);
    }

    public function testSupplierSectionOnlySeesSupplierRowsAndNotIsmsRows(): void
    {
        $this->seed();
        $this->loginAs($this->userWith([$this->supplierRight() => READ]));
        $this->assertSame(['isms' => false, 'suppliers' => true], Consolidated::grcReadable());
        [$isms, $suppliers] = $this->seenTitles();
        $this->assertContains(self::SUPPLIER_TITLE, $suppliers);
        $this->assertSame([], $isms, 'The supplier section right must not open the ISMS rows');

        $data = Consolidated::data();
        $this->assertContains(self::SUPPLIER_TITLE, array_column($data['sources']['suppliers']['rows'], 'title'));
        $this->assertSame([], $data['sources']['isms']['rows']);

        $html = $this->reportHtml();
        $this->assertStringContainsString('<td>' . $data['sources']['suppliers']['label'] . '</td>', $html);
        $this->assertStringNotContainsString('<td>' . $data['sources']['isms']['label'] . '</td>', $html);
        $this->assertStringContainsString(__('You have no access to the GRC Manager information security risks: they are not included.', 'erm'), $html);
        $this->assertStringNotContainsString(__('You have no access to the GRC Manager supplier risks: they are not included.', 'erm'), $html);
    }

    public function testLegacyRightWithoutSectionRightsSeesNothing(): void
    {
        $this->seed();
        $this->loginAs($this->userWith([$this->legacyRight() => READ | UPDATE]));
        $this->assertSame(['isms' => false, 'suppliers' => false], Consolidated::grcReadable());
        $this->assertFalse(Consolidated::grcAvailable());
        $this->assertSame(['isms' => [], 'suppliers' => []], Consolidated::grcRisks());
        $data = Consolidated::data();
        $this->assertFalse($data['grc']);
        $this->assertSame([], $data['sources']['isms']['rows']);
        $this->assertSame([], $data['sources']['suppliers']['rows']);
    }
}
