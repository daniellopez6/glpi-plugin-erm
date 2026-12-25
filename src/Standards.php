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

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Session;

/**
 * Standards catalogue screens: the coverage screen (one card per active standard), the "Standards" tab of a risk and
 * the section of the entity tab where standards are activated and own standards are defined. The rules live in
 * StandardsCoverage, the data access in StandardsConfig and StandardsReader; this class only prepares what the
 * templates print and checks the rights of every change.
 */
class Standards extends CommonGLPI
{
    public static string $rightname = Rights::RISK;

    /** Blank area rows offered in the form of a custom standard. */
    private const BLANK_AREAS = 3;

    /** Class standing for a GRC Manager list page (tests only); null = GRC Manager's own risk class. */
    private static ?string $grcPage = null;

    public static function getTypeName($nb = 0)
    {
        return __('Standards', 'erm');
    }

    public static function getMenuName()
    {
        return self::getTypeName();
    }

    public static function getIcon()
    {
        return 'ti ti-certificate';
    }

    public static function canView(): bool
    {
        return Rights::canReadSome();
    }

    public static function getSearchURL($full = true)
    {
        return plugin_erm_url('front/standards.php', $full);
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }
        return ['title' => self::getMenuName(), 'page' => self::getSearchURL(false), 'icon' => self::getIcon()];
    }

    /** Forces the GRC Manager class whose list page the 27001 card links to (tests only). Call with null to restore. */
    public static function useGrcPageForTests(?string $class): void
    {
        self::$grcPage = $class;
    }

    /**
     * Where the "managed in GRC Manager" card links to: the list page of GRC Manager's risks, only when GRC Manager
     * is active, the user may view that class and the class offers a list URL. Anything else gives null.
     */
    public static function grcUrl(): ?string
    {
        if (!Concern::grcActive()) {
            return null;
        }
        $class = self::$grcPage ?? GrcReader::NS . 'Risk';
        if (!GrcAccess::canRead($class) || !is_callable([$class, 'getSearchURL'])) {
            return null;
        }
        try {
            $url = $class::getSearchURL();
        } catch (\Throwable $e) {
            return null;
        }
        return is_string($url) && $url !== '' ? $url : null;
    }

    /** @return array<string,string> area state => text (shown next to the icon, never colour only) */
    public static function stateLabels(): array
    {
        return [
            'uncovered' => __('Uncovered', 'erm'),
            'at_risk'   => __('At risk', 'erm'),
            'covered'   => __('Covered', 'erm'),
        ];
    }

    /** @return array<string,string> */
    private static function stateIcons(): array
    {
        return ['uncovered' => 'ti ti-circle-dashed', 'at_risk' => 'ti ti-alert-triangle', 'covered' => 'ti ti-circle-check'];
    }

    /** @return array<string,string> evidence value => text (never colour only: the template adds an icon) */
    public static function evidenceLabels(): array
    {
        return ['proven' => __('Demonstrable', 'erm'), 'unproven' => __('Without support', 'erm')];
    }

    /** @return array<string,string> evidence value => icon class */
    private static function evidenceIcons(): array
    {
        return ['proven' => 'ti ti-file-check', 'unproven' => 'ti ti-file-alert'];
    }

    /** @return array<string,string> missing item (AreaEvidence gap) => text */
    public static function gapLabels(): array
    {
        return ['review' => __('Missing review', 'erm'), 'work' => __('Missing registered work', 'erm')];
    }

    /** @return array<string,string> risk state => text */
    public static function riskStateLabels(): array
    {
        return ['treated' => __('Treated', 'erm'), 'untreated' => __('Untreated', 'erm'), 'pending' => __('Pending', 'erm')];
    }

    /**
     * Filters of the screen from the query string: only an entity the user can access (0 is the root entity).
     *
     * @param array<string,mixed> $get
     * @return array{entities_id?:int}
     */
    public static function filters(array $get): array
    {
        $entity = $get['entities_id'] ?? null;
        if (is_scalar($entity) && ctype_digit((string) $entity) && Session::haveAccessToEntity((int) $entity)) {
            return ['entities_id' => (int) $entity];
        }
        return [];
    }

    private static function language(): string
    {
        return (string) ($_SESSION['glpilanguage'] ?? 'en_GB');
    }

    /** Text of an error of the standards forms (HTML safe: keys and names are free text). */
    public static function errorText(array $error): string
    {
        $key = htmlescape((string) ($error['key'] ?? ''));
        return match ($error['code'] ?? '') {
            'not_allowed'            => __('You are not allowed to do this.', 'erm'),
            'unknown_key'            => sprintf(__('Unknown standard "%s".', 'erm'), $key),
            'invalid_key'            => sprintf(__('The key "%s" is not valid: use 2 to 53 lowercase letters, digits, "_" or "-".', 'erm'), $key),
            'key_taken'              => sprintf(__('The key "%s" is already used by another standard of this entity tree.', 'erm'), $key),
            'name_required'          => __('The name of the standard is required.', 'erm'),
            'name_too_long'          => __('The name of the standard is too long.', 'erm'),
            'too_many_areas'         => sprintf(__('A standard can have at most %d areas.', 'erm'), StandardsConfig::MAX_AREAS),
            'area_invalid_key'       => sprintf(__('The key of the area "%s" is not valid: use 2 to 60 lowercase letters, digits, "_" or "-".', 'erm'), $key),
            'area_duplicate_key'     => sprintf(__('The key of the area "%s" is repeated.', 'erm'), $key),
            'area_name_required'     => sprintf(__('The area "%s" needs a name.', 'erm'), $key),
            'area_name_too_long'     => sprintf(__('The name of the area "%s" is too long.', 'erm'), $key),
            'area_summary_too_long'  => sprintf(__('The summary of the area "%1$s" is longer than %2$d characters.', 'erm'), $key, StandardsLibrary::MAX_SUMMARY),
            'area_invalid_categories' => sprintf(__('The suggested categories of the area "%s" are not valid.', 'erm'), $key),
            'invalid_pair'           => __('Choose a standard area first.', 'erm'),
            'unknown_area'           => sprintf(__('Unknown standard area "%s".', 'erm'), $key),
            'standard_inactive'      => sprintf(__('The standard of "%s" is not active for the entity of the risk.', 'erm'), $key),
            'area_has_links'         => sprintf(
                _n('The area "%1$s" cannot be removed or renamed: %2$d risk is linked to it. Unlink the risk first.', 'The area "%1$s" cannot be removed or renamed: %2$d risks are linked to it. Unlink the risks first.', (int) ($error['count'] ?? 0), 'erm'),
                $key,
                (int) ($error['count'] ?? 0)
            ),
            'confirm_required'       => __('Tick the confirmation box to delete the standard.', 'erm'),
            default                  => __('Nothing was saved: the form was incomplete.', 'erm'),
        };
    }

    // ---- coverage screen ----

    /**
     * Cards of the screen: coverage of every standard active for the entity of the filter (or the active entity), with
     * the texts the template prints.
     *
     * @param array{entities_id?:int} $filters
     * @return list<array<string,mixed>>
     */
    public static function cards(array $filters, string $today): array
    {
        $entityId = $filters['entities_id'] ?? (int) Session::getActiveEntity();
        $states = self::stateLabels();
        $icons = self::stateIcons();
        $riskStates = self::riskStateLabels();
        $evidenceLabels = self::evidenceLabels();
        $evidenceIcons = self::evidenceIcons();
        $gapLabels = self::gapLabels();
        $cards = [];
        foreach (StandardsReader::activeStandards($entityId, self::language()) as $standard) {
            $cov = StandardsReader::coverage($standard['key'], $filters + ['entities_id' => $entityId], $today, self::language());
            if ($cov === []) {
                continue;
            }
            $card = $cov + ['areas' => [], 'summary' => [], 'comment' => $standard['comment'] ?? ''];
            $card['grc_url'] = !empty($cov['managed_in_grc']) ? self::grcUrl() : null;
            $grc = !empty($cov['managed_in_grc']) ? StandardsReader::grcCoverage() : [];
            $card['grc_coverage'] = $grc === [] ? null : [
                'title'       => __('ISO/IEC 27001: coverage by effectiveness tests (GRC)', 'erm'),
                'themes'      => self::grcThemeRows($grc),
                'total'       => (int) $grc['total'],
                'other'       => (int) $grc['total'] - array_sum(array_column($grc['themes'], 'total')),
            ];
            foreach ($card['areas'] as &$area) {
                $area['state_label'] = $states[$area['state']] ?? $area['state'];
                $area['state_icon'] = $icons[$area['state']] ?? 'ti ti-circle';
                $evidence = $area['evidence'] ?? null;
                $area['evidence_label'] = $evidence === null ? '' : ($evidenceLabels[$evidence] ?? $evidence);
                $area['evidence_icon'] = $evidence === null ? '' : ($evidenceIcons[$evidence] ?? 'ti ti-circle');
                // Covered with no treated risk (only pending ones): nothing to demonstrate yet
                $area['no_treated'] = $evidence === 'unproven' && (int) ($area['counts']['treated'] ?? 0) === 0;
                foreach ($area['risks'] as &$risk) {
                    $risk['state_label'] = $riskStates[$risk['state']] ?? $risk['state'];
                    $risk['gap_labels'] = array_map(static fn($gap) => $gapLabels[$gap] ?? $gap, $risk['gaps'] ?? []);
                }
                unset($risk);
            }
            unset($area);
            $card['summary_rows'] = [];
            foreach ($states as $key => $label) {
                $card['summary_rows'][] = ['key' => $key, 'label' => $label, 'icon' => $icons[$key], 'count' => (int) ($card['summary'][$key] ?? 0)];
            }
            // Evidence summary only when the card has covered areas (the counts are 0 / 0 otherwise)
            $card['evidence_rows'] = [];
            $counts = $card['evidence_summary'] ?? [];
            if ((int) ($counts['proven'] ?? 0) + (int) ($counts['unproven'] ?? 0) > 0) {
                foreach ($evidenceLabels as $key => $label) {
                    $card['evidence_rows'][] = ['key' => $key, 'label' => $label, 'icon' => $evidenceIcons[$key], 'count' => (int) ($counts[$key] ?? 0)];
                }
            }
            $cards[] = $card;
        }
        return $cards;
    }

    /** ERM's own short wording of the Annex A theme names (no standard text). */
    private static function grcThemeNames(): array
    {
        return [
            'A.5' => __('Organizational controls', 'erm'),
            'A.6' => __('People controls', 'erm'),
            'A.7' => __('Physical controls', 'erm'),
            'A.8' => __('Technological controls', 'erm'),
        ];
    }

    /** Whole percent of $part in $total, 0 when there is nothing to measure. */
    private static function percent(int $part, int $total): int
    {
        return $total > 0 ? (int) round(100 * $part / $total) : 0;
    }

    /**
     * Bar widths (whole percent) of a full / partial / none split; all 0 when there is nothing to measure.
     *
     * @return array{full_pct:int,partial_pct:int,none_pct:int}
     */
    public static function barWidths(int $full, int $partial, int $total): array
    {
        $fullPct = self::percent($full, $total);
        $partialPct = self::percent($partial, $total);
        return ['full_pct' => $fullPct, 'partial_pct' => $partialPct,
                'none_pct' => $total > 0 ? max(0, 100 - $fullPct - $partialPct) : 0];
    }

    /**
     * One row per Annex A theme with the counts and the bar widths (whole percent) the template prints.
     *
     * @param array<string,mixed> $grc StandardsReader::grcCoverage() result
     * @return list<array<string,mixed>>
     */
    public static function grcThemeRows(array $grc): array
    {
        $names = self::grcThemeNames();
        $rows = [];
        foreach ($grc['themes'] ?? [] as $code => $t) {
            $total = (int) $t['total'];
            $rows[] = [
                'code'        => (string) $code,
                'name'        => $names[$code] ?? (string) $code,
                'total'       => $total,
                'full'        => (int) $t['full'],
                'partial'     => (int) $t['partial'],
                'none'        => (int) $t['none'],
                'risks'       => (int) $t['risks'],
            ] + self::barWidths((int) $t['full'], (int) $t['partial'], $total);
        }
        return $rows;
    }

    /** @param array<string,mixed> $get */
    public static function show(array $get = [], ?string $today = null): void
    {
        if (!self::canView()) {
            throw new AccessDeniedHttpException();
        }
        $filters = self::filters($get);
        $entityId = $filters['entities_id'] ?? (int) Session::getActiveEntity();
        $entities = [];
        foreach (array_keys($_SESSION['glpiactiveentities'] ?? []) as $id) {
            $entities[(int) $id] = \Dropdown::getDropdownName('glpi_entities', (int) $id);
        }
        asort($entities);
        TemplateRenderer::getInstance()->display('@erm/standards.html.twig', [
            'cards'       => self::cards($filters, $today ?? date('Y-m-d')),
            'filters'     => $filters + ['entities_id' => null],
            'entities'    => $entities,
            'can_config'  => StandardsConfig::canConfigure($entityId),
            'config_url'  => \Entity::getFormURLWithID($entityId) . '&forcetab=' . rawurlencode(EntityConfig::class . '$1'),
            'riskstates'  => self::riskStateLabels(),
            'risk_url'    => Risk::getFormURL(),
            'action'      => self::getSearchURL(),
            'help_url'    => Help::getSearchURL() . '#faq',
        ]);
    }

    // ---- risk tab ----

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Risk && !$item->isNewItem() && self::canView()) {
            $n = countElementsInTable('glpi_plugin_erm_risks_standardareas', ['plugin_erm_risks_id' => $item->getID()]);
            return self::createTabEntry(self::getTypeName(2), $n, null, self::getIcon());
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Risk) {
            return false;
        }
        if (!$item->canViewItem()) {
            return true;
        }
        $data = StandardsReader::forRisk((int) $item->getID(), self::language());
        $linked = self::linkedRows($item);
        $linkedKeys = [];
        foreach ($linked as $l) {
            $linkedKeys[$l['standard_key'] . '/' . $l['area_key']] = true;
        }
        $data = ['linked' => $linked, 'suggestions' => $data['suggestions'] ?? []];
        // Manual picker: areas of the standards active for the entity of the risk that are not linked yet, by standard
        $groups = [];
        foreach (StandardsReader::activeStandards((int) $item->fields['entities_id'], self::language()) as $standard) {
            $options = [];
            foreach ($standard['areas'] as $area) {
                if (!isset($linkedKeys[$standard['key'] . '/' . $area['key']])) {
                    $options[] = ['value' => $standard['key'] . '/' . $area['key'], 'label' => $area['name']];
                }
            }
            if ($options !== []) {
                $groups[] = ['label' => trim($standard['number'] . ' ' . $standard['title']), 'options' => $options];
            }
        }
        TemplateRenderer::getInstance()->display('@erm/standards_tab.html.twig', [
            'risk_id'     => (int) $item->getID(),
            'linked'      => $data['linked'],
            'suggestions' => $data['suggestions'],
            'groups'      => $groups,
            'can_edit'    => StandardsConfig::canEditLinks($item),
            'action'      => plugin_erm_url('front/standards.form.php'),
            'list_url'    => self::getSearchURL(),
        ]);
        return true;
    }

    /** @return array{0:string,1:string}|null */
    private static function parsePair(mixed $value): ?array
    {
        if (!is_string($value) || ($pos = strrpos($value, '/')) === false || $pos === 0 || $pos === strlen($value) - 1) {
            return null;
        }
        return [substr($value, 0, $pos), substr($value, $pos + 1)];
    }

    /**
     * Applies a button of the risk tab: confirm a suggestion, add from the picker, remove a link or dismiss a suggestion
     * (which changes nothing). Needs the right to update the risk.
     *
     * @param array<string,mixed> $post
     * @return array{messages:list<string>, notice:string}
     * @throws AccessDeniedHttpException when the user cannot read and update the risk
     */
    public static function saveLinksFromPost(int $riskId, array $post): array
    {
        $risk = new Risk();
        if (!$risk->getFromDB($riskId) || !$risk->canViewItem() || !StandardsConfig::canEditLinks($risk)) {
            throw new AccessDeniedHttpException();
        }
        if (isset($post['dismiss'])) {
            return ['messages' => [], 'notice' => __('Suggestion dismissed for now: nothing was linked.', 'erm')];
        }
        // One pair per action: the rest of the links is never read nor rewritten
        if (isset($post['remove'])) {
            $pair = self::parsePair($post['remove']);
            $result = $pair === null ? ['errors' => [['code' => 'invalid_pair', 'key' => null]]] : StandardsConfig::removeLink($riskId, $pair[0], $pair[1]);
        } elseif (isset($post['confirm']) || isset($post['add'])) {
            $pair = self::parsePair(isset($post['confirm']) ? $post['confirm'] : ($post['pair'] ?? ''));
            $result = $pair === null ? ['errors' => [['code' => 'invalid_pair', 'key' => null]]] : StandardsConfig::addLink($riskId, $pair[0], $pair[1]);
        } else {
            return ['messages' => [self::errorText(['code' => 'incomplete'])], 'notice' => ''];
        }
        return [
            'messages' => array_map([self::class, 'errorText'], $result['errors']),
            'notice'   => __('Standard areas saved.', 'erm'),
        ];
    }

    /**
     * Every link of the risk as stored, with what the tab prints; links to an area that is no longer in the catalog or to a
     * standard that is not active are kept in the list so that nothing is lost silently.
     *
     * @return list<array<string,mixed>>
     */
    private static function linkedRows(Risk $risk): array
    {
        return StandardsReader::linksOf((int) $risk->getID(), self::language());
    }

    // ---- entity section ----

    /** @return array<string,string> category key => name, for the multiselect of suggested categories */
    private static function categoryOptions(int $entityId): array
    {
        $options = [];
        foreach (EntityConfig::categoriesVisibleFrom($entityId) as $cat) {
            if ($cat['key'] !== '') {
                $options[$cat['key']] = $cat['name'];
            }
        }
        asort($options);
        return $options;
    }

    /**
     * What the entity section needs, ready to show: one row per standard of the catalogue with its own setting and
     * the effective value with where it comes from, and the custom standards with their areas as form rows.
     *
     * @return array<string,mixed>
     */
    public static function configScreen(int $entityId): array
    {
        global $DB;
        $catalog = StandardsConfig::catalog($entityId, self::language());
        $active = StandardsConfig::activeKeys($entityId);
        $chain = EntityConfig::entityChain($entityId);
        // Explicit rows along the chain: closest entity first
        $rows = [];
        foreach ($DB->request(['FROM' => 'glpi_plugin_erm_standardsactive', 'WHERE' => ['entities_id' => $chain]]) as $row) {
            $rows[(string) $row['standard_key']][(int) $row['entities_id']] = (int) $row['is_active'] === 1;
        }
        $list = [];
        foreach ($catalog as $key => $std) {
            $own = $rows[$key][$entityId] ?? null;
            $from = null;
            foreach ($chain as $eid) {
                if (isset($rows[$key][$eid])) {
                    $from = $eid;
                    break;
                }
            }
            $effective = in_array($key, $active, true);
            if ($from === null) {
                $origin = __('Not active (default)', 'erm');
            } elseif ($from === $entityId) {
                $origin = $effective ? __('Active (set in this entity)', 'erm') : __('Not active (set in this entity)', 'erm');
            } else {
                $origin = $effective ? __('Active (inherited from the parent entity)', 'erm') : __('Not active (inherited from the parent entity)', 'erm');
            }
            $list[] = [
                'key'      => $key,
                'label'    => trim($std['number'] . ' ' . $std['title']),
                'custom'   => $std['custom'],
                'grc'      => $std['managed_in_grc'],
                'mode'     => $own === null ? 'inherit' : ($own ? 'on' : 'off'),
                'effective' => $effective,
                'origin'   => $origin,
            ];
        }
        $recursive = [];
        foreach ($DB->request(['SELECT' => ['skey', 'is_recursive'], 'FROM' => 'glpi_plugin_erm_standards', 'WHERE' => ['entities_id' => $entityId]]) as $row) {
            $recursive[(string) $row['skey']] = (int) $row['is_recursive'] === 1;
        }
        $customs = [];
        foreach ($catalog as $key => $std) {
            if (!$std['custom']) {
                continue;
            }
            $areas = $std['areas'];
            $rowsOfAreas = [];
            foreach ($areas as $a) {
                $rowsOfAreas[] = ['key' => $a['key'], 'name' => $a['name'], 'summary' => $a['summary'], 'cats' => $a['suggest_categories']];
            }
            $own = (int) $std['entities_id'] === $entityId;
            $customs[] = [
                'key'     => $key,
                'name'    => $std['title'],
                'comment' => $std['comment'],
                'own'     => $own,
                'recursive' => $recursive[$key] ?? true,
                'entity'  => \Dropdown::getDropdownName('glpi_entities', (int) $std['entities_id']),
                'areas'   => $own ? self::padAreas($rowsOfAreas) : $rowsOfAreas,
            ];
        }
        return [
            'entity_id'  => $entityId,
            'can_edit'   => StandardsConfig::canConfigure($entityId),
            'standards'  => $list,
            'customs'    => $customs,
            'new_areas'  => self::padAreas([]),
            'categories' => self::categoryOptions($entityId),
            'max_areas'  => StandardsConfig::MAX_AREAS,
            'action'     => plugin_erm_url('front/standards.form.php'),
            'list_url'   => self::getSearchURL(),
        ];
    }

    /**
     * Existing area rows plus a few blank ones (up to the maximum).
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private static function padAreas(array $rows): array
    {
        for ($i = 0, $n = min(self::BLANK_AREAS, StandardsConfig::MAX_AREAS - count($rows)); $i < $n; $i++) {
            $rows[] = ['key' => '', 'name' => '', 'summary' => '', 'cats' => []];
        }
        return $rows;
    }

    /**
     * Applies a form of the entity section: activation, save of a custom standard or its deletion (which needs the
     * confirmation box). The right is checked here, again, whatever the caller did.
     *
     * @param array<string,mixed> $post
     * @return array{messages:list<string>, notice:string} messages are ready to show (HTML safe)
     * @throws AccessDeniedHttpException without the right to configure the entity
     */
    public static function saveConfigFromPost(int $entityId, array $post): array
    {
        if (!Session::haveAccessToEntity($entityId) || !StandardsConfig::canConfigure($entityId)) {
            throw new AccessDeniedHttpException();
        }
        if (isset($post['save_active'])) {
            $map = [];
            foreach ((array) ($post['standard_active'] ?? []) as $key => $mode) {
                $map[(string) $key] = $mode === 'on' ? true : ($mode === 'off' ? false : null);
            }
            $result = StandardsConfig::setActive($entityId, $map);
            $notice = __('Active standards saved.', 'erm');
        } elseif (isset($post['save_custom'])) {
            $areas = [];
            foreach ((array) ($post['areas'] ?? []) as $a) {
                $a = is_array($a) ? $a : [];
                $cats = array_values(array_filter((array) ($a['suggest_categories'] ?? []), 'is_string'));
                $row = ['key' => trim((string) ($a['key'] ?? '')), 'name' => trim((string) ($a['name'] ?? '')),
                    'summary' => trim((string) ($a['summary'] ?? '')), 'suggest_categories' => $cats];
                if ($row['key'] !== '' || $row['name'] !== '' || $row['summary'] !== '' || $cats !== []) {
                    $areas[] = $row;
                }
            }
            $result = StandardsConfig::saveCustomStandard($entityId, [
                'key'          => (string) ($post['key'] ?? ''),
                'name'         => (string) ($post['name'] ?? ''),
                'comment'      => (string) ($post['comment'] ?? ''),
                'is_recursive' => isset($post['is_recursive']) ? 1 : 0,
                'areas'        => $areas,
            ]);
            $notice = __('Custom standard saved.', 'erm');
        } elseif (isset($post['delete_custom'])) {
            if (!isset($post['confirm_delete'])) {
                return ['messages' => [self::errorText(['code' => 'confirm_required'])], 'notice' => ''];
            }
            $result = StandardsConfig::deleteCustomStandard($entityId, (string) ($post['key'] ?? ''));
            $notice = __('Custom standard deleted.', 'erm');
        } else {
            return ['messages' => [self::errorText(['code' => 'incomplete'])], 'notice' => ''];
        }
        return ['messages' => array_map([self::class, 'errorText'], $result['errors']), 'notice' => $notice];
    }
}
