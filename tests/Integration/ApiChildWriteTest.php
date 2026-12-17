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
use GlpiPlugin\Erm\IndicatorValue;
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Review;
use GlpiPlugin\Erm\Risk;
use PHPUnit\Framework\Attributes\DataProvider;

/** Writing actions, KRI measurements and reviews through the high-level API. */
final class ApiChildWriteTest extends ApiTestCase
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
        ReviewPolicyConfig::resetCache();
    }

    private function manager(): int
    {
        $id = $this->createUser('manager');
        $this->loginAs($id);
        return $id;
    }

    /** A risk with an action and a KRI, owned by $owner. @return array{risk:int, action:int, kri:int} */
    private function set(int $owner = 0, int $entity = 0): array
    {
        $this->loginAsSuperAdmin();
        $risk = (int) (new Risk())->add(['name' => 'Stored risk', 'entities_id' => $entity, 'users_id' => $owner,
            'plugin_erm_categories_id' => $this->categoryId(), 'residual_probability' => 3, 'residual_impact' => 3]);
        $this->assertGreaterThan(0, $risk);
        $action = (int) (new Action())->add(['plugin_erm_risks_id' => $risk, 'name' => 'Stored action', 'status' => 'planned']);
        $kri = (int) (new Indicator())->add(['plugin_erm_risks_id' => $risk, 'name' => 'Stored KRI']);
        $this->assertGreaterThan(0, $action * $kri);
        return ['risk' => $risk, 'action' => $action, 'kri' => $kri];
    }

    private function entity(): int
    {
        $this->loginAsSuperAdmin();
        $id = (int) (new \Entity())->add(['name' => 'it-child-' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /** @return array<string,mixed> */
    private function stored(string $table, int $id): array
    {
        global $DB;
        return $DB->request(['FROM' => $table, 'WHERE' => ['id' => $id]])->current();
    }

    /** @return array<string,int> */
    private function footprint(): array
    {
        $out = [];
        foreach (
            [Action::getTable(), IndicatorValue::getTable(), Review::getTable(), Risk::getTable(), 'glpi_logs',
            'glpi_queuednotifications', 'glpi_queuedwebhooks'] as $table
        ) {
            $out[$table] = countElementsInTable($table);
        }
        return $out;
    }

    /** @return list<array{0:string,1:?string}> */
    private function codes(array $response): array
    {
        return array_map(static fn(array $e) => [$e['code'], $e['field']], $response['body']['errors'] ?? []);
    }

    private function assertStatus(int $status, array $response): void
    {
        $this->assertSame($status, $response['status'], (string) json_encode($response['body']));
    }

    // Actions

    public function testCreateAction(): void
    {
        $set = $this->set();
        $manager = $this->manager();
        $response = $this->call('POST', '/ERM/Action', ['risk' => $set['risk'], 'name' => 'Patch it', 'owner' => $manager,
            'due_date' => '2027-05-01', 'cost' => '120.5', 'comment' => 'c']);
        $this->assertStatus(201, $response);
        $this->assertSame([true, false, [], []], [$response['body']['ok'], $response['body']['dryRun'],
            $response['body']['errors'], $response['body']['warnings']]);
        $row = $this->stored(Action::getTable(), $response['body']['id']);
        $this->assertSame(
            [$set['risk'], 'Patch it', $manager, '2027-05-01', '120.50', 'planned', 0],
            [(int) $row['plugin_erm_risks_id'], $row['name'], (int) $row['users_id'], $row['due_date'], $row['cost'],
            $row['status'],
            (int) $row['entities_id']]
        );
    }

    public function testActionRequiresARiskAndAName(): void
    {
        $set = $this->set();
        $this->manager();
        $before = $this->footprint();
        foreach ([null, 0, -1, 'x', [1], 1.5] as $risk) {
            $response = $this->call('POST', '/ERM/Action', ['risk' => $risk, 'name' => 'x']);
            $this->assertStatus(422, $response);
            $this->assertSame([['invalid_value', 'risk']], $this->codes($response));
        }
        $response = $this->call('POST', '/ERM/Action', ['name' => 'x']);
        $this->assertSame([['invalid_value', 'risk']], $this->codes($response));
        $response = $this->call('POST', '/ERM/Action', ['risk' => $set['risk']]);
        $this->assertStatus(422, $response);
        $this->assertSame([['name_required', 'name']], $this->codes($response));
        $this->assertSame($before, $this->footprint());
    }

    public function testActionDryRunLeavesNoTrace(): void
    {
        global $CFG_GLPI, $DB;
        $set = $this->set();
        $owner = $this->createUser('manager');
        $DB->insert('glpi_useremails', ['users_id' => $owner, 'email' => "o$owner@example.com", 'is_default' => 1]);
        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        $this->manager();
        $before = $this->footprint();
        $row = $this->stored(Action::getTable(), $set['action']);

        $response = $this->call('POST', '/ERM/Action', ['risk' => $set['risk'], 'name' => 'Simulated', 'owner' => $owner, 'dry_run' => true]);
        $this->assertStatus(200, $response);
        $this->assertSame([true, true, null], [$response['body']['ok'], $response['body']['dryRun'], $response['body']['id']]);
        $response = $this->call('PATCH', '/ERM/Action/' . $set['action'], ['status' => 'done', 'owner' => $owner], ['dry_run' => 'true']);
        $this->assertStatus(200, $response);
        $this->assertTrue($response['body']['dryRun']);
        $this->assertSame($before, $this->footprint());
        $this->assertSame($row, $this->stored(Action::getTable(), $set['action']));
    }

    public function testUpdateAction(): void
    {
        $set = $this->set();
        $manager = $this->manager();
        $response = $this->call('PATCH', '/ERM/Action/' . $set['action'], ['name' => 'Renamed', 'owner' => $manager, 'status' => 'in_progress']);
        $this->assertStatus(200, $response);
        $this->assertSame([true, $set['action']], [$response['body']['ok'], $response['body']['id']]);
        $row = $this->stored(Action::getTable(), $set['action']);
        $this->assertSame(['Renamed', $manager, 'in_progress'], [$row['name'], (int) $row['users_id'], $row['status']]);
    }

    public function testDoneActionReceivesACompletionDate(): void
    {
        $set = $this->set();
        $this->manager();
        $this->assertStatus(200, $this->call('PATCH', '/ERM/Action/' . $set['action'], ['status' => 'done']));
        $this->assertSame(date('Y-m-d'), $this->stored(Action::getTable(), $set['action'])['completion_date']);
        // A date that was sent is kept, and can be cleared with an empty value
        $this->assertStatus(200, $this->call('PATCH', '/ERM/Action/' . $set['action'], ['completion_date' => '2027-01-31']));
        $this->assertSame('2027-01-31', $this->stored(Action::getTable(), $set['action'])['completion_date']);
        $this->assertStatus(200, $this->call('PATCH', '/ERM/Action/' . $set['action'], ['due_date' => '2027-06-01', 'cost' => '']));
        $row = $this->stored(Action::getTable(), $set['action']);
        $this->assertSame(['2027-06-01', null], [$row['due_date'], $row['cost']]);
        $this->assertStatus(200, $this->call('PATCH', '/ERM/Action/' . $set['action'], ['due_date' => null]));
        $this->assertNull($this->stored(Action::getTable(), $set['action'])['due_date']);
    }

    public function testActionFieldsOfTheRiskCannotBeChanged(): void
    {
        $set = $this->set();
        $this->manager();
        $before = $this->footprint();
        $row = $this->stored(Action::getTable(), $set['action']);
        $fields = ['entity' => 'unknown_field', 'plugin_erm_risks_id' => 'unknown_field', 'risk' => 'unknown_field',
            'entities_id' => 'unknown_field', 'users_id' => 'unknown_field', 'is_recursive' => 'unknown_field',
            '_link_itemtype' => 'unknown_field', 'id' => 'read_only_field', 'date_creation' => 'read_only_field',
            'date_mod' => 'read_only_field'];
        foreach ($fields as $field => $code) {
            $response = $this->call('PATCH', '/ERM/Action/' . $set['action'], [$field => 1]);
            $this->assertStatus(422, $response);
            $this->assertSame([[$code, $field]], $this->codes($response), $field);
        }
        // The entity of an action is the one of its risk, also when it is created
        foreach (['entity', 'plugin_erm_risks_id', 'entities_id', 'is_recursive'] as $field) {
            $response = $this->call('POST', '/ERM/Action', ['risk' => $set['risk'], 'name' => 'x', $field => 0]);
            $this->assertStatus(422, $response);
            $this->assertSame([['unknown_field', $field]], $this->codes($response), $field);
        }
        $this->assertSame($before, $this->footprint());
        $this->assertSame($row, $this->stored(Action::getTable(), $set['action']));
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function invalidActionValues(): array
    {
        return [
            'status word'  => ['status', 'finished', 'invalid_value'],
            'status case'  => ['status', 'Done', 'invalid_value'],
            'status empty' => ['status', '', 'invalid_value'],
            'status null'  => ['status', null, 'invalid_value'],
            'cost text'    => ['cost', 'abc', 'invalid_value'],
            'owner text'   => ['owner', 'glpi', 'invalid_value'],
            'owner none'   => ['owner', 999999, 'invalid_value'],
            'due rollover' => ['due_date', '2026-02-30', 'invalid_date'],
            'done format'  => ['completion_date', '01/02/2027', 'invalid_date'],
            'name empty'   => ['name', '  ', 'name_required'],
            'comment list' => ['comment', ['a'], 'invalid_value'],
        ];
    }

    #[DataProvider('invalidActionValues')]
    public function testInvalidActionValuesAreRejected(string $field, mixed $value, string $code): void
    {
        $set = $this->set();
        $this->manager();
        $before = $this->footprint();
        $row = $this->stored(Action::getTable(), $set['action']);
        $response = $this->call('PATCH', '/ERM/Action/' . $set['action'], [$field => $value]);
        $this->assertStatus(422, $response);
        $this->assertSame([[$code, $field]], $this->codes($response));
        $response = $this->call('POST', '/ERM/Action', ['risk' => $set['risk'], 'name' => 'x', $field => $value]);
        $this->assertStatus(422, $response);
        $this->assertSame($before, $this->footprint());
        $this->assertSame($row, $this->stored(Action::getTable(), $set['action']));
    }

    public function testActionOfARiskThatCannotBeSeenIsNotFound(): void
    {
        $mine = $this->set($owner = $this->createUser('owner'));
        $theirs = $this->set($this->createUser('owner'));
        $this->loginAs($owner);
        $before = $this->footprint();
        $row = $this->stored(Action::getTable(), $theirs['action']);

        $response = $this->call('POST', '/ERM/Action', ['risk' => $theirs['risk'], 'name' => 'Sneaky']);
        $this->assertStatus(404, $response);
        $this->assertSame([['not_found', null]], $this->codes($response));
        $this->assertNull($response['body']['id']);
        // Not told apart from a risk that does not exist
        $missing = $this->call('POST', '/ERM/Action', ['risk' => 999999, 'name' => 'Sneaky']);
        $this->assertSame($response['body'], $missing['body']);
        $response = $this->call('PATCH', '/ERM/Action/' . $theirs['action'], ['name' => 'Sneaky'], ['dry_run' => 'true']);
        $this->assertStatus(404, $response);
        $this->assertSame($response['body'], $this->call('PATCH', '/ERM/Action/999999', ['name' => 'Sneaky'], ['dry_run' => 'true'])['body']);
        $this->assertStatus(404, $this->call('PATCH', '/ERM/Action/' . $theirs['action'], ['name' => 'Sneaky']));
        $this->assertStringNotContainsString((string) $theirs['risk'], (string) json_encode($response['body']));
        $this->assertSame($before, $this->footprint());
        $this->assertSame($row, $this->stored(Action::getTable(), $theirs['action']));
        // What is theirs to see still works
        $this->assertStatus(201, $this->call('POST', '/ERM/Action', ['risk' => $mine['risk'], 'name' => 'Mine']));
        $this->assertStatus(200, $this->call('PATCH', '/ERM/Action/' . $mine['action'], ['name' => 'Mine too']));
    }

    public function testActionInAnEntityWithoutAccessIsNotFound(): void
    {
        global $DB;
        $visible = $this->entity();
        $hidden = $this->entity();
        $theirs = $this->set(0, $hidden);
        $user = $this->createUser('manager');
        $DB->update('glpi_profiles_users', ['entities_id' => $visible, 'is_recursive' => 0], ['users_id' => $user]);
        $this->loginAs($user);
        $before = $this->footprint();
        $this->assertStatus(404, $this->call('POST', '/ERM/Action', ['risk' => $theirs['risk'], 'name' => 'x']));
        $this->assertStatus(404, $this->call('PATCH', '/ERM/Action/' . $theirs['action'], ['name' => 'x']));
        $this->assertStatus(404, $this->call('POST', '/ERM/Indicator/' . $theirs['kri'] . '/Value', ['value' => 1]));
        $this->assertStatus(404, $this->call('POST', '/ERM/Risk/' . $theirs['risk'] . '/Review', ['comment' => 'x']));
        $this->assertSame($before, $this->footprint());
    }

    public function testVisibleChildWithoutTheRightIsForbidden(): void
    {
        $set = $this->set();
        // Audit sees the register and the treatment plans, but cannot write them
        $this->loginAs($this->createUser('audit'));
        $before = $this->footprint();
        foreach (
            [['POST', '/ERM/Action', ['risk' => $set['risk'], 'name' => 'x']],
            ['PATCH', '/ERM/Action/' . $set['action'], ['name' => 'x']],
            ['POST', '/ERM/Indicator/' . $set['kri'] . '/Value', ['value' => 1]],
            ['POST', '/ERM/Risk/' . $set['risk'] . '/Review', ['comment' => 'x']]] as [$method, $path, $body]
        ) {
            $response = $this->call($method, $path, $body);
            $this->assertStatus(403, $response);
            $this->assertSame([['not_allowed', null]], $this->codes($response), $path);
        }
        $this->assertSame($before, $this->footprint());
    }

    public function testEmptyActionChangeIsNotSaved(): void
    {
        $set = $this->set();
        $this->manager();
        $before = $this->footprint();
        $this->assertStatus(200, $this->call('PATCH', '/ERM/Action/' . $set['action']));
        $this->assertStatus(200, $this->call('PATCH', '/ERM/Action/' . $set['action'], ['name' => 'Stored action']));
        $this->assertSame($before['glpi_logs'], countElementsInTable('glpi_logs'));
    }

    // KRI measurements

    public function testMeasureAKri(): void
    {
        $set = $this->set();
        $this->manager();
        $response = $this->call(
            'POST',
            '/ERM/Indicator/' . $set['kri'] . '/Value',
            ['value' => '12.5', 'value_date' => '2027-01-15', 'comment' => 'monthly']
        );
        $this->assertStatus(201, $response);
        $row = $this->stored(IndicatorValue::getTable(), $response['body']['id']);
        $this->assertSame(
            [$set['kri'], '12.50', '2027-01-15', 'monthly'],
            [(int) $row['plugin_erm_indicators_id'], $row['value'], $row['value_date'], $row['comment']]
        );
        // Number and no date: measured today
        $response = $this->call('POST', '/ERM/Indicator/' . $set['kri'] . '/Value', ['value' => 3]);
        $this->assertStatus(201, $response);
        $this->assertSame(date('Y-m-d'), $this->stored(IndicatorValue::getTable(), $response['body']['id'])['value_date']);
    }

    public function testMeasurementDryRunLeavesNoTrace(): void
    {
        $set = $this->set();
        $this->manager();
        $before = $this->footprint();
        $response = $this->call('POST', '/ERM/Indicator/' . $set['kri'] . '/Value', ['value' => 7, 'dry_run' => true]);
        $this->assertStatus(200, $response);
        $this->assertSame([true, true, null], [$response['body']['ok'], $response['body']['dryRun'], $response['body']['id']]);
        $this->assertSame($before, $this->footprint());
    }

    /** @return array<string, array{array<string,mixed>, string, string}> */
    public static function invalidMeasurements(): array
    {
        return [
            'text'         => [['value' => 'abc'], 'invalid_value', 'value'],
            'empty'        => [['value' => ''], 'invalid_value', 'value'],
            'null'         => [['value' => null], 'invalid_value', 'value'],
            'missing'      => [['comment' => 'x'], 'invalid_value', 'value'],
            'flag'         => [['value' => true], 'invalid_value', 'value'],
            'huge'         => [['value' => 1e30], 'invalid_value', 'value'],
            'rollover'     => [['value' => 1, 'value_date' => '2026-02-30'], 'invalid_date', 'value_date'],
            'date format'  => [['value' => 1, 'value_date' => '15/01/2027'], 'invalid_date', 'value_date'],
            'comment list' => [['value' => 1, 'comment' => ['a']], 'invalid_value', 'comment'],
            'kri moved'    => [['value' => 1, 'plugin_erm_indicators_id' => 1], 'unknown_field', 'plugin_erm_indicators_id'],
            'id'           => [['value' => 1, 'id' => 1], 'read_only_field', 'id'],
            'created'      => [['value' => 1, 'date_creation' => '2027-01-01 00:00:00'], 'read_only_field', 'date_creation'],
            'unknown'      => [['value' => 1, 'entity' => 0], 'unknown_field', 'entity'],
        ];
    }

    /** @param array<string,mixed> $body */
    #[DataProvider('invalidMeasurements')]
    public function testInvalidMeasurementsAreRejected(array $body, string $code, string $field): void
    {
        $set = $this->set();
        $this->manager();
        $before = $this->footprint();
        $response = $this->call('POST', '/ERM/Indicator/' . $set['kri'] . '/Value', $body);
        $this->assertStatus(422, $response);
        $this->assertSame([[$code, $field]], $this->codes($response));
        $this->assertSame($before, $this->footprint());
    }

    public function testMeasurementOfAKriThatCannotBeSeenIsNotFound(): void
    {
        $this->set($owner = $this->createUser('owner'));
        $theirs = $this->set($this->createUser('owner'));
        $this->loginAs($owner);
        $before = $this->footprint();
        $response = $this->call('POST', '/ERM/Indicator/' . $theirs['kri'] . '/Value', ['value' => 1]);
        $this->assertStatus(404, $response);
        $this->assertSame([['not_found', null]], $this->codes($response));
        $this->assertSame($response['body'], $this->call('POST', '/ERM/Indicator/999999/Value', ['value' => 1])['body']);
        $this->assertStatus(404, $this->call('POST', '/ERM/Indicator/' . $theirs['kri'] . '/Value', ['value' => 1, 'dry_run' => true]));
        $this->assertSame($before, $this->footprint());
    }

    // Reviews

    public function testRecordAReview(): void
    {
        $set = $this->set();
        $manager = $this->manager();
        $response = $this->call('POST', '/ERM/Risk/' . $set['risk'] . '/Review', ['comment' => 'Looks right',
            'review_date' => '2027-01-10', 'next_review_date' => '2027-07-10', 'conclusion' => 'updated', 'participants' => 'A, B']);
        $this->assertStatus(201, $response);
        $row = $this->stored(Review::getTable(), $response['body']['id']);
        $this->assertSame(
            [$set['risk'], 'Looks right', '2027-01-10', '2027-07-10', 'updated', 'A, B', $manager],
            [(int) $row['plugin_erm_risks_id'], $row['comment'], $row['review_date'], $row['next_review_date'],
            $row['conclusion'],
            $row['participants'],
            (int) $row['users_id']]
        );
        $risk = $this->stored(Risk::getTable(), $set['risk']);
        $this->assertSame(['2027-01-10', '2027-07-10'], [$risk['last_review_date'], $risk['review_date']]);
    }

    public function testReviewDefaultsToTodayAndTheAssessmentIsSnapshotted(): void
    {
        $set = $this->set();
        $this->manager();
        $response = $this->call('POST', '/ERM/Risk/' . $set['risk'] . '/Review', ['comment' => 'Quick']);
        $this->assertStatus(201, $response);
        $row = $this->stored(Review::getTable(), $response['body']['id']);
        $this->assertSame([date('Y-m-d'), 'unchanged', 3, 3], [$row['review_date'], $row['conclusion'],
            (int) $row['residual_probability'], (int) $row['residual_impact']]);
    }

    public function testReviewDryRunLeavesNoTrace(): void
    {
        $set = $this->set();
        $this->manager();
        $risk = $this->stored(Risk::getTable(), $set['risk']);
        $before = $this->footprint();
        $response = $this->call(
            'POST',
            '/ERM/Risk/' . $set['risk'] . '/Review',
            ['comment' => 'Simulated', 'review_date' => '2027-01-10', 'next_review_date' => '2027-07-10', 'dry_run' => true]
        );
        $this->assertStatus(200, $response);
        $this->assertSame([true, true, null], [$response['body']['ok'], $response['body']['dryRun'], $response['body']['id']]);
        $this->assertSame($before, $this->footprint());
        $after = $this->stored(Risk::getTable(), $set['risk']);
        $this->assertSame([$risk['review_date'], $risk['last_review_date']], [$after['review_date'], $after['last_review_date']]);
        $this->assertSame($risk, $after);
    }

    public function testReviewNeedsAComment(): void
    {
        $set = $this->set();
        $this->manager();
        $before = $this->footprint();
        foreach ([[], ['comment' => ''], ['comment' => '   '], ['comment' => null]] as $body) {
            $response = $this->call('POST', '/ERM/Risk/' . $set['risk'] . '/Review', $body);
            $this->assertStatus(422, $response);
            $this->assertSame([['comment_required', 'comment']], $this->codes($response));
        }
        $this->assertSame($before, $this->footprint());
    }

    /** @return array<string, array{array<string,mixed>, string, string}> */
    public static function invalidReviews(): array
    {
        return [
            'conclusion'    => [['conclusion' => 'approved'], 'invalid_value', 'conclusion'],
            'conclusion nil' => [['conclusion' => null], 'invalid_value', 'conclusion'],
            'date'          => [['review_date' => '2026-02-30'], 'invalid_date', 'review_date'],
            'next date'     => [['next_review_date' => '2027-13-01'], 'invalid_date', 'next_review_date'],
            'participants'  => [['participants' => ['a']], 'invalid_value', 'participants'],
            'risk moved'    => [['plugin_erm_risks_id' => 1], 'unknown_field', 'plugin_erm_risks_id'],
            'reviewer'      => [['owner' => 1], 'read_only_field', 'owner'],
            'snapshot'      => [['residual_score' => 1], 'read_only_field', 'residual_score'],
            'snapshot rate' => [['inherent_probability' => 1], 'read_only_field', 'inherent_probability'],
            'status'        => [['status' => 'closed'], 'read_only_field', 'status'],
            'due date'      => [['due_date' => '2027-01-01'], 'read_only_field', 'due_date'],
            'id'            => [['id' => 1], 'read_only_field', 'id'],
            'internal'      => [['users_id' => 1], 'unknown_field', 'users_id'],
            'entity'        => [['entity' => 0], 'unknown_field', 'entity'],
        ];
    }

    /** @param array<string,mixed> $body */
    #[DataProvider('invalidReviews')]
    public function testInvalidReviewsAreRejected(array $body, string $code, string $field): void
    {
        $set = $this->set();
        $this->manager();
        $before = $this->footprint();
        $response = $this->call('POST', '/ERM/Risk/' . $set['risk'] . '/Review', $body + ['comment' => 'ok']);
        $this->assertStatus(422, $response);
        $this->assertSame([[$code, $field]], $this->codes($response));
        $this->assertSame($before, $this->footprint());
    }

    public function testReviewOfARiskThatCannotBeSeenIsNotFound(): void
    {
        $mine = $this->set($owner = $this->createUser('owner'));
        $theirs = $this->set($this->createUser('owner'));
        $this->loginAs($owner);
        $before = $this->footprint();
        $risk = $this->stored(Risk::getTable(), $theirs['risk']);
        $response = $this->call('POST', '/ERM/Risk/' . $theirs['risk'] . '/Review', ['comment' => 'Sneaky']);
        $this->assertStatus(404, $response);
        $this->assertSame([['not_found', null]], $this->codes($response));
        $this->assertSame($response['body'], $this->call('POST', '/ERM/Risk/999999/Review', ['comment' => 'Sneaky'])['body']);
        $this->assertStatus(404, $this->call('POST', '/ERM/Risk/' . $theirs['risk'] . '/Review', ['comment' => 'Sneaky', 'dry_run' => true]));
        $this->assertSame($before, $this->footprint());
        $this->assertSame($risk, $this->stored(Risk::getTable(), $theirs['risk']));
        $this->assertStatus(201, $this->call('POST', '/ERM/Risk/' . $mine['risk'] . '/Review', ['comment' => 'Mine']));
    }

    public function testVisibleRiskThatCannotBeReviewedIsForbidden(): void
    {
        $set = $this->set();
        // Reads the register but does not update the risks: the model answers, not the route
        $this->loginAs($this->createUser('audit'));
        $before = $this->footprint();
        $response = $this->call('POST', '/ERM/Risk/' . $set['risk'] . '/Review', ['comment' => 'x']);
        $this->assertStatus(403, $response);
        $this->assertSame([['not_allowed', null]], $this->codes($response));
        $this->assertSame($before, $this->footprint());
    }

    public function testAReadOnlyUserGetsForbiddenBeforeAnyBodyError(): void
    {
        $set = $this->set();
        $this->loginAs($this->createUser('audit'));
        foreach ([[], ['comment' => '', 'bogus' => 1]] as $body) {
            $response = $this->call('POST', '/ERM/Risk/' . $set['risk'] . '/Review', $body);
            $this->assertStatus(403, $response);
            $this->assertSame([['not_allowed', null]], $this->codes($response));
        }
    }

    public function testTheReviewModelDoesNotRevealHiddenRisks(): void
    {
        $theirs = $this->set($this->createUser('owner'));
        $this->loginAs($this->createUser('owner'));
        $this->assertFalse((new Review())->add(['plugin_erm_risks_id' => $theirs['risk'], 'comment' => 'x']));
        $this->assertSame([['invalid_risk', 'plugin_erm_risks_id']], array_map(
            static fn(array $e) => [$e['code'], $e['field']],
            Issues::drain()['errors']
        ));
    }
}
