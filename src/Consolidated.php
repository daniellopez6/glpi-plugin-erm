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
use Plugin;
use Session;

/**
 * Integrated risk map: corporate risks (ERM) together with the information security (ISMS) and supplier risks of
 * GLPI GRC Manager, consolidated by level, and coherence check between a corporate risk and its linked risks.
 * GRC Manager data is only read, and each source only when the plugin is active and GRC Manager itself lets the user
 * view it.
 */
class Consolidated extends CommonGLPI
{
    public const GRC_RISK = 'GlpiPlugin\\Grcmanager\\Risk';
    public const GRC_SUPPLIER_RISK = 'GlpiPlugin\\Grcmanager\\SupplierRisk';

    public static function getTypeName($nb = 0)
    {
        return __('Integrated risk map', 'erm');
    }

    public static function getMenuName()
    {
        return self::getTypeName();
    }

    public static function getIcon()
    {
        return 'ti ti-stack-2';
    }

    public static function canView(): bool
    {
        return Risk::canView();
    }

    public static function getSearchURL($full = true)
    {
        return plugin_erm_url('front/consolidated.php', $full);
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }
        return ['title' => self::getMenuName(), 'page' => self::getSearchURL(false), 'icon' => self::getIcon()];
    }

    /** Optional GRC Manager classes are resolved at runtime (they are not known to static analysis). */
    private static function hasClass(string $class): bool
    {
        return class_exists($class);
    }

    /**
     * GRC Manager sources ERM reads: key => [table, class, columns that must exist, columns of which one must exist].
     *
     * @return array<string, array{0:string, 1:string, 2:list<string>, 3:list<string>}>
     */
    private static function grcSources(): array
    {
        $required = ['id', 'title', 'entities_id'];
        $levels = ['residual_level', 'risk_level'];
        return [
            'isms'      => ['glpi_plugin_grcmanager_risks', self::GRC_RISK, $required, $levels],
            'suppliers' => ['glpi_plugin_grcmanager_supplierrisks', self::GRC_SUPPLIER_RISK, $required, $levels],
        ];
    }

    /**
     * The source is present with the columns ERM needs, and the current user may view it in GRC Manager itself.
     *
     * @param list<string> $required
     * @param list<string> $oneOf
     */
    private static function grcSourceReadable(string $table, string $class, array $required, array $oneOf): bool
    {
        global $DB;
        if (!$DB->tableExists($table) || !GrcAccess::canRead($class)) {
            return false;
        }
        foreach ($required as $field) {
            if (!$DB->fieldExists($table, $field)) {
                return false;
            }
        }
        foreach ($oneOf as $field) {
            if ($DB->fieldExists($table, $field)) {
                return true;
            }
        }
        return !$oneOf;
    }

    /**
     * Which GRC Manager sources (isms, suppliers) the current user may see in the integrated map.
     *
     * @return array<string,bool>
     */
    public static function grcReadable(): array
    {
        // Memoized per request, user and active profile (the answer cannot change inside one of those)
        $key = (int) Session::getLoginUserID() . '/' . (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        if (isset(self::$readableCache[$key])) {
            return self::$readableCache[$key];
        }
        $out = ['isms' => false, 'suppliers' => false];
        if (Plugin::isPluginActive('grcmanager')) {
            foreach (self::grcSources() as $source => [$table, $class, $required, $oneOf]) {
                $out[$source] = self::grcSourceReadable($table, $class, $required, $oneOf);
            }
        }
        return self::$readableCache[$key] = $out;
    }

    /** @var array<string, array<string,bool>> */
    private static array $readableCache = [];

    public static function resetCache(): void
    {
        self::$readableCache = [];
    }

    /** GRC Manager is installed, active and at least one of its risk sources is readable by the current user. */
    public static function grcAvailable(): bool
    {
        return in_array(true, self::grcReadable(), true);
    }

    /**
     * ISMS and supplier risks of GRC Manager in the visible entities, each source only when the user may view it.
     *
     * @return array{isms: list<array<string,mixed>>, suppliers: list<array<string,mixed>>}
     */
    public static function grcRisks(): array
    {
        global $DB;
        $out = ['isms' => [], 'suppliers' => []];
        $readable = self::grcReadable();
        foreach (self::grcSources() as $key => [$table, $itemtype]) {
            if (!$readable[$key]) {
                continue;
            }
            foreach ($DB->request(['FROM' => $table, 'WHERE' => getEntitiesRestrictCriteria($table, '', '', true)]) as $r) {
                $out[$key][] = [
                    'id'       => (int) $r['id'],
                    'title'    => (string) $r['title'],
                    'level'    => Consolidation::grcLevel($r),
                    'owner'    => !empty($r['users_id']) ? getUserName((int) $r['users_id']) : '',
                    'entity'   => \Dropdown::getDropdownName('glpi_entities', (int) $r['entities_id']),
                    'url'      => self::hasClass($itemtype) ? $itemtype::getFormURLWithID((int) $r['id']) : '',
                ];
            }
        }
        return $out;
    }

    /**
     * Data of the integrated map (also used by the Board report).
     *
     * @return array<string,mixed>
     */
    public static function data(): array
    {
        global $DB;
        $erm = Risk::activeRisks();
        $grc = self::grcRisks();
        $readable = self::grcReadable();
        $sources = [
            'erm'       => ['label' => __('Corporate risks (ERM)', 'erm'), 'rows' => []],
            'isms'      => ['label' => __('Information security risks (ISMS)', 'erm'), 'rows' => $grc['isms']],
            'suppliers' => ['label' => __('Supplier risks', 'erm'), 'rows' => $grc['suppliers']],
        ];
        foreach ($erm as $r) {
            $sources['erm']['rows'][] = ['id' => (int) $r['id'], 'title' => $r['code'] . ' ' . $r['name'], 'level' => DrillFilter::level($r),
                                        'owner' => $r['users_id'] ? getUserName((int) $r['users_id']) : '',
                                        'entity' => \Dropdown::getDropdownName('glpi_entities', (int) $r['entities_id']),
                                        'url' => Risk::getFormURLWithID((int) $r['id'])];
        }
        $counts = [];
        $top = [];
        foreach ($sources as $key => $src) {
            $counts[$key] = array_fill_keys(Scale::LEVELS, 0) + ['total' => count($src['rows'])];
            foreach ($src['rows'] as $row) {
                if (isset($counts[$key][$row['level']])) {
                    $counts[$key][$row['level']]++;
                }
                if (in_array($row['level'], ['high', 'critical'], true)) {
                    $top[] = $row + ['source' => $src['label'], 'source_key' => $key];
                }
            }
        }
        usort($top, fn($a, $b) => Scale::rank($b['level']) <=> Scale::rank($a['level']) ?: strcmp($a['title'], $b['title']));

        // Coherence: corporate risks assessed below the ISMS / supplier risks linked to them
        $incoherent = [];
        if ($erm && ($grc['isms'] || $grc['suppliers'])) {
            $levels = ['isms' => array_column($grc['isms'], null, 'id'), 'suppliers' => array_column($grc['suppliers'], null, 'id')];
            $links = [];
            $iter = $DB->request(['FROM' => Risk_Item::getTable(), 'WHERE' => [
                'plugin_erm_risks_id' => array_column($erm, 'id'), 'itemtype' => [self::GRC_RISK, self::GRC_SUPPLIER_RISK],
            ]]);
            foreach ($iter as $l) {
                $key = $l['itemtype'] === self::GRC_RISK ? 'isms' : 'suppliers';
                if (isset($levels[$key][(int) $l['items_id']])) {
                    $links[(int) $l['plugin_erm_risks_id']][] = $levels[$key][(int) $l['items_id']];
                }
            }
            foreach ($erm as $r) {
                $linked = $links[(int) $r['id']] ?? [];
                if (Consolidation::belowLinked(DrillFilter::level($r), array_column($linked, 'level'))) {
                    $incoherent[] = ['risk' => $r, 'level' => DrillFilter::level($r),
                                     'highest' => Consolidation::highest(array_column($linked, 'level')), 'linked' => $linked];
                }
            }
        }
        return ['sources' => $sources, 'counts' => $counts, 'top' => $top, 'incoherent' => $incoherent,
                'grc' => in_array(true, $readable, true), 'grc_readable' => $readable, 'grc_installed' => Plugin::isPluginActive('grcmanager')];
    }

    public static function show(): void
    {
        $data = self::data();
        foreach ($data['incoherent'] as &$i) {
            $i['level_badge'] = Scale::badge($i['level']);
            $i['highest_badge'] = Scale::badge($i['highest']);
        }
        unset($i);
        foreach ($data['top'] as &$t) {
            $t['badge'] = Scale::badge($t['level']);
        }
        unset($t);
        TemplateRenderer::getInstance()->display('@erm/consolidated.html.twig', $data + [
            'levels'      => Scale::levels(),
            'level_color' => array_combine(Scale::LEVELS, array_map([Scale::class, 'color'], Scale::LEVELS)),
            'drill_url'   => Dashboard::drillURL(),
            'risk_url'    => Risk::getFormURL(),
            'grc_urls'    => [
                'isms'      => self::hasClass(self::GRC_RISK) ? (self::GRC_RISK)::getSearchURL() : '',
                'suppliers' => self::hasClass(self::GRC_SUPPLIER_RISK) ? (self::GRC_SUPPLIER_RISK)::getSearchURL() : '',
            ],
        ]);
    }
}
