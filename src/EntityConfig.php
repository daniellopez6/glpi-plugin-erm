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

use CommonDBTM;
use CommonGLPI;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use Session;

/**
 * Per entity ERM settings: risk code prefix and appetite/tolerance overrides by category.
 * Displayed as a tab on the entity form. Values are inherited from parent entities.
 */
class EntityConfig extends CommonDBTM
{
    public static string $rightname = Rights::CONFIG;

    /** @var array<int, array<int, array<string,string>>>|null overrides by category then entity */
    private static ?array $overrides = null;
    /** @var array<int, array{parent:int, appetite_level:string, tolerance_level:string}>|null */
    private static ?array $categories = null;
    /** @var array<int, array<int, array<string,mixed>>> */
    private static array $visibleCategories = [];
    /** @var array<int, array<int,float|null>> impact thresholds by entity */
    private static array $thresholds = [];

    /** @var array<int, list<int>> */
    private static array $entityChains = [];

    /** Impact levels that have a minimum amount (level 1 "Insignificant" starts at 0). */
    public const THRESHOLD_LEVELS = [2, 3, 4, 5];

    public static function getTypeName($nb = 0)
    {
        return __('ERM settings', 'erm');
    }

    public static function canView(): bool
    {
        return Session::haveRight(self::$rightname, READ);
    }

    public function prepareInputForAdd($input)
    {
        return self::checkEventDays($input);
    }

    /** The settings of an entity stay attached to it. */
    public function prepareInputForUpdate($input)
    {
        unset($input['entities_id']);
        return self::checkEventDays($input);
    }

    /**
     * Keeps the event days in range whoever writes them; empty means inherit.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>|false
     */
    private static function checkEventDays(array $input): array|false
    {
        if (!array_key_exists('event_review_days', $input)) {
            return $input;
        }
        $raw = $input['event_review_days'];
        if ($raw === null || $raw === '' || $raw === 'NULL') {
            $input['event_review_days'] = 'NULL';
            return $input;
        }
        $days = ReviewPolicy::validDays($raw);
        if ($days === null) {
            Issues::error('invalid_days', 'event_review_days', self::policyErrorText(['code' => 'invalid_days', 'cell' => null]));
            return false;
        }
        $input['event_review_days'] = $days;
        return $input;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Entity && self::canView()) {
            return self::createTabEntry(__('Corporate risks (ERM)', 'erm'), 0, null, Risk::getIcon());
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Entity) {
            return false;
        }
        $entityId = (int) $item->getID();
        $rows = [];
        foreach (self::categories() as $id => $cat) {
            if ($cat['parent'] !== 0) {
                continue;
            }
            $own = self::overrides()[$id][$entityId] ?? [];
            [$effApp, $effTol] = Category::effectiveAppetite($id, $entityId);
            $rows[] = [
                'id'                => $id,
                'name'              => $cat['name'],
                'default_appetite'  => $cat['appetite_level'],
                'default_tolerance' => $cat['tolerance_level'],
                'appetite'          => $own['appetite_level'] ?? '',
                'tolerance'         => $own['tolerance_level'] ?? '',
                'statement'         => $own['appetite_statement'] ?? '',
                'eff_appetite'      => Scale::badge($effApp ?: null),
                'eff_tolerance'     => Scale::badge($effTol ?: null),
            ];
        }
        $own = self::ownThresholds($entityId);
        $effective = self::impactThresholds($entityId);
        $thresholds = [];
        foreach (self::THRESHOLD_LEVELS as $lvl) {
            $thresholds[] = ['level' => $lvl, 'label' => Scale::impacts()[$lvl], 'value' => $own[$lvl],
                             'effective' => $effective[$lvl] !== null ? Scale::money($effective[$lvl]) : ''];
        }
        TemplateRenderer::getInstance()->display('@erm/entity_config.html.twig', [
            'policy'     => self::policyScreen($entityId),
            'neglect'    => self::neglectScreen($entityId),
            'standards'  => Standards::configScreen($entityId),
            'thresholds' => $thresholds,
            'inherited_thresholds' => !array_filter($own, fn($v) => $v !== null) && array_filter($effective, fn($v) => $v !== null),
            'entity_id'  => $entityId,
            'prefix'     => self::ownPrefix($entityId),
            'eff_prefix' => self::prefixFor($entityId),
            'rows'       => $rows,
            'levels'     => Scale::levels(),
            'api_acceptance' => ApiSettings::acceptanceAllowed(),
            'can_edit'   => Session::haveRight(self::$rightname, UPDATE),
            'action'     => plugin_erm_url('front/entityconfig.form.php'),
        ]);
        return true;
    }

    /**
     * Everything the review policy section needs, ready to show (the template holds no logic). One-shot screen
     * state set by front/reviewpolicy.form.php (a chosen starting point, a bring-forward waiting for confirmation)
     * is read and cleared here.
     *
     * @return array<string,mixed>
     */
    private static function policyScreen(int $entityId): array
    {
        $state = $_SESSION['erm_review_policy_ui'][$entityId] ?? [];
        unset($_SESSION['erm_review_policy_ui'][$entityId]);

        $presetLabels = self::presetLabels();
        $pendingName = (string) ($state['preset'] ?? '');
        $pending = null;
        if (isset($presetLabels[$pendingName])) {
            $pending = ReviewPolicyConfig::presetCells($pendingName, $entityId);
        }
        $config = new self();
        $ownDays = $config->getFromDBByCrit(['entities_id' => $entityId]) && $config->fields['event_review_days'] !== null
            ? (string) (int) $config->fields['event_review_days'] : '';
        $preview = ReviewPolicyConfig::previewBeyond($entityId);
        $confirm = null;
        if (!empty($state['confirm']) && $preview['count'] > 0) {
            $dry = ReviewPolicyConfig::applyBringForward($entityId);
            $confirm = ['moved' => $dry['moved'], 'skipped' => $dry['skipped']];
        }
        return [
            'rows'          => ReviewPolicyConfig::matrixView($entityId, $pending),
            'levels'        => Scale::levels(),
            'level_keys'    => ReviewPolicy::LEVELS,
            'origins'       => ['own' => __('This entity', 'erm'), 'inherited' => __('Inherited', 'erm'), 'starter' => __('Starter value', 'erm')],
            'presets'       => $presetLabels,
            'pending'       => $pending !== null ? $presetLabels[$pendingName] : '',
            'event_days'    => $ownDays,
            'event_days_eff' => ReviewPolicyConfig::eventDays($entityId),
            'has_policy'    => ReviewPolicyConfig::hasPolicy($entityId),
            'preview_count' => $preview['count'],
            'confirm'       => $confirm,
            'action'        => plugin_erm_url('front/reviewpolicy.form.php'),
        ];
    }

    /**
     * Neglected-risk deadlines section of the entity tab, ready to show.
     *
     * @return array<string,mixed>
     */
    private static function neglectScreen(int $entityId): array
    {
        return [
            'rows'       => NeglectConfig::matrixView($entityId),
            'level_keys' => array_keys(NeglectPolicy::DEFAULT_DAYS),
            'levels'     => Scale::levels(),
            'origins'    => ['own' => __('This entity', 'erm'), 'inherited' => __('Inherited', 'erm'), 'starter' => __('Starter value', 'erm')],
            'can_edit'   => NeglectConfig::canConfigure($entityId),
            'action'     => plugin_erm_url('front/neglectpolicy.form.php'),
            'list_url'   => Neglected::getSearchURL(),
        ];
    }

    /** @return array<string,string> wizard starting point key => label */
    public static function presetLabels(): array
    {
        return [
            'standard'  => __('Standard (starter values)', 'erm'),
            'demanding' => __('Demanding (half the time)', 'erm'),
            'annual'    => __('Annual (everything once a year)', 'erm'),
        ];
    }

    /**
     * Entity followed by its ancestors, closest first.
     *
     * @return list<int>
     */
    public static function entityChain(int $entityId): array
    {
        if (isset(self::$entityChains[$entityId])) {
            return self::$entityChains[$entityId];
        }
        $startId = $entityId;
        $chain = [];
        $entity = new Entity();
        $guard = 0;
        while ($entityId >= 0 && $guard++ < 30 && !in_array($entityId, $chain, true)) {
            $chain[] = $entityId;
            if ($entityId === 0 || !$entity->getFromDB($entityId)) {
                break;
            }
            $entityId = (int) $entity->fields['entities_id'];
        }
        return self::$entityChains[$startId] = $chain;
    }

    /**
     * Category followed by its ancestors, closest first.
     *
     * @return list<int>
     */
    public static function categoryChain(int $categoryId): array
    {
        $chain = [];
        $cats = self::categories();
        while ($categoryId > 0 && isset($cats[$categoryId]) && !in_array($categoryId, $chain, true)) {
            $chain[] = $categoryId;
            $categoryId = $cats[$categoryId]['parent'];
        }
        return $chain;
    }

    /**
     * Categories indexed by id.
     *
     * @return array<int, array{name:string, parent:int, key:string, appetite_level:string, tolerance_level:string}>
     */
    public static function categories(): array
    {
        global $DB;
        if (self::$categories === null) {
            self::$categories = [];
            foreach ($DB->request(['FROM' => Category::getTable(), 'ORDER' => 'completename']) as $row) {
                self::$categories[(int) $row['id']] = [
                    'name'            => (string) $row['completename'],
                    'parent'          => (int) $row['plugin_erm_categories_id'],
                    'key'             => (string) ($row['erm_key'] ?? ''),
                    'appetite_level'  => (string) $row['appetite_level'],
                    'tolerance_level' => (string) $row['tolerance_level'],
                ];
            }
        }
        return self::$categories;
    }

    /**
     * The categories an entity can use: its own and those of its ancestors shared with the child entities.
     * Same shape as categories(). Categories of other entities are not included, names neither.
     *
     * @return array<int, array{name:string, parent:int, key:string, appetite_level:string, tolerance_level:string}>
     */
    public static function categoriesVisibleFrom(int $entityId): array
    {
        global $DB;
        if (!isset(self::$visibleCategories[$entityId])) {
            $ids = [];
            foreach (
                $DB->request([
                'SELECT' => 'id',
                'FROM' => Category::getTable(),
                'WHERE' => getEntitiesRestrictCriteria(Category::getTable(), 'entities_id', $entityId, true),
                ]) as $row
            ) {
                $ids[(int) $row['id']] = true;
            }
            self::$visibleCategories[$entityId] = array_intersect_key(self::categories(), $ids);
        }
        return self::$visibleCategories[$entityId];
    }

    /**
     * Appetite overrides indexed by category then entity.
     *
     * @return array<int, array<int, array<string,string>>>
     */
    public static function overrides(): array
    {
        global $DB;
        if (self::$overrides === null) {
            self::$overrides = [];
            foreach ($DB->request(['FROM' => 'glpi_plugin_erm_appetites']) as $row) {
                self::$overrides[(int) $row['plugin_erm_categories_id']][(int) $row['entities_id']] = [
                    'appetite_level'     => (string) $row['appetite_level'],
                    'tolerance_level'    => (string) $row['tolerance_level'],
                    'appetite_statement' => (string) $row['appetite_statement'],
                ];
            }
        }
        return self::$overrides;
    }

    /** Clears the request caches (after saving). */
    public static function resetCache(): void
    {
        self::$overrides = null;
        self::$categories = null;
        self::$visibleCategories = [];
        self::$thresholds = [];
        self::$entityChains = [];
    }

    /**
     * Minimum amounts of impact levels 2-5 defined on the entity itself.
     *
     * @return array<int,float|null>
     */
    public static function ownThresholds(int $entityId): array
    {
        $config = new self();
        $found = $config->getFromDBByCrit(['entities_id' => $entityId]);
        $out = [];
        foreach (self::THRESHOLD_LEVELS as $lvl) {
            $v = $found ? ($config->fields["impact_{$lvl}"] ?? null) : null;
            $out[$lvl] = $v === null || $v === '' ? null : (float) $v;
        }
        return $out;
    }

    /**
     * Economic impact criteria of an entity: its own, or those of the closest parent defining any.
     *
     * @return array<int,float|null>
     */
    public static function impactThresholds(int $entityId): array
    {
        if (!isset(self::$thresholds[$entityId])) {
            $result = array_fill_keys(self::THRESHOLD_LEVELS, null);
            foreach (self::entityChain($entityId) as $id) {
                $own = self::ownThresholds($id);
                if (array_filter($own, fn($v) => $v !== null)) {
                    $result = $own;
                    break;
                }
            }
            self::$thresholds[$entityId] = $result;
        }
        return self::$thresholds[$entityId];
    }

    /** Prefix defined on the entity itself ('' when inherited). */
    public static function ownPrefix(int $entityId): string
    {
        $config = new self();
        return $config->getFromDBByCrit(['entities_id' => $entityId]) ? (string) $config->fields['code_prefix'] : '';
    }

    /** Effective prefix: the entity's one, or the closest parent's one, or the default. */
    public static function prefixFor(int $entityId): string
    {
        foreach (self::entityChain($entityId) as $id) {
            $prefix = self::ownPrefix($id);
            if ($prefix !== '') {
                return Numbering::normalizePrefix($prefix);
            }
        }
        return Numbering::DEFAULT_PREFIX;
    }

    /**
     * Saves the prefix and appetite overrides of an entity from the tab form.
     *
     * @param array<string,mixed> $post
     */
    public static function saveFromForm(int $entityId, array $post): bool
    {
        global $DB;
        // The screens check this too; the check here protects every other caller
        if (!Session::haveRight(self::$rightname, UPDATE) || !Session::haveAccessToEntity($entityId)) {
            Session::addMessageAfterRedirect(__('You are not allowed to change the ERM settings of this entity.', 'erm'), false, ERROR);
            return false;
        }
        $prefix = trim((string) ($post['code_prefix'] ?? ''));
        $prefix = $prefix === '' ? '' : Numbering::normalizePrefix($prefix);
        $values = ['code_prefix' => $prefix];
        $previous = null;
        foreach (self::THRESHOLD_LEVELS as $lvl) {
            $raw = trim((string) ($post['impact'][$lvl] ?? ''));
            $amount = $raw === '' ? 'NULL' : Validator::decimal($raw);
            if ($amount === false || ($amount !== 'NULL' && (float) $amount < 0)) {
                Session::addMessageAfterRedirect(sprintf(__('Invalid amount for impact "%s".', 'erm'), Scale::impacts()[$lvl]), false, ERROR);
                return false;
            }
            if ($amount !== 'NULL') {
                if ($previous !== null && (float) $amount <= $previous) {
                    Session::addMessageAfterRedirect(__('The minimum amounts must increase with the impact level.', 'erm'), false, ERROR);
                    return false;
                }
                $previous = (float) $amount;
            }
            $values["impact_{$lvl}"] = $amount;
        }
        if (isset($post['policy']) || array_key_exists('event_review_days', $post)) {
            if (!self::savePolicyFromForm($entityId, $post)) {
                return false;
            }
        }
        // One setting for the whole installation, shown on the root entity only
        if (
            $entityId === 0 && array_key_exists('api_acceptance', $post)
            && !ApiSettings::setAcceptanceAllowed((bool) $post['api_acceptance'])
        ) {
            return false;
        }
        $config = new self();
        if ($config->getFromDBByCrit(['entities_id' => $entityId])) {
            $config->update(['id' => $config->getID()] + $values);
        } elseif ($prefix !== '' || array_filter($values, fn($v) => $v !== 'NULL' && $v !== '')) {
            $config->add(['entities_id' => $entityId] + $values);
        }
        $levels = array_keys(Scale::levels());
        foreach ((array) ($post['appetite'] ?? []) as $categoryId => $values) {
            $categoryId = (int) $categoryId;
            if (!isset(self::categories()[$categoryId]) || !is_array($values)) {
                continue;
            }
            $app = in_array($values['appetite_level'] ?? '', $levels, true) ? $values['appetite_level'] : '';
            $tol = in_array($values['tolerance_level'] ?? '', $levels, true) ? $values['tolerance_level'] : '';
            $stmt = trim((string) ($values['appetite_statement'] ?? ''));
            $where = ['entities_id' => $entityId, 'plugin_erm_categories_id' => $categoryId];
            $old = $DB->request(['FROM' => 'glpi_plugin_erm_appetites', 'WHERE' => $where])->current();
            if (($old['appetite_level'] ?? '') !== $app || ($old['tolerance_level'] ?? '') !== $tol || ($old['appetite_statement'] ?? '') !== $stmt) {
                // Written directly to the table, so the change is recorded in the history of the entity by hand
                \Log::history($entityId, \Entity::class, [0, '', sprintf(__('ERM risk appetite changed for category "%s"', 'erm'), self::categories()[$categoryId]['name'])], '', \Log::HISTORY_LOG_SIMPLE_MESSAGE);
            }
            $DB->delete('glpi_plugin_erm_appetites', $where);
            if ($app !== '' || $tol !== '' || $stmt !== '') {
                $DB->insert('glpi_plugin_erm_appetites', $where + [
                    'appetite_level' => $app, 'tolerance_level' => $tol, 'appetite_statement' => $stmt,
                    'date_mod' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
                ]);
            }
        }
        self::resetCache();
        return true;
    }

    /**
     * Saves the review policy part of the form. Anything invalid is reported and nothing is saved.
     *
     * @param array<string,mixed> $post
     * @return bool false when the values were rejected
     */
    private static function savePolicyFromForm(int $entityId, array $post): bool
    {
        $cells = [];
        foreach ((array) ($post['policy'] ?? []) as $categoryId => $levels) {
            // Only the general row (0) and existing categories
            if ((int) $categoryId === 0 || isset(self::categoriesVisibleFrom($entityId)[(int) $categoryId])) {
                $cells[(int) $categoryId] = $levels;
            }
        }
        $rawDays = $post['event_review_days'] ?? '';
        $errors = [];
        $days = null;
        if (is_string($rawDays) && trim($rawDays) === '') {
            $days = null;
        } elseif (ReviewPolicy::validDays($rawDays) !== null) {
            $days = ReviewPolicy::validDays($rawDays);
        } else {
            $errors[] = ['code' => 'invalid_days', 'cell' => null];
        }
        if ($errors === []) {
            $result = ReviewPolicyConfig::saveMatrix($entityId, $cells, $days);
            $errors = $result['errors'];
        }
        foreach ($errors as $error) {
            Session::addMessageAfterRedirect(self::policyErrorText($error), false, ERROR);
        }
        return $errors === [];
    }

    /**
     * Text for an error code of the review policy.
     *
     * @param array{code:string, cell:?string} $error
     */
    private static function policyErrorText(array $error): string
    {
        if ($error['code'] === 'invalid_days') {
            return sprintf(__('The number of days for events must be a whole number from %1$d to %2$d.', 'erm'), 1, 365);
        }
        if ($error['code'] === 'not_allowed') {
            return __('You are not allowed to change the ERM settings of this entity.', 'erm');
        }
        // Screen messages are shown as HTML: names and keys are free text, so escape what is interpolated
        if ($error['code'] === 'unknown_category') {
            return sprintf(__('Unknown risk category "%s".', 'erm'), htmlescape((string) $error['cell']));
        }
        [$categoryId, $level] = array_pad(explode('.', (string) $error['cell'], 2), 2, '');
        $name = (int) $categoryId === 0 ? __('General', 'erm') : (self::categories()[(int) $categoryId]['name'] ?? $categoryId);
        if ($error['code'] === 'unknown_level') {
            return sprintf(
                __('Unknown risk level "%1$s" (category "%2$s").', 'erm'),
                htmlescape($level),
                htmlescape((string) $name)
            );
        }
        return sprintf(
            __('The months between reviews must be a whole number from %1$d to %2$d (category "%3$s", level %4$s).', 'erm'),
            ReviewPolicy::MIN_MONTHS,
            ReviewPolicy::MAX_MONTHS,
            htmlescape((string) $name),
            htmlescape((string) (Scale::levels()[$level] ?? $level))
        );
    }
}
