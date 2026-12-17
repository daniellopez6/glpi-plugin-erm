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

use GlpiPlugin\Erm\Category;
use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\ReviewPolicy;
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Risk;
use PHPUnit\Framework\Attributes\DataProvider;

/** The review policy of an entity through the high-level API. */
final class ApiPolicyTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Issues::reset();
        ReviewPolicyConfig::resetCache();
        EntityConfig::resetCache();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ReviewPolicyConfig::resetCache();
        EntityConfig::resetCache();
    }

    private function entity(int $parent = 0): int
    {
        $this->loginAsSuperAdmin();
        $id = (int) (new \Entity())->add(['name' => 'it-policy-' . bin2hex(random_bytes(3)), 'entities_id' => $parent]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    private function manager(): int
    {
        $id = $this->createUser('manager');
        $this->loginAs($id);
        return $id;
    }

    /** A manager whose profile only reaches one entity. */
    private function managerOf(int $entity): int
    {
        global $DB;
        $name = 'it-single-' . bin2hex(random_bytes(3));
        $DB->insert('glpi_users', ['name' => $name, 'is_active' => 1, 'authtype' => 1]);
        $uid = (int) $DB->insertId();
        $DB->insert('glpi_profiles_users', ['users_id' => $uid, 'profiles_id' => $this->roleProfile('manager'),
            'entities_id' => $entity, 'is_recursive' => 0, 'is_dynamic' => 0]);
        $this->loginAs($uid);
        return $uid;
    }

    private function risk(int $entity, string $reviewDate, int $owner = 0): int
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $id = (int) (new Risk())->add(['name' => 'Policy risk ' . bin2hex(random_bytes(3)), 'entities_id' => $entity,
            'users_id' => $owner ?: 2, 'plugin_erm_categories_id' => Category::idByKey('financial'),
            'inherent_probability' => 5, 'inherent_impact' => 5, 'residual_probability' => 5, 'residual_impact' => 5]);
        $this->assertGreaterThan(0, $id);
        $DB->update(Risk::getTable(), ['review_date' => $reviewDate . ' 00:00:00'], ['id' => $id]);
        return $id;
    }

    private function far(): string
    {
        return date('Y-m-d', strtotime('+3 years'));
    }

    private function reviewDate(int $id): string
    {
        global $DB;
        return substr((string) $DB->request(['SELECT' => 'review_date', 'FROM' => Risk::getTable(), 'WHERE' => ['id' => $id]])->current()['review_date'], 0, 10);
    }

    /** @return array<string,int> */
    private function footprint(): array
    {
        $out = [];
        foreach (['glpi_plugin_erm_reviewpolicies', EntityConfig::getTable(), 'glpi_logs', 'glpi_queuednotifications'] as $table) {
            $out[$table] = countElementsInTable($table);
        }
        return $out;
    }

    private function cell(array $response, int $category, string $level): array
    {
        foreach ($response['body']['rows'] as $row) {
            if ($row['id'] === $category) {
                foreach ($row['cells'] as $cell) {
                    if ($cell['level'] === $level) {
                        return $cell;
                    }
                }
            }
        }
        $this->fail('cell not found');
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

    private function path(int $entity): string
    {
        return '/ERM/Entity/' . $entity . '/ReviewPolicy';
    }

    // Read

    public function testReadsTheMatrix(): void
    {
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($entity, [$cat => ['high' => 2]], 20)['ok']);
        $this->manager();

        $response = $this->call('GET', $this->path($entity));
        $this->assertStatus(200, $response);
        $this->assertSame($entity, $response['body']['entity']['id']);
        $this->assertSame(['own' => 20, 'effective' => 20], $response['body']['eventDays']);
        $this->assertSame(ReviewPolicyConfig::matrixView($entity), $response['body']['rows']);
        $this->assertSame(['level' => 'high', 'input' => '2', 'effective' => 2, 'origin' => 'own'], $this->cell($response, $cat, 'high'));
    }

    public function testEventDaysWithoutOwnValueAreNull(): void
    {
        $entity = $this->entity();
        $this->manager();
        $response = $this->call('GET', $this->path($entity));
        $this->assertSame(['own' => null, 'effective' => 30], $response['body']['eventDays']);
    }

    public function testReadingNeedsTheConfigurationRight(): void
    {
        $entity = $this->entity();
        $this->loginAs($this->createUser('owner'));
        $this->assertStatus(403, $this->call('GET', $this->path($entity)));
        $this->assertStatus(403, $this->call('GET', '/ERM/ReviewPolicy/Preset/standard'));
    }

    public function testAnEntityOutOfReachAndOneThatDoesNotExistAreAnsweredTheSame(): void
    {
        $mine = $this->entity();
        $other = $this->entity();
        $this->managerOf($mine);
        $this->assertStatus(200, $this->call('GET', $this->path($mine)));
        $foreign = $this->call('GET', $this->path($other));
        $missing = $this->call('GET', $this->path(99999999));
        $this->assertStatus(403, $foreign);
        $this->assertSame($missing, $foreign);
        foreach (['PUT' => $this->path($other), 'POST' => $this->path($other) . '/BringForward'] as $method => $path) {
            $a = $this->call($method, $path, ['dry_run' => true]);
            $b = $this->call($method, str_replace((string) $other, '99999999', $path), ['dry_run' => true]);
            $this->assertStatus(403, $a);
            $this->assertSame($b, $a);
        }
    }

    // Save

    public function testPartialSaveKeepsWhatIsNotSent(): void
    {
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $other = Category::idByKey('operational');
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($entity, [$cat => ['low' => 4], $other => ['low' => 5]], 20)['ok']);
        $this->manager();

        $response = $this->call('PUT', $this->path($entity), ['cells' => [(string) $cat => ['high' => 2]]]);
        $this->assertStatus(200, $response);
        $this->assertTrue($response['body']['ok']);
        $this->assertSame($entity, $response['body']['id']);
        $read = $this->call('GET', $this->path($entity));
        $this->assertSame('2', $this->cell($read, $cat, 'high')['input']);
        $this->assertSame('4', $this->cell($read, $cat, 'low')['input']);
        $this->assertSame('5', $this->cell($read, $other, 'low')['input']);
        $this->assertSame(20, $read['body']['eventDays']['own'], 'days are not touched when the key is not sent');
    }

    public function testNullInheritsACellAndTheDays(): void
    {
        $parent = $this->entity();
        $entity = $this->entity($parent);
        $cat = Category::idByKey('financial');
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($parent, [$cat => ['low' => 7]], 45)['ok']);
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($entity, [$cat => ['low' => 4]], 10)['ok']);
        $this->loginAsSuperAdmin();

        $this->assertStatus(200, $this->call('PUT', $this->path($entity), ['cells' => [(string) $cat => ['low' => null]], 'event_review_days' => null]));
        $read = $this->call('GET', $this->path($entity));
        $cell = $this->cell($read, $cat, 'low');
        $this->assertSame('', $cell['input']);
        $this->assertSame(7, $cell['effective']);
        $this->assertSame('inherited', $cell['origin']);
        $this->assertSame(['own' => null, 'effective' => 45], $read['body']['eventDays']);
    }

    public function testSavesTheDays(): void
    {
        $entity = $this->entity();
        $this->manager();
        $this->assertStatus(200, $this->call('PUT', $this->path($entity), ['event_review_days' => 12]));
        $this->assertSame(12, $this->call('GET', $this->path($entity))['body']['eventDays']['own']);
    }

    /** @return array<string,array{array<string,mixed>, list<array{0:string,1:?string}>}> */
    public static function badBodies(): array
    {
        $cat = Category::idByKey('financial');
        return [
            'unknown category' => [['cells' => ['abc' => ['low' => 3]]], [['unknown_category', 'cells.abc']]],
            'category that does not exist' => [['cells' => ['99999' => ['low' => 3]]], [['unknown_category', 'cells.99999']]],
            'unknown level' => [['cells' => [(string) $cat => ['huge' => 3]]], [['unknown_level', 'cells.' . $cat . '.huge']]],
            'zero months' => [['cells' => [(string) $cat => ['low' => 0]]], [['invalid_months', 'cells.' . $cat . '.low']]],
            'text months' => [['cells' => [(string) $cat => ['low' => 'abc']]], [['invalid_months', 'cells.' . $cat . '.low']]],
            'empty string months' => [['cells' => [(string) $cat => ['low' => '']]], [['invalid_months', 'cells.' . $cat . '.low']]],
            'too many months' => [['cells' => [(string) $cat => ['low' => 999]]], [['invalid_months', 'cells.' . $cat . '.low']]],
            'days out of range' => [['event_review_days' => 999], [['invalid_days', 'event_review_days']]],
            'days as text' => [['event_review_days' => 'abc'], [['invalid_value', 'event_review_days']]],
            'category is not an object' => [['cells' => [(string) $cat => 3]], [['invalid_value', 'cells.' . $cat]]],
            'cells is not an object' => [['cells' => 5], [['invalid_value', 'cells']]],
            'unknown field' => [['name' => 'x'], [['unknown_field', 'name']]],
            'internal field' => [['entities_id' => 1], [['unknown_field', 'entities_id']]],
        ];
    }

    /**
     * @param array<string,mixed> $body
     * @param list<array{0:string,1:?string}> $codes
     */
    #[DataProvider('badBodies')]
    public function testRejectedBodiesSaveNothing(array $body, array $codes): void
    {
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($entity, [$cat => ['high' => 2]], 20)['ok']);
        $this->manager();
        $before = $this->footprint();

        $response = $this->call('PUT', $this->path($entity), $body + ['cells' => [(string) $cat => ['low' => 3]]]);
        $this->assertStatus(422, $response);
        $this->assertFalse($response['body']['ok']);
        $this->assertSame($codes, $this->codes($response));
        $this->assertSame($before, $this->footprint());
        $read = $this->call('GET', $this->path($entity));
        $this->assertSame('', $this->cell($read, $cat, 'low')['input']);
        $this->assertSame(20, $read['body']['eventDays']['own']);
    }

    public function testAnEmptyBodyIsOkAndLeavesNoHistory(): void
    {
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($entity, [$cat => ['high' => 2]], 20)['ok']);
        $this->manager();
        $before = $this->footprint();

        $empty = $this->call('PUT', $this->path($entity));
        $this->assertStatus(200, $empty);
        $this->assertTrue($empty['body']['ok']);
        $same = $this->call('PUT', $this->path($entity), ['cells' => [(string) $cat => ['high' => 2]], 'event_review_days' => 20]);
        $this->assertStatus(200, $same);
        $this->assertSame($before, $this->footprint());
    }

    public function testDryRunLeavesNoTrace(): void
    {
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $this->manager();
        $before = $this->footprint();

        $response = $this->call('PUT', $this->path($entity), ['cells' => [(string) $cat => ['high' => 2]], 'event_review_days' => 9, 'dry_run' => true]);
        $this->assertStatus(200, $response);
        $this->assertTrue($response['body']['ok']);
        $this->assertTrue($response['body']['dryRun']);
        $this->assertNull($response['body']['id']);
        $this->assertSame($before, $this->footprint());
        $read = $this->call('GET', $this->path($entity));
        $this->assertSame('', $this->cell($read, $cat, 'high')['input']);
        $this->assertNull($read['body']['eventDays']['own']);
        $this->assertSame(ReviewPolicyConfig::eventDays($entity), 30, 'the caches were not left with the simulated values');
    }

    public function testADryRunWithErrorsReportsThem(): void
    {
        $entity = $this->entity();
        $this->manager();
        $response = $this->call('PUT', $this->path($entity), ['cells' => ['abc' => ['low' => 3]], 'dry_run' => true]);
        $this->assertStatus(422, $response);
        $this->assertTrue($response['body']['dryRun']);
    }

    /** @return array<string,array{mixed}> */
    public static function doubtfulFlags(): array
    {
        return ['yes' => ['si'], 'empty' => [''], 'word' => ['maybe'], 'number' => ['2']];
    }

    #[DataProvider('doubtfulFlags')]
    public function testADoubtfulDryRunNeverWrites(string $flag): void
    {
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $risk = $this->risk($entity, $this->far());
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($entity, [$cat => ['critical' => 6]], null)['ok']);
        $this->manager();
        $before = $this->footprint();

        $put = $this->call('PUT', $this->path($entity), ['cells' => [(string) $cat => ['high' => 2]]], ['dry_run' => $flag]);
        $this->assertStatus(422, $put);
        $this->assertSame([['invalid_value', 'dry_run']], $this->codes($put));
        $move = $this->call('POST', $this->path($entity) . '/BringForward', [], ['dry_run' => $flag]);
        $this->assertStatus(422, $move);
        $this->assertSame($before, $this->footprint());
        $this->assertSame($this->far(), $this->reviewDate($risk));
    }

    public function testWritingNeedsTheUpdateRight(): void
    {
        global $DB;
        $entity = $this->entity();
        $audit = $this->createUser('audit');
        $DB->update('glpi_profilerights', ['rights' => READ], ['profiles_id' => $this->roleProfile('audit'), 'name' => Rights::CONFIG]);
        $this->loginAs($audit);
        $before = $this->footprint();

        $this->assertStatus(200, $this->call('GET', $this->path($entity)));
        foreach ([true, false] as $dry) {
            $put = $this->call('PUT', $this->path($entity), ['cells' => ['abc' => 3], 'event_review_days' => 12, 'dry_run' => $dry]);
            $this->assertStatus(403, $put);
            $this->assertSame([['not_allowed', null]], $this->codes($put), 'rights are asked before the body is read');
            $this->assertStatus(403, $this->call('POST', $this->path($entity) . '/BringForward', ['dry_run' => $dry]));
        }
        $this->assertSame($before, $this->footprint());
    }

    // Presets

    public function testPresetIsNotSaved(): void
    {
        $entity = $this->entity();
        $this->manager();
        $before = $this->footprint();

        $response = $this->call('GET', '/ERM/ReviewPolicy/Preset/demanding');
        $this->assertStatus(200, $response);
        $this->assertSame('demanding', $response['body']['name']);
        $cells = $response['body']['cells'];
        $this->assertSame(ReviewPolicyConfig::presetCells('demanding', 0)[0], $cells['0']);
        $this->assertArrayHasKey((string) Category::idByKey('financial'), $cells);
        $this->assertSame($before, $this->footprint());
        $this->assertSame('', $this->cell($this->call('GET', $this->path($entity)), 0, 'low')['input']);
        // What it returns is what PUT takes
        $this->assertStatus(200, $this->call('PUT', $this->path($entity), ['cells' => $cells]));
    }

    public function testPresetAnswersForbiddenBeforeLookingAtTheParameters(): void
    {
        $this->loginAs($this->createUser('owner'));
        $response = $this->call('GET', '/ERM/ReviewPolicy/Preset/standard', [], ['bogus' => '1']);
        $this->assertStatus(403, $response);
        $this->manager();
        $this->assertStatus(422, $this->call('GET', '/ERM/ReviewPolicy/Preset/standard', [], ['bogus' => '1']));
    }

    public function testBringForwardAnswersInTheShapeOfTheOtherWrites(): void
    {
        $entity = $this->entity();
        $this->manager();
        $ok = $this->call('POST', $this->path($entity) . '/BringForward');
        $denied = $this->call('POST', $this->path($entity) . '/BringForward', ['risks' => 1]);
        foreach ([$ok, $denied] as $response) {
            foreach (['ok', 'dryRun', 'id', 'errors', 'warnings', 'moved', 'skipped', 'ids', 'skippedIds'] as $key) {
                $this->assertArrayHasKey($key, $response['body']);
            }
            $this->assertNull($response['body']['id']);
            $this->assertSame([], $response['body']['warnings']);
        }
    }

    public function testUnknownPreset(): void
    {
        $this->manager();
        $response = $this->call('GET', '/ERM/ReviewPolicy/Preset/nothing');
        $this->assertStatus(404, $response);
        $this->assertSame([['unknown_preset', null]], $this->codes($response));
    }

    // Bring forward

    public function testBringForwardIsASimulationByDefault(): void
    {
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $risk = $this->risk($entity, $this->far());
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($entity, [$cat => ['critical' => 6]], null)['ok']);
        $this->manager();
        $before = $this->footprint();

        $response = $this->call('POST', $this->path($entity) . '/BringForward');
        $this->assertStatus(200, $response);
        $this->assertSame(['ok' => true, 'dryRun' => true, 'id' => null, 'moved' => 1, 'skipped' => 0, 'ids' => [$risk], 'skippedIds' => [], 'errors' => [], 'warnings' => []], $response['body']);
        $explicit = $this->call('POST', $this->path($entity) . '/BringForward', ['dry_run' => true]);
        $this->assertSame($response, $explicit);
        $this->assertSame($this->far(), $this->reviewDate($risk));
        $this->assertSame($before, $this->footprint());

        $real = $this->call('POST', $this->path($entity) . '/BringForward', ['dry_run' => false]);
        $this->assertStatus(200, $real);
        $this->assertSame(['ok' => true, 'dryRun' => false, 'id' => null, 'moved' => 1, 'skipped' => 0, 'ids' => [$risk], 'skippedIds' => [], 'errors' => [], 'warnings' => []], $real['body']);
        $this->assertSame(ReviewPolicy::nextDate(date('Y-m-d'), 6), $this->reviewDate($risk));
        // Nothing left to bring forward
        $this->assertSame(0, $this->call('POST', $this->path($entity) . '/BringForward')['body']['moved']);
    }

    public function testBringForwardTakesNoFields(): void
    {
        $entity = $this->entity();
        $this->manager();
        $response = $this->call('POST', $this->path($entity) . '/BringForward', ['risks' => [1]]);
        $this->assertStatus(422, $response);
        $this->assertSame([['unknown_field', 'risks']], $this->codes($response));
    }

    public function testBringForwardDoesNotDiscloseRisksTheUserCannotSee(): void
    {
        global $DB;
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $owner = $this->createUser('owner');
        $mine = $this->risk($entity, $this->far(), $owner);
        $theirs = $this->risk($entity, $this->far());
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($entity, [$cat => ['critical' => 6]], null)['ok']);
        $DB->update('glpi_profilerights', ['rights' => READ | UPDATE], ['profiles_id' => $this->roleProfile('owner'), 'name' => Rights::CONFIG]);
        $this->loginAs($owner);

        foreach ([true, false] as $dry) {
            $response = $this->call('POST', $this->path($entity) . '/BringForward', ['dry_run' => $dry]);
            $this->assertStatus(200, $response);
            $this->assertSame(1, $response['body']['moved']);
            $this->assertSame(1, $response['body']['skipped'], 'counts are totals');
            $this->assertSame([$mine], $response['body']['ids']);
            $this->assertSame([], $response['body']['skippedIds']);
            $this->assertStringNotContainsString((string) $theirs, (string) json_encode($response['body']));
        }
        $this->assertSame($this->far(), $this->reviewDate($theirs));
    }

    public function testBringForwardListsSkippedRisksThatAreVisible(): void
    {
        global $DB;
        $entity = $this->entity();
        $cat = Category::idByKey('financial');
        $risk = $this->risk($entity, $this->far());
        $this->assertTrue(ReviewPolicyConfig::saveMatrix($entity, [$cat => ['critical' => 6]], null)['ok']);
        // May configure, but only read risks
        $audit = $this->createUser('audit');
        $DB->update('glpi_profilerights', ['rights' => READ | UPDATE], ['profiles_id' => $this->roleProfile('audit'), 'name' => Rights::CONFIG]);
        $this->loginAs($audit);

        $response = $this->call('POST', $this->path($entity) . '/BringForward', ['dry_run' => false]);
        $this->assertStatus(200, $response);
        $this->assertSame(0, $response['body']['moved']);
        $this->assertSame([$risk], $response['body']['skippedIds']);
        $this->assertSame($this->far(), $this->reviewDate($risk));
    }

    public function testObjectsKeyedFromZeroAreAccepted(): void
    {
        $entity = $this->entity();
        $this->manager();
        // Raw bodies: a PHP array keyed 0..n-1 would be encoded as a JSON array
        $send = fn(string $cells, bool $dry): array => $this->call('PUT', $this->path($entity), [], [], [
            'type' => 'application/json', 'body' => '{"cells":' . $cells . ',"dry_run":' . ($dry ? 'true' : 'false') . '}']);

        foreach ([true, false] as $dry) {
            $this->assertStatus(200, $send('{"0":{"high":2}}', $dry));
        }
        $this->assertSame('2', $this->cell($this->call('GET', $this->path($entity)), 0, 'high')['input']);
        foreach ([true, false] as $dry) {
            $this->assertStatus(200, $send('{"0":{"low":5},"1":{}}', $dry));
        }
        $this->assertSame('5', $this->cell($this->call('GET', $this->path($entity)), 0, 'low')['input']);
    }

    public function testAJsonArrayOfCellsIsRefused(): void
    {
        $entity = $this->entity();
        $this->manager();
        $before = $this->footprint();
        foreach (['[{"high":3}]', '[]'] as $cells) {
            $response = $this->call('PUT', $this->path($entity), [], [], ['type' => 'application/json', 'body' => '{"cells":' . $cells . '}']);
            $this->assertStatus(422, $response);
            $this->assertSame([['invalid_value', 'cells']], $this->codes($response));
        }
        // An empty object is fine
        $this->assertStatus(200, $this->call('PUT', $this->path($entity), [], [], ['type' => 'application/json', 'body' => '{"cells":{}}']));
        $this->assertSame($before, $this->footprint());
    }

    // Categories of other entities

    /** A category of one entity, not shared, and a manager that only reaches another entity. @return array{entity:int, category:int, name:string} */
    private function hiddenCategory(): array
    {
        $mine = $this->entity();
        $other = $this->entity();
        $name = 'Hidden category ' . bin2hex(random_bytes(3));
        $category = (int) (new Category())->add(['name' => $name, 'plugin_erm_categories_id' => 0, 'entities_id' => $other, 'is_recursive' => 0]);
        $this->assertGreaterThan(0, $category);
        EntityConfig::resetCache();
        $this->managerOf($mine);
        return ['entity' => $mine, 'category' => $category, 'name' => $name];
    }

    public function testACategoryOfAnotherEntityIsNotInTheMatrixOrThePreset(): void
    {
        $hidden = $this->hiddenCategory();

        $read = $this->call('GET', $this->path($hidden['entity']));
        $this->assertStatus(200, $read);
        $this->assertNotContains($hidden['category'], array_column($read['body']['rows'], 'id'));
        $this->assertStringNotContainsString($hidden['name'], (string) json_encode($read['body']));

        $preset = $this->call('GET', '/ERM/ReviewPolicy/Preset/standard', [], ['entity' => (string) $hidden['entity']]);
        $this->assertStatus(200, $preset);
        $this->assertArrayNotHasKey((string) $hidden['category'], $preset['body']['cells']);
        $this->assertArrayHasKey((string) Category::idByKey('financial'), $preset['body']['cells']);
        // The active entity is the default
        $_SESSION['glpiactive_entity'] = $hidden['entity'];
        $default = $this->call('GET', '/ERM/ReviewPolicy/Preset/standard');
        $this->assertSame($preset['body'], $default['body']);
        // Not for an entity out of reach
        $this->assertStatus(403, $this->call('GET', '/ERM/ReviewPolicy/Preset/standard', [], ['entity' => '99999999']));
    }

    public function testACategoryOfAnotherEntityIsUnknownWhenSaving(): void
    {
        $hidden = $this->hiddenCategory();
        $before = $this->footprint();

        foreach ([true, false] as $dry) {
            $response = $this->call('PUT', $this->path($hidden['entity']), ['cells' => [(string) $hidden['category'] => ['low' => 3]], 'dry_run' => $dry]);
            $this->assertStatus(422, $response);
            $this->assertSame([['unknown_category', 'cells.' . $hidden['category']]], $this->codes($response));
            $this->assertStringNotContainsString($hidden['name'], (string) json_encode($response['body']));
        }
        $this->assertSame($before, $this->footprint());
    }

    public function testScreenHelpersDoNotUseACategoryOfAnotherEntity(): void
    {
        $hidden = $this->hiddenCategory();
        $this->assertNotContains($hidden['category'], array_column(ReviewPolicyConfig::matrixView($hidden['entity']), 'id'));
        $this->assertArrayNotHasKey($hidden['category'], ReviewPolicyConfig::presetCells('standard', $hidden['entity']));
        $this->assertArrayNotHasKey($hidden['category'], EntityConfig::categoriesVisibleFrom($hidden['entity']));
        $result = ReviewPolicyConfig::saveMatrix($hidden['entity'], [$hidden['category'] => ['low' => 3]], null);
        $this->assertSame([['code' => 'unknown_category', 'cell' => (string) $hidden['category']]], $result['errors']);
    }

    public function testACategoryIsSeenFromTheChildrenOfItsEntityWhenShared(): void
    {
        $parent = $this->entity();
        $child = $this->entity($parent);
        $shared = (int) (new Category())->add(['name' => 'Shared category', 'plugin_erm_categories_id' => 0, 'entities_id' => $parent, 'is_recursive' => 1]);
        $private = (int) (new Category())->add(['name' => 'Private category', 'plugin_erm_categories_id' => 0, 'entities_id' => $parent, 'is_recursive' => 0]);
        EntityConfig::resetCache();
        $this->assertArrayHasKey($shared, EntityConfig::categoriesVisibleFrom($child));
        $this->assertArrayNotHasKey($private, EntityConfig::categoriesVisibleFrom($child));
        $this->assertArrayHasKey($private, EntityConfig::categoriesVisibleFrom($parent));
        $this->assertArrayHasKey(Category::idByKey('financial'), EntityConfig::categoriesVisibleFrom($child), 'categories of the root entity are shared');
    }
}
