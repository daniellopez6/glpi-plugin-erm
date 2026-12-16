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
use GlpiPlugin\Erm\Category;
use GlpiPlugin\Erm\Event;
use GlpiPlugin\Erm\Indicator;
use GlpiPlugin\Erm\IndicatorValue;
use GlpiPlugin\Erm\Review;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Risk;
use Group;
use User;

/**
 * API schemas of the ERM resources. Properties are named after the table columns, except the related objects.
 *
 * The `x-rights-conditions.read` of each schema is the only thing that restricts the rows read by GLPI's generic
 * search, in REST and in GraphQL. GraphQL does not check the right of the itemtype, so every condition must refuse a
 * user without it. Schemas without `x-itemtype` are never searched by GLPI: their routes check the parent themselves.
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
            'code' => self::string(),
            'name' => self::string(),
            'description' => self::string(),
            'entity' => self::entity(),
            'is_recursive' => self::boolean(),
            'is_deleted' => self::boolean(true),
            'category' => self::categoryReference(),
            'owner' => self::owner(),
            'group' => AbstractController::getDropdownTypeSchema(class: Group::class, full_schema: 'Group'),
            'causes' => self::string(),
            'consequences' => self::string(),
            ...self::assessment('inherent'),
            'existing_controls' => self::string(),
            'control_effectiveness' => self::string(),
            ...self::assessment('residual'),
            ...self::assessment('target'),
            'target_date' => self::date(),
            'economic_impact_min' => self::number(),
            'economic_impact_max' => self::number(),
            'velocity' => self::string(),
            'trend' => self::string(),
            'treatment' => self::string(),
            'status' => self::string(),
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
        return self::searchable(Action::class, self::ofVisibleRisks(), [
            'id' => self::id(),
            'plugin_erm_risks_id' => self::integer(),
            'entity' => self::entity(),
            'name' => self::string(),
            'owner' => self::owner(),
            'due_date' => self::date(),
            'status' => self::string(),
            'completion_date' => self::date(),
            'cost' => self::number(),
            'comment' => self::string(),
            'date_creation' => self::dateTime(),
            'date_mod' => self::dateTime(),
        ]);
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
            'conclusion' => self::string(),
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
            "{$kind}_probability" => self::integer(),
            "{$kind}_impact" => self::integer(),
            "{$kind}_score" => self::integer(true),
            "{$kind}_level" => self::string(true),
        ];
    }

    private static function entity(): array
    {
        return AbstractController::getDropdownTypeSchema(class: Entity::class, full_schema: 'Entity');
    }

    private static function categoryReference(): array
    {
        return AbstractController::getDropdownTypeSchema(class: Category::class, full_schema: 'ERMCategory');
    }

    /**
     * Just {id,name}, without `x-full-schema`: GLPI's User schema has no `name` in GraphQL, and would let a query
     * go from a risk into the whole user record.
     */
    private static function owner(): array
    {
        return AbstractController::getDropdownTypeSchema(class: User::class, field: 'users_id');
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
