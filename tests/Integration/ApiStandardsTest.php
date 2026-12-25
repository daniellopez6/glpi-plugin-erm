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
use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\StandardsConfig;
use PHPUnit\Framework\Attributes\DataProvider;

/** The standards catalogue through the high-level API. */
final class ApiStandardsTest extends ApiTestCase
{
    /** @var list<string> */
    private array $areas = [];

    protected function setUp(): void
    {
        parent::setUp();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
        $this->areas = array_column(StandardsConfig::catalog(0, 'en_GB')['iso9001']['areas'], 'key');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
    }

    private function entity(string $name, int $parent = 0): int
    {
        $this->loginAsSuperAdmin();
        $id = (int) (new \Entity())->add(['name' => $name . bin2hex(random_bytes(3)), 'entities_id' => $parent]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    private function links(int $riskId): array
    {
        global $DB;
        $out = [];
        foreach ($DB->request(['FROM' => 'glpi_plugin_erm_risks_standardareas', 'WHERE' => ['plugin_erm_risks_id' => $riskId], 'ORDER' => 'id']) as $r) {
            $out[] = $r['standard_key'] . '/' . $r['area_key'];
        }
        return $out;
    }

    private function activate(int $entity, array $map): void
    {
        $this->loginAsSuperAdmin();
        $this->assertSame([], StandardsConfig::setActive($entity, $map)['errors']);
        StandardsConfig::resetCache();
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

    /** @return list<array{string,?string}> */
    private function codes(array $response): array
    {
        return array_map(fn($e) => [$e['code'], $e['field']], $response['body']['errors'] ?? []);
    }

    private function footprint(): array
    {
        return [countElementsInTable('glpi_plugin_erm_risks_standardareas'), countElementsInTable('glpi_plugin_erm_standardsactive'),
                countElementsInTable('glpi_logs')];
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

    // ---- schemas ----

    public function testSchemasAndTheirExamplesAgree(): void
    {
        foreach (['standard', 'standardCoverage', 'standardsOverview', 'standardLinks', 'standardLinksResult', 'standardActivation'] as $method) {
            $schema = Schemas::$method();
            $this->assertArrayHasKey('example', $schema, $method);
            if ($method === 'standardsOverview') {
                // themes is optional (only rows of GRC standards): each row is checked against the schema with or without it
                foreach ($schema['example']['standards'] as $i => $row) {
                    $rowSchema = $schema['properties']['standards']['items'];
                    if (!isset($row['themes'])) {
                        unset($rowSchema['properties']['themes']);
                    }
                    $this->assertMatches($rowSchema, $row, "$method example row $i");
                }
                continue;
            }
            $this->assertMatches($schema, $schema['example'], $method . ' example');
        }
    }

    public function testOpenApiDocumentsTheRoutesAndSchemas(): void
    {
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', '/doc.json');
        $this->assertSame(200, $r['status']);
        $paths = $r['body']['paths'];
        $this->assertArrayHasKey('get', $paths['/ERM/Standards']);
        $this->assertArrayHasKey('get', $paths['/ERM/Standards/{key}/Coverage']);
        $this->assertArrayHasKey('get', $paths['/ERM/Standards/Overview']);
        $this->assertArrayHasKey('get', $paths['/ERM/Risk/{id}/StandardAreas']);
        $this->assertArrayHasKey('put', $paths['/ERM/Risk/{id}/StandardAreas']);
        $this->assertArrayHasKey('get', $paths['/ERM/Entity/{id}/Standards']);
        $this->assertArrayHasKey('put', $paths['/ERM/Entity/{id}/Standards']);
        $this->assertStringContainsString('Custom standards cannot be created', $paths['/ERM/Entity/{id}/Standards']['put']['description']);
        foreach (['ERMStandard', 'ERMStandardCoverage', 'ERMStandardsOverview', 'ERMStandardLinks', 'ERMStandardLinksResult', 'ERMStandardActivation'] as $schema) {
            $this->assertArrayHasKey($schema, $r['body']['components']['schemas']);
        }
    }

    // ---- GET /ERM/Standards ----

    public function testListsTheStandardsOfTheActiveEntityWithTheirState(): void
    {
        $this->activate(0, ['iso9001' => true]);
        $this->loginAs($this->createUser('owner'));
        $r = $this->call('GET', '/ERM/Standards');
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $by = array_column($r['body'], null, 'key');
        $this->assertEqualsCanonicalizing(['iso9001', 'iso37001', 'iso37301', 'iso26000', 'iso27001'], array_keys($by));
        $this->assertTrue($by['iso9001']['active']);
        $this->assertFalse($by['iso37001']['active']);
        $this->assertSame(count($this->areas), $by['iso9001']['area_count']);
        $this->assertTrue($by['iso27001']['managed_in_grc']);
        $this->assertSame(0, $by['iso27001']['area_count']);
        $this->assertFalse($by['iso9001']['custom']);
        foreach ($r['body'] as $row) {
            $this->assertMatches(Schemas::standard(), $row);
        }
    }

    public function testListFollowsTheLanguageOfTheUser(): void
    {
        $this->loginAs($this->createUser('owner'));
        $en = array_column($this->call('GET', '/ERM/Standards')['body'], 'title', 'key');
        $_SESSION['glpilanguage'] = 'es_AR';
        $es = array_column($this->call('GET', '/ERM/Standards')['body'], 'title', 'key');
        $this->assertNotSame($en['iso9001'], $es['iso9001']);
    }

    public function testListUsesTheEntityFilterAndRejectsWhatItCannotUse(): void
    {
        $e = $this->entity('std-e');
        $other = $this->entity('std-o');
        $this->activate($e, ['iso9001' => true]);
        $uid = $this->createUser('owner');
        global $DB;
        $DB->update('glpi_profiles_users', ['entities_id' => $e, 'is_recursive' => 0], ['users_id' => $uid]);
        $this->loginAs($uid);
        $r = $this->call('GET', '/ERM/Standards', [], ['entities_id' => (string) $e]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertTrue(array_column($r['body'], 'active', 'key')['iso9001']);
        $this->assertSame(403, $this->call('GET', '/ERM/Standards', [], ['entities_id' => (string) $other])['status']);
        $this->assertSame(422, $this->call('GET', '/ERM/Standards', [], ['entities_id' => 'x'])['status']);
        $this->assertSame(422, $this->call('GET', '/ERM/Standards', [], ['colour' => '1'])['status']);
    }

    public function testEntityZeroIsValidForTheSuperAdmin(): void
    {
        $this->activate(0, ['iso37001' => true]);
        $r = $this->call('GET', '/ERM/Standards', [], ['entities_id' => '0']);
        $this->assertSame(200, $r['status']);
        $this->assertTrue(array_column($r['body'], 'active', 'key')['iso37001']);
    }

    public function testListNeedsReadAccessToRisks(): void
    {
        $uid = $this->userWithRights('owner', [\GlpiPlugin\Erm\Rights::RISK => 0]);
        $this->loginAs($uid);
        $this->assertSame(403, $this->call('GET', '/ERM/Standards')['status']);
    }

    // ---- GET /ERM/Standards/{key}/Coverage ----

    public function testCoverageHasTheDocumentedShapeAndCounts(): void
    {
        [$a, $b] = $this->areas;
        $this->activate(0, ['iso9001' => true]);
        $name = '<b>R&D "plan"</b>';
        $open = $this->insertErmRisk(['name' => $name, 'residual_level' => 'high']);
        $closed = $this->insertErmRisk(['status' => 'closed']);
        $this->linkStandardArea($open, 'iso9001', $a);
        $this->linkStandardArea($closed, 'iso9001', $b);
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', '/ERM/Standards/iso9001/Coverage');
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertMatches(Schemas::standardCoverage(), $r['body']);
        $areas = array_column($r['body']['areas'], null, 'key');
        $this->assertSame('at_risk', $areas[$a]['state']);
        $this->assertSame($open, $areas[$a]['risks'][0]['id']);
        $this->assertSame($name, $areas[$a]['risks'][0]['name']);
        $this->assertSame('untreated', $areas[$a]['risks'][0]['state']);
        $this->assertCount(1, $areas[$a]['risks']);
        $this->assertSame(['treated' => 0, 'untreated' => 1, 'pending' => 0], $areas[$a]['counts']);
        $this->assertSame('covered', $areas[$b]['state']);
        $this->assertSame(['uncovered' => count($this->areas) - 2, 'at_risk' => 1, 'covered' => 1], $r['body']['summary']);
    }

    public function testCoverageExposesEvidence(): void
    {
        [$a, $b] = $this->areas;
        $e = $this->entity('ev');
        $this->activate($e, ['iso9001' => true]);
        $closed = $this->insertErmRisk(['status' => 'closed', 'entities_id' => $e]);
        $this->linkStandardArea($closed, 'iso9001', $b);
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', '/ERM/Standards/iso9001/Coverage', [], ['entities_id' => (string) $e]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $areas = array_column($r['body']['areas'], null, 'key');
        $this->assertSame('proven', $areas[$b]['evidence']);
        $this->assertSame([], $areas[$b]['risks'][0]['gaps']);
        $this->assertNull($areas[$a]['evidence']);
        $this->assertSame(['proven' => 1, 'unproven' => 0], $r['body']['evidence_summary']);
    }

    public function testCoverageKeepsSummaryShape(): void
    {
        $this->activate(0, ['iso9001' => true]);
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', '/ERM/Standards/iso9001/Coverage');
        $this->assertSame(['uncovered', 'at_risk', 'covered'], array_keys($r['body']['summary']));
    }

    public function testCoverageSchemaDescribesEvidence(): void
    {
        $schema = Schemas::standardCoverage();
        $this->assertArrayHasKey('evidence_summary', $schema['properties']);
        $this->assertSame(['proven', 'unproven'], array_keys($schema['properties']['evidence_summary']['properties']));
        $area = $schema['properties']['areas']['items']['properties'];
        $this->assertSame(['proven', 'unproven'], $area['evidence']['enum']);
        $this->assertTrue($area['evidence']['nullable']);
        $gaps = $area['risks']['items']['properties']['gaps'];
        $this->assertTrue($gaps['nullable']);
        $this->assertSame(['review', 'work'], $gaps['items']['enum']);
    }

    public function testManagedInGrcStandardHasNoAreas(): void
    {
        $this->activate(0, ['iso27001' => true]);
        $r = $this->call('GET', '/ERM/Standards/iso27001/Coverage');
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertTrue($r['body']['standard']['managed_in_grc']);
        $this->assertSame([], $r['body']['areas']);
        $this->assertMatches(Schemas::standardCoverage(), $r['body']);
    }

    public function testUnknownOrInactiveStandardIsNotFound(): void
    {
        $this->loginAsSuperAdmin();
        foreach (['iso9001', 'nope', 'custom:ghost'] as $key) {
            $r = $this->call('GET', "/ERM/Standards/$key/Coverage");
            $this->assertSame(404, $r['status'], $key);
            $this->assertSame([['not_found', null]], $this->codes($r));
        }
    }

    public function testCoverageNeverCountsRisksTheUserCannotRead(): void
    {
        global $DB;
        $a = $this->areas[0];
        $this->activate(0, ['iso9001' => true]);
        $uid = $this->createUser('owner');
        $own = $this->insertErmRisk(['users_id' => $uid, 'residual_level' => 'high']);
        $foreign = $this->insertErmRisk(['users_id' => $uid + 100000, 'residual_level' => 'high']);
        $this->linkStandardArea($own, 'iso9001', $a);
        $this->linkStandardArea($foreign, 'iso9001', $a);
        $this->loginAs($uid);
        $r = $this->call('GET', '/ERM/Standards/iso9001/Coverage');
        $area = array_column($r['body']['areas'], null, 'key')[$a];
        $this->assertSame([$own], array_column($area['risks'], 'id'));
        $this->assertSame(1, $area['counts']['untreated']);
        $this->assertStringNotContainsString('"id":' . $foreign . ',', json_encode($r['body']));

        $hidden = $this->entity('std-h');
        $mine = $this->entity('std-m');
        $this->activate(0, ['iso9001' => true]);
        $inHidden = $this->insertErmRisk(['entities_id' => $hidden]);
        $this->linkStandardArea($inHidden, 'iso9001', $a);
        $viewer = $this->createUser('manager');
        $DB->update('glpi_profiles_users', ['entities_id' => $mine, 'is_recursive' => 0], ['users_id' => $viewer]);
        $this->loginAs($viewer);
        $r = $this->call('GET', '/ERM/Standards/iso9001/Coverage', [], ['entities_id' => (string) $mine]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertSame([], array_column(array_column($r['body']['areas'], null, 'key')[$a]['risks'], 'id'));
        $this->assertSame(403, $this->call('GET', '/ERM/Standards/iso9001/Coverage', [], ['entities_id' => (string) $hidden])['status']);
    }

    public function testCoverageFilterOnEntityIsValidated(): void
    {
        $e = $this->entity('std-c');
        $this->activate($e, ['iso9001' => true]);
        $r = $this->call('GET', '/ERM/Standards/iso9001/Coverage', [], ['entities_id' => (string) $e]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertSame(422, $this->call('GET', '/ERM/Standards/iso9001/Coverage', [], ['entities_id' => '-1'])['status']);
        $this->assertSame(422, $this->call('GET', '/ERM/Standards/iso9001/Coverage', [], ['level' => 'high'])['status']);
        $this->assertSame(403, $this->call('GET', '/ERM/Standards/iso9001/Coverage', [], ['entities_id' => '99999'])['status']);
    }

    // ---- GET /ERM/Standards/Overview ----

    public function testOverviewRequiresReadRights(): void
    {
        $this->loginAs($this->userWithRights('owner', [\GlpiPlugin\Erm\Rights::RISK => 0]));
        $this->assertSame(403, $this->call('GET', '/ERM/Standards/Overview')['status']);
    }

    public function testOverviewReturnsRowsAndRespectsEntityFilter(): void
    {
        [$a, $b] = $this->areas;
        $e = $this->entity('std-ov');
        $other = $this->entity('std-ox');
        $this->activate($e, ['iso9001' => true]);
        $uid = $this->createUser('owner');
        $this->linkStandardArea($this->insertErmRisk(['entities_id' => $e, 'users_id' => $uid, 'status' => 'closed']), 'iso9001', $a);
        $this->linkStandardArea($this->insertErmRisk(['entities_id' => $e, 'users_id' => $uid, 'status' => 'identified', 'residual_level' => 'high']), 'iso9001', $b);
        global $DB;
        $DB->update('glpi_profiles_users', ['entities_id' => $e, 'is_recursive' => 0], ['users_id' => $uid]);
        $this->loginAs($uid);
        $r = $this->call('GET', '/ERM/Standards/Overview', [], ['entities_id' => (string) $e]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertSame(['standards'], array_keys($r['body']));
        $row = array_column($r['body']['standards'], null, 'key')['iso9001'];
        $this->assertSame('areas', $row['basis']);
        $this->assertSame([1, 1, count($this->areas) - 2, count($this->areas)], [$row['full'], $row['partial'], $row['none'], $row['total']]);
        $this->assertArrayNotHasKey('themes', $row);
        $this->assertSame(403, $this->call('GET', '/ERM/Standards/Overview', [], ['entities_id' => (string) $other])['status']);
        $this->assertSame(422, $this->call('GET', '/ERM/Standards/Overview', [], ['entities_id' => 'x'])['status']);
        $this->assertSame(422, $this->call('GET', '/ERM/Standards/Overview', [], ['colour' => '1'])['status']);
    }

    public function testOverviewOmitsTheGrcStandardWithoutGrcFigures(): void
    {
        $this->activate(0, ['iso9001' => true, 'iso27001' => true]);
        $this->loginAs($this->userWithoutGrcControlRights());
        $r = $this->call('GET', '/ERM/Standards/Overview');
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $keys = array_column($r['body']['standards'], 'key');
        $this->assertNotContains('iso27001', $keys);
        $this->assertContains('iso9001', $keys);
    }

    public function testOverviewMatchesSchemaAndIsNotCapturedByTheStandardKeyRoute(): void
    {
        $this->activate(0, ['iso9001' => true]);
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', '/ERM/Standards/Overview');
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $schema = Schemas::standardsOverview();
        $this->assertNotSame([], $r['body']['standards']);
        foreach ($r['body']['standards'] as $row) {
            $rowSchema = $schema['properties']['standards']['items'];
            if (!isset($row['themes'])) {
                unset($rowSchema['properties']['themes']);
            }
            $this->assertMatches($rowSchema, $row);
        }
        // The real guard against /Standards/{key}/Coverage capturing "Overview" is the 200 body above (a route
        // capture would answer not_found). The 404 below only checks that no such sub-route exists.
        $this->assertSame(404, $this->call('GET', '/ERM/Standards/Overview/Coverage')['status']);
    }

    // ---- /ERM/Risk/{id}/StandardAreas ----

    public function testReadsTheLinksOrphansAndSuggestionsOfARisk(): void
    {
        $a = $this->areas[0];
        $this->activate(0, ['iso9001' => true, 'iso37001' => true]);
        $risk = $this->insertErmRisk();
        $this->linkStandardArea($risk, 'iso9001', $a);
        $this->linkStandardArea($risk, 'iso9001', 'gone_area');
        $this->linkStandardArea($risk, 'iso26000', 'whatever');
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', "/ERM/Risk/$risk/StandardAreas");
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertMatches(Schemas::standardLinks(), $r['body']);
        $this->assertSame($risk, $r['body']['risk_id']);
        $this->assertSame(
            [['iso9001', $a, false, true], ['iso9001', 'gone_area', true, true]],
            array_map(fn($l) => [$l['standard'], $l['area'], $l['orphan'], $l['standard_active']], array_slice($r['body']['links'], 0, 2))
        );
        $this->assertSame(['iso26000', 'whatever', true, false], array_values(array_map(
            fn($l) => [$l['standard'], $l['area'], $l['orphan'], $l['standard_active']],
            [$r['body']['links'][2]]
        ))[0]);
        // Nothing is linked by a suggestion
        $this->assertCount(3, $this->links($risk));
    }

    public function testSuggestionsAreOnlyProposals(): void
    {
        $this->activate(0, ['iso9001' => true, 'iso37001' => true, 'iso37301' => true, 'iso26000' => true]);
        $risk = $this->insertErmRisk();
        $this->loginAsSuperAdmin();
        $before = $this->footprint();
        $r = $this->call('GET', "/ERM/Risk/$risk/StandardAreas");
        $this->assertSame(200, $r['status']);
        $this->assertMatches(Schemas::standardLinks(), $r['body']);
        $this->assertSame($before, $this->footprint());
    }

    public function testLinksOfAnUnreadableOrMissingRiskAreNotFound(): void
    {
        $uid = $this->createUser('owner');
        $foreign = $this->insertErmRisk(['users_id' => $uid + 100000]);
        $this->loginAs($uid);
        foreach ([$foreign, 999999] as $id) {
            $this->assertSame(404, $this->call('GET', "/ERM/Risk/$id/StandardAreas")['status'], (string) $id);
            $put = $this->call('PUT', "/ERM/Risk/$id/StandardAreas", ['links' => [], 'dry_run' => false]);
            $this->assertSame(404, $put['status']);
        }
        $this->assertSame([], $this->links($foreign));
    }

    public function testPutIsASimulationByDefaultAndChangesNothing(): void
    {
        [$a, $b] = $this->areas;
        $this->activate(0, ['iso9001' => true]);
        $risk = $this->insertErmRisk();
        $this->linkStandardArea($risk, 'iso9001', $b);
        $this->loginAsSuperAdmin();
        $before = $this->footprint();
        foreach ([[], ['dry_run' => true]] as $extra) {
            $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => [['standard' => 'iso9001', 'area' => $a]]] + $extra);
            $this->assertSame(200, $r['status'], json_encode($r['body']));
            $this->assertTrue($r['body']['dryRun']);
            $this->assertTrue($r['body']['ok']);
            $this->assertSame(1, $r['body']['saved']);
            $this->assertSame(1, $r['body']['removed']);
            $this->assertMatches(Schemas::standardLinksResult(), $r['body']);
        }
        $this->assertSame($before, $this->footprint());
        $this->assertSame(["iso9001/$b"], $this->links($risk));
    }

    public function testRealRunReplacesTheSetAndIsIdempotent(): void
    {
        [$a, $b, $c] = $this->areas;
        $this->activate(0, ['iso9001' => true]);
        $risk = $this->insertErmRisk();
        $this->linkStandardArea($risk, 'iso9001', $c);
        $this->loginAsSuperAdmin();
        $body = ['links' => [['standard' => 'iso9001', 'area' => $a], ['standard' => 'iso9001', 'area' => $b]], 'dry_run' => false];
        $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", $body);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertFalse($r['body']['dryRun']);
        $this->assertSame([2, 1], [$r['body']['saved'], $r['body']['removed']]);
        $this->assertEqualsCanonicalizing(["iso9001/$a", "iso9001/$b"], $this->links($risk));
        $again = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", $body);
        $this->assertSame([0, 0], [$again['body']['saved'], $again['body']['removed']]);
        $empty = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => [], 'dry_run' => false]);
        $this->assertSame(2, $empty['body']['removed']);
        $this->assertSame([], $this->links($risk));
    }

    public function testErrorsAreStructuredAndNothingIsWritten(): void
    {
        $a = $this->areas[0];
        $this->activate(0, ['iso9001' => true]);
        $risk = $this->insertErmRisk();
        $this->loginAsSuperAdmin();
        $before = $this->footprint();
        $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => [
            ['standard' => 'iso9001', 'area' => 'nope'],
            ['standard' => 'iso37001', 'area' => 'x'],
            ['standard' => 'iso9001', 'area' => $a],
        ], 'dry_run' => false]);
        $this->assertSame(422, $r['status']);
        $this->assertFalse($r['body']['ok']);
        $this->assertMatches(Schemas::standardLinksResult(), $r['body']);
        $this->assertSame(
            [['unknown_area', 'iso9001', 'nope'], ['unknown_area', 'iso37001', 'x']],
            array_map(fn($e) => [$e['code'], $e['standard'], $e['area']], $r['body']['errors'])
        );
        $this->assertSame($before, $this->footprint());

        // A standard that exists but is not active for the entity
        $iso = array_column(StandardsConfig::catalog(0, 'en_GB')['iso37001']['areas'], 'key')[0];
        $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => [['standard' => 'iso37001', 'area' => $iso]], 'dry_run' => false]);
        $this->assertSame(422, $r['status']);
        $this->assertSame([['standard_inactive', 'iso37001', $iso]], array_map(fn($e) => [$e['code'], $e['standard'], $e['area']], $r['body']['errors']));
        $this->assertSame([], $this->links($risk));
    }

    public function testAlreadyLinkedPairsOfAnInactiveStandardAreKept(): void
    {
        $iso = array_column(StandardsConfig::catalog(0, 'en_GB')['iso37001']['areas'], 'key')[0];
        $a = $this->areas[0];
        $this->activate(0, ['iso9001' => true]);
        $risk = $this->insertErmRisk();
        $this->linkStandardArea($risk, 'iso37001', $iso);
        $this->loginAsSuperAdmin();
        $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => [
            ['standard' => 'iso37001', 'area' => $iso], ['standard' => 'iso9001', 'area' => $a],
        ], 'dry_run' => false]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertEqualsCanonicalizing(["iso37001/$iso", "iso9001/$a"], $this->links($risk));
    }

    public function testPutNeedsTheRightToUpdateTheRisk(): void
    {
        $a = $this->areas[0];
        $this->activate(0, ['iso9001' => true]);
        $risk = $this->insertErmRisk();
        // Read only: sees every risk, cannot change them
        $this->loginAs($this->createUser('audit'));
        $before = $this->footprint();
        foreach ([true, false] as $dry) {
            $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => [['standard' => 'iso9001', 'area' => $a]], 'dry_run' => $dry]);
            $this->assertSame(403, $r['status'], json_encode($r['body']));
            $this->assertSame('not_allowed', $r['body']['errors'][0]['code']);
            $this->assertMatches(Schemas::standardLinksResult(), $r['body']);
        }
        $this->assertSame($before, $this->footprint());
        // Another person's risk: owner profile reads only its own
        $uid = $this->createUser('owner');
        $own = $this->insertErmRisk(['users_id' => $uid]);
        $this->loginAs($uid);
        $r = $this->call('PUT', "/ERM/Risk/$own/StandardAreas", ['links' => [['standard' => 'iso9001', 'area' => $a]], 'dry_run' => false]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
    }

    public function testOrphanLinksAreKeptWhenSentBackAndListedWhenLeftOut(): void
    {
        $a = $this->areas[0];
        $this->activate(0, ['iso9001' => true]);
        $risk = $this->insertErmRisk();
        $this->linkStandardArea($risk, 'iso9001', 'gone_area');
        $this->linkStandardArea($risk, 'iso9001', $a);
        $this->loginAsSuperAdmin();
        $echo = ['links' => [['standard' => 'iso9001', 'area' => 'gone_area'], ['standard' => 'iso9001', 'area' => $a]], 'dry_run' => false];
        $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", $echo);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertSame([0, 0, []], [$r['body']['saved'], $r['body']['removed'], $r['body']['removedLinks']]);
        $this->assertCount(2, $this->links($risk));
        $this->assertMatches(Schemas::standardLinksResult(), $r['body']);

        // Leaving it out removes it, and says so
        $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => [['standard' => 'iso9001', 'area' => $a]], 'dry_run' => false]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertSame(1, $r['body']['removed']);
        $this->assertSame([['standard' => 'iso9001', 'area' => 'gone_area']], $r['body']['removedLinks']);
        $this->assertMatches(Schemas::standardLinksResult(), $r['body']);
        $this->assertSame(["iso9001/$a"], $this->links($risk));

        // A NEW unknown area is still refused
        $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => [['standard' => 'iso9001', 'area' => 'gone_area']], 'dry_run' => false]);
        $this->assertSame(422, $r['status']);
        $this->assertSame('unknown_area', $r['body']['errors'][0]['code']);
        $this->assertSame([], $r['body']['removedLinks']);
        $this->assertSame(["iso9001/$a"], $this->links($risk));
    }

    public function testASimulationListsWhatWouldBeRemoved(): void
    {
        $this->activate(0, ['iso9001' => true]);
        $risk = $this->insertErmRisk();
        $this->linkStandardArea($risk, 'iso9001', 'gone_area');
        $this->loginAsSuperAdmin();
        $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => []]);
        $this->assertSame([['standard' => 'iso9001', 'area' => 'gone_area']], $r['body']['removedLinks']);
        $this->assertSame(['iso9001/gone_area'], $this->links($risk));
    }

    public function testNoReadRightGivesNoCoverageNorLinks(): void
    {
        $this->activate(0, ['iso9001' => true]);
        $risk = $this->insertErmRisk();
        $uid = $this->userWithRights('owner', [\GlpiPlugin\Erm\Rights::RISK => 0]);
        $this->loginAs($uid);
        $this->assertSame(403, $this->call('GET', '/ERM/Standards/iso9001/Coverage')['status']);
        $this->assertSame(403, $this->call('GET', "/ERM/Risk/$risk/StandardAreas")['status']);
        $this->assertSame(403, $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => []])['status']);
    }

    public function testACustomStandardOfASiblingEntityNeverAppears(): void
    {
        $one = $this->entity('std-one');
        $two = $this->entity('std-two');
        $this->loginAsSuperAdmin();
        $saved = StandardsConfig::saveCustomStandard($one, ['key' => 'ohs', 'name' => 'Own OHS', 'areas' => [['key' => 'falls', 'name' => 'Falls', 'summary' => 'Falls from height.']]]);
        $this->assertSame([], $saved['errors']);
        StandardsConfig::resetCache();
        $this->assertSame([], StandardsConfig::setActive($one, ['custom:ohs' => true])['errors']);
        StandardsConfig::resetCache();
        $list = fn(int $e) => array_column($this->call('GET', '/ERM/Standards', [], ['entities_id' => (string) $e])['body'], 'key');
        $this->assertContains('custom:ohs', $list($one));
        $this->assertNotContains('custom:ohs', $list($two));
        $this->assertSame(404, $this->call('GET', '/ERM/Standards/custom:ohs/Coverage', [], ['entities_id' => (string) $two])['status']);
        $keys = array_column($this->call('GET', "/ERM/Entity/$two/Standards")['body']['standards'], 'key');
        $this->assertNotContains('custom:ohs', $keys);
        $this->assertSame(422, $this->call('PUT', "/ERM/Entity/$two/Standards", ['standards' => ['custom:ohs' => true]])['status']);
    }

    #[DataProvider('doubtfulFlags')]
    public function testADoubtfulFlagNeverWrites(mixed $flag): void
    {
        $a = $this->areas[0];
        $this->activate(0, ['iso9001' => true]);
        $risk = $this->insertErmRisk();
        $this->loginAsSuperAdmin();
        $before = $this->footprint();
        $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['links' => [['standard' => 'iso9001', 'area' => $a]], 'dry_run' => $flag]);
        $this->assertSame(422, $r['status'], json_encode($r['body']));
        $this->assertSame([['invalid_value', 'dry_run']], $this->codes($r));
        $this->assertTrue($r['body']['dryRun']);
        $this->assertSame($before, $this->footprint());
        $this->assertSame([], $this->links($risk));
    }

    public static function doubtfulFlags(): array
    {
        return [[null], [''], [[]], [['x']], ['maybe'], [2]];
    }

    public function testMalformedBodiesAreRejected(): void
    {
        $this->activate(0, ['iso9001' => true]);
        $risk = $this->insertErmRisk();
        $this->loginAsSuperAdmin();
        $bad = [
            [['links' => 'iso9001'], [['invalid_value', 'links']]],
            [['links' => [['standard' => 'iso9001']]], [['invalid_value', 'links.0']]],
            [['links' => [['standard' => 1, 'area' => 'x']]], [['invalid_value', 'links.0']]],
            [['links' => [['standard' => 'iso9001', 'area' => 'x', 'more' => 1]]], [['invalid_value', 'links.0']]],
            [['colour' => 1], [['unknown_field', 'colour']]],
        ];
        foreach ($bad as [$body, $codes]) {
            $r = $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", $body + ['dry_run' => false]);
            $this->assertSame(422, $r['status'], json_encode($body));
            $this->assertSame($codes, $this->codes($r), json_encode($body));
        }
        $this->assertSame(422, $this->call('PUT', "/ERM/Risk/$risk/StandardAreas", ['dry_run' => false])['status'], 'links is required');
        $this->assertSame([], $this->links($risk));
    }

    // ---- /ERM/Entity/{id}/Standards ----

    public function testActivationShowsExplicitEffectiveAndSource(): void
    {
        $parent = $this->entity('std-p');
        $child = $this->entity('std-c', $parent);
        $this->activate($parent, ['iso9001' => true, 'iso37001' => true]);
        $this->activate($child, ['iso37001' => false]);
        $this->loginAs($this->createUser('manager'));
        $r = $this->call('GET', "/ERM/Entity/$child/Standards");
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertMatches(Schemas::standardActivation(), $r['body']);
        $this->assertSame($child, $r['body']['entity']['id']);
        $by = array_column($r['body']['standards'], null, 'key');
        $this->assertSame([null, true, $parent], [$by['iso9001']['explicit'], $by['iso9001']['effective'], $by['iso9001']['source_entity']]);
        $this->assertSame([false, false, $child], [$by['iso37001']['explicit'], $by['iso37001']['effective'], $by['iso37001']['source_entity']]);
        $this->assertSame([null, false, null], [$by['iso26000']['explicit'], $by['iso26000']['effective'], $by['iso26000']['source_entity']]);
    }

    public function testActivationPutWritesInheritsAndIsReflectedInGet(): void
    {
        $parent = $this->entity('std-p');
        $child = $this->entity('std-c', $parent);
        $this->activate($parent, ['iso9001' => true]);
        $this->loginAs($this->createUser('manager'));
        // Simulation first
        $before = $this->footprint();
        $r = $this->call('PUT', "/ERM/Entity/$child/Standards", ['standards' => ['iso9001' => false], 'dry_run' => true]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertTrue($r['body']['dryRun']);
        $this->assertSame($before, $this->footprint());

        $r = $this->call('PUT', "/ERM/Entity/$child/Standards", ['standards' => ['iso9001' => false, 'iso26000' => true]]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $this->assertTrue($r['body']['ok']);
        $by = array_column($this->call('GET', "/ERM/Entity/$child/Standards")['body']['standards'], null, 'key');
        $this->assertFalse($by['iso9001']['effective']);
        $this->assertTrue($by['iso26000']['effective']);

        $r = $this->call('PUT', "/ERM/Entity/$child/Standards", ['standards' => ['iso9001' => null]]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $by = array_column($this->call('GET', "/ERM/Entity/$child/Standards")['body']['standards'], null, 'key');
        $this->assertSame([null, true, $parent], [$by['iso9001']['explicit'], $by['iso9001']['effective'], $by['iso9001']['source_entity']]);
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_standardsactive', ['entities_id' => $child]));
    }

    public function testActivationErrorsAreStructuredAndNothingChanges(): void
    {
        $e = $this->entity('std-e');
        $this->loginAs($this->createUser('manager'));
        $before = $this->footprint();
        $r = $this->call('PUT', "/ERM/Entity/$e/Standards", ['standards' => ['iso9001' => true, 'nope' => true]]);
        $this->assertSame(422, $r['status']);
        $this->assertSame([['unknown_key', 'standards.nope']], $this->codes($r));
        $bad = [
            [['standards' => ['iso9001' => 'yes']], [['invalid_value', 'standards.iso9001']]],
            [['standards' => ['iso9001' => 1]], [['invalid_value', 'standards.iso9001']]],
            [['standards' => ['iso9001']], [['invalid_value', 'standards']]],
            [['standards' => 'iso9001'], [['invalid_value', 'standards']]],
            [['colour' => 1], [['unknown_field', 'colour']]],
        ];
        foreach ($bad as [$body, $codes]) {
            $r = $this->call('PUT', "/ERM/Entity/$e/Standards", $body);
            $this->assertSame(422, $r['status'], json_encode($body));
            $this->assertSame($codes, $this->codes($r), json_encode($body));
        }
        $this->assertSame(422, $this->call('PUT', "/ERM/Entity/$e/Standards", [])['status']);
        $this->assertSame($before, $this->footprint());
    }

    #[DataProvider('doubtfulFlags')]
    public function testActivationDoubtfulFlagsNeverWrite(mixed $flag): void
    {
        $e = $this->entity('std-e');
        $this->loginAs($this->createUser('manager'));
        $before = $this->footprint();
        $r = $this->call('PUT', "/ERM/Entity/$e/Standards", ['standards' => ['iso9001' => true], 'dry_run' => $flag]);
        $this->assertSame(422, $r['status'], json_encode($r['body']));
        $this->assertSame([['invalid_value', 'dry_run']], $this->codes($r));
        $this->assertSame($before, $this->footprint());
    }

    public function testActivationFollowsTheConfigurationRight(): void
    {
        $e = $this->entity('std-e');
        $this->loginAs($this->createUser('owner'));
        $this->assertSame(403, $this->call('GET', "/ERM/Entity/$e/Standards")['status']);
        $this->assertSame(403, $this->call('PUT', "/ERM/Entity/$e/Standards", ['standards' => ['iso9001' => true]])['status']);
        // Read only on the configuration: may read, not change, not even simulate
        $this->loginAs($this->createUser('audit'));
        $this->assertSame(200, $this->call('GET', "/ERM/Entity/$e/Standards")['status']);
        $r = $this->call('PUT', "/ERM/Entity/$e/Standards", ['standards' => ['iso9001' => true], 'dry_run' => true]);
        $this->assertSame(403, $r['status']);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_standardsactive', ['entities_id' => $e]));
        $this->assertSame(403, $this->call('GET', '/ERM/Entity/999999/Standards')['status']);
    }

    public function testNoEntityOutOfReachCanBeConfigured(): void
    {
        global $DB;
        $mine = $this->entity('std-m');
        $other = $this->entity('std-o');
        $uid = $this->createUser('manager');
        $DB->update('glpi_profiles_users', ['entities_id' => $mine, 'is_recursive' => 0], ['users_id' => $uid]);
        $this->loginAs($uid);
        $this->assertSame(200, $this->call('GET', "/ERM/Entity/$mine/Standards")['status']);
        $this->assertSame(403, $this->call('GET', "/ERM/Entity/$other/Standards")['status']);
        $this->assertSame(403, $this->call('PUT', "/ERM/Entity/$other/Standards", ['standards' => ['iso9001' => true]])['status']);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_standardsactive', ['entities_id' => $other]));
    }
}
