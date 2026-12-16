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

use Glpi\Http\Request;
use Session;

/**
 * Strict reading of what a write route receives: nothing is ignored or corrected, it is applied or refused.
 *
 * Only the `/ERM` routes use it; the screen keeps its own behaviour.
 */
final class ApiInput
{
    /** Properties of the schemas named differently from their column */
    private const COLUMNS = [
        'entity' => 'entities_id',
        'category' => 'plugin_erm_categories_id',
        'owner' => 'users_id',
        'group' => 'groups_id',
    ];

    private const DRY_RUN = 'dry_run';

    /** Longest value of a `text` column, in bytes */
    private const TEXT_BYTES = 65535;

    /** Name in the schema of a column */
    public static function field(string $column): string
    {
        $field = array_search($column, self::COLUMNS, true);
        return $field === false ? $column : $field;
    }

    /** @return array{code:string, field:?string, message:string} */
    public static function error(string $code, ?string $field, string $message): array
    {
        return ['code' => $code, 'field' => $field, 'message' => $message];
    }

    /** @return array{code:string, field:?string, message:string} */
    public static function invalid(string $field): array
    {
        return self::error('invalid_value', $field, sprintf(__('Invalid value in "%s".', 'erm'), $field));
    }

    /**
     * Whether the request asks for a simulation, from the body or the URL. Null when in doubt: an unknown value,
     * two places that disagree or a name that looks like `dry_run`. Nothing must be written then.
     */
    public static function dryRun(Request $request, bool $default = false): ?bool
    {
        $asked = [];
        foreach ([$request->getQueryParams(), $request->getParameters(), self::json($request) ?? []] as $source) {
            foreach ($source as $name => $value) {
                if ((string) $name === self::DRY_RUN) {
                    $flag = self::flag($value);
                    if ($flag === null) {
                        return null;
                    }
                    $asked[(int) $flag] = $flag;
                } elseif (strtolower((string) preg_replace('/[^a-z0-9]/i', '', (string) $name)) === 'dryrun') {
                    return null;
                }
            }
        }
        return match (count($asked)) {
            0 => $default,
            1 => reset($asked),
            default => null,
        };
    }

    /**
     * The fields of a JSON body, without `dry_run`. A body of another type and unknown URL parameters are refused.
     *
     * @return array{body: array<array-key,mixed>, errors: list<array{code:string, field:?string, message:string}>}
     */
    public static function body(Request $request): array
    {
        $errors = [];
        foreach (array_keys($request->getQueryParams()) as $name) {
            if ($name !== self::DRY_RUN) {
                $errors[] = self::error('unknown_field', (string) $name, sprintf(__('Unknown field: %s', 'erm'), $name));
            }
        }
        $body = self::json($request);
        if ($body === null) {
            // Form fields arrive as parameters that are not in the URL
            $form = array_diff_key($request->getParameters(), $request->getQueryParams(), [self::DRY_RUN => true]);
            if ((string) $request->getBody() !== '' || $form !== []) {
                $errors[] = self::error('invalid_value', null, __('The body of the request must be sent as application/json.', 'erm'));
            }
            $body = [];
        }
        unset($body[self::DRY_RUN]);
        return ['body' => $body, 'errors' => $errors];
    }

    /**
     * Translates the fields of a body, named as in the schema, into the input of the item.
     *
     * @param array<array-key,mixed> $body
     * @param array<string,mixed> $schema schema of the resource; `enum`, `minimum`, `maximum` and `maxLength` apply
     * @param array<string,mixed> $existing stored columns of the item being updated; empty for a new one
     * @param ?int $entity entity the related records are offered for, when it is not the one of the body or session
     * @return array{input: array<string,mixed>, errors: list<array{code:string, field:?string, message:string}>}
     */
    public static function map(array $body, array $schema, array $existing = [], ?int $entity = null): array
    {
        $input = [];
        $errors = [];
        $isNew = $existing === [];
        $entity ??= self::id($isNew ? ($body['entity'] ?? $_SESSION['glpiactive_entity'] ?? 0) : $existing['entities_id']);
        foreach ($body as $field => $value) {
            $field = (string) $field;
            $property = $schema['properties'][$field] ?? null;
            // The entity is chosen when the item is created
            if ($property === null || (!$isNew && $field === 'entity')) {
                $errors[] = self::error('unknown_field', $field, sprintf(__('Unknown field: %s', 'erm'), $field));
                continue;
            }
            if ($property['readOnly'] ?? false) {
                $errors[] = self::error('read_only_field', $field, sprintf(__('The field "%s" cannot be written.', 'erm'), $field));
                continue;
            }
            $column = self::COLUMNS[$field] ?? $field;
            $clean = match (true) {
                $property['type'] === 'object' => self::reference($field, $value, $entity, $existing[$column] ?? null),
                $property['type'] === 'integer' => self::integer($value, $property),
                $property['type'] === 'boolean' => ($flag = self::flag($value)) === null ? null : (int) $flag,
                $property['type'] === 'number' => self::number($value),
                ($property['format'] ?? '') === 'date' => self::date($value),
                default => self::text($field, $value, $property, $isNew),
            };
            if ($clean === null) {
                $errors[] = match (true) {
                    ($property['format'] ?? '') === 'date' => self::error('invalid_date', $field, sprintf(__('Invalid value in "%s".', 'erm'), $field)),
                    $field === 'name' && is_string($value) && trim($value) === ''
                        => self::error('name_required', $field, sprintf(__('The field "%s" is mandatory.', 'erm'), $field)),
                    default => self::invalid($field),
                };
                continue;
            }
            $input[$column] = $clean;
        }
        return ['input' => $input, 'errors' => $errors];
    }

    /** Whether a value of the input is not the stored one; all the ways of saying "empty" are the same. */
    public static function differs(mixed $new, mixed $stored): bool
    {
        $new = in_array($new, [null, 'NULL'], true) ? '' : (string) $new;
        $stored = (string) $stored;
        return is_numeric($new) && is_numeric($stored) ? (float) $new !== (float) $stored : $new !== $stored;
    }

    /** The decoded body when it was sent as JSON (the router has already refused a malformed one). */
    private static function json(Request $request): ?array
    {
        // Same test as the router, which only reads the body of these requests
        if (explode(';', $request->getHeaderLine('Content-Type'))[0] !== 'application/json') {
            return null;
        }
        $body = json_decode((string) $request->getBody(), true);
        return is_array($body) ? $body : null;
    }

    private static function flag(mixed $value): ?bool
    {
        return match (true) {
            in_array($value, [true, 1, '1', 'true'], true) => true,
            in_array($value, [false, 0, '0', 'false'], true) => false,
            default => null,
        };
    }

    /** A non negative integer, also as text of digits */
    public static function id(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        return is_string($value) && preg_match('/^\d{1,10}$/D', $value) === 1 ? (int) $value : null;
    }

    /** @param array<string,mixed> $property */
    private static function integer(mixed $value, array $property): ?int
    {
        $number = self::id($value);
        if ($number === null || $number < ($property['minimum'] ?? 0) || $number > ($property['maximum'] ?? PHP_INT_MAX)) {
            return null;
        }
        return $number;
    }

    private static function number(mixed $value): int|float|string|null
    {
        // The rules read the empty text as "no value"
        if ($value === null || $value === '') {
            return '';
        }
        // The amount columns hold 18 integer digits
        return (is_int($value) || is_float($value) || is_string($value)) && is_numeric($value) && abs((float) $value) < 1e18
            ? $value : null;
    }

    private static function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) !== 1) {
            return null;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    /** @param array<string,mixed> $property */
    private static function text(string $field, mixed $value, array $property, bool $isNew): ?string
    {
        if (isset($property['enum'])) {
            return is_string($value) && in_array($value, $property['enum'], true) ? $value : null;
        }
        $short = isset($property['maxLength']);
        if ($value === null) {
            return $short ? null : '';
        }
        if (!is_string($value)) {
            return null;
        }
        if (!$short) {
            return strlen($value) <= self::TEXT_BYTES ? $value : null;
        }
        $bare = trim($value);
        // GLPI stores the text "NULL" as no value; an empty code is only meaningful on a new item (assigned then)
        if (
            mb_strlen($value) > $property['maxLength'] || strcasecmp($bare, 'null') === 0
            || ($bare === '' && ($field === 'name' || !$isNew))
        ) {
            return null;
        }
        return $value;
    }

    /**
     * The id of a related record. A new value must be one the screen would offer for the entity of the item; 0 means
     * none.
     */
    private static function reference(string $field, mixed $value, ?int $entity, mixed $stored): ?int
    {
        global $DB;
        if ($field === 'entity') {
            // Existence is not checked here: the access check answers the same for a missing and an unreachable entity
            return self::id($value);
        }
        $id = $value === null ? 0 : self::id($value);
        if ($id === null) {
            return null;
        }
        // Without access to the entity the write is refused anyway, and nothing about it is told
        if ($id === 0 || ($stored !== null && $id === (int) $stored) || $entity === null || !Session::haveAccessToEntity($entity)) {
            return $id;
        }
        if ($field === 'owner') {
            $now = $_SESSION['glpi_currenttime'];
            $found = count($DB->request([
                'SELECT' => 'glpi_users.id',
                'FROM' => 'glpi_users',
                'INNER JOIN' => ['glpi_profiles_users' => ['ON' => ['glpi_profiles_users' => 'users_id', 'glpi_users' => 'id']]],
                'WHERE' => [
                    'glpi_users.id' => $id,
                    'glpi_users.is_deleted' => 0,
                    'glpi_users.is_active' => 1,
                    ['OR' => [['glpi_users.begin_date' => null], ['glpi_users.begin_date' => ['<', $now]]]],
                    ['OR' => [['glpi_users.end_date' => null], ['glpi_users.end_date' => ['>', $now]]]],
                ] + getEntitiesRestrictCriteria('glpi_profiles_users', '', $entity, true),
                'LIMIT' => 1,
            ]));
        } else {
            $table = $field === 'category' ? 'glpi_plugin_erm_categories' : 'glpi_groups';
            $found = countElementsInTable($table, ['id' => $id] + getEntitiesRestrictCriteria($table, '', $entity, true));
        }
        return $found > 0 ? $id : null;
    }
}
