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

use Config;
use Glpi\Security\SecurityConfig;
use GlpiPlugin\Erm\ApiSettings;
use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\Risk;
use PHPUnit\Framework\Attributes\DataProvider;

/** Whether a risk can be accepted through the GLPI APIs: off by default and only changeable from the screen. */
final class ApiAcceptanceTest extends IntegrationTestCase
{
    private ?string $uri = null;

    protected function setUp(): void
    {
        parent::setUp();
        Issues::reset();
        $this->uri = $_SERVER['REQUEST_URI'] ?? null;
    }

    protected function tearDown(): void
    {
        $this->screen();
        parent::tearDown();
    }

    /** The next calls are seen by GLPI as coming from this API path. */
    private function api(string $path = '/api.php/x'): void
    {
        $_SERVER['REQUEST_URI'] = $path;
    }

    private function screen(): void
    {
        if ($this->uri === null) {
            unset($_SERVER['REQUEST_URI']);
        } else {
            $_SERVER['REQUEST_URI'] = $this->uri;
        }
    }

    /** @return array<string, array{string}> */
    public static function apiPaths(): array
    {
        return [
            'legacy'             => ['/apirest.php/x'],
            'high level'         => ['/api.php/x'],
            'graphql'            => ['/api.php/GraphQL'],
            'legacy, to be normalised'     => ['/apirest%2Ephp/x'],
            'high level, to be normalised' => ['/%61pi.php/x'],
        ];
    }

    /** A risk ready to be accepted, with a committee member logged in. */
    private function pendingRisk(int $ownerId = 0): Risk
    {
        $committee = $this->createUser('committee');
        $this->loginAsSuperAdmin();
        $id = (new Risk())->add(['name' => 'API risk', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId(),
            'users_id' => $ownerId ?: $this->createUser('owner'), 'treatment' => 'accept', 'residual_impact' => 2, 'residual_probability' => 2]);
        $this->assertGreaterThan(0, $id, 'risk created');
        $this->loginAs($committee);
        Issues::reset();
        return $this->reload((int) $id);
    }

    /** A risk accepted on screen, with the committee member still logged in. */
    private function acceptedRisk(): Risk
    {
        $risk = $this->pendingRisk();
        $this->assertTrue($risk->update(['id' => $risk->getID(), 'status' => 'accepted']), $this->messages());
        return $this->reload($risk->getID());
    }

    private function reload(int $id): Risk
    {
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($id));
        return $risk;
    }

    private function enable(): void
    {
        $this->loginAsSuperAdmin();
        $this->assertTrue(ApiSettings::setAcceptanceAllowed(true), $this->messages());
    }

    private function assertRefused(string $field): void
    {
        $errors = Issues::drain()['errors'];
        $this->assertSame([['acceptance_not_allowed', $field]], array_map(fn(array $e) => [$e['code'], $e['field']], $errors));
    }

    private function history(string $itemtype, int $id): string
    {
        global $DB;
        return (string) json_encode(iterator_to_array($DB->request(['FROM' => 'glpi_logs',
            'WHERE' => ['itemtype' => $itemtype, 'items_id' => $id]]), false), JSON_UNESCAPED_UNICODE);
    }

    #[DataProvider('apiPaths')]
    public function testApiCannotAcceptByDefault(string $path): void
    {
        $risk = $this->pendingRisk();
        $this->assertFalse(ApiSettings::acceptanceAllowed());
        $this->api($path);
        $this->assertFalse($risk->update(['id' => $risk->getID(), 'status' => 'accepted']));
        $this->assertRefused('status');
        $this->assertNotSame('accepted', $this->reload($risk->getID())->fields['status']);
    }

    public function testApiCannotRevokeNorExtend(): void
    {
        $risk = $this->acceptedRisk();
        $until = $risk->fields['acceptance_valid_until'];
        $this->api();
        foreach (['assessed', 'closed', 'no-such-status', null] as $status) {
            $this->assertFalse($risk->update(['id' => $risk->getID(), 'status' => $status]));
            $this->assertRefused('status');
        }
        $this->assertFalse($risk->update(['id' => $risk->getID(), 'acceptance_valid_until' => date('Y-m-d', strtotime('+3 years'))]));
        $this->assertRefused('acceptance_valid_until');
        $stored = $this->reload($risk->getID())->fields;
        $this->assertSame(['accepted', $until], [$stored['status'], $stored['acceptance_valid_until']]);
    }

    public function testApiCannotCreateAccepted(): void
    {
        $this->loginAsSuperAdmin();
        $this->api('/apirest.php/x');
        $this->assertFalse((new Risk())->add(['name' => 'Born accepted', 'entities_id' => 0,
            'plugin_erm_categories_id' => $this->categoryId(), 'treatment' => 'accept', 'status' => 'accepted']));
        $this->assertRefused('status');
    }

    public function testRepeatingAcceptedStatusIsNotAChange(): void
    {
        $risk = $this->acceptedRisk();
        $this->api();
        $this->assertTrue($risk->update(['id' => $risk->getID(), 'status' => 'accepted', 'description' => 'Reworded',
            'acceptance_valid_until' => $risk->fields['acceptance_valid_until']]), $this->messages());
        $this->assertSame([], Issues::drain()['errors']);
        $this->assertSame('accepted', $this->reload($risk->getID())->fields['status']);
    }

    public function testAutomaticRevocationStillApplies(): void
    {
        $risk = $this->acceptedRisk();
        $this->loginAsSuperAdmin();
        $this->api();
        $this->assertTrue($risk->update(['id' => $risk->getID(), 'residual_impact' => 5]));
        $issues = Issues::drain();
        $this->assertSame([], $issues['errors']);
        $this->assertSame(['acceptance_revoked'], array_column($issues['warnings'], 'code'));
        $this->assertSame('assessed', $this->reload($risk->getID())->fields['status']);
        $history = $this->history(Risk::class, $risk->getID());
        $this->assertStringContainsString(__('Acceptance revoked automatically (change made via API)', 'erm'), $history);
        $this->assertStringNotContainsString(__('Acceptance revoked via API', 'erm'), $history);
    }

    public function testAllowedRevocationThroughApiIsRecordedAsSuch(): void
    {
        $this->enable();
        $risk = $this->acceptedRisk();
        $this->api();
        $this->assertTrue($risk->update(['id' => $risk->getID(), 'status' => 'assessed']), $this->messages());
        $this->assertStringContainsString(__('Acceptance revoked via API', 'erm'), $this->history(Risk::class, $risk->getID()));
    }

    public function testScreenStillAccepts(): void
    {
        $risk = $this->pendingRisk();
        $this->assertFalse(ApiSettings::acceptanceAllowed());
        $this->assertTrue($risk->update(['id' => $risk->getID(), 'status' => 'accepted']), $this->messages());
        $this->assertSame('accepted', $this->reload($risk->getID())->fields['status']);
        $this->assertNotContains('acceptance_not_allowed', array_column(Issues::drain()['errors'], 'code'));
        $this->assertStringNotContainsString('API"', $this->history(Risk::class, $risk->getID()));
    }

    public function testEnabledFollowsTheSameRules(): void
    {
        $this->enable();
        $risk = $this->pendingRisk();
        $this->api();
        $this->assertTrue($risk->update(['id' => $risk->getID(), 'status' => 'accepted']), $this->messages());
        $this->assertSame('accepted', $this->reload($risk->getID())->fields['status']);
        // Stored in the language of the installation, like the rest of the history ("Risk accepted via API")
        $this->assertStringContainsString(__('Risk accepted via API', 'erm'), $this->history(Risk::class, $risk->getID()));

        $this->screen();
        $committee = $this->createUser('committee');
        $own = $this->pendingRisk($committee);
        $this->loginAs($committee);
        $this->api();
        $this->assertFalse($own->update(['id' => $own->getID(), 'status' => 'accepted']));
        $this->assertSame(['segregation_of_duties'], array_column(Issues::drain()['errors'], 'code'));
    }

    public function testSettingCannotBeChangedThroughApi(): void
    {
        $this->loginAsSuperAdmin();
        foreach (['/apirest.php/x', '/api.php/x'] as $path) {
            $this->api($path);
            $this->assertFalse(ApiSettings::setAcceptanceAllowed(true));
        }
        $this->assertFalse(ApiSettings::acceptanceAllowed());

        $this->screen();
        $this->assertTrue(ApiSettings::setAcceptanceAllowed(true));
        $this->api();
        $this->assertFalse(ApiSettings::setAcceptanceAllowed(false));
        $this->assertTrue(ApiSettings::acceptanceAllowed());
    }

    /** The setting is not a GLPI configuration value: nothing that writes glpi_configs can switch it on. */
    public function testWritingTheGlpiConfigurationDoesNotEnableIt(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $value = ['context' => 'plugin:erm', 'name' => 'api_acceptance', 'value' => '1'];
        foreach ([null, '/apirest.php/x', '/api.php/x'] as $path) {
            $path === null ? $this->screen() : $this->api($path);
            $DB->delete(Config::getTable(), ['context' => 'plugin:erm']);
            Config::setConfigurationValues('plugin:erm', ['api_acceptance' => '1']);
            foreach ([new Config(), new SecurityConfig()] as $config) {
                // Added as a new row, then written through the update of another row
                $DB->delete(Config::getTable(), ['context' => 'plugin:erm']);
                $this->assertGreaterThan(0, $config->add($value));
                $this->assertFalse(ApiSettings::acceptanceAllowed());
                $this->assertTrue($config->getFromDBByCrit(['context' => 'core', 'name' => 'version']));
                $config->update(['id' => $config->getID(), 'config_context' => 'plugin:erm', 'api_acceptance' => '1']);
            }
            // The writes did reach the GLPI configuration
            $this->assertSame('1', Config::getConfigurationValue('plugin:erm', 'api_acceptance'));
            $this->assertFalse(ApiSettings::acceptanceAllowed());
        }
    }

    public function testSettingNeedsConfigRight(): void
    {
        // The audit profile reads the ERM configuration but cannot change it
        $this->loginAs($this->createUser('audit'));
        $this->assertFalse(ApiSettings::setAcceptanceAllowed(true));
        $this->assertFalse(ApiSettings::acceptanceAllowed());
    }

    public function testSettingIsSavedFromTheRootEntityTab(): void
    {
        $this->loginAsSuperAdmin();
        $this->assertTrue(EntityConfig::saveFromForm(0, ['api_acceptance' => '1']), $this->messages());
        $this->assertTrue(ApiSettings::acceptanceAllowed());
        $this->assertTrue(EntityConfig::saveFromForm(0, []));
        $this->assertTrue(ApiSettings::acceptanceAllowed(), 'a form without the field leaves it alone');
        $this->assertTrue(EntityConfig::saveFromForm(0, ['api_acceptance' => '0']));
        $this->assertFalse(ApiSettings::acceptanceAllowed());
    }

    public function testEveryChangeOfTheSettingIsRecordedWithWhoAndWhen(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $last = (int) $DB->request(['SELECT' => ['MAX' => 'id AS id'], 'FROM' => 'glpi_logs'])->current()['id'];
        $changes = ['2026-01-02 03:04:05' => true, '2026-01-03 03:04:05' => false, '2026-01-04 03:04:05' => true];
        foreach ($changes as $when => $allowed) {
            $_SESSION['glpi_currenttime'] = $when;
            $this->assertTrue(ApiSettings::setAcceptanceAllowed($allowed), $this->messages());
            $this->assertTrue(ApiSettings::setAcceptanceAllowed($allowed), 'saving the same value is not a change');
        }
        $logs = iterator_to_array($DB->request(['FROM' => 'glpi_logs',
            'WHERE' => ['itemtype' => \Entity::class, 'items_id' => 0, 'id' => ['>', $last]], 'ORDER' => 'id']), false);
        $allowed = __('Accepting risks through the API was allowed', 'erm');
        $forbidden = __('Accepting risks through the API was forbidden', 'erm');
        $this->assertSame([$allowed, $forbidden, $allowed], array_column($logs, 'new_value'));
        $this->assertSame(array_keys($changes), array_column($logs, 'date_mod'));
        foreach (array_column($logs, 'user_name') as $user) {
            $this->assertSame('glpi (2)', $user);
        }
    }
}
