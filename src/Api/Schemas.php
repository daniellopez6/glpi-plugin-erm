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

namespace GlpiPlugin\Erm\Api;

use Entity;
use Glpi\Api\HL\Controller\AbstractController;
use Glpi\Api\HL\Doc\Schema;
use GlpiPlugin\Erm\Action;
use GlpiPlugin\Erm\Action_Item;
use GlpiPlugin\Erm\ActionExecution;
use GlpiPlugin\Erm\Category;
use GlpiPlugin\Erm\Event;
use GlpiPlugin\Erm\Indicator;
use GlpiPlugin\Erm\IndicatorValue;
use GlpiPlugin\Erm\NeglectRules;
use GlpiPlugin\Erm\Review;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Risk;
use GlpiPlugin\Erm\Scale;
use Group;
use User;

/**
 * API schemas of the ERM resources. Properties are named after the table columns, except the related objects.
 *
 * The `x-rights-conditions.read` of each searchable schema restricts its rows, in REST and in GraphQL, and must
 * refuse a user without the right to view the itemtype. Schemas without `x-itemtype` are not searched: their routes
 * check the parent themselves.
 */
final class Schemas
{
    private const VERSION = '2.0';

    /** @return array<string,mixed> */
    public static function risk(): array
    {
        return self::searchable(Risk::class, static function (): array|bool {
            if (!Risk::canView()) {
                return false;
            }
            return Rights::onlyOwn() ? ['WHERE' => Rights::ownCriteria('_')] : true;
        }, [
            'id' => self::id(),
            'code' => self::shortString(32),
            'name' => self::shortString(255),
            'description' => self::string(),
            'entity' => self::entity(),
            'is_recursive' => self::boolean() + ['description' => 'Shared with the child entities. Defaults to false when a risk is created.'],
            'is_deleted' => self::boolean(true),
            'category' => self::categoryReference(),
            'owner' => self::owner(),
            'group' => self::related(Group::class),
            'causes' => self::string(),
            'consequences' => self::string(),
            ...self::assessment('inherent'),
            'existing_controls' => self::string(),
            'control_effectiveness' => self::choice(Scale::effectiveness()),
            ...self::assessment('residual'),
            ...self::assessment('target'),
            'target_date' => self::date(),
            'economic_impact_min' => self::number(),
            'economic_impact_max' => self::number(),
            'velocity' => self::choice(Scale::velocities()),
            'trend' => self::choice(Scale::trends()),
            'treatment' => self::choice(Scale::treatments()),
            'status' => self::choice(Scale::statuses()),
            'justification' => self::string(),
            'users_id_acceptance' => self::integer(true),
            'date_acceptance' => self::dateTime(),
            'acceptance_valid_until' => self::date(),
            'review_date' => self::date(),
            'last_review_date' => self::date(),
            'date_creation' => self::dateTime(),
            'date_mod' => self::dateTime(),
        ]);
    }

    /** @return array<string,mixed> */
    public static function action(): array
    {
        return ['description' => 'Treatment action of a risk. Reads (list and detail) also carry "execution", read only and computed '
            . 'from the work associated to the action: see ERMActionExecution. It is not a property to filter or sort on, and GraphQL does not return it.']
            + self::searchable(Action::class, self::ofVisibleRisks(), [
            'id' => self::id(),
            'plugin_erm_risks_id' => self::integer(),
            'entity' => self::entity(),
            'name' => self::string(),
            'owner' => self::owner(),
            'due_date' => self::date(),
            'status' => self::choice(Scale::actionStatuses()),
            'completion_date' => self::date(),
            'cost' => self::number(),
            'comment' => self::string(),
            'date_creation' => self::dateTime(),
            'date_mod' => self::dateTime(),
        ]);
    }

    /**
     * The "execution" of an action: documentation only (no itemtype, so it is not searched). The reads of the
     * actions add it from one batch for the whole page, as the search would otherwise compute it row by row.
     *
     * @return array<string,mixed>
     */
    public static function actionExecution(): array
    {
        $count = self::integer(true);
        $day = self::date(true) + ['nullable' => true, 'description' => 'Y-m-d, or null when there is none'];
        return self::child('Status of the work associated to an action, computed and never stored. It does not change the declared status of the action', [
            'status' => self::string(true) + ['enum' => ActionExecution::STATUSES],
            'declared' => self::string(true) + ['description' => 'Declared status of the action'],
            'flags' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => self::string(true) + ['enum' => ActionExecution::FLAGS]],
            'counts' => ['type' => Schema::TYPE_OBJECT, 'readOnly' => true, 'properties' => [
                'total' => $count, 'closed' => $count, 'started' => $count, 'notStarted' => $count, 'removed' => $count,
                'overdue' => $count, 'unassigned' => $count,
            ]],
            'workClosedOn' => $day,
            'onTime' => self::boolean(true) + ['nullable' => true, 'description' => 'null when it cannot be told (no date on the action, or the closing date is unknown)'],
            'nextDue' => $day,
        ]);
    }

    /**
     * A link of an action with a ticket or a project task. Documentation of GET /Action/{id}/Item, which only lists
     * the links of work the user can see.
     *
     * @return array<string,mixed>
     */
    public static function actionItem(): array
    {
        $day = self::date(true) + ['nullable' => true, 'description' => 'Y-m-d, or null when there is none'];
        return self::child('Work associated to an action', [
            'id' => self::integer(true) + ['description' => 'Id of the link, the one DELETE /Action/{id}/Item/{linkId} takes'],
            'itemtype' => self::string() + ['enum' => Action_Item::getLinkableItemtypes()],
            'items_id' => self::integer(),
            'state' => self::string(true) + ['enum' => ['missing', 'removed', 'closed', 'started', 'not_started']],
            'dueDate' => $day,
            'closedOn' => $day,
            'comment' => self::string(),
        ]);
    }

    /**
     * A neglected risk, as GET /Risk/Neglected lists it. Documentation only (no itemtype): the route reads the rows
     * with the rules of the screen.
     *
     * @return array<string,mixed>
     */
    public static function neglectedRisk(): array
    {
        $reasons = ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => ['type' => Schema::TYPE_OBJECT, 'properties' => [
            'reason' => self::reasonKey(),
            'since' => self::date(true) + ['description' => 'Y-m-d the reason started'],
            'days' => self::integer(true) + ['description' => 'Days since then'],
        ]]];
        return self::child(
            'Risk that the people responsible leave untreated, most urgent first. A risk is listed once at least one reason reached its deadline',
            [
                'id' => self::integer(true),
                'name' => self::string(true),
                'entities_id' => self::integer(true),
                'level' => self::string(true) + ['enum' => array_keys(Scale::levels()), 'description' => 'Residual level, else inherent, else medium'],
                'owner_id' => self::integer(true) + ['description' => '0 when the risk has no owner'],
                'deadline_days' => self::integer(true) + ['description' => 'Days a reason may last before the first notice, from the deadlines matrix'],
                'escalation_level' => self::integer(true) + ['minimum' => 1, 'maximum' => 3,
                    'description' => '1 the owner, 2 the group or supervisor, 3 the Committee (the highest over the reasons)'],
                'urgency' => self::number(true) + ['description' => 'Higher first'],
                'reasons' => $reasons,
            ]
        ) + ['example' => [
            'id' => 12, 'name' => 'Supplier of backups without contract', 'entities_id' => 0, 'level' => 'high', 'owner_id' => 7,
            'deadline_days' => 15, 'escalation_level' => 2, 'urgency' => 2.4,
            'reasons' => [['reason' => 'overdue_review', 'since' => '2026-10-01', 'days' => 36]],
        ]];
    }

    /**
     * Result of POST /Risk/Neglected/Escalate: the notices a run would send (dry run) or sent.
     *
     * @return array<string,mixed>
     */
    public static function escalationRun(): array
    {
        return self::child(
            'Notices of an escalation run. With dryRun true nothing is sent or written and sent is 0. sent is also 0 when the administrator has not enabled notifications',
            [
                'ok' => self::boolean(true),
                'dryRun' => self::boolean(true),
                'sent' => self::integer(true),
                'plan' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => ['type' => Schema::TYPE_OBJECT, 'properties' => [
                    'risk_id' => self::integer(true),
                    'level' => self::integer(true) + ['minimum' => 1, 'maximum' => 3],
                    'reason' => self::reasonKey(),
                    'days' => self::integer(true),
                    'recipients' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => self::integer(true)],
                ]]],
            ]
        ) + ['example' => [
            'ok' => true, 'dryRun' => true, 'sent' => 0,
            'plan' => [['risk_id' => 12, 'level' => 2, 'reason' => 'overdue_review', 'days' => 36, 'recipients' => [7, 3]]],
        ]];
    }

    /** @return array<string,mixed> */
    private static function standardHead(): array
    {
        return [
            'key' => self::string(true) + ['description' => 'Shipped standards use their own key (iso9001); custom ones start with custom:'],
            'number' => self::string(true),
            'title' => self::string(true),
            'managed_in_grc' => self::boolean(true) + ['description' => 'True when the standard is managed in GRC Manager: it has no areas here'],
            'custom' => self::boolean(true) + ['description' => 'Defined by the organization'],
        ];
    }

    /**
     * A standard of the catalogue, as GET /Standards lists it. Documentation only (no itemtype).
     *
     * @return array<string,mixed>
     */
    public static function standard(): array
    {
        return self::child(
            'Standard of the catalogue available to an entity. The shipped content is a draft to be validated by someone who knows the standard and a guide that does not replace it',
            self::standardHead() + [
                'active' => self::boolean(true) + ['description' => 'Active for the entity asked'],
                'area_count' => self::integer(true),
            ]
        ) + ['example' => [
            'key' => 'iso9001', 'number' => 'ISO 9001', 'title' => 'Quality management systems', 'managed_in_grc' => false,
            'custom' => false, 'active' => true, 'area_count' => 10,
        ]];
    }

    /**
     * Result of GET /Standards/{key}/Coverage.
     *
     * @return array<string,mixed>
     */
    public static function standardCoverage(): array
    {
        $state = self::string(true) + ['enum' => ['uncovered', 'at_risk', 'covered']];
        $risk = ['type' => Schema::TYPE_OBJECT, 'properties' => [
            'id' => self::integer(true),
            'name' => self::string(true),
            'state' => self::string(true) + ['enum' => ['treated', 'untreated', 'pending'], 'description' => 'Treatment state of the risk'],
            'gaps' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'nullable' => true, 'items' => self::string(true) + ['enum' => ['review', 'work']],
                'description' => 'What keeps a treated risk from being demonstrable: review (no recorded review whose next date has not passed), work (no non-cancelled action with a started or closed linked ticket or project task). Closed and accepted risks have none. Empty when nothing is missing; null when the risk is not treated'],
        ]];
        $area = ['type' => Schema::TYPE_OBJECT, 'properties' => [
            'key' => self::string(true),
            'name' => self::string(true),
            'summary' => self::string(true),
            'state' => $state + ['description' => 'uncovered: no readable risk linked; at_risk: some linked risk is untreated; covered: otherwise'],
            'evidence' => self::string(true) + ['nullable' => true, 'enum' => ['proven', 'unproven'], 'description' => 'proven: every treated risk of the area is closed, accepted, or in treatment with a recorded review whose next date has not passed and a non-cancelled action with a started or closed linked ticket or project task; unproven: some is not, or none is treated; null when the area is not covered'],
            'counts' => ['type' => Schema::TYPE_OBJECT, 'readOnly' => true, 'properties' => [
                'treated' => self::integer(true), 'untreated' => self::integer(true), 'pending' => self::integer(true),
            ]],
            'risks' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => $risk],
        ]];
        return self::child(
            'Coverage of an active standard by the risks the user can read. A standard managed in GRC Manager has no areas and a summary of zeros',
            [
                'standard' => ['type' => Schema::TYPE_OBJECT, 'readOnly' => true, 'properties' => self::standardHead()],
                'summary' => ['type' => Schema::TYPE_OBJECT, 'readOnly' => true, 'properties' => [
                    'uncovered' => self::integer(true), 'at_risk' => self::integer(true), 'covered' => self::integer(true),
                ]],
                'evidence_summary' => ['type' => Schema::TYPE_OBJECT, 'readOnly' => true, 'description' => 'Covered areas by evidence; zeros for a standard managed in GRC Manager', 'properties' => [
                    'proven' => self::integer(true), 'unproven' => self::integer(true),
                ]],
                'areas' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => $area],
            ]
        ) + ['example' => [
            'standard' => ['key' => 'iso9001', 'number' => 'ISO 9001', 'title' => 'Quality management systems', 'managed_in_grc' => false, 'custom' => false],
            'summary' => ['uncovered' => 8, 'at_risk' => 1, 'covered' => 1],
            'evidence_summary' => ['proven' => 1, 'unproven' => 0],
            'areas' => [[
                'key' => 'supplier_control', 'name' => 'Supplier control', 'summary' => 'Risks of depending on suppliers whose quality is not checked.',
                'state' => 'at_risk', 'evidence' => null, 'counts' => ['treated' => 0, 'untreated' => 1, 'pending' => 0],
                'risks' => [['id' => 12, 'name' => 'Supplier of backups without contract', 'state' => 'untreated', 'gaps' => null]],
            ], [
                'key' => 'document_control', 'name' => 'Document control', 'summary' => 'Risks of working with outdated documents.',
                'state' => 'covered', 'evidence' => 'proven', 'counts' => ['treated' => 1, 'untreated' => 0, 'pending' => 0],
                'risks' => [['id' => 7, 'name' => 'Outdated procedures in use', 'state' => 'treated', 'gaps' => []]],
            ]],
        ]];
    }

    /**
     * Result of GET /Standards/Overview.
     *
     * @return array<string,mixed>
     */
    public static function standardsOverview(): array
    {
        $figures = [
            'full' => self::integer(true), 'partial' => self::integer(true), 'none' => self::integer(true), 'total' => self::integer(true),
        ];
        $theme = ['type' => Schema::TYPE_OBJECT, 'readOnly' => true, 'properties' => $figures + ['risks' => self::integer(true)]];
        $row = ['type' => Schema::TYPE_OBJECT, 'properties' => [
            'key' => self::string(true),
            'number' => self::string(true),
            'title' => self::string(true),
            'basis' => self::string(true) + ['enum' => ['grc', 'areas'], 'description' => 'grc: figures from the last effectiveness test of each control in GRC Manager; areas: from the areas covered by the risks'],
        ] + $figures + [
            'themes' => ['type' => Schema::TYPE_OBJECT, 'readOnly' => true, 'description' => 'Only when basis is grc: figures per Annex theme (A.5 to A.8)', 'properties' => [
                'A.5' => $theme, 'A.6' => $theme, 'A.7' => $theme, 'A.8' => $theme,
            ]],
        ]];
        return self::child(
            'One row per active standard with how many of its areas or controls are fully covered, partially covered or not covered. A standard managed in GRC Manager appears only when the user may read its controls and tests',
            ['standards' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => $row]]
        ) + ['example' => [
            'standards' => [[
                'key' => 'iso9001', 'number' => 'ISO 9001', 'title' => 'Quality management systems', 'basis' => 'areas',
                'full' => 1, 'partial' => 1, 'none' => 8, 'total' => 10,
            ], [
                'key' => 'iso27001', 'number' => 'ISO/IEC 27001', 'title' => 'Information security management', 'basis' => 'grc',
                'full' => 3, 'partial' => 1, 'none' => 4, 'total' => 8,
                'themes' => [
                    'A.5' => ['full' => 2, 'partial' => 0, 'none' => 1, 'total' => 3, 'risks' => 2],
                    'A.6' => ['full' => 1, 'partial' => 0, 'none' => 1, 'total' => 2, 'risks' => 0],
                    'A.7' => ['full' => 0, 'partial' => 1, 'none' => 1, 'total' => 2, 'risks' => 1],
                    'A.8' => ['full' => 0, 'partial' => 0, 'none' => 1, 'total' => 1, 'risks' => 0],
                ],
            ]],
        ]];
    }

    /** @return array<string,mixed> */
    private static function linkedArea(bool $withStatus): array
    {
        $out = [
            'standard' => self::string(true),
            'area' => self::string(true),
            'standard_number' => self::string(true),
            'standard_title' => self::string(true),
            'area_name' => self::string(true),
            'summary' => self::string(true),
        ];
        if ($withStatus) {
            $out += [
                'orphan' => self::boolean(true) + ['description' => 'True when the area is no longer in the catalog (name and summary are then the key)'],
                'standard_active' => self::boolean(true) + ['description' => 'False when the standard was deactivated for the entity of the risk'],
            ];
        }
        return $out;
    }

    /**
     * Result of GET /Risk/{id}/StandardAreas.
     *
     * @return array<string,mixed>
     */
    public static function standardLinks(): array
    {
        return self::child(
            'Standard areas of a risk and the suggestions of the active standards for its category (proposals: nothing is linked by them)',
            [
                'risk_id' => self::integer(true),
                'links' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => ['type' => Schema::TYPE_OBJECT, 'properties' => self::linkedArea(true)]],
                'suggestions' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => ['type' => Schema::TYPE_OBJECT, 'properties' => self::linkedArea(false)]],
            ]
        ) + ['example' => [
            'risk_id' => 12,
            'links' => [[
                'standard' => 'iso9001', 'area' => 'supplier_control', 'standard_number' => 'ISO 9001', 'standard_title' => 'Quality management systems',
                'area_name' => 'Supplier control', 'summary' => 'Risks of depending on suppliers whose quality is not checked.',
                'orphan' => false, 'standard_active' => true,
            ]],
            'suggestions' => [[
                'standard' => 'iso37001', 'area' => 'third_parties', 'standard_number' => 'ISO 37001', 'standard_title' => 'Anti-bribery management systems',
                'area_name' => 'Third parties', 'summary' => 'Risks of improper payments through intermediaries.',
            ]],
        ]];
    }

    /**
     * Result of PUT /Risk/{id}/StandardAreas.
     *
     * @return array<string,mixed>
     */
    public static function standardLinksResult(): array
    {
        $error = ['type' => Schema::TYPE_OBJECT, 'properties' => [
            'code' => self::string(true),
            'standard' => self::string(true) + ['nullable' => true],
            'area' => self::string(true) + ['nullable' => true],
            'field' => self::string(true) + ['nullable' => true],
            'message' => self::string(true),
        ]];
        return self::child(
            'Result of replacing the standard areas of a risk. With dryRun true nothing is written; saved counts the links added and removed those taken away',
            [
                'ok' => self::boolean(true),
                'dryRun' => self::boolean(true),
                'saved' => self::integer(true),
                'removed' => self::integer(true),
                'removedLinks' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => ['type' => Schema::TYPE_OBJECT, 'properties' => [
                    'standard' => self::string(true), 'area' => self::string(true),
                ]], 'description' => 'Pairs stored for the risk that were not sent: removed, or that would be removed in a simulation'],
                'errors' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => $error],
            ]
        ) + ['example' => [
            'ok' => true, 'dryRun' => true, 'saved' => 1, 'removed' => 1,
            'removedLinks' => [['standard' => 'iso9001', 'area' => 'gone_area']], 'errors' => [],
        ]];
    }

    /**
     * Result of GET /Entity/{id}/Standards.
     *
     * @return array<string,mixed>
     */
    public static function standardActivation(): array
    {
        $nullableBool = self::boolean(true) + ['nullable' => true];
        return self::child(
            'Activation of the standards of an entity and where it comes from',
            [
                'entity' => ['type' => Schema::TYPE_OBJECT, 'readOnly' => true, 'properties' => ['id' => self::integer(true), 'name' => self::string(true)]],
                'standards' => ['type' => Schema::TYPE_ARRAY, 'readOnly' => true, 'items' => ['type' => Schema::TYPE_OBJECT, 'properties' => self::standardHead() + [
                    'explicit' => $nullableBool + ['description' => 'Choice of this entity: true, false, or null when it inherits'],
                    'effective' => self::boolean(true) + ['description' => 'What applies; inactive when nobody chose'],
                    'source_entity' => self::integer(true) + ['nullable' => true, 'description' => 'Entity whose choice applies; null when none has chosen'],
                ]]],
            ]
        ) + ['example' => [
            'entity' => ['id' => 2, 'name' => 'Branch'],
            'standards' => [[
                'key' => 'iso9001', 'number' => 'ISO 9001', 'title' => 'Quality management systems', 'managed_in_grc' => false, 'custom' => false,
                'explicit' => null, 'effective' => true, 'source_entity' => 0,
            ]],
        ]];
    }

    private static function reasonKey(): array
    {
        return self::string(true) + ['enum' => NeglectRules::REASONS];
    }

    /** @return array<string,mixed> */
    public static function indicator(): array
    {
        return self::searchable(Indicator::class, self::ofVisibleRisks(), [
            'id' => self::id(),
            'plugin_erm_risks_id' => self::integer(),
            'name' => self::string(),
            'unit' => self::string(),
            'direction' => self::string(),
            'threshold_warning' => self::number(),
            'threshold_critical' => self::number(),
            'frequency' => self::string(),
            'source' => self::string(),
            'savedsearches_id' => self::integer(),
            'owner' => self::owner(),
            'comment' => self::string(),
            'date_creation' => self::dateTime(),
            'date_mod' => self::dateTime(),
        ]);
    }

    /** @return array<string,mixed> */
    public static function event(): array
    {
        return self::searchable(Event::class, static fn(): bool => Event::canView(), [
            'id' => self::id(),
            'name' => self::string(),
            'description' => self::string(),
            'root_cause' => self::string(),
            'entity' => self::entity(),
            'is_recursive' => self::boolean(),
            'is_deleted' => self::boolean(true),
            'event_type' => self::string(),
            'status' => self::string(),
            'occurrence_date' => self::date(),
            'detection_date' => self::date(),
            'category' => self::categoryReference(),
            'owner' => self::owner(),
            'gross_loss' => self::number(),
            'recoveries' => self::number(),
            'net_loss' => self::number(true),
            'date_creation' => self::dateTime(),
            'date_mod' => self::dateTime(),
        ]);
    }

    /**
     * The parent category is a plain id: an object joined to the same table would overwrite, in the search results,
     * the fields of the parents that are listed too.
     *
     * @return array<string,mixed>
     */
    public static function category(): array
    {
        return self::searchable(Category::class, static fn(): bool => Category::canView(), [
            'id' => self::id(),
            'name' => self::string(),
            'completename' => self::string(true),
            'plugin_erm_categories_id' => self::integer(),
            'level' => self::integer(true),
            'entity' => self::entity(),
            'is_recursive' => self::boolean(),
            'comment' => self::string(),
            'appetite_level' => self::string(),
            'tolerance_level' => self::string(),
            'appetite_statement' => self::string(),
            'date_creation' => self::dateTime(),
            'date_mod' => self::dateTime(),
        ]);
    }

    /** @return array<string,mixed> */
    public static function review(): array
    {
        return self::child(Review::getTypeName(1), [
            'id' => self::id(),
            'plugin_erm_risks_id' => self::integer(),
            'review_date' => self::date(),
            'owner' => self::reference('users_id'),
            'participants' => self::string(),
            'conclusion' => self::choice(Review::conclusions()),
            'comment' => self::string(),
            ...self::assessment('inherent'),
            ...self::assessment('residual'),
            'target_score' => self::integer(true),
            'target_level' => self::string(true),
            'status' => self::string(true),
            'treatment' => self::string(true),
            'next_review_date' => self::date(),
            'due_date' => self::date(true),
            'date_creation' => self::dateTime(),
        ]);
    }

    /** @return array<string,mixed> */
    public static function indicatorValue(): array
    {
        return self::child(IndicatorValue::getTypeName(1), [
            'id' => self::id(),
            'plugin_erm_indicators_id' => self::integer(),
            'value_date' => self::date(),
            'value' => self::number(),
            'comment' => self::string(),
            'date_creation' => self::dateTime(),
        ]);
    }

    /** Condition of the children of a risk: only those of the risks the user can see (entities and "see own"). */
    private static function ofVisibleRisks(): callable
    {
        return static fn(): array|bool => Risk::canView()
            ? ['WHERE' => ['_.plugin_erm_risks_id' => Rights::visibleRisksSubQuery()]]
            : false;
    }

    /**
     * @param class-string<\CommonDBTM> $itemtype
     * @param callable():(array<string,mixed>|bool) $rows rows the user may read, asked on every search
     * @param array<string,mixed> $properties
     * @return array<string,mixed>
     */
    private static function searchable(string $itemtype, callable $rows, array $properties): array
    {
        return [
            'x-version-introduced' => self::VERSION,
            'x-itemtype' => $itemtype,
            'x-rights-conditions' => ['read' => $rows],
            'type' => Schema::TYPE_OBJECT,
            'properties' => $properties,
        ];
    }

    /**
     * @param array<string,mixed> $properties
     * @return array<string,mixed>
     */
    private static function child(string $description, array $properties): array
    {
        return ['x-version-introduced' => self::VERSION, 'description' => $description,
            'type' => Schema::TYPE_OBJECT, 'properties' => $properties];
    }

    /** @return array<string,mixed> score fields of an assessment; all but the two ratings are computed */
    private static function assessment(string $kind): array
    {
        return [
            "{$kind}_probability" => self::rating(),
            "{$kind}_impact" => self::rating(),
            "{$kind}_score" => self::integer(true),
            "{$kind}_level" => self::string(true),
        ];
    }

    private static function entity(): array
    {
        return self::related(Entity::class);
    }

    private static function categoryReference(): array
    {
        return self::related(Category::class);
    }

    private static function owner(): array
    {
        return self::related(User::class, 'users_id');
    }

    /**
     * A related record as {id,name}. No `x-full-schema`: only these two fields may be selected or filtered on.
     *
     * @param class-string<\CommonDBTM> $class
     * @return array<string,mixed>
     */
    private static function related(string $class, ?string $column = null): array
    {
        return AbstractController::getDropdownTypeSchema(class: $class, field: $column);
    }

    /** An {id,name} object of a schema that GLPI does not search (no join). */
    private static function reference(string $column): array
    {
        return ['type' => Schema::TYPE_OBJECT, 'x-field' => $column,
            'properties' => ['id' => self::integer(), 'name' => self::string(true)]];
    }

    private static function id(): array
    {
        return self::integer(true);
    }

    private static function integer(bool $readOnly = false): array
    {
        return ['type' => Schema::TYPE_INTEGER, 'format' => Schema::FORMAT_INTEGER_INT64, 'readOnly' => $readOnly];
    }

    /** A rating of the 5x5 scales; 0 is "not assessed" */
    private static function rating(): array
    {
        return self::integer() + ['minimum' => 0, 'maximum' => 5];
    }

    /** A text of a limited length */
    private static function shortString(int $maxLength): array
    {
        return self::string() + ['maxLength' => $maxLength];
    }

    /** @param array<string,string> $options one of the lists of Scale */
    private static function choice(array $options): array
    {
        return self::string() + ['enum' => array_map('strval', array_keys($options))];
    }

    private static function number(bool $readOnly = false): array
    {
        return ['type' => Schema::TYPE_NUMBER, 'format' => Schema::FORMAT_NUMBER_DOUBLE, 'readOnly' => $readOnly];
    }

    private static function string(bool $readOnly = false): array
    {
        return ['type' => Schema::TYPE_STRING, 'readOnly' => $readOnly];
    }

    private static function boolean(bool $readOnly = false): array
    {
        return ['type' => Schema::TYPE_BOOLEAN, 'readOnly' => $readOnly];
    }

    private static function date(bool $readOnly = false): array
    {
        return ['type' => Schema::TYPE_STRING, 'format' => Schema::FORMAT_STRING_DATE, 'readOnly' => $readOnly];
    }

    /** Timestamps are always set by GLPI or by the plugin. */
    private static function dateTime(): array
    {
        return ['type' => Schema::TYPE_STRING, 'format' => Schema::FORMAT_STRING_DATE_TIME, 'readOnly' => true];
    }
}
