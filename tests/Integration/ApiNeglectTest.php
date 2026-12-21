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

use GlpiPlugin\Erm\Api\Schemas;
use GlpiPlugin\Erm\Escalation;
use GlpiPlugin\Erm\NeglectConfig;
use GlpiPlugin\Erm\NotificationTargetRisk;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Risk;
use PHPUnit\Framework\Attributes\DataProvider;

/** Neglected risks and their escalation through the high-level API. */
final class ApiNeglectTest extends ApiTestCase
{
    /** @var array<string,mixed> */
    private array $cfg = [];

    protected function setUp(): void
    {
        global $CFG_GLPI;
        foreach (['use_notifications', 'notifications_mailing'] as $name) {
            $this->cfg[$name] = $CFG_GLPI[$name] ?? 0;
        }
        parent::setUp();
        NeglectConfig::resetCache();
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;
        parent::tearDown();
        foreach ($this->cfg as $name => $value) {
            $CFG_GLPI[$name] = $value;
        }
        Escalation::$raiser = null;
        NeglectConfig::resetCache();
    }

    private function notificationsOn(): void
    {
        global $CFG_GLPI, $DB;
        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        $DB->update('glpi_notifications', ['is_active' => 1], ['itemtype' => Risk::class, 'event' => NotificationTargetRisk::EVENT_ESCALATION]);
    }

    private function user(string $role): int
    {
        global $DB;
        $uid = $this->createUser($role);
        $DB->insert('glpi_useremails', ['users_id' => $uid, 'email' => "u$uid@example.com", 'is_default' => 1]);
        return $uid;
    }

    private function ago(int $days): string
    {
        return date('Y-m-d', strtotime("-$days days"));
    }

    /** Raw insert: medium risk (deadline 45 days) stuck in its status since $stalledDays days. */
    private function risk(int $stalledDays, array $o = []): int
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks', $o + [
            'name' => 'api-neg-' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'is_deleted' => 0,
            'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => 0, 'status' => 'identified',
            'residual_level' => 'medium', 'inherent_level' => 'medium', 'date_creation' => $this->ago($stalledDays) . ' 00:00:00',
        ]);
        return (int) $DB->insertId();
    }

    private function entity(): int
    {
        $this->loginAsSuperAdmin();
        $id = (int) (new \Entity())->add(['name' => 'it-neg-' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /** User of a role profile whose rights are set before the login. */
    private function userWithRights(string $role, array $rights): int
    {
        global $DB;
        $uid = $this->createUser($role);
        foreach ($rights as $name => $value) {
            $DB->update('glpi_profilerights', ['rights' => $value], ['profiles_id' => $this->roleProfile($role), 'name' => $name]);
        }
        return $uid;
    }

    /** @return list<array<string,mixed>> */
    private function item(array $response, int $id): array
    {
        $this->assertSame(200, $response['status'], json_encode($response['body']));
        return array_values(array_filter($response['body'], fn($r) => $r['id'] === $id));
    }

    private function footprint(): array
    {
        return [countElementsInTable('glpi_plugin_erm_escalations'), countElementsInTable('glpi_queuednotifications'),
                countElementsInTable('glpi_logs')];
    }

    /** @return list<array{string,?string}> */
    private function codes(array $response): array
    {
        return array_map(fn($e) => [$e['code'], $e['field']], $response['body']['errors'] ?? []);
    }

    /** Checks a value against the schema documented for it: same properties, types, enums and dates. */
    private function assertMatches(array $schema, mixed $value, string $at = 'body'): void
    {
        if ($value === null) {
            $this->assertTrue($schema['nullable'] ?? false, "$at is null but the schema does not allow it");
            return;
        }
        switch ($schema['type']) {
            case 'object':
                $this->assertIsArray($value, $at);
                $this->assertEqualsCanonicalizing(array_keys($schema['properties']), array_keys($value), "$at properties");
                foreach ($schema['properties'] as $name => $property) {
                    $this->assertMatches($property, $value[$name], "$at.$name");
                }
                break;
            case 'array':
                $this->assertIsArray($value, $at);
                $this->assertTrue(array_is_list($value), "$at is a list");
                foreach ($value as $i => $item) {
                    $this->assertMatches($schema['items'], $item, "$at.$i");
                }
                break;
            case 'integer':
                $this->assertIsInt($value, $at);
                break;
            case 'number':
                $this->assertTrue(is_int($value) || is_float($value), $at);
                break;
            case 'boolean':
                $this->assertIsBool($value, $at);
                break;
            default:
                $this->assertIsString($value, $at);
                if (isset($schema['enum'])) {
                    $this->assertContains($value, $schema['enum'], $at);
                }
                if (($schema['format'] ?? '') === 'date') {
                    $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $value, $at);
                }
        }
    }

    // ---- GET /ERM/Risk/Neglected ----

    public function testListHasTheDocumentedShapeAndRawNames(): void
    {
        $owner = $this->user('owner');
        $name = '<b>R&D "plan" \'x\'</b>';
        $id = $this->risk(50, ['users_id' => $owner, 'name' => $name]);
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', '/ERM/Risk/Neglected');
        $item = $this->item($r, $id);
        $this->assertCount(1, $item);
        $this->assertSame([
            'id' => $id, 'name' => $name, 'entities_id' => 0, 'level' => 'medium', 'owner_id' => $owner, 'deadline_days' => 45,
            'escalation_level' => 1, 'urgency' => $item[0]['urgency'],
            'reasons' => [['reason' => 'stalled_state', 'since' => $this->ago(50), 'days' => 50]],
        ], $item[0]);
        foreach ($r['body'] as $row) {
            $this->assertMatches(Schemas::neglectedRisk(), $row);
        }
        // Not HTML escaped in the JSON
        $this->assertSame($name, $item[0]['name']);
    }

    public function testSchemasAndTheirExamplesAgree(): void
    {
        foreach (['neglectedRisk', 'escalationRun'] as $method) {
            $schema = Schemas::$method();
            $this->assertArrayHasKey('example', $schema, $method);
            $this->assertMatches($schema, $schema['example'], $method . ' example');
        }
    }

    public function testOpenApiDocumentsTheRoutesAndSchemas(): void
    {
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', '/doc.json');
        $this->assertSame(200, $r['status']);
        $this->assertArrayHasKey('get', $r['body']['paths']['/ERM/Risk/Neglected']);
        $this->assertArrayHasKey('post', $r['body']['paths']['/ERM/Risk/Neglected/Escalate']);
        $this->assertArrayHasKey('get', $r['body']['paths']['/ERM/Entity/{id}/NeglectPolicy']);
        $this->assertArrayHasKey('put', $r['body']['paths']['/ERM/Entity/{id}/NeglectPolicy']);
        foreach (['ERMNeglectedRisk', 'ERMEscalationRun'] as $schema) {
            $this->assertArrayHasKey($schema, $r['body']['components']['schemas']);
        }
    }

    public function testListIsLimitedToWhatTheUserCanRead(): void
    {
        $mine = $this->user('owner');
        $other = $this->user('owner');
        $own = $this->risk(50, ['users_id' => $mine]);
        $foreign = $this->risk(50, ['users_id' => $other]);
        $this->loginAs($mine);
        $r = $this->call('GET', '/ERM/Risk/Neglected');
        $this->assertCount(1, $this->item($r, $own));
        $this->assertSame([], $this->item($r, $foreign));
        $this->loginAs($this->createUser('audit'));
        $r = $this->call('GET', '/ERM/Risk/Neglected');
        $this->assertCount(1, $this->item($r, $own));
        $this->assertCount(1, $this->item($r, $foreign));
    }

    public function testNoReadRightIsRefused(): void
    {
        $uid = $this->userWithRights('audit', [Rights::RISK => 0]);
        $this->loginAs($uid);
        $this->assertSame(403, $this->call('GET', '/ERM/Risk/Neglected')['status']);
        $this->assertSame(403, $this->call('POST', '/ERM/Risk/Neglected/Escalate')['status']);
    }

    public function testEntitiesOutOfReachAreNotListedOrFilteredOn(): void
    {
        global $DB;
        $a = $this->entity();
        $b = $this->entity();
        $inA = $this->risk(50, ['entities_id' => $a]);
        $inB = $this->risk(50, ['entities_id' => $b]);
        $name = 'it-single-' . bin2hex(random_bytes(3));
        $DB->insert('glpi_users', ['name' => $name, 'is_active' => 1, 'authtype' => 1]);
        $uid = (int) $DB->insertId();
        $DB->insert('glpi_profiles_users', ['users_id' => $uid, 'profiles_id' => $this->roleProfile('manager'),
            'entities_id' => $a, 'is_recursive' => 0, 'is_dynamic' => 0]);
        $this->loginAs($uid);
        $r = $this->call('GET', '/ERM/Risk/Neglected');
        $this->assertCount(1, $this->item($r, $inA));
        $this->assertSame([], $this->item($r, $inB));
        $this->assertSame(403, $this->call('GET', '/ERM/Risk/Neglected', [], ['entities_id' => (string) $b])['status']);
        $this->assertSame(403, $this->call('GET', '/ERM/Risk/Neglected', [], ['entities_id' => '999999'])['status']);
        $this->assertSame([], $this->item($this->call('GET', '/ERM/Risk/Neglected', [], ['entities_id' => (string) $a]), $inB));
    }

    public function testFiltersNarrowTheList(): void
    {
        $e = $this->entity();
        $stalled = $this->risk(50, ['entities_id' => $e]);
        $critical = $this->risk(3, ['entities_id' => $e, 'residual_level' => 'critical', 'review_date' => $this->ago(20)]);
        $this->loginAsSuperAdmin();
        $get = fn(array $q) => $this->call('GET', '/ERM/Risk/Neglected', [], ['entities_id' => (string) $e] + $q);
        $this->assertCount(1, $this->item($get([]), $stalled));
        $this->assertCount(1, $this->item($get([]), $critical));
        $byLevel = $get(['level' => 'critical']);
        $this->assertSame([], $this->item($byLevel, $stalled));
        $this->assertCount(1, $this->item($byLevel, $critical));
        $byReason = $get(['reason' => 'stalled_state']);
        $this->assertCount(1, $this->item($byReason, $stalled));
        $this->assertSame([], $this->item($byReason, $critical));
    }

    public static function badFilters(): array
    {
        return [
            'level' => [['level' => 'urgent'], [['invalid_value', 'level']]],
            'reason' => [['reason' => 'because'], [['invalid_value', 'reason']]],
            'entity text' => [['entities_id' => 'abc'], [['invalid_value', 'entities_id']]],
            'entity negative' => [['entities_id' => '-1'], [['invalid_value', 'entities_id']]],
            'entity empty' => [['entities_id' => ''], [['invalid_value', 'entities_id']]],
            'unknown' => [['colour' => 'red'], [['unknown_field', 'colour']]],
        ];
    }

    #[DataProvider('badFilters')]
    public function testInvalidFiltersAreRejectedNotIgnored(array $query, array $codes): void
    {
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', '/ERM/Risk/Neglected', [], $query);
        $this->assertSame(422, $r['status'], json_encode($r['body']));
        $this->assertSame($codes, $this->codes($r));
    }

    // ---- POST /ERM/Risk/Neglected/Escalate ----

    public function testDryRunIsTheDefaultAndChangesNothing(): void
    {
        $this->notificationsOn();
        $owner = $this->user('owner');
        $id = $this->risk(50, ['users_id' => $owner]);
        $this->loginAsSuperAdmin();
        $before = $this->footprint();
        foreach ([[], ['dry_run' => true]] as $body) {
            $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', $body);
            $this->assertSame(200, $r['status'], json_encode($r['body']));
            $this->assertTrue($r['body']['dryRun']);
            $this->assertSame(0, $r['body']['sent']);
            $expected = [['risk_id' => $id, 'level' => 1, 'reason' => 'stalled_state', 'days' => 50, 'recipients' => [$owner]]];
            $this->assertSame($expected, array_values(array_filter($r['body']['plan'], fn($n) => $n['risk_id'] === $id)));
            $this->assertMatches(Schemas::escalationRun(), $r['body']);
        }
        $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', [], ['dry_run' => 'true']);
        $this->assertTrue($r['body']['dryRun']);
        $this->assertSame($before, $this->footprint());
    }

    #[DataProvider('doubtfulFlags')]
    public function testADoubtfulFlagNeverRunsForReal(mixed $flag): void
    {
        $this->notificationsOn();
        $this->risk(50, ['users_id' => $this->user('owner')]);
        $this->loginAs($this->user('manager'));
        $before = $this->footprint();
        $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['dry_run' => $flag]);
        $this->assertSame(422, $r['status']);
        $this->assertSame([['invalid_value', 'dry_run']], $this->codes($r));
        $this->assertTrue($r['body']['dryRun']);
        $this->assertSame($before, $this->footprint());
    }

    public static function doubtfulFlags(): array
    {
        return ['text' => ['maybe'], 'empty' => [''], 'array' => [[false]], 'null' => [null]];
    }

    public function testDryRunNeedsReadAccessOnly(): void
    {
        $this->risk(50, ['users_id' => $this->user('owner')]);
        // Audit reads the settings but cannot change them; the owner role has no settings right at all
        foreach (['audit', 'owner'] as $role) {
            $this->loginAs($this->createUser($role));
            $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['dry_run' => true]);
            $this->assertSame(200, $r['status'], $role);
        }
    }

    public function testRealRunNeedsTheConfigurationRight(): void
    {
        $this->notificationsOn();
        $id = $this->risk(50, ['users_id' => $this->user('owner')]);
        $before = $this->footprint();
        foreach (['audit', 'owner', 'treatment'] as $role) {
            $this->loginAs($this->createUser($role));
            $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['dry_run' => false]);
            $this->assertSame(403, $r['status'], $role);
            $this->assertSame([['not_allowed', null]], $this->codes($r));
            $this->assertFalse($r['body']['ok']);
        }
        $this->assertSame($before, $this->footprint());
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => $id]));
    }

    public function testTheAcceptRightDoesNotAllowARealRun(): void
    {
        $this->notificationsOn();
        $this->risk(50, ['users_id' => $this->user('owner')]);
        // Reads everything and may accept risks, but has no right to change the settings
        $uid = $this->userWithRights('audit', [Rights::ACCEPT => UPDATE]);
        $this->loginAs($uid);
        $this->assertTrue(Rights::canAccept());
        $before = $this->footprint();
        $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['dry_run' => false]);
        $this->assertSame(403, $r['status']);
        $this->assertSame($before, $this->footprint());
    }

    public function testRealRunSendsAndRecordsOnceAndGrantsNoAcceptRight(): void
    {
        $this->notificationsOn();
        $owner = $this->user('owner');
        $id = $this->risk(50, ['users_id' => $owner]);
        $manager = $this->createUser('manager');
        $this->loginAs($manager);
        $this->assertFalse(Rights::canAccept());
        $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['dry_run' => false]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertFalse($r['body']['dryRun']);
        $this->assertGreaterThanOrEqual(1, $r['body']['sent']);
        $this->assertMatches(Schemas::escalationRun(), $r['body']);
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => $id]));
        $rows = $this->footprint();
        $again = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['dry_run' => false]);
        $this->assertSame([], array_values(array_filter($again['body']['plan'], fn($n) => $n['risk_id'] === $id)));
        $this->assertSame($rows, $this->footprint());
        $this->assertFalse(Rights::canAccept());
    }

    public function testRealRunWithoutTheRightIsRefusedEvenWhenThereIsNothingToNotify(): void
    {
        // The owner role reads only its own risks (none here) and has no settings right: nothing to notify, still refused
        $this->risk(50, ['users_id' => $this->user('owner')]);
        $this->loginAs($this->createUser('owner'));
        $this->assertSame([], $this->call('GET', '/ERM/Risk/Neglected')['body']);
        $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['dry_run' => false]);
        $this->assertSame(403, $r['status']);
        $this->assertSame([['not_allowed', null]], $this->codes($r));
        $this->assertNotSame('', $r['body']['errors'][0]['message']);
    }

    public function testRealRunOfAUserWithTheRightInOneEntityOnlyNotifiesThatEntity(): void
    {
        global $DB;
        $a = $this->entity();
        $b = $this->entity();
        $owner = $this->user('owner');
        $inA = $this->risk(50, ['entities_id' => $a, 'users_id' => $owner]);
        $inB = $this->risk(50, ['entities_id' => $b, 'users_id' => $owner]);
        $this->notificationsOn();
        $DB->insert('glpi_users', ['name' => 'it-single-' . bin2hex(random_bytes(3)), 'is_active' => 1, 'authtype' => 1]);
        $uid = (int) $DB->insertId();
        $DB->insert('glpi_profiles_users', ['users_id' => $uid, 'profiles_id' => $this->roleProfile('manager'),
            'entities_id' => $a, 'is_recursive' => 0, 'is_dynamic' => 0]);
        $this->loginAs($uid);
        $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['dry_run' => false]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $ids = array_column($r['body']['plan'], 'risk_id');
        $this->assertContains($inA, $ids);
        $this->assertNotContains($inB, $ids);
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => $inA]));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => $inB]));
    }

    public static function explicitFlags(): array
    {
        return ['text false' => ['false', false], 'zero' => [0, false], 'text zero' => ['0', false],
                'text true' => ['true', true], 'one' => [1, true], 'text one' => ['1', true]];
    }

    #[DataProvider('explicitFlags')]
    public function testTheFlagIsReadAsTheOtherRoutesRead(mixed $flag, bool $dryRun): void
    {
        $this->notificationsOn();
        $id = $this->risk(50, ['users_id' => $this->user('owner')]);
        $this->loginAs($this->createUser('manager'));
        $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['dry_run' => $flag]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertSame($dryRun, $r['body']['dryRun']);
        $this->assertSame($dryRun ? 0 : 1, countElementsInTable('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => $id]));
    }

    public function testRealRunWithNotificationsOffSendsNothingAndDoesNotFail(): void
    {
        global $CFG_GLPI;
        $CFG_GLPI['use_notifications'] = 0;
        $id = $this->risk(50, ['users_id' => $this->user('owner')]);
        $this->loginAs($this->createUser('manager'));
        $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['dry_run' => false]);
        $this->assertSame(200, $r['status']);
        $this->assertSame(0, $r['body']['sent']);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_escalations', ['plugin_erm_risks_id' => $id]));
    }

    public function testFiltersApplyToTheRunAndAreValidated(): void
    {
        $e = $this->entity();
        $inside = $this->risk(50, ['entities_id' => $e]);
        $outside = $this->risk(50);
        $this->loginAsSuperAdmin();
        $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['entities_id' => $e, 'level' => 'medium', 'reason' => 'stalled_state']);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $ids = array_column($r['body']['plan'], 'risk_id');
        $this->assertContains($inside, $ids);
        $this->assertNotContains($outside, $ids);

        $before = $this->footprint();
        foreach ([['level' => 'urgent'], ['reason' => 1], ['entities_id' => true], ['entities_id' => 'x'], ['colour' => 'red']] as $body) {
            $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', $body + ['dry_run' => false]);
            $this->assertSame(422, $r['status'], json_encode($body));
            $this->assertTrue($r['body']['dryRun'] === false);
        }
        $this->assertSame($before, $this->footprint());
        $r = $this->call('POST', '/ERM/Risk/Neglected/Escalate', ['entities_id' => 999999]);
        $this->assertSame(403, $r['status']);
        $this->assertSame(422, $this->call('POST', '/ERM/Risk/Neglected/Escalate', [], [], ['type' => 'text/plain', 'body' => 'x'])['status']);
    }

    // ---- /ERM/Entity/{id}/NeglectPolicy ----

    public function testReadsAndSavesTheDeadlinesMatrix(): void
    {
        $e = $this->entity();
        $this->loginAs($this->createUser('manager'));
        $r = $this->call('GET', "/ERM/Entity/$e/NeglectPolicy");
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertSame($e, $r['body']['entity']['id']);
        $general = array_values(array_filter($r['body']['rows'], fn($x) => $x['key'] === '*'))[0];
        $defaults = ['critical' => 7, 'high' => 15, 'medium' => 45, 'low' => 90];
        $this->assertSame($defaults, array_column($general['cells'], 'effective', 'level'));

        $put = $this->call('PUT', "/ERM/Entity/$e/NeglectPolicy", ['cells' => ['*' => ['critical' => 3, 'low' => null]]]);
        $this->assertSame(200, $put['status'], json_encode($put['body']));
        $this->assertTrue($put['body']['ok']);
        $this->assertFalse($put['body']['dryRun']);
        NeglectConfig::resetCache();
        $again = $this->call('GET', "/ERM/Entity/$e/NeglectPolicy");
        $general = array_values(array_filter($again['body']['rows'], fn($x) => $x['key'] === '*'))[0];
        $this->assertSame(3, array_column($general['cells'], 'effective', 'level')['critical']);
    }

    public function testDryRunOfTheMatrixStoresNothingAndErrorsAreStructured(): void
    {
        $e = $this->entity();
        $this->loginAs($this->createUser('manager'));
        $r = $this->call('PUT', "/ERM/Entity/$e/NeglectPolicy", ['cells' => ['*' => ['high' => 9]], 'dry_run' => true]);
        $this->assertSame(200, $r['status']);
        $this->assertTrue($r['body']['dryRun']);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_neglectpolicies', ['entities_id' => $e]));

        $bad = [
            [['*' => ['high' => 400]], [['invalid_days', 'cells.*.high']]],
            [['*' => ['high' => 'ten']], [['invalid_days', 'cells.*.high']]],
            [['*' => ['urgent' => 5]], [['unknown_level', 'cells.*.urgent']]],
            [['nope' => ['high' => 5]], [['unknown_category', 'cells.nope']]],
        ];
        foreach ($bad as [$cells, $codes]) {
            NeglectConfig::resetCache();
            $r = $this->call('PUT', "/ERM/Entity/$e/NeglectPolicy", ['cells' => $cells]);
            $this->assertSame(422, $r['status'], json_encode($cells));
            $this->assertSame($codes, $this->codes($r));
        }
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_neglectpolicies', ['entities_id' => $e]));
        $r = $this->call('PUT', "/ERM/Entity/$e/NeglectPolicy", ['colour' => 1]);
        $this->assertSame([['unknown_field', 'colour']], $this->codes($r));
    }

    public function testTheMatrixFollowsTheConfigurationRight(): void
    {
        $e = $this->entity();
        $this->loginAs($this->createUser('owner'));
        $this->assertSame(403, $this->call('GET', "/ERM/Entity/$e/NeglectPolicy")['status']);
        $this->assertSame(403, $this->call('PUT', "/ERM/Entity/$e/NeglectPolicy", ['cells' => ['*' => ['high' => 5]]])['status']);
        $this->loginAs($this->createUser('audit'));
        $this->assertSame(200, $this->call('GET', "/ERM/Entity/$e/NeglectPolicy")['status']);
        $r = $this->call('PUT', "/ERM/Entity/$e/NeglectPolicy", ['cells' => ['*' => ['high' => 5]], 'dry_run' => true]);
        $this->assertSame(403, $r['status']);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_neglectpolicies', ['entities_id' => $e]));
    }
}
