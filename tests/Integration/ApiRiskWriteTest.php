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

use GlpiPlugin\Erm\Api\ApiWriter;
use GlpiPlugin\Erm\ApiSettings;
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Risk;
use PHPUnit\Framework\Attributes\DataProvider;

/** Creating and updating risks through the high-level API. */
final class ApiRiskWriteTest extends ApiTestCase
{
    /** @var array<string,mixed> */
    private array $cfg = [];
    /** @var array<string,mixed> */
    private array $get = [];

    protected function setUp(): void
    {
        global $CFG_GLPI;
        foreach (['use_notifications', 'notifications_mailing'] as $name) {
            $this->cfg[$name] = $CFG_GLPI[$name] ?? 0;
        }
        $this->get = $_GET;
        parent::setUp();
        Issues::reset();
        ReviewPolicyConfig::resetCache();
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;
        parent::tearDown();
        foreach ($this->cfg as $name => $value) {
            $CFG_GLPI[$name] = $value;
        }
        $_GET = $this->get;
        ReviewPolicyConfig::resetCache();
    }

    private function manager(): int
    {
        $id = $this->createUser('manager');
        $this->loginAs($id);
        return $id;
    }

    /** @param array<string,mixed> $extra */
    private function risk(array $extra = []): int
    {
        $this->loginAsSuperAdmin();
        $id = (int) (new Risk())->add($extra + ['name' => 'Stored risk', 'entities_id' => 0,
            'plugin_erm_categories_id' => $this->categoryId()]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /** @return array<string,mixed> */
    private function stored(int $id): array
    {
        global $DB;
        return $DB->request(['FROM' => Risk::getTable(), 'WHERE' => ['id' => $id]])->current();
    }

    /** @return array<string,int> */
    private function footprint(): array
    {
        $out = [];
        foreach ([Risk::getTable(), 'glpi_logs', 'glpi_queuednotifications', 'glpi_queuedwebhooks', 'glpi_plugin_erm_alerts'] as $table) {
            $out[$table] = countElementsInTable($table);
        }
        return $out;
    }

    /**
     * @param array{status:int, body:mixed} $response
     * @return list<array{0:string,1:?string}>
     */
    private function codes(array $response): array
    {
        return array_map(static fn(array $e) => [$e['code'], $e['field']], $response['body']['errors'] ?? []);
    }

    /** @param array{status:int, body:mixed} $response */
    private function assertStatus(int $status, array $response): void
    {
        $this->assertSame($status, $response['status'], (string) json_encode($response['body']));
    }

    /** A user who can be told about a new risk, and notifications switched on for this process. */
    private function notifiedOwner(): int
    {
        global $DB, $CFG_GLPI;
        $owner = $this->createUser('owner');
        $DB->insert('glpi_useremails', ['users_id' => $owner, 'email' => "owner$owner@example.com", 'is_default' => 1]);
        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        return $owner;
    }

    public function testCreateAssignsCodeAndReviewDate(): void
    {
        $this->manager();
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'From the API', 'entity' => 0,
            'category' => $this->categoryId(), 'residual_probability' => 4, 'residual_impact' => '3',
            'economic_impact_max' => 1500.5, 'target_date' => '2027-03-31', 'treatment' => 'mitigate']);
        $this->assertStatus(201, $response);
        $body = $response['body'];
        $this->assertSame([true, false, [], []], [$body['ok'], $body['dryRun'], $body['errors'], $body['warnings']]);
        $risk = $this->stored((int) $body['id']);
        $this->assertMatchesRegularExpression('/^RC-\d{3,}$/', $risk['code']);
        $this->assertSame(['From the API', 0, 'high', '1500.50', '2027-03-31'], [$risk['name'], (int) $risk['entities_id'],
            $risk['residual_level'], $risk['economic_impact_max'], $risk['target_date']]);
        $this->assertNotNull($risk['review_date']);
        $this->assertSame(ReviewPolicyConfig::dueDateFor($risk, date('Y-m-d')), $risk['review_date']);
    }

    public function testNewRiskIsNotSharedUnlessAsked(): void
    {
        $this->manager();
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'Default']);
        $this->assertStatus(201, $response);
        $this->assertSame(0, (int) $this->stored($response['body']['id'])['is_recursive']);
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'Off', 'is_recursive' => false]);
        $this->assertSame(0, (int) $this->stored($response['body']['id'])['is_recursive']);
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'On', 'is_recursive' => true]);
        $this->assertStatus(201, $response);
        $this->assertSame(1, (int) $this->stored($response['body']['id'])['is_recursive']);
    }

    public function testNotSharingIsAlwaysAllowedOnCreate(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $child = (int) (new \Entity())->add(['name' => 'it-child-2', 'entities_id' => 0]);
        $user = $this->createUser('manager');
        $DB->update('glpi_profiles_users', ['entities_id' => $child, 'is_recursive' => 0], ['users_id' => $user]);
        $this->loginAs($user);
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'Plain', 'entity' => $child, 'is_recursive' => false]);
        $this->assertStatus(201, $response);
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'Plain', 'entity' => $child]);
        $this->assertStatus(201, $response);
    }

    public function testCreateWithoutEntityUsesTheActiveOne(): void
    {
        $this->manager();
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'Active entity']);
        $this->assertStatus(201, $response);
        $this->assertSame((int) $_SESSION['glpiactive_entity'], (int) $this->stored($response['body']['id'])['entities_id']);
    }

    public function testUpdateChangesTheRisk(): void
    {
        $id = $this->risk();
        $manager = $this->manager();
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['name' => 'Renamed', 'owner' => $manager, 'status' => 'assessed']);
        $this->assertStatus(200, $response);
        $this->assertSame([true, $id], [$response['body']['ok'], $response['body']['id']]);
        $risk = $this->stored($id);
        $this->assertSame(['Renamed', $manager, 'assessed'], [$risk['name'], (int) $risk['users_id'], $risk['status']]);
    }

    public function testRuleRejectionsAreReportedWithTheirCode(): void
    {
        $id = $this->risk(['treatment' => 'mitigate']);
        $this->manager();
        $before = $this->footprint();
        $response = $this->call('POST', '/ERM/Risk', ['description' => 'No name']);
        $this->assertStatus(422, $response);
        $this->assertSame([['name_required', 'name']], $this->codes($response));
        $this->assertNull($response['body']['id']);
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['status' => 'closed']);
        $this->assertStatus(422, $response);
        $this->assertSame([['treatment_plan_required', 'status']], $this->codes($response));
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['name' => '  ']);
        $this->assertStatus(422, $response);
        $this->assertSame([['name_required', 'name']], $this->codes($response));
        $this->assertSame($before, $this->footprint());
    }

    /** @return array<string, array{mixed}> */
    public static function doubtfulDryRuns(): array
    {
        return ['word' => ['si'], 'yes' => ['yes'], 'empty' => [''], 'two' => [2], 'capitals' => ['False '],
            'null' => [null], 'list' => [['1']], 'float' => [1.5]];
    }

    #[DataProvider('doubtfulDryRuns')]
    public function testDoubtfulDryRunNeverWrites(mixed $value): void
    {
        $id = $this->risk();
        $this->manager();
        $before = $this->footprint();
        foreach ([[['name' => 'Nope', 'dry_run' => $value], []], [['name' => 'Nope'], ['dry_run' => $value]]] as [$body, $query]) {
            if ($query === ['dry_run' => null]) {
                continue;
            }
            foreach ([['POST', '/ERM/Risk'], ['PATCH', "/ERM/Risk/$id"]] as [$method, $path]) {
                $response = $this->call($method, $path, $body, $query);
                $this->assertStatus(422, $response);
                $this->assertSame([['invalid_value', 'dry_run']], $this->codes($response));
                $this->assertFalse($response['body']['ok']);
            }
        }
        $this->assertSame($before, $this->footprint());
        $this->assertSame('Stored risk', $this->stored($id)['name']);
    }

    /** @return array<string, array{mixed, bool}> */
    public static function clearDryRuns(): array
    {
        return ['true' => [true, true], 'text true' => ['true', true], 'one' => [1, true], 'text one' => ['1', true],
            'false' => [false, false], 'text false' => ['false', false], 'zero' => [0, false], 'text zero' => ['0', false]];
    }

    #[DataProvider('clearDryRuns')]
    public function testDryRunValues(mixed $value, bool $simulated): void
    {
        $this->manager();
        $count = countElementsInTable(Risk::getTable());
        foreach ([[['name' => 'x', 'dry_run' => $value], []], [['name' => 'x'], ['dry_run' => $value]]] as [$body, $query]) {
            $response = $this->call('POST', '/ERM/Risk', $body, $query);
            $this->assertStatus($simulated ? 200 : 201, $response);
            $this->assertSame($simulated, $response['body']['dryRun']);
        }
        $this->assertSame($count + ($simulated ? 0 : 2), countElementsInTable(Risk::getTable()));
    }

    public function testContradictoryOrMisspeltDryRunNeverWrites(): void
    {
        $this->manager();
        $before = $this->footprint();
        $cases = [
            [['name' => 'x', 'dry_run' => false], ['dry_run' => 'true']],
            [['name' => 'x', 'dry_run' => true], ['dry_run' => 'false']],
            [['name' => 'x'], ['dryRun' => 'true']],
            [['name' => 'x'], ['dry-run' => '1']],
            [['name' => 'x', 'dryRun' => true], []],
            [['name' => 'x'], ['simulate' => '1']],
        ];
        foreach ($cases as [$body, $query]) {
            $response = $this->call('POST', '/ERM/Risk', $body, $query);
            $this->assertStatus(422, $response);
        }
        $this->assertSame($before, $this->footprint());
    }

    public function testBodyThatIsNotJsonIsRefused(): void
    {
        $id = $this->risk();
        $this->manager();
        $before = $this->footprint();
        foreach (['application/x-www-form-urlencoded', 'text/plain', 'Application/JSON'] as $type) {
            $response = $this->send('PATCH', "/ERM/Risk/$id", $type, '{"name":"Ignored","dry_run":true}');
            $this->assertStatus(422, $response);
            $this->assertSame([['invalid_value', null]], $this->codes($response));
        }
        // Form fields, as PHP hands them over for a POST
        $response = $this->call('PATCH', "/ERM/Risk/$id", [], [], ['form' => ['name' => 'Ignored']]);
        $this->assertStatus(422, $response);
        // No body at all is an empty change
        $this->assertStatus(200, $this->call('PATCH', "/ERM/Risk/$id"));
        $this->assertSame($before, $this->footprint());
        $this->assertSame('Stored risk', $this->stored($id)['name']);
    }

    /** @return array<string, array{array<string,mixed>, int, array{string,string}}> */
    public static function refusedReferences(): array
    {
        return [
            'unknown category' => [['category' => 999999], 422, ['invalid_value', 'category']],
            'unknown owner'    => [['owner' => 999999], 422, ['invalid_value', 'owner']],
            'unknown group'    => [['group' => 999999], 422, ['invalid_value', 'group']],
            'negative owner'   => [['owner' => -1], 422, ['invalid_value', 'owner']],
            'owner as text'    => [['owner' => 'glpi'], 422, ['invalid_value', 'owner']],
            'owner as object'  => [['owner' => ['id' => 2]], 422, ['invalid_value', 'owner']],
        ];
    }

    /** @param array{string,string} $error */
    #[DataProvider('refusedReferences')]
    public function testReferencesMustExist(array $body, int $status, array $error): void
    {
        $id = $this->risk();
        $this->manager();
        $before = $this->footprint();
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'x'] + $body);
        $this->assertStatus($status, $response);
        $this->assertSame([$error], $this->codes($response));
        if ($error[1] !== 'entity') {
            $response = $this->call('PATCH', "/ERM/Risk/$id", $body);
            $this->assertStatus($status, $response);
            $this->assertSame([$error], $this->codes($response));
        }
        $this->assertSame($before, $this->footprint());
    }

    public function testEntityWithoutAccess(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $child = (int) (new \Entity())->add(['name' => 'it-child', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $child);
        // Only the child entity, without its sub-entities
        $user = $this->createUser('manager');
        $DB->update('glpi_profiles_users', ['entities_id' => $child, 'is_recursive' => 0], ['users_id' => $user]);
        $this->loginAs($user);
        $before = $this->footprint();

        $response = $this->call('POST', '/ERM/Risk', ['name' => 'Elsewhere', 'entity' => 0]);
        $this->assertStatus(403, $response);
        $this->assertSame([['not_allowed', null]], $this->codes($response));
        // A missing entity is answered like an unreachable one
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'Elsewhere', 'entity' => 999999]);
        $this->assertStatus(403, $response);
        $this->assertSame([['not_allowed', null]], $this->codes($response));
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'Shared', 'entity' => $child, 'is_recursive' => true]);
        $this->assertStatus(403, $response);
        $this->assertSame([['not_allowed', 'is_recursive']], $this->codes($response));
        // A user of the parent only is not offered as owner on screen
        $parentOnly = $this->createUser('owner');
        $DB->update('glpi_profiles_users', ['is_recursive' => 0], ['users_id' => $parentOnly]);
        $before = $this->footprint();
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'Owner', 'entity' => $child, 'owner' => $parentOnly]);
        $this->assertSame($before, $this->footprint(), (string) json_encode($response['body']));
        $this->assertSame([['invalid_value', 'owner']], $this->codes($response));
    }

    public function testInternalAndReadOnlyFieldsAreRefused(): void
    {
        $id = $this->risk();
        $this->manager();
        $before = $this->footprint();
        $row = $this->stored($id);
        $fields = ['_link_itemtype' => 'unknown_field', '_no_history' => 'unknown_field', '_disablenotif' => 'unknown_field',
            'users_id' => 'unknown_field', 'entities_id' => 'unknown_field', 'plugin_erm_categories_id' => 'unknown_field',
            'users_id_acceptance' => 'read_only_field', 'date_acceptance' => 'read_only_field', 'id' => 'read_only_field',
            'is_deleted' => 'read_only_field', 'residual_score' => 'read_only_field', 'date_creation' => 'read_only_field'];
        foreach ($fields as $field => $code) {
            foreach ([['POST', '/ERM/Risk', ['name' => 'x']], ['PATCH', "/ERM/Risk/$id", []]] as [$method, $path, $body]) {
                $response = $this->call($method, $path, $body + [$field => 1]);
                $this->assertStatus(422, $response);
                $this->assertSame([[$code, $field]], $this->codes($response), $method . ' ' . $field);
            }
        }
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['entity' => 0]);
        $this->assertSame([['unknown_field', 'entity']], $this->codes($response));
        $this->assertSame($before, $this->footprint());
        $this->assertSame($row, $this->stored($id));
    }

    public function testStatusOutOfListIsRejected(): void
    {
        $id = $this->risk(['status' => 'assessed']);
        $this->manager();
        $row = $this->stored($id);
        foreach (['accepted ', 'done', '', 'Accepted', null, 1, ['closed']] as $status) {
            $response = $this->call('PATCH', "/ERM/Risk/$id", ['status' => $status, 'name' => 'Changed']);
            $this->assertStatus(422, $response);
            $this->assertSame([['invalid_value', 'status']], $this->codes($response));
        }
        $this->assertSame($row, $this->stored($id));
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function invalidValues(): array
    {
        return [
            'treatment'      => ['treatment', 'ignore', 'invalid_value'],
            'velocity'       => ['velocity', 'fast', 'invalid_value'],
            'trend'          => ['trend', 'sideways', 'invalid_value'],
            'effectiveness'  => ['control_effectiveness', 'full', 'invalid_value'],
            'rating high'    => ['residual_impact', 6, 'invalid_value'],
            'rating low'     => ['inherent_probability', -1, 'invalid_value'],
            'rating decimal' => ['target_impact', 2.5, 'invalid_value'],
            'rating text'    => ['target_probability', '3x', 'invalid_value'],
            'amount text'    => ['economic_impact_min', 'abc', 'invalid_value'],
            'amount huge'    => ['economic_impact_max', 1e30, 'invalid_value'],
            'long name'      => ['name', str_repeat('a', 256), 'invalid_value'],
            'long code'      => ['code', str_repeat('a', 33), 'invalid_value'],
            'long text'      => ['causes', str_repeat('a', 65536), 'invalid_value'],
            'name as number' => ['name', 5, 'invalid_value'],
            'flag'           => ['is_recursive', 'yes', 'invalid_value'],
            'date rollover'  => ['review_date', '2027-02-30', 'invalid_date'],
            'date trailing'  => ['target_date', '2027-02-01x', 'invalid_date'],
            'date format'    => ['last_review_date', '01/02/2027', 'invalid_date'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function testInvalidValuesAreRejected(string $field, mixed $value, string $code): void
    {
        $id = $this->risk();
        $this->manager();
        $before = $this->footprint();
        $row = $this->stored($id);
        $response = $this->call('PATCH', "/ERM/Risk/$id", [$field => $value]);
        $this->assertStatus(422, $response);
        $this->assertSame([[$code, $field]], $this->codes($response));
        $this->assertSame($before, $this->footprint());
        $this->assertSame($row, $this->stored($id));
    }

    public function testAcceptanceThroughRouteIsRefusedByDefault(): void
    {
        $id = $this->risk(['treatment' => 'accept', 'residual_impact' => 2, 'residual_probability' => 2,
            'users_id' => $this->createUser('owner')]);
        $this->loginAs($this->createUser('committee'));
        $row = $this->stored($id);
        foreach ([false, true] as $dryRun) {
            $response = $this->call('PATCH', "/ERM/Risk/$id", ['status' => 'accepted', 'dry_run' => $dryRun]);
            $this->assertStatus(422, $response);
            $this->assertSame([['acceptance_not_allowed', 'status']], $this->codes($response));
        }
        $this->assertSame($row, $this->stored($id));
    }

    public function testAcceptanceFollowsTheSettingAndTheRight(): void
    {
        $id = $this->risk(['treatment' => 'accept', 'residual_impact' => 2, 'residual_probability' => 2,
            'users_id' => $this->createUser('owner')]);
        $committee = $this->createUser('committee');
        $manager = $this->createUser('manager');
        $later = date('Y-m-d', strtotime('+2 years'));

        $this->loginAs($manager);
        $count = countElementsInTable(Risk::getTable());
        $response = $this->call('POST', '/ERM/Risk', ['name' => 'Born accepted', 'treatment' => 'accept', 'status' => 'accepted']);
        $this->assertStatus(422, $response);
        $this->assertSame([['acceptance_not_allowed', 'status']], $this->codes($response));
        $this->assertSame($count, countElementsInTable(Risk::getTable()));

        $this->loginAs($committee);
        $this->assertTrue((new Risk())->update(['id' => $id, 'status' => 'accepted']), $this->messages());
        $row = $this->stored($id);
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['acceptance_valid_until' => $later]);
        $this->assertSame([['acceptance_not_allowed', 'acceptance_valid_until']], $this->codes($response));
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['acceptance_valid_until' => null]);
        $this->assertSame([['invalid_value', 'acceptance_valid_until']], $this->codes($response));
        $this->loginAs($manager);
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['acceptance_valid_until' => $later]);
        $this->assertSame([['acceptance_right_missing', 'acceptance_valid_until']], $this->codes($response));
        $this->assertSame($row, $this->stored($id));

        $this->loginAsSuperAdmin();
        $this->assertTrue(ApiSettings::setAcceptanceAllowed(true), $this->messages());
        $this->loginAs($committee);
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['acceptance_valid_until' => $later]);
        $this->assertStatus(200, $response);
        $this->assertSame($later, $this->stored($id)['acceptance_valid_until']);
    }

    public function testRepeatingTheStoredValuesAddsNoHistory(): void
    {
        $id = $this->risk(['treatment' => 'accept', 'residual_impact' => 2, 'residual_probability' => 2,
            'economic_impact_max' => '100', 'users_id' => $this->createUser('owner'), 'description' => 'Same']);
        $committee = $this->createUser('committee');
        $this->loginAs($committee);
        $this->assertTrue((new Risk())->update(['id' => $id, 'status' => 'accepted']), $this->messages());
        $row = $this->stored($id);
        $this->manager();
        $logs = countElementsInTable('glpi_logs');
        $bodies = [[], ['status' => 'accepted', 'description' => 'Same', 'economic_impact_max' => 100,
            'acceptance_valid_until' => $row['acceptance_valid_until'], 'owner' => (int) $row['users_id'],
            'residual_impact' => 2, 'review_date' => $row['review_date'], 'is_recursive' => (bool) $row['is_recursive'],
            'code' => $row['code'], 'group' => 0, 'target_date' => null]];
        foreach ($bodies as $body) {
            $response = $this->call('PATCH', "/ERM/Risk/$id", $body);
            $this->assertStatus(200, $response);
            $this->assertSame([true, $id, [], []], [$response['body']['ok'], $response['body']['id'],
                $response['body']['errors'], $response['body']['warnings']]);
        }
        $this->assertSame($logs, countElementsInTable('glpi_logs'));
        $this->assertSame($row, $this->stored($id));
    }

    public function testAcceptanceDateThatWouldBeIgnoredIsRefused(): void
    {
        $id = $this->risk();
        $this->manager();
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['acceptance_valid_until' => date('Y-m-d', strtotime('+1 year'))]);
        $this->assertStatus(422, $response);
        $this->assertSame([['invalid_value', 'acceptance_valid_until']], $this->codes($response));
    }

    public function testRiskNotVisibleIsNotFound(): void
    {
        $id = $this->risk();
        $this->loginAs($this->createUser('owner'));
        $before = $this->footprint();
        foreach ([[$id, ['name' => 'Taken']], [$id, ['nonsense' => 1]], [999999, ['name' => 'x']]] as [$target, $body]) {
            $response = $this->call('PATCH', "/ERM/Risk/$target", $body);
            $this->assertStatus(404, $response);
            $this->assertSame([['not_found', null]], $this->codes($response));
        }
        $this->assertSame($before, $this->footprint());
        $this->assertSame('Stored risk', $this->stored($id)['name']);
    }

    public function testWithoutTheRightIsForbidden(): void
    {
        $id = $this->risk();
        $before = $this->footprint();
        foreach (['audit', 'committee'] as $role) {
            $this->loginAs($this->createUser($role));
            $response = $this->call('POST', '/ERM/Risk', ['name' => 'x']);
            $this->assertStatus(403, $response);
            $this->assertSame([['not_allowed', null]], $this->codes($response));
        }
        $this->loginAs($this->createUser('audit'));
        foreach ([[], ['name' => 'x']] as $body) {
            $this->assertStatus(403, $this->call('PATCH', "/ERM/Risk/$id", $body));
        }
        // The acceptance right alone only reaches the treatment decision, as on screen
        $this->loginAs($this->createUser('committee'));
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['name' => 'x', 'justification' => 'ok']);
        $this->assertStatus(403, $response);
        $this->assertSame([['not_allowed', 'name']], $this->codes($response));
        $this->assertSame($before, $this->footprint());
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['justification' => 'Discussed', 'name' => 'Stored risk']);
        $this->assertStatus(200, $response);
        $this->assertSame('Discussed', $this->stored($id)['justification']);
    }

    public function testDryRunLeavesNoTrace(): void
    {
        $owner = $this->notifiedOwner();
        $this->manager();
        $body = ['name' => 'Simulated', 'owner' => $owner, 'residual_impact' => 5, 'residual_probability' => 5];
        $before = $this->footprint();
        $response = $this->call('POST', '/ERM/Risk', $body + ['dry_run' => true]);
        $this->assertStatus(200, $response);
        $this->assertSame(['ok' => true, 'dryRun' => true, 'id' => null, 'errors' => [], 'warnings' => []], $response['body']);
        $this->assertSame($before, $this->footprint());

        // The same request for real does leave a trace, notification included
        $response = $this->call('POST', '/ERM/Risk', $body);
        $this->assertStatus(201, $response);
        $after = $this->footprint();
        foreach ([Risk::getTable(), 'glpi_logs', 'glpi_queuednotifications'] as $table) {
            $this->assertGreaterThan($before[$table], $after[$table], $table);
        }

        $id = (int) $response['body']['id'];
        $row = $this->stored($id);
        $other = $this->notifiedOwner();
        $response = $this->call('PATCH', "/ERM/Risk/$id", ['owner' => $other, 'residual_impact' => 1], ['dry_run' => '1']);
        $this->assertStatus(200, $response);
        $this->assertNull($response['body']['id']);
        $this->assertSame($after, $this->footprint());
        $this->assertSame($row, $this->stored($id));
    }

    public function testAutomaticRevocationArrivesAsAWarning(): void
    {
        $id = $this->risk(['treatment' => 'accept', 'residual_impact' => 2, 'residual_probability' => 2,
            'users_id' => $this->createUser('owner')]);
        $this->loginAs($this->createUser('committee'));
        $this->assertTrue((new Risk())->update(['id' => $id, 'status' => 'accepted']), $this->messages());
        $this->manager();
        foreach ([true, false] as $dryRun) {
            $response = $this->call('PATCH', "/ERM/Risk/$id", ['residual_impact' => 5, 'dry_run' => $dryRun]);
            $this->assertStatus(200, $response);
            $this->assertSame(['acceptance_revoked'], array_column($response['body']['warnings'], 'code'));
            $this->assertSame($dryRun ? 'accepted' : 'assessed', $this->stored($id)['status']);
        }
    }

    public function testAFailedWriteIsUndoneAndReportsNoWarnings(): void
    {
        $count = countElementsInTable(Risk::getTable());
        $insert = function (): void {
            global $DB;
            $DB->insert(Risk::getTable(), ['name' => 'half done']);
        };
        $result = ApiWriter::run(false, static function () use ($insert): bool {
            $insert();
            Issues::warning('acceptance_revoked', 'status', 'queued before the refusal');
            return false;
        });
        $this->assertSame([false, null, []], [$result['ok'], $result['id'], $result['warnings']]);
        $this->assertSame(['rule_rejected'], array_column($result['errors'], 'code'));

        $result = ApiWriter::run(false, static function () use ($insert): int {
            $insert();
            Issues::record('code_taken', 'code', 'refused after writing');
            return 1;
        });
        $this->assertSame([false, null], [$result['ok'], $result['id']]);

        try {
            ApiWriter::run(false, static function () use ($insert): int {
                $insert();
                throw new \LogicException('broken');
            });
            $this->fail('the exception is not swallowed');
        } catch (\LogicException) {
        }
        $this->assertSame($count, countElementsInTable(Risk::getTable()));
    }

    public function testRoutesAreDocumented(): void
    {
        $this->loginAsSuperAdmin();
        $response = $this->call('GET', '/doc.json');
        $this->assertStatus(200, $response);
        $this->assertArrayHasKey('post', $response['body']['paths']['/ERM/Risk'] ?? []);
        $this->assertArrayHasKey('patch', $response['body']['paths']['/ERM/Risk/{id}'] ?? []);
        $this->assertArrayHasKey('requestBody', $response['body']['paths']['/ERM/Risk']['post']);
    }

    /** A request with a raw body of the given type. */
    private function send(string $method, string $path, string $type, string $body): array
    {
        return $this->call($method, $path, [], [], ['type' => $type, 'body' => $body]);
    }
}
