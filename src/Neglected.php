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
 * Neglected risks screen: risks that responsible people leave untreated, most urgent first, with the deadlines
 * form of the entity tab and a preview of the notices the next run would send (only for who can configure).
 */
class Neglected extends CommonGLPI
{
    public static string $rightname = Rights::RISK;

    /** Most notices listed in the preview. */
    private const PREVIEW_LIMIT = 50;

    public static function getTypeName($nb = 0)
    {
        return __('Neglected risks', 'erm');
    }

    public static function getMenuName()
    {
        return self::getTypeName();
    }

    public static function getIcon()
    {
        return 'ti ti-alarm';
    }

    public static function canView(): bool
    {
        return Rights::canReadSome();
    }

    public static function getSearchURL($full = true)
    {
        return plugin_erm_url('front/neglected.php', $full);
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }
        return ['title' => self::getMenuName(), 'page' => self::getSearchURL(false), 'icon' => self::getIcon()];
    }

    /**
     * Text of each escalation level (shown next to the number, never colour only).
     *
     * @return array<int, string>
     */
    public static function escalationLabels(): array
    {
        return [
            1 => __('Level 1: the owner is told', 'erm'),
            2 => __('Level 2: the group or supervisor is told', 'erm'),
            3 => __('Level 3: the Committee is told', 'erm'),
        ];
    }

    /**
     * Filters of the screen from the query string (entity 0 is the root entity; absent or empty means no entity filter). Unknown values are dropped; an entity the user cannot see is ignored.
     *
     * @param array<string,mixed> $get
     * @return array{entities_id?:int, level?:string, reason?:string}
     */
    public static function filters(array $get): array
    {
        $filters = [];
        $entity = $get['entities_id'] ?? null;
        if (is_scalar($entity) && ctype_digit((string) $entity) && Session::haveAccessToEntity((int) $entity)) {
            $filters['entities_id'] = (int) $entity;
        }
        $level = $get['level'] ?? null;
        if (is_string($level) && isset(Scale::levels()[$level])) {
            $filters['level'] = $level;
        }
        $reason = $get['reason'] ?? null;
        if (is_string($reason) && in_array($reason, NeglectRules::REASONS, true)) {
            $filters['reason'] = $reason;
        }
        return $filters;
    }

    /**
     * Saves the deadlines form of an entity tab. The caller has already checked nothing: the right is checked here.
     *
     * @param array<string,mixed> $post
     * @return array{saved:int, messages:list<string>} messages are ready to show (HTML safe)
     * @throws AccessDeniedHttpException without the right to configure the entity
     */
    public static function saveFromPost(int $entityId, array $post): array
    {
        if (!NeglectConfig::canConfigure($entityId)) {
            throw new AccessDeniedHttpException();
        }
        $cells = [];
        foreach ((array) ($post['neglect'] ?? []) as $key => $levels) {
            if (is_array($levels)) {
                $cells[(string) $key] = array_map(fn($v) => is_scalar($v) ? trim((string) $v) : $v, $levels);
            }
        }
        $result = NeglectConfig::saveMatrix($entityId, $cells);
        return ['saved' => $result['saved'], 'messages' => array_map([self::class, 'errorText'], $result['errors'])];
    }

    /**
     * Text for an error code of the deadlines matrix (HTML safe: names and keys are free text).
     *
     * @param array{code:string, cell:?string} $error
     */
    public static function errorText(array $error): string
    {
        if ($error['code'] === 'not_allowed') {
            return __('You are not allowed to change the ERM settings of this entity.', 'erm');
        }
        if ($error['code'] === 'unknown_category') {
            return sprintf(__('Unknown risk category "%s".', 'erm'), htmlescape((string) $error['cell']));
        }
        [$key, $level] = array_pad(explode('.', (string) $error['cell'], 2), 2, '');
        $name = $key === NeglectConfig::GENERAL ? __('General', 'erm') : $key;
        if ($error['code'] === 'unknown_level') {
            return sprintf(__('Unknown risk level "%1$s" (category "%2$s").', 'erm'), htmlescape($level), htmlescape($name));
        }
        return sprintf(
            __('The days must be a whole number from %1$d to %2$d (category "%3$s", level %4$s).', 'erm'),
            1,
            365,
            htmlescape($name),
            htmlescape((string) (Scale::levels()[$level] ?? $level))
        );
    }

    /**
     * Rows of the screen: the neglected risks with everything the template prints (no logic in the template).
     *
     * @param array{entities_id?:int, level?:string, reason?:string} $filters
     * @return list<array<string,mixed>>
     */
    public static function rows(array $filters, string $today): array
    {
        $reasons = NeglectRules::reasonLabels();
        $levels = self::escalationLabels();
        $rows = [];
        foreach (NeglectedRisks::list($filters, $today) as $r) {
            $rows[] = [
                'id'          => $r['risk_id'],
                'name'        => $r['name'],
                'entity'      => \Dropdown::getDropdownName('glpi_entities', $r['entities_id']),
                'badge'       => Scale::badge($r['level']),
                'owner'       => $r['owner_id'] > 0 ? getUserName($r['owner_id']) : '',
                'escalation'  => $r['escalation_level'],
                'escalation_label' => $levels[$r['escalation_level']] ?? '',
                'deadline'    => $r['deadline'],
                'reasons'     => array_map(fn(array $x) => [
                    'label' => $reasons[$x['reason']] ?? $x['reason'],
                    'days'  => $x['days'],
                    'since' => $x['since'],
                ], $r['reasons']),
            ];
        }
        return $rows;
    }

    /**
     * What the next run would notify, for who can configure the ERM settings. Same filters as the list.
     *
     * @param array{entities_id?:int, level?:string, reason?:string} $filters
     * @param array<int, string> $names risk id => name
     * @return array{items:list<array<string,mixed>>, total:int}
     */
    private static function preview(array $filters, string $today, array $names): array
    {
        $reasons = NeglectRules::reasonLabels();
        $plan = Escalation::plan($today, $filters);
        $items = [];
        foreach (array_slice($plan, 0, self::PREVIEW_LIMIT) as $n) {
            $items[] = [
                'risk'       => $names[$n['risk_id']] ?? '#' . $n['risk_id'],
                'risk_id'    => $n['risk_id'],
                'level'      => $n['level'],
                'reason'     => $reasons[$n['reason']] ?? $n['reason'],
                'recipients' => implode(', ', array_map(fn(int $u) => getUserName($u), $n['recipients'])),
            ];
        }
        return ['items' => $items, 'total' => count($plan)];
    }

    /** @param array<string,mixed> $get */
    public static function show(array $get = [], ?string $today = null): void
    {
        if (!self::canView()) {
            throw new AccessDeniedHttpException();
        }
        $today ??= date('Y-m-d');
        $filters = self::filters($get);
        $rows = self::rows($filters, $today);

        $preview = null;
        if (Session::haveRight(Rights::CONFIG, UPDATE)) {
            $preview = self::preview($filters, $today, array_column($rows, 'name', 'id'));
        }
        $entities = [];
        foreach (array_keys($_SESSION['glpiactiveentities'] ?? []) as $id) {
            $entities[(int) $id] = \Dropdown::getDropdownName('glpi_entities', (int) $id);
        }
        asort($entities);

        TemplateRenderer::getInstance()->display('@erm/neglected.html.twig', [
            'rows'        => $rows,
            'filters'     => $filters + ['entities_id' => null, 'level' => '', 'reason' => ''],
            'entities'    => $entities,
            'levels'      => Scale::levels(),
            'reasons'     => NeglectRules::reasonLabels(),
            'escalations' => self::escalationLabels(),
            'preview'     => $preview,
            'risk_url'    => Risk::getFormURL(),
            'action'      => self::getSearchURL(),
            'help_url'    => Help::getSearchURL() . '#faq',
        ]);
    }
}
