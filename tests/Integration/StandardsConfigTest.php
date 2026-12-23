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

use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\StandardsConfig;

/** Standards catalogue data access: catalogue, activation with inheritance, custom standards and risk links. */
final class StandardsConfigTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        StandardsConfig::resetCache();
        EntityConfig::resetCache();
    }

    private function entity(string $name, int $parent): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => $name . bin2hex(random_bytes(3)), 'entities_id' => $parent]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    private function risk(int $entity = 0, array $o = []): int
    {
        global $DB;
        $DB->insert('glpi_plugin_erm_risks', $o + [
            'name' => 'std-' . bin2hex(random_bytes(3)), 'entities_id' => $entity, 'is_deleted' => 0,
            'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => 0, 'status' => 'identified',
            'residual_level' => 'medium', 'inherent_level' => 'medium',
        ]);
        return (int) $DB->insertId();
    }

    /** @return array{key:string, name:string, areas:list<array<string,mixed>>} */
    private function custom(string $key = 'custom:ohs', array $o = []): array
    {
        return $o + ['key' => $key, 'name' => 'Occupational safety', 'comment' => '', 'areas' => [
            ['key' => 'falls', 'name' => 'Falls', 'summary' => 'Work at height.', 'suggest_categories' => ['operational']],
            ['key' => 'chemicals', 'name' => 'Chemicals', 'summary' => 'Hazardous substances.', 'suggest_categories' => []],
        ]];
    }

    private function firstShippedArea(string $standard = 'iso9001'): string
    {
        return StandardsConfig::catalog(0, 'en_GB')[$standard]['areas'][0]['key'];
    }

    // ---- catalogue ----

    public function testCatalogHasShippedStandardsWithLanguageAndNoCustom(): void
    {
        $en = StandardsConfig::catalog(0, 'en_GB');
        $es = StandardsConfig::catalog(0, 'es_AR');
        foreach (['iso9001', 'iso37001', 'iso37301', 'iso26000', 'iso27001'] as $key) {
            $this->assertArrayHasKey($key, $en);
            $this->assertFalse($en[$key]['custom']);
        }
        $this->assertTrue($en['iso27001']['managed_in_grc']);
        $this->assertSame([], $en['iso27001']['areas']);
        $this->assertNotSame($en['iso9001']['title'], $es['iso9001']['title']);
        $this->assertSame(array_column($en['iso9001']['areas'], 'key'), array_column($es['iso9001']['areas'], 'key'));
    }

    public function testCustomStandardIsInheritedDownwardsButNotUpwardsOrSideways(): void
    {
        $parent = $this->entity('p', 0);
        $child = $this->entity('c', $parent);
        $sibling = $this->entity('s', 0);
        $this->assertSame(['saved' => 1, 'errors' => []], StandardsConfig::saveCustomStandard($parent, $this->custom()));
        $cat = StandardsConfig::catalog($child, 'en_GB');
        $this->assertArrayHasKey('custom:ohs', $cat);
        $this->assertTrue($cat['custom:ohs']['custom']);
        $this->assertSame(['falls', 'chemicals'], array_column($cat['custom:ohs']['areas'], 'key'));
        $this->assertSame(['operational'], $cat['custom:ohs']['areas'][0]['suggest_categories']);
        $this->assertArrayNotHasKey('custom:ohs', StandardsConfig::catalog($sibling, 'en_GB'));
        $this->assertArrayNotHasKey('custom:ohs', StandardsConfig::catalog(0, 'en_GB'));
    }

    public function testNonRecursiveCustomStandardIsNotInherited(): void
    {
        $parent = $this->entity('p', 0);
        $child = $this->entity('c', $parent);
        $res = StandardsConfig::saveCustomStandard($parent, $this->custom('custom:local', ['is_recursive' => 0]));
        $this->assertSame([], $res['errors']);
        $this->assertArrayHasKey('custom:local', StandardsConfig::catalog($parent, 'en_GB'));
        $this->assertArrayNotHasKey('custom:local', StandardsConfig::catalog($child, 'en_GB'));
    }

    // ---- activation ----

    public function testInactiveByDefaultAndChildInheritsParent(): void
    {
        $parent = $this->entity('p', 0);
        $child = $this->entity('c', $parent);
        $this->assertSame([], StandardsConfig::activeKeys($child));
        $this->assertSame(['saved' => 1, 'errors' => []], StandardsConfig::setActive($parent, ['iso9001' => true]));
        $this->assertSame(['iso9001'], StandardsConfig::activeKeys($parent));
        $this->assertSame(['iso9001'], StandardsConfig::activeKeys($child));
        $this->assertSame([], StandardsConfig::activeKeys(0));
    }

    public function testChildCanDeactivateAndReactivateByInheriting(): void
    {
        $parent = $this->entity('p', 0);
        $child = $this->entity('c', $parent);
        StandardsConfig::setActive($parent, ['iso9001' => true, 'iso37001' => true]);
        $this->assertSame(['saved' => 1, 'errors' => []], StandardsConfig::setActive($child, ['iso9001' => false]));
        $this->assertSame(['iso37001'], StandardsConfig::activeKeys($child));
        $this->assertSame(['iso9001', 'iso37001'], StandardsConfig::activeKeys($parent));
        // null removes the explicit row: back to the parent's value
        $this->assertSame(['saved' => 1, 'errors' => []], StandardsConfig::setActive($child, ['iso9001' => null]));
        $this->assertEqualsCanonicalizing(['iso9001', 'iso37001'], StandardsConfig::activeKeys($child));
        // Same value again changes nothing
        $this->assertSame(['saved' => 0, 'errors' => []], StandardsConfig::setActive($parent, ['iso9001' => true]));
    }

    public function testSetActiveRejectsUnknownKeyAtomically(): void
    {
        $this->loginAsSuperAdmin();
        $res = StandardsConfig::setActive(0, ['iso9001' => true, 'nope' => true, 'custom:ghost' => true]);
        $this->assertSame(0, $res['saved']);
        $this->assertSame([['code' => 'unknown_key', 'key' => 'nope'], ['code' => 'unknown_key', 'key' => 'custom:ghost']], $res['errors']);
        $this->assertSame([], StandardsConfig::activeKeys(0));
    }

    public function testSetActiveNeedsConfigurationRight(): void
    {
        $this->loginAs($this->createUser('audit'));
        $res = StandardsConfig::setActive(0, ['iso9001' => true]);
        $this->assertSame(['saved' => 0, 'errors' => [['code' => 'not_allowed', 'key' => null]]], $res);
        $this->loginAs($this->createUser('manager'));
        $this->assertSame(1, StandardsConfig::setActive(0, ['iso9001' => true])['saved']);
    }

    public function testSetActiveWritesEntityHistory(): void
    {
        $this->loginAsSuperAdmin();
        $before = countElementsInTable('glpi_logs', ['itemtype' => \Entity::class, 'items_id' => 0]);
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $this->assertSame($before + 1, countElementsInTable('glpi_logs', ['itemtype' => \Entity::class, 'items_id' => 0]));
    }

    public function testCustomStandardCanBeActivated(): void
    {
        $e = $this->entity('e', 0);
        StandardsConfig::saveCustomStandard($e, $this->custom());
        $this->assertSame(1, StandardsConfig::setActive($e, ['custom:ohs' => true])['saved']);
        $this->assertSame(['custom:ohs'], StandardsConfig::activeKeys($e));
    }

    // ---- custom standards ----

    public function testSaveCustomStandardValidation(): void
    {
        $e = $this->entity('e', 0);
        $codes = static fn(array $res): array => array_column($res['errors'], 'code');
        $this->assertSame(['invalid_key'], $codes(StandardsConfig::saveCustomStandard($e, $this->custom('Bad Key!'))));
        $this->assertSame(['name_required'], $codes(StandardsConfig::saveCustomStandard($e, $this->custom('custom:x1', ['name' => ' ']))));
        $areas = [['key' => 'a1', 'name' => '', 'summary' => 's'], ['key' => 'a1', 'name' => 'n', 'summary' => str_repeat('x', 281)],
            ['key' => 'Bad Key', 'name' => 'n', 'summary' => 's'], ['key' => 'a2', 'name' => 'n', 'summary' => 's', 'suggest_categories' => 'operational']];
        $res = StandardsConfig::saveCustomStandard($e, $this->custom('custom:x2', ['areas' => $areas]));
        $this->assertSame(['area_name_required', 'area_duplicate_key', 'area_summary_too_long', 'area_invalid_key', 'area_invalid_categories'], $codes($res));
        $this->assertSame(0, $res['saved']);
        $many = array_map(static fn(int $i): array => ['key' => 'a' . $i, 'name' => 'n', 'summary' => 's'], range(1, 41));
        $this->assertSame(['too_many_areas'], $codes(StandardsConfig::saveCustomStandard($e, $this->custom('custom:x3', ['areas' => $many]))));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_standards', ['entities_id' => $e]), 'nothing saved on errors');
    }

    public function testSaveCustomStandardNeedsConfigurationRight(): void
    {
        $this->loginAs($this->createUser('audit'));
        $res = StandardsConfig::saveCustomStandard(0, $this->custom());
        $this->assertSame([['code' => 'not_allowed', 'key' => null]], $res['errors']);
    }

    public function testKeyIsUniquePerEntityTree(): void
    {
        $parent = $this->entity('p', 0);
        $child = $this->entity('c', $parent);
        $other = $this->entity('o', 0);
        $this->assertSame(1, StandardsConfig::saveCustomStandard($parent, $this->custom())['saved']);
        // Same key in a descendant and in an ancestor of an existing one is refused, in another tree it is allowed
        $this->assertSame([['code' => 'key_taken', 'key' => 'custom:ohs']], StandardsConfig::saveCustomStandard($child, $this->custom())['errors']);
        $this->assertSame(1, StandardsConfig::saveCustomStandard($other, $this->custom())['saved']);
        $this->assertSame(1, StandardsConfig::saveCustomStandard($child, $this->custom('custom:only-child'))['saved']);
        $this->assertSame([['code' => 'key_taken', 'key' => 'custom:only-child']], StandardsConfig::saveCustomStandard($parent, $this->custom('custom:only-child'))['errors'], 'descendant already has it');
    }

    public function testKeyWithoutPrefixGetsIt(): void
    {
        $e = $this->entity('e', 0);
        $this->assertSame(1, StandardsConfig::saveCustomStandard($e, $this->custom('ohs2'))['saved']);
        $this->assertArrayHasKey('custom:ohs2', StandardsConfig::catalog($e, 'en_GB'));
    }

    public function testUpdateReplacesAreasAndRefusesToDropLinkedOnes(): void
    {
        global $DB;
        $e = $this->entity('e', 0);
        StandardsConfig::saveCustomStandard($e, $this->custom());
        StandardsConfig::setActive($e, ['custom:ohs' => true]);
        $risk = $this->risk($e);
        $this->loginAsSuperAdmin();
        $this->assertSame(2, StandardsConfig::linkAreas($risk, [['custom:ohs', 'falls'], ['custom:ohs', 'chemicals']])['saved']);
        $upd = $this->custom('custom:ohs', ['name' => 'Renamed', 'areas' => [['key' => 'falls', 'name' => 'Falls 2', 'summary' => 's']]]);
        $refused = StandardsConfig::saveCustomStandard($e, $upd);
        $this->assertSame(0, $refused['saved']);
        $this->assertSame(['area_has_links'], array_column($refused['errors'], 'code'));
        $this->assertSame(2, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $risk]), 'nothing lost');
        $DB->delete('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $risk, 'area_key' => 'chemicals']);
        $this->assertSame(['saved' => 1, 'errors' => []], StandardsConfig::saveCustomStandard($e, $upd));
        $cat = StandardsConfig::catalog($e, 'en_GB')['custom:ohs'];
        $this->assertSame('Renamed', $cat['title']);
        $this->assertSame(['Falls 2'], array_column($cat['areas'], 'name'));
        $this->assertSame([['standard_key' => 'custom:ohs', 'area_key' => 'falls']], array_values(array_map(
            static fn(array $r): array => ['standard_key' => $r['standard_key'], 'area_key' => $r['area_key']],
            iterator_to_array($DB->request(['FROM' => 'glpi_plugin_erm_risks_standardareas', 'WHERE' => ['plugin_erm_risks_id' => $risk]]))
        )));
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_standards', ['entities_id' => $e]), 'updated in place');
    }

    public function testDeleteCustomStandardCleansEverything(): void
    {
        global $DB;
        $parent = $this->entity('p', 0);
        $child = $this->entity('c', $parent);
        StandardsConfig::saveCustomStandard($parent, $this->custom());
        $standardId = (int) $DB->request(['SELECT' => 'id', 'FROM' => 'glpi_plugin_erm_standards', 'WHERE' => ['skey' => 'custom:ohs', 'entities_id' => $parent]])->current()['id'];
        StandardsConfig::setActive($parent, ['custom:ohs' => true]);
        StandardsConfig::setActive($child, ['custom:ohs' => false]);
        $risk = $this->risk($child);
        $keep = $this->risk($child);
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive($child, ['custom:ohs' => true]);
        $this->assertSame(1, StandardsConfig::linkAreas($risk, [['custom:ohs', 'falls']])['saved']);
        $firstShipped = $this->firstShippedArea();
        StandardsConfig::setActive($child, ['iso9001' => true]);
        $this->assertSame(1, StandardsConfig::linkAreas($keep, [['iso9001', $firstShipped]])['saved']);

        $this->assertSame(['deleted' => 1, 'errors' => []], StandardsConfig::deleteCustomStandard($parent, 'custom:ohs'));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_standards', ['skey' => 'custom:ohs', 'entities_id' => $parent]), 'no custom standard left');
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_standardareas', ['plugin_erm_standards_id' => $standardId]));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_standardsactive', ['standard_key' => 'custom:ohs']));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['standard_key' => 'custom:ohs']));
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['standard_key' => 'iso9001']), 'other links stay');
        $this->assertSame(['iso9001'], StandardsConfig::activeKeys($child));
        $this->assertSame([['code' => 'unknown_key', 'key' => 'custom:ohs']], StandardsConfig::deleteCustomStandard($parent, 'custom:ohs')['errors']);
    }

    public function testDeleteCustomStandardRules(): void
    {
        $parent = $this->entity('p', 0);
        $child = $this->entity('c', $parent);
        StandardsConfig::saveCustomStandard($parent, $this->custom());
        $this->assertSame([['code' => 'unknown_key', 'key' => 'custom:ohs']], StandardsConfig::deleteCustomStandard($child, 'custom:ohs')['errors'], 'only where it is defined');
        $this->loginAs($this->createUser('audit'));
        $this->assertSame([['code' => 'not_allowed', 'key' => null]], StandardsConfig::deleteCustomStandard($parent, 'custom:ohs')['errors']);
    }

    // ---- links ----

    /** A profile that can read risks and accept them, but not edit the assessment, must not change the links. */
    public function testAcceptanceOnlyProfileCannotChangeLinks(): void
    {
        global $DB;
        $risk = $this->risk(0);
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $area = $this->firstShippedArea();
        $uid = $this->createUser('audit');
        $DB->update('glpi_profilerights', ['rights' => READ], ['profiles_id' => $this->roleProfile('audit'), 'name' => 'plugin_erm']);
        $DB->update('glpi_profilerights', ['rights' => UPDATE], ['profiles_id' => $this->roleProfile('audit'), 'name' => Rights::ACCEPT]);
        $this->loginAs($uid);
        $item = new \GlpiPlugin\Erm\Risk();
        $item->getFromDB($risk);
        $this->assertTrue($item->canUpdateItem(), 'it may update the acceptance decision');
        $this->assertFalse(StandardsConfig::canEditLinks($item));
        $this->assertSame(['saved' => 0, 'removed' => 0, 'errors' => [['code' => 'not_allowed', 'key' => null]]], StandardsConfig::linkAreas($risk, [['iso9001', $area]]));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $risk]));
    }

    public function testLinkAreasRequiresActiveStandardAndKnownArea(): void
    {
        $risk = $this->risk(0);
        $this->loginAsSuperAdmin();
        $area = $this->firstShippedArea();
        $this->assertSame([['code' => 'standard_inactive', 'key' => 'iso9001/' . $area]], StandardsConfig::linkAreas($risk, [['iso9001', $area]])['errors']);
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $res = StandardsConfig::linkAreas($risk, [['iso9001', 'no_such_area'], ['nope', 'x'], ['iso9001', $area]]);
        $this->assertSame(0, $res['saved']);
        $this->assertSame([['code' => 'unknown_area', 'key' => 'iso9001/no_such_area'], ['code' => 'unknown_area', 'key' => 'nope/x']], $res['errors']);
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $risk]), 'rejected as a whole');
        $this->assertSame(['saved' => 1, 'removed' => 0, 'errors' => []], StandardsConfig::linkAreas($risk, [['iso9001', $area]]));
    }

    public function testLinkAreasIsIdempotentAndReplaces(): void
    {
        $risk = $this->risk(0);
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive(0, ['iso9001' => true, 'iso37001' => true]);
        $a = $this->firstShippedArea('iso9001');
        $b = $this->firstShippedArea('iso37001');
        $this->assertSame(['saved' => 2, 'removed' => 0, 'errors' => []], StandardsConfig::linkAreas($risk, [['iso9001', $a], ['iso37001', $b], ['iso9001', $a]]));
        $this->assertSame(['saved' => 0, 'removed' => 0, 'errors' => []], StandardsConfig::linkAreas($risk, [['iso9001', $a], ['iso37001', $b]]));
        $this->assertSame(['saved' => 0, 'removed' => 1, 'errors' => []], StandardsConfig::linkAreas($risk, [['iso9001', $a]]));
        $this->assertSame(['saved' => 0, 'removed' => 1, 'errors' => []], StandardsConfig::linkAreas($risk, []));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $risk]));
    }

    public function testDryRunValidatesAndChangesNothing(): void
    {
        $risk = $this->risk(0);
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $a = $this->firstShippedArea();
        $before = countElementsInTable('glpi_logs', ['itemtype' => \GlpiPlugin\Erm\Risk::class, 'items_id' => $risk]);
        $this->assertSame(['saved' => 1, 'removed' => 0, 'errors' => []], StandardsConfig::linkAreas($risk, [['iso9001', $a]], true));
        $this->assertSame(0, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $risk]));
        $this->assertSame('unknown_area', StandardsConfig::linkAreas($risk, [['iso9001', 'zzz']], true)['errors'][0]['code']);
        StandardsConfig::linkAreas($risk, [['iso9001', $a]]);
        $this->assertSame(['saved' => 0, 'removed' => 1, 'errors' => []], StandardsConfig::linkAreas($risk, [], true));
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $risk]));
        $this->assertSame($before + 1, countElementsInTable('glpi_logs', ['itemtype' => \GlpiPlugin\Erm\Risk::class, 'items_id' => $risk]), 'only the real change is logged');
    }

    public function testLinkAreasRights(): void
    {
        $risk = $this->risk(0);
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $a = $this->firstShippedArea();
        $this->loginAs($this->createUser('audit'));
        $this->assertSame([['code' => 'not_allowed', 'key' => null]], StandardsConfig::linkAreas($risk, [['iso9001', $a]])['errors']);
        $this->loginAs($this->createUser('owner'));
        $this->assertSame([['code' => 'not_allowed', 'key' => null]], StandardsConfig::linkAreas($risk, [['iso9001', $a]])['errors'], 'not an own risk');
        $this->loginAs($this->createUser('manager'));
        $this->assertSame(1, StandardsConfig::linkAreas($risk, [['iso9001', $a]])['saved']);
        $this->assertSame([['code' => 'not_allowed', 'key' => null]], StandardsConfig::linkAreas(999999, [['iso9001', $a]])['errors'], 'missing risk');
    }

    public function testRiskInEntityWithoutTheStandardActiveIsRefused(): void
    {
        $withIt = $this->entity('a', 0);
        $without = $this->entity('b', 0);
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive($withIt, ['iso9001' => true]);
        $a = $this->firstShippedArea();
        $this->assertSame('standard_inactive', StandardsConfig::linkAreas($this->risk($without), [['iso9001', $a]])['errors'][0]['code']);
        $this->assertSame(1, StandardsConfig::linkAreas($this->risk($withIt), [['iso9001', $a]])['saved']);
    }

    /** @return array{0:int,1:int} entity, risk of a tree with the custom key active and linked */
    private function customTree(string $name): array
    {
        $parent = $this->entity($name, 0);
        $child = $this->entity($name . 'c', $parent);
        StandardsConfig::saveCustomStandard($parent, $this->custom());
        StandardsConfig::setActive($parent, ['custom:ohs' => true]);
        StandardsConfig::setActive($child, ['custom:ohs' => true]);
        $risk = $this->risk($child);
        $this->loginAsSuperAdmin();
        $this->assertSame(1, StandardsConfig::linkAreas($risk, [['custom:ohs', 'falls']])['saved']);
        return [$parent, $risk];
    }

    private function rowsOf(string $table, array $where): int
    {
        return countElementsInTable($table, $where);
    }

    public function testDeletingACustomStandardLeavesTheSameKeyOfASiblingTreeUntouched(): void
    {
        [$a, $riskA] = $this->customTree('a');
        [$b, $riskB] = $this->customTree('b');
        $this->assertSame(1, StandardsConfig::deleteCustomStandard($a, 'custom:ohs')['deleted']);
        $this->assertSame(0, $this->rowsOf('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskA]));
        $this->assertSame(1, $this->rowsOf('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskB]), 'sibling link kept');
        $this->assertSame(1, $this->rowsOf('glpi_plugin_erm_standardsactive', ['entities_id' => $b, 'standard_key' => 'custom:ohs']), 'sibling activation kept');
        $this->assertSame(1, $this->rowsOf('glpi_plugin_erm_standards', ['entities_id' => $b, 'skey' => 'custom:ohs']));
    }

    public function testRemovingAnAreaOfOneTreeLeavesTheSiblingTreeLinksUntouched(): void
    {
        [$a, $riskA] = $this->customTree('a');
        [$b, $riskB] = $this->customTree('b');
        $res = StandardsConfig::saveCustomStandard($a, $this->custom('custom:ohs', ['areas' => [['key' => 'chemicals', 'name' => 'Chemicals', 'summary' => 's']]]));
        $this->assertSame(['area_has_links'], array_column($res['errors'], 'code'), 'only the links of this tree count and block the removal');
        $this->assertSame(1, $this->rowsOf('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskA]));
        $res = StandardsConfig::saveCustomStandard($a, $this->custom('custom:ohs', ['areas' => [['key' => 'falls', 'name' => 'Falls', 'summary' => 's']]]));
        $this->assertSame([], $res['errors'], 'the unlinked area goes');
        $this->assertSame(1, $this->rowsOf('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $riskB, 'area_key' => 'falls']));
    }

    public function testExistingLinksOfADeactivatedStandardCanBeEchoedButNotAdded(): void
    {
        $risk = $this->risk(0);
        $this->loginAsSuperAdmin();
        StandardsConfig::setActive(0, ['iso9001' => true]);
        $areas = array_column(StandardsConfig::catalog(0, 'en_GB')['iso9001']['areas'], 'key');
        $this->assertSame(1, StandardsConfig::linkAreas($risk, [['iso9001', $areas[0]]])['saved']);
        StandardsConfig::setActive(0, ['iso9001' => false]);
        $this->assertSame(['saved' => 0, 'removed' => 0, 'errors' => []], StandardsConfig::linkAreas($risk, [['iso9001', $areas[0]]]), 'echo of what is linked');
        $res = StandardsConfig::linkAreas($risk, [['iso9001', $areas[0]], ['iso9001', $areas[1]]]);
        $this->assertSame([['code' => 'standard_inactive', 'key' => 'iso9001/' . $areas[1]]], $res['errors'], 'a new pair is refused');
        $this->assertSame(1, countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $risk]));
    }
}
