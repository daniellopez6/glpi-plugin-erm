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

namespace GlpiPlugin\Erm;

use Glpi\DBAL\QuerySubQuery;
use Log;
use Session;

/**
 * Standards catalogue data access: standards known to an entity (shipped plus custom), activation with entity
 * inheritance, custom standards and the links between risks and areas.
 * Operations return structured results (no screen messages), so they can be used from a screen and from an API.
 */
final class StandardsConfig
{
    public const CUSTOM_PREFIX = 'custom:';
    public const MAX_AREAS = 40;
    private const MAX_NAME = 255;

    /** @var array<int, list<string>> */
    private static array $active = [];

    /** @var array<string, array<string, array<string,mixed>>> */
    private static array $library = [];

    public static function resetCache(): void
    {
        self::$active = [];
        self::$library = [];
    }

    /** @return array<string, array<string,mixed>> shipped standards of a language file, by key */
    private static function shipped(string $glpiLanguage): array
    {
        $lang = StandardsLibrary::languageFile($glpiLanguage);
        return self::$library[$lang] ??= StandardsLibrary::load($lang);
    }

    /**
     * Every standard known to an entity: the shipped ones plus the custom ones defined in the entity or inherited
     * from an ancestor (recursive ones), each with its areas.
     *
     * @return array<string, array{key:string, number:string, title:string, managed_in_grc:bool, custom:bool, comment:string, entities_id:int,
     *     areas:list<array{key:string, name:string, summary:string, suggest_categories:list<string>}>}>
     */
    public static function catalog(int $entityId, string $glpiLanguage): array
    {
        global $DB;
        $out = [];
        foreach (self::shipped($glpiLanguage) as $key => $standard) {
            $out[$key] = ['custom' => false, 'comment' => '', 'entities_id' => 0] + $standard;
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => 'glpi_plugin_erm_standards',
                'WHERE' => ['entities_id' => EntityConfig::entityChain($entityId)],
                'ORDER' => ['id'],
            ]) as $row
        ) {
            if ((int) $row['entities_id'] === $entityId || (int) $row['is_recursive'] === 1) {
                $rows[(int) $row['id']] = $row;
            }
        }
        $areas = array_fill_keys(array_keys($rows), []);
        if ($rows !== []) {
            foreach (
                $DB->request([
                    'FROM'  => 'glpi_plugin_erm_standardareas',
                    'WHERE' => ['plugin_erm_standards_id' => array_keys($rows)],
                    'ORDER' => ['sortorder', 'id'],
                ]) as $area
            ) {
                $decoded = json_decode((string) $area['suggest_categories'], true);
                $areas[(int) $area['plugin_erm_standards_id']][] = [
                    'key'                => (string) $area['akey'],
                    'name'               => (string) $area['name'],
                    'summary'            => (string) $area['summary'],
                    'suggest_categories' => array_values(array_filter(is_array($decoded) ? $decoded : [], 'is_string')),
                ];
            }
        }
        foreach ($rows as $id => $row) {
            $out[(string) $row['skey']] = [
                'key'            => (string) $row['skey'],
                'number'         => '',
                'title'          => (string) $row['name'],
                'managed_in_grc' => false,
                'custom'         => true,
                'comment'        => (string) $row['comment'],
                'entities_id'    => (int) $row['entities_id'],
                'areas'          => $areas[$id],
            ];
        }
        return $out;
    }

    /**
     * Keys of the standards active for an entity, in catalogue order. The explicit row of the closest entity of the
     * chain wins (so a child can switch off what its parent switched on); without a row a standard is inactive.
     *
     * @return list<string>
     */
    public static function activeKeys(int $entityId): array
    {
        global $DB;
        if (isset(self::$active[$entityId])) {
            return self::$active[$entityId];
        }
        $chain = EntityConfig::entityChain($entityId);
        $byEntity = [];
        foreach ($DB->request(['FROM' => 'glpi_plugin_erm_standardsactive', 'WHERE' => ['entities_id' => $chain]]) as $row) {
            $byEntity[(int) $row['entities_id']][(string) $row['standard_key']] = (int) $row['is_active'] === 1;
        }
        $keys = [];
        foreach (array_keys(self::catalog($entityId, 'en_GB')) as $key) {
            foreach ($chain as $eid) {
                if (isset($byEntity[$eid][$key])) {
                    if ($byEntity[$eid][$key]) {
                        $keys[] = $key;
                    }
                    break;
                }
            }
        }
        return self::$active[$entityId] = $keys;
    }

    /**
     * Activation of every standard known to an entity, with where the effective value comes from: `explicit` is the row of
     * this very entity (true, false or null when it inherits), `effective` what applies, `source_entity` the entity of the
     * row that decides it (null when no entity of the chain says anything: inactive by default).
     *
     * @return list<array{key:string, explicit:?bool, effective:bool, source_entity:?int}>
     */
    public static function activationView(int $entityId): array
    {
        global $DB;
        $chain = EntityConfig::entityChain($entityId);
        $byEntity = [];
        foreach ($DB->request(['FROM' => 'glpi_plugin_erm_standardsactive', 'WHERE' => ['entities_id' => $chain]]) as $row) {
            $byEntity[(int) $row['entities_id']][(string) $row['standard_key']] = (int) $row['is_active'] === 1;
        }
        $out = [];
        foreach (array_keys(self::catalog($entityId, 'en_GB')) as $key) {
            $effective = false;
            $source = null;
            foreach ($chain as $eid) {
                if (isset($byEntity[$eid][$key])) {
                    $effective = $byEntity[$eid][$key];
                    $source = $eid;
                    break;
                }
            }
            $out[] = ['key' => $key, 'explicit' => $byEntity[$entityId][$key] ?? null, 'effective' => $effective, 'source_entity' => $source];
        }
        return $out;
    }

    /**
     * Entities that see a custom standard defined in an entity: the entity itself and, when recursive, its
     * sub-entities. Keys are unique along an entity tree but may repeat in sibling trees, so every cascading delete
     * is limited to this scope.
     *
     * @return list<int>
     */
    private static function scope(int $entityId, bool $recursive): array
    {
        return $recursive ? array_values(array_unique(array_map('intval', getSonsOf('glpi_entities', $entityId) + [$entityId]))) : [$entityId];
    }

    /** Risk links of a standard key, only for risks of the given entities. */
    private static function deleteLinks(string $standardKey, array $entities, ?string $areaKey = null): void
    {
        global $DB;
        $where = [
            'standard_key'        => $standardKey,
            'plugin_erm_risks_id' => new QuerySubQuery(['SELECT' => 'id', 'FROM' => Risk::getTable(), 'WHERE' => ['entities_id' => $entities]]),
        ];
        if ($areaKey !== null) {
            $where['area_key'] = $areaKey;
        }
        $DB->delete('glpi_plugin_erm_risks_standardareas', $where);
    }

    /** Whether the current user may configure the standards of an entity (same right as the review policy). */
    public static function canConfigure(int $entityId): bool
    {
        return ReviewPolicyConfig::canConfigure($entityId);
    }

    /** Calls with no user are internal and pass. */
    private static function writeAllowed(int $entityId): bool
    {
        return Session::getLoginUserID() === false || self::canConfigure($entityId);
    }

    /**
     * Switches standards on or off for an entity. Everything is rejected when any key is unknown; writes are atomic.
     * Error codes: not_allowed, unknown_key (key).
     *
     * @param array<int|string, mixed> $map standard key => true (on), false (off) or null/'' (no row: inherit)
     * @return array{saved:int, errors:list<array{code:string, key:?string}>} saved = rows changed
     */
    public static function setActive(int $entityId, array $map): array
    {
        global $DB;
        if (!self::writeAllowed($entityId)) {
            return ['saved' => 0, 'errors' => [['code' => 'not_allowed', 'key' => null]]];
        }
        $known = self::catalog($entityId, 'en_GB');
        $errors = [];
        $wanted = [];
        foreach ($map as $key => $value) {
            $key = (string) $key;
            if (!isset($known[$key])) {
                $errors[] = ['code' => 'unknown_key', 'key' => $key];
                continue;
            }
            $wanted[$key] = ($value === null || $value === '') ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }
        if ($errors !== []) {
            return ['saved' => 0, 'errors' => $errors];
        }
        $saved = 0;
        $DB->beginTransaction();
        try {
            foreach ($wanted as $key => $on) {
                $where = ['entities_id' => $entityId, 'standard_key' => $key];
                $old = $DB->request(['FROM' => 'glpi_plugin_erm_standardsactive', 'WHERE' => $where])->current();
                if ($old === null ? $on === null : ($on !== null && (int) $old['is_active'] === (int) $on)) {
                    continue;
                }
                $DB->delete('glpi_plugin_erm_standardsactive', $where);
                if ($on !== null) {
                    $DB->insert('glpi_plugin_erm_standardsactive', $where + ['is_active' => $on ? 1 : 0]);
                }
                $saved++;
                // Written directly to the table, so the change is recorded in the history of the entity by hand
                Log::history($entityId, \Entity::class, [0, '', sprintf(
                    __('ERM standard "%1$s": %2$s', 'erm'),
                    $key,
                    $on === null ? __('inherited from the parent entity', 'erm') : ($on ? __('activated', 'erm') : __('deactivated', 'erm'))
                )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
            }
            $DB->commit();
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        } finally {
            self::resetCache();
        }
        return ['saved' => $saved, 'errors' => []];
    }

    /**
     * Creates or updates a custom standard of an entity (its areas are replaced by the given list; links to areas that
     * disappear are removed). The key gets the "custom:" prefix when it lacks it and is unique along the entity tree:
     * not used by an ancestor nor by a sub-entity. Nothing is saved when anything is invalid.
     * Error codes: not_allowed, invalid_key, key_taken, name_required, name_too_long, too_many_areas and, with the
     * area key as key, area_invalid_key, area_duplicate_key, area_name_required, area_name_too_long,
     * area_summary_too_long, area_invalid_categories and area_has_links (the area has linked risks: key and count; unlink them first).
     *
     * @param array{key?:string, name?:string, comment?:string, is_recursive?:int|bool, areas?:list<array<string,mixed>>} $data
     * @return array{saved:int, errors:list<array{code:string, key:?string}>}
     */
    public static function saveCustomStandard(int $entityId, array $data): array
    {
        global $DB;
        if (!self::writeAllowed($entityId)) {
            return ['saved' => 0, 'errors' => [['code' => 'not_allowed', 'key' => null]]];
        }
        $key = trim((string) ($data['key'] ?? ''));
        if (!str_starts_with($key, self::CUSTOM_PREFIX)) {
            $key = self::CUSTOM_PREFIX . $key;
        }
        if (!StandardsCoverage::validKey($key) || !StandardsCoverage::validKey(substr($key, strlen(self::CUSTOM_PREFIX)))) {
            return ['saved' => 0, 'errors' => [['code' => 'invalid_key', 'key' => $key]]];
        }
        $errors = [];
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            $errors[] = ['code' => 'name_required', 'key' => $key];
        } elseif (mb_strlen($name) > self::MAX_NAME) {
            $errors[] = ['code' => 'name_too_long', 'key' => $key];
        }
        $others = array_values(array_diff(
            array_unique(array_merge(EntityConfig::entityChain($entityId), array_map('intval', getSonsOf('glpi_entities', $entityId)))),
            [$entityId]
        ));
        if ($others !== [] && countElementsInTable('glpi_plugin_erm_standards', ['skey' => $key, 'entities_id' => $others]) > 0) {
            $errors[] = ['code' => 'key_taken', 'key' => $key];
        }
        $areas = [];
        $rawAreas = is_array($data['areas'] ?? []) ? array_values($data['areas'] ?? []) : [];
        if (count($rawAreas) > self::MAX_AREAS) {
            $errors[] = ['code' => 'too_many_areas', 'key' => $key];
        }
        $seen = [];
        foreach ($rawAreas as $i => $area) {
            $area = is_array($area) ? $area : [];
            $akey = trim((string) ($area['key'] ?? ''));
            $ref = $akey === '' ? '#' . ($i + 1) : $akey;
            if (!StandardsCoverage::validKey($akey) || str_contains($akey, ':')) {
                $errors[] = ['code' => 'area_invalid_key', 'key' => $ref];
            } elseif (isset($seen[$akey])) {
                $errors[] = ['code' => 'area_duplicate_key', 'key' => $ref];
            }
            $seen[$akey] = true;
            $aname = trim((string) ($area['name'] ?? ''));
            if ($aname === '') {
                $errors[] = ['code' => 'area_name_required', 'key' => $ref];
            } elseif (mb_strlen($aname) > self::MAX_NAME) {
                $errors[] = ['code' => 'area_name_too_long', 'key' => $ref];
            }
            $summary = trim((string) ($area['summary'] ?? ''));
            if (mb_strlen($summary) > StandardsLibrary::MAX_SUMMARY) {
                $errors[] = ['code' => 'area_summary_too_long', 'key' => $ref];
            }
            $cats = $area['suggest_categories'] ?? [];
            if (!is_array($cats) || array_filter($cats, static fn(mixed $c): bool => !is_string($c) || $c === '') !== []) {
                $errors[] = ['code' => 'area_invalid_categories', 'key' => $ref];
                $cats = [];
            }
            $areas[] = ['akey' => $akey, 'name' => $aname, 'summary' => $summary, 'cats' => array_values(array_unique($cats))];
        }
        // An area that disappears (removed, blanked or renamed) must not take risk links with it: refused while linked
        $existingStd = $DB->request(['FROM' => 'glpi_plugin_erm_standards', 'WHERE' => ['entities_id' => $entityId, 'skey' => $key]])->current();
        if ($existingStd !== null) {
            $keepKeys = array_column($areas, 'akey');
            $scopeNow = self::scope($entityId, true);
            foreach ($DB->request(['SELECT' => 'akey', 'FROM' => 'glpi_plugin_erm_standardareas', 'WHERE' => ['plugin_erm_standards_id' => (int) $existingStd['id']]]) as $old) {
                if (in_array($old['akey'], $keepKeys, true)) {
                    continue;
                }
                $linked = countElementsInTable('glpi_plugin_erm_risks_standardareas', [
                    'standard_key'        => $key,
                    'area_key'            => $old['akey'],
                    'plugin_erm_risks_id' => new QuerySubQuery(['SELECT' => 'id', 'FROM' => Risk::getTable(), 'WHERE' => ['entities_id' => $scopeNow]]),
                ]);
                if ($linked > 0) {
                    $errors[] = ['code' => 'area_has_links', 'key' => (string) $old['akey'], 'count' => $linked];
                }
            }
        }
        if ($errors !== []) {
            return ['saved' => 0, 'errors' => $errors];
        }

        $fields = [
            'name'         => $name,
            'comment'      => trim((string) ($data['comment'] ?? '')),
            'is_recursive' => filter_var($data['is_recursive'] ?? 1, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
        ];
        $DB->beginTransaction();
        try {
            $row = $DB->request(['FROM' => 'glpi_plugin_erm_standards', 'WHERE' => ['entities_id' => $entityId, 'skey' => $key]])->current();
            if ($row === null) {
                $DB->insert('glpi_plugin_erm_standards', $fields + ['entities_id' => $entityId, 'skey' => $key]);
                $id = (int) $DB->insertId();
            } else {
                $id = (int) $row['id'];
                $DB->update('glpi_plugin_erm_standards', $fields, ['id' => $id]);
            }
            $scope = self::scope($entityId, $fields['is_recursive'] === 1 || (int) ($row['is_recursive'] ?? 0) === 1);
            $keep = array_column($areas, 'akey');
            foreach ($DB->request(['SELECT' => 'akey', 'FROM' => 'glpi_plugin_erm_standardareas', 'WHERE' => ['plugin_erm_standards_id' => $id]]) as $old) {
                if (!in_array($old['akey'], $keep, true)) {
                    $DB->delete('glpi_plugin_erm_standardareas', ['plugin_erm_standards_id' => $id, 'akey' => $old['akey']]);
                    self::deleteLinks($key, $scope, (string) $old['akey']);
                }
            }
            $existing = array_column(iterator_to_array($DB->request(['SELECT' => 'akey', 'FROM' => 'glpi_plugin_erm_standardareas', 'WHERE' => ['plugin_erm_standards_id' => $id]])), 'akey');
            foreach ($areas as $order => $area) {
                $values = ['name' => $area['name'], 'summary' => $area['summary'],
                    'suggest_categories' => json_encode($area['cats']), 'sortorder' => $order];
                if (in_array($area['akey'], $existing, true)) {
                    $DB->update('glpi_plugin_erm_standardareas', $values, ['plugin_erm_standards_id' => $id, 'akey' => $area['akey']]);
                } else {
                    $DB->insert('glpi_plugin_erm_standardareas', $values + ['plugin_erm_standards_id' => $id, 'akey' => $area['akey']]);
                }
            }
            Log::history($entityId, \Entity::class, [0, '', sprintf(__('ERM custom standard "%s" saved', 'erm'), $key)], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
            $DB->commit();
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        } finally {
            self::resetCache();
        }
        return ['saved' => 1, 'errors' => []];
    }

    /**
     * Deletes a custom standard defined in the entity with its areas, its activation rows (in the entities that see it) and the
     * links of risks to its areas.
     * Error codes: not_allowed, unknown_key (key).
     *
     * @return array{deleted:int, errors:list<array{code:string, key:?string}>}
     */
    public static function deleteCustomStandard(int $entityId, string $key): array
    {
        global $DB;
        if (!self::writeAllowed($entityId)) {
            return ['deleted' => 0, 'errors' => [['code' => 'not_allowed', 'key' => null]]];
        }
        $row = $DB->request(['FROM' => 'glpi_plugin_erm_standards', 'WHERE' => ['entities_id' => $entityId, 'skey' => $key]])->current();
        if ($row === null) {
            return ['deleted' => 0, 'errors' => [['code' => 'unknown_key', 'key' => $key]]];
        }
        $DB->beginTransaction();
        try {
            $DB->delete('glpi_plugin_erm_standardareas', ['plugin_erm_standards_id' => (int) $row['id']]);
            $scope = self::scope($entityId, (int) $row['is_recursive'] === 1);
            $DB->delete('glpi_plugin_erm_standardsactive', ['standard_key' => $key, 'entities_id' => $scope]);
            self::deleteLinks($key, $scope);
            $DB->delete('glpi_plugin_erm_standards', ['id' => (int) $row['id']]);
            Log::history($entityId, \Entity::class, [0, '', sprintf(__('ERM custom standard "%s" deleted', 'erm'), $key)], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
            $DB->commit();
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        } finally {
            self::resetCache();
        }
        return ['deleted' => 1, 'errors' => []];
    }

    /**
     * Replaces the area links of a risk with the given pairs. Needs the right to update that risk. Every pair must
     * name an area of a standard active for the risk's entity (pairs already linked are kept even if the standard
     * was deactivated since); nothing changes when any is invalid.
     * Error codes: not_allowed, invalid_pair, unknown_area and standard_inactive (key = "standard/area").
     *
     * @param list<array{0:string, 1:string}> $pairs [standard_key, area_key]
     * @return array{saved:int, removed:int, errors:list<array{code:string, key:?string}>} saved = links added
     */
    public static function linkAreas(int $riskId, array $pairs, bool $dryRun = false): array
    {
        global $DB;
        $risk = new Risk();
        if (!$risk->getFromDB($riskId) || (int) ($risk->fields['is_deleted'] ?? 0) === 1 || !self::canEditLinks($risk)) {
            return ['saved' => 0, 'removed' => 0, 'errors' => [['code' => 'not_allowed', 'key' => null]]];
        }
        $entityId = (int) $risk->fields['entities_id'];
        $catalog = self::catalog($entityId, 'en_GB');
        $active = self::activeKeys($entityId);
        $current = [];
        foreach ($DB->request(['FROM' => 'glpi_plugin_erm_risks_standardareas', 'WHERE' => ['plugin_erm_risks_id' => $riskId]]) as $row) {
            $current[$row['standard_key'] . '/' . $row['area_key']] = (int) $row['id'];
        }
        $errors = [];
        $wanted = [];
        foreach ($pairs as $pair) {
            $std = is_array($pair) && is_string($pair[0] ?? null) ? $pair[0] : '';
            $area = is_array($pair) && is_string($pair[1] ?? null) ? $pair[1] : '';
            if ($std === '' || $area === '') {
                $errors[] = ['code' => 'invalid_pair', 'key' => null];
                continue;
            }
            $ref = $std . '/' . $area;
            if (!in_array($area, array_column($catalog[$std]['areas'] ?? [], 'key'), true) && !isset($current[$ref])) {
                // New pairs must exist; stored pairs are kept even when their area left the catalog (orphans)
                $errors[] = ['code' => 'unknown_area', 'key' => $ref];
            } elseif (!in_array($std, $active, true) && !isset($current[$ref])) {
                // Links that already exist are kept even when the standard was switched off since
                $errors[] = ['code' => 'standard_inactive', 'key' => $ref];
            } else {
                $wanted[$ref] = [$std, $area];
            }
        }
        if ($errors !== []) {
            return ['saved' => 0, 'removed' => 0, 'errors' => $errors];
        }
        $add = array_diff_key($wanted, $current);
        $remove = array_diff_key($current, $wanted);
        if (!$dryRun && ($add !== [] || $remove !== [])) {
            $DB->beginTransaction();
            try {
                if ($remove !== []) {
                    $DB->delete('glpi_plugin_erm_risks_standardareas', ['id' => array_values($remove)]);
                }
                foreach ($add as [$std, $area]) {
                    $DB->insert('glpi_plugin_erm_risks_standardareas', [
                        'plugin_erm_risks_id' => $riskId, 'standard_key' => $std, 'area_key' => $area,
                        'users_id' => (int) Session::getLoginUserID(), 'date_creation' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
                    ]);
                }
                Log::history($riskId, Risk::class, [0, '', sprintf(
                    __('Standard areas changed: %1$d linked, %2$d removed', 'erm'),
                    count($add),
                    count($remove)
                )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
                $DB->commit();
            } catch (\Throwable $e) {
                $DB->rollBack();
                throw $e;
            }
        }
        return ['saved' => count($add), 'removed' => count($remove), 'errors' => []];
    }

    /**
     * Whether the user may change the standard areas linked to this risk. The links are part of the assessment, not
     * of the acceptance decision: a profile that only has the right to accept risks must not change them.
     */
    public static function canEditLinks(Risk $risk): bool
    {
        return $risk->canUpdateItem() && $risk->canEditAssessment();
    }

    /** The risk to change, only when it exists, is not deleted and the user may update it. */
    private static function updatableRisk(int $riskId): ?Risk
    {
        $risk = new Risk();
        if (!$risk->getFromDB($riskId) || (int) ($risk->fields['is_deleted'] ?? 0) === 1 || !self::canEditLinks($risk)) {
            return null;
        }
        return $risk;
    }

    /**
     * Adds exactly one link and leaves the others untouched. Same checks as linkAreas: update right on the risk, the
     * area exists in the catalog of the risk's entity and its standard is active there. Adding a link that exists is a no-op.
     * Error codes: not_allowed, invalid_pair, unknown_area, standard_inactive (key = "standard/area").
     *
     * @return array{saved:int, errors:list<array{code:string, key:?string}>}
     */
    public static function addLink(int $riskId, string $standardKey, string $areaKey, bool $dryRun = false): array
    {
        global $DB;
        $risk = self::updatableRisk($riskId);
        if ($risk === null) {
            return ['saved' => 0, 'errors' => [['code' => 'not_allowed', 'key' => null]]];
        }
        if ($standardKey === '' || $areaKey === '') {
            return ['saved' => 0, 'errors' => [['code' => 'invalid_pair', 'key' => null]]];
        }
        $entityId = (int) $risk->fields['entities_id'];
        $ref = $standardKey . '/' . $areaKey;
        if (!in_array($areaKey, array_column(self::catalog($entityId, 'en_GB')[$standardKey]['areas'] ?? [], 'key'), true)) {
            return ['saved' => 0, 'errors' => [['code' => 'unknown_area', 'key' => $ref]]];
        }
        if (!in_array($standardKey, self::activeKeys($entityId), true)) {
            return ['saved' => 0, 'errors' => [['code' => 'standard_inactive', 'key' => $ref]]];
        }
        $where = ['plugin_erm_risks_id' => $riskId, 'standard_key' => $standardKey, 'area_key' => $areaKey];
        if (countElementsInTable('glpi_plugin_erm_risks_standardareas', $where) > 0) {
            return ['saved' => 0, 'errors' => []];
        }
        if (!$dryRun) {
            $DB->insert('glpi_plugin_erm_risks_standardareas', $where + [
                'users_id' => (int) Session::getLoginUserID(), 'date_creation' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            ]);
            Log::history($riskId, Risk::class, [0, '', sprintf(__('Standard areas changed: %1$d linked, %2$d removed', 'erm'), 1, 0)], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        }
        return ['saved' => 1, 'errors' => []];
    }

    /**
     * Removes exactly one link, even when its area or standard no longer exists in the catalog. Needs only the right to
     * update the risk. Error codes: not_allowed, invalid_pair.
     *
     * @return array{removed:int, errors:list<array{code:string, key:?string}>}
     */
    public static function removeLink(int $riskId, string $standardKey, string $areaKey): array
    {
        global $DB;
        if (self::updatableRisk($riskId) === null) {
            return ['removed' => 0, 'errors' => [['code' => 'not_allowed', 'key' => null]]];
        }
        if ($standardKey === '' || $areaKey === '') {
            return ['removed' => 0, 'errors' => [['code' => 'invalid_pair', 'key' => null]]];
        }
        $where = ['plugin_erm_risks_id' => $riskId, 'standard_key' => $standardKey, 'area_key' => $areaKey];
        $n = countElementsInTable('glpi_plugin_erm_risks_standardareas', $where);
        if ($n > 0) {
            $DB->delete('glpi_plugin_erm_risks_standardareas', $where);
            Log::history($riskId, Risk::class, [0, '', sprintf(__('Standard areas changed: %1$d linked, %2$d removed', 'erm'), 0, $n)], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        }
        return ['removed' => $n, 'errors' => []];
    }
}
