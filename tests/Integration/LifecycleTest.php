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

use GlpiPlugin\Erm\Action;
use GlpiPlugin\Erm\Indicator;
use GlpiPlugin\Erm\Profile as ErmProfile;
use GlpiPlugin\Erm\Review;
use GlpiPlugin\Erm\Risk;
use GlpiPlugin\Erm\Rights;

/** Purging, tampered requests and the role profiles that survive an uninstall. */
final class LifecycleTest extends IntegrationTestCase
{
    public function testPurgingARiskRemovesTheAlertRowsOfItsActionsAndIndicators(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $risk = new Risk();
        $rid = $risk->add(['name' => 'To purge', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId()]);
        $DB->insert('glpi_plugin_erm_actions', ['plugin_erm_risks_id' => $rid, 'name' => 'a', 'status' => 'planned', 'entities_id' => 0, 'is_recursive' => 1]);
        $aid = (int) $DB->insertId();
        $DB->insert('glpi_plugin_erm_indicators', ['plugin_erm_risks_id' => $rid, 'name' => 'k']);
        $kid = (int) $DB->insertId();
        foreach ([[Risk::class, $rid], [Action::class, $aid], [Indicator::class, $kid]] as [$type, $id]) {
            $DB->insert('glpi_plugin_erm_alerts', ['itemtype' => $type, 'items_id' => $id, 'alert_type' => 'it', 'date_sent' => date('Y-m-d H:i:s')]);
        }
        $this->assertSame(3, countElementsInTable('glpi_plugin_erm_alerts', ['alert_type' => 'it']));

        $risk->getFromDB($rid);
        $risk->delete(['id' => $rid], true);

        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_alerts', ['alert_type' => 'it']));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_actions', ['plugin_erm_risks_id' => $rid]));
    }

    public function testValuesPostedAsArraysAreRejectedWithoutAnError(): void
    {
        $this->loginAsSuperAdmin();
        $risk = new Risk();
        $rid = $risk->add(['name' => 'Tampered', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId()]);
        $risk->getFromDB($rid);
        $treatment = $risk->fields['treatment'];
        $status = $risk->fields['status'];
        $risk->update(['id' => $rid, 'treatment' => ['x'], 'status' => ['y']]);
        $risk->getFromDB($rid);
        $this->assertSame($treatment, $risk->fields['treatment'], 'an invalid treatment is ignored');
        $this->assertSame($status, $risk->fields['status'], 'an invalid status is ignored');

        // An invalid conclusion falls back to "unchanged" instead of raising a TypeError
        $review = new Review();
        $this->assertGreaterThan(0, $review->add(['plugin_erm_risks_id' => $rid, 'conclusion' => ['a'], 'comment' => 'x']));
        $this->assertSame('unchanged', $review->fields['conclusion']);
    }

    public function testInstallationCreatedTheSixRoleProfilesWithTheirRights(): void
    {
        global $DB;
        foreach (array_keys(ErmProfile::roleProfiles()) as $key) {
            $pid = $this->roleProfile($key);
            $this->assertSame(count(Rights::all()), countElementsInTable('glpi_profilerights', ['profiles_id' => $pid, 'name' => Rights::all()]), "role $key has all rights");
        }
        $committee = $this->roleProfile('committee');
        $accept = $DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['profiles_id' => $committee, 'name' => Rights::ACCEPT]])->current();
        $this->assertSame(UPDATE, (int) $accept['rights']);
    }

    public function testReinstallingRestoresTheRightsOfAProfileThatLostThemButNotThoseSetToZeroByAnAdmin(): void
    {
        global $DB;
        $lost = $this->roleProfile('committee');
        $zeroed = $this->roleProfile('audit');
        // What uninstalling does: the plugin right rows disappear but the profile stays
        $DB->delete('glpi_profilerights', ['profiles_id' => $lost, 'name' => Rights::all()]);
        // What an administrator does: every right of the profile set to "no access"
        $DB->update('glpi_profilerights', ['rights' => 0], ['profiles_id' => $zeroed, 'name' => Rights::all()]);

        $restored = ErmProfile::createRoleProfiles();

        $this->assertContains(ErmProfile::roleProfiles()['committee']['name'], $restored);
        $this->assertNotContains(ErmProfile::roleProfiles()['audit']['name'], $restored);
        $accept = $DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['profiles_id' => $lost, 'name' => Rights::ACCEPT]])->current();
        $this->assertSame(UPDATE, (int) $accept['rights'], 'the Committee can accept again after a reinstall');
        $this->assertSame(0, (int) $DB->request(['SELECT' => ['SUM' => 'rights AS total'], 'FROM' => 'glpi_profilerights',
            'WHERE' => ['profiles_id' => $zeroed, 'name' => Rights::all()]])->current()['total'], 'a profile zeroed on purpose is left alone');
    }
}
