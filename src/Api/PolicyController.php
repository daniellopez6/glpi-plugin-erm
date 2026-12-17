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

use Glpi\Api\HL\Controller\AbstractController;
use Glpi\Api\HL\Doc as Doc;
use Glpi\Api\HL\Route;
use Glpi\Api\HL\RouteVersion;
use Glpi\Http\JSONResponse;
use Glpi\Http\Request;
use Glpi\Http\Response;
use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\ReviewPolicy;
use GlpiPlugin\Erm\ReviewPolicyConfig;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Risk;
use Session;

/**
 * Review policy routes of the ERM plugin in the high-level API.
 *
 * Reading needs the right to view the ERM settings, writing (also a simulation) the right to change them. Both need
 * access to the entity. An entity the user cannot reach and one that does not exist are answered the same way.
 */
#[Route(path: '/ERM', requirements: ['id' => '\d+'], tags: ['ERM'])]
#[Doc\Route(
    parameters: [
        new Doc\Parameter(name: 'id', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER), location: Doc\Parameter::LOCATION_PATH),
    ]
)]
final class PolicyController extends AbstractController
{
    #[Route(path: '/Entity/{id}/ReviewPolicy', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(description: 'Review policy of an entity: months between reviews by root category and risk level, and the days an event counts')]
    public function getPolicy(Request $request): Response
    {
        $id = (int) $request->getAttribute('id');
        if (!Session::haveRight(Rights::CONFIG, READ) || !Session::haveAccessToEntity($id)) {
            return new JSONResponse(['errors' => [self::forbidden()]], 403);
        }
        $entity = new \Entity();
        if (!$entity->getFromDB($id)) {
            return new JSONResponse(['errors' => [self::forbidden()]], 403);
        }
        $own = new EntityConfig();
        $ownDays = $own->getFromDBByCrit(['entities_id' => $id]) && $own->fields['event_review_days'] !== null
            ? (int) $own->fields['event_review_days'] : null;
        return new JSONResponse([
            'entity' => ['id' => $id, 'name' => (string) $entity->fields['name']],
            'eventDays' => ['own' => $ownDays, 'effective' => ReviewPolicyConfig::eventDays($id)],
            'rows' => ReviewPolicyConfig::matrixView($id),
        ]);
    }

    #[Route(path: '/Entity/{id}/ReviewPolicy', methods: ['PUT'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Save cells of the review policy of an entity. Cells not sent are not touched, a null cell inherits. '
            . 'event_review_days is only changed when it is sent (null inherits). With dry_run it is validated and nothing is stored',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\Schema(type: Doc\Schema::TYPE_OBJECT, properties: [
                'cells' => new Doc\Schema(type: Doc\Schema::TYPE_OBJECT, extra_data: ['description' => '{categoryId:{level:months|null}}; category 0 is the general row']),
                'event_review_days' => new Doc\Schema(type: Doc\Schema::TYPE_INTEGER, extra_data: ['nullable' => true]),
            ]), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function putPolicy(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request);
        if ($dryRun === null) {
            return self::refuse(true, ApiInput::invalid('dry_run'));
        }
        $id = (int) $request->getAttribute('id');
        if (!ReviewPolicyConfig::canConfigure($id) || !self::entityExists($id)) {
            return self::refuse($dryRun, self::forbidden());
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        $cells = [];
        $days = null;
        $keepDays = !array_key_exists('event_review_days', $body);
        foreach ($body as $field => $value) {
            $field = (string) $field;
            if ($field === 'cells') {
                [$cells, $shape] = self::cells($value, $id, self::sentAsList($request));
                array_push($errors, ...$shape);
            } elseif ($field === 'event_review_days') {
                if ($value !== null && !is_int($value)) {
                    $errors[] = ApiInput::invalid($field);
                }
                $days = is_int($value) ? $value : null;
            } else {
                $errors[] = ApiInput::error('unknown_field', $field, sprintf(__('Unknown field: %s', 'erm'), $field));
            }
        }
        if ($errors !== []) {
            return self::refuse($dryRun, ...$errors);
        }
        return ApiWriter::response(ApiWriter::run($dryRun, static function () use ($id, $cells, $days, $keepDays): int|false {
            try {
                $result = ReviewPolicyConfig::saveMatrix($id, $cells, $days, $keepDays);
            } catch (\RuntimeException) {
                // The reason, when there is one, was recorded by the item that refused
                return false;
            }
            foreach ($result['errors'] as $error) {
                $field = $error['cell'] !== null ? 'cells.' . $error['cell'] : ($error['code'] === 'invalid_days' ? 'event_review_days' : null);
                Issues::record($error['code'], $field, self::message($error, $id));
            }
            return $result['ok'] ? $id : false;
        }), 200);
    }

    #[Route(path: '/ReviewPolicy/Preset/{name}', methods: ['GET'], requirements: ['name' => '[^/]+'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Cells of a starting point (standard, demanding or annual) for the categories of an entity (query parameter entity, '
            . 'the active entity by default). Nothing is saved: send them with PUT',
        parameters: [
            new Doc\Parameter(name: 'entity', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER)),
            new Doc\Parameter(name: 'name', schema: new Doc\Schema(type: Doc\Schema::TYPE_STRING), location: Doc\Parameter::LOCATION_PATH),
        ]
    )]
    public function getPreset(Request $request): Response
    {
        if (!Session::haveRight(Rights::CONFIG, READ)) {
            return new JSONResponse(['errors' => [self::forbidden()]], 403);
        }
        $params = $request->getQueryParams();
        $unknown = array_diff(array_keys($params), ['entity']);
        if ($unknown !== []) {
            $field = (string) reset($unknown);
            return new JSONResponse(['errors' => [ApiInput::error('unknown_field', $field, sprintf(__('Unknown field: %s', 'erm'), $field))]], 422);
        }
        // The categories are those of an entity: the one asked for or the active one
        $entity = array_key_exists('entity', $params) ? ApiInput::id($params['entity']) : (int) ($_SESSION['glpiactive_entity'] ?? 0);
        if ($entity !== null && !Session::haveAccessToEntity($entity)) {
            return new JSONResponse(['errors' => [self::forbidden()]], 403);
        }
        if ($entity === null) {
            return new JSONResponse(['errors' => [ApiInput::invalid('entity')]], 422);
        }
        $name = (string) $request->getAttribute('name');
        try {
            $cells = ReviewPolicyConfig::presetCells($name, $entity);
        } catch (\InvalidArgumentException) {
            return new JSONResponse(['errors' => [['code' => 'unknown_preset', 'field' => null,
                'message' => __('The review policy starting point does not exist.', 'erm')]]], 404);
        }
        // An object, also when it only has the general row
        return new JSONResponse(['name' => $name, 'cells' => (object) $cells]);
    }

    #[Route(path: '/Entity/{id}/ReviewPolicy/BringForward', methods: ['POST'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Bring forward the next review of the risks beyond the policy, to today plus their months. '
            . 'It is a simulation unless dry_run is sent as false. Ids only include risks the user can see; counts are totals',
        parameters: [
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function bringForward(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request, true);
        if ($dryRun === null) {
            return self::outcome(true, [ApiInput::invalid('dry_run')]);
        }
        $id = (int) $request->getAttribute('id');
        // Also for a simulation: it tells what the policy does to risks of the entity
        if (!ReviewPolicyConfig::canConfigure($id) || !self::entityExists($id)) {
            return self::outcome($dryRun, [self::forbidden()]);
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        foreach (array_keys($body) as $field) {
            $errors[] = ApiInput::error('unknown_field', (string) $field, sprintf(__('Unknown field: %s', 'erm'), $field));
        }
        if ($errors !== []) {
            return self::outcome($dryRun, $errors);
        }
        global $DB;
        // Like the other routes: nothing left over from an earlier operation, nothing left behind
        Issues::reset();
        EntityConfig::resetCache();
        ReviewPolicyConfig::resetCache();
        $DB->beginTransaction();
        try {
            $result = ReviewPolicyConfig::applyBringForward($id, $dryRun);
            $DB->commit();
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        } finally {
            Issues::reset();
            EntityConfig::resetCache();
            ReviewPolicyConfig::resetCache();
        }
        if (!$result['ok']) {
            return self::outcome($dryRun, [self::forbidden()]);
        }
        // Defence in depth: the ids of a risk that cannot be seen are never sent
        $visible = static function (array $ids): array {
            $out = [];
            foreach ($ids as $riskId) {
                $risk = new Risk();
                if ($risk->getFromDB($riskId) && $risk->can($riskId, READ)) {
                    $out[] = $riskId;
                }
            }
            return $out;
        };
        return self::outcome($dryRun, [], $result['moved'], $result['skipped'], $visible($result['ids']), $visible($result['skippedIds']));
    }

    /**
     * @return array{0:array<int|string,mixed>, 1:list<array{code:string, field:?string, message:string}>}
     */
    private static function cells(mixed $value, int $entityId, bool $asList): array
    {
        // An object keyed by category id: a JSON array would take its positions for categories
        if (!is_array($value) || $asList) {
            return [[], [ApiInput::invalid('cells')]];
        }
        $errors = [];
        foreach ($value as $category => $levels) {
            if (!is_array($levels)) {
                $errors[] = ApiInput::invalid('cells.' . $category);
                continue;
            }
            foreach ($levels as $level => $months) {
                // Only null inherits
                if ($months === '') {
                    $errors[] = ApiInput::error('invalid_months', 'cells.' . $category . '.' . $level, self::message(['code' => 'invalid_months', 'cell' => $category . '.' . $level], $entityId));
                }
            }
        }
        return [$value, $errors];
    }

    /**
     * Whether `cells` came as a JSON array. Decoded as an array, an object keyed 0..n-1 is the same as a list, so the
     * body is read again keeping objects apart.
     */
    private static function sentAsList(Request $request): bool
    {
        $raw = json_decode((string) $request->getBody());
        return $raw instanceof \stdClass && isset($raw->cells) && is_array($raw->cells);
    }

    private static function entityExists(int $id): bool
    {
        return (new \Entity())->getFromDB($id);
    }

    /** @param array{code:string, cell:?string} $error */
    private static function message(array $error, int $entityId): string
    {
        $cell = (string) $error['cell'];
        [$categoryId, $level] = array_pad(explode('.', $cell, 2), 2, '');
        $name = (int) $categoryId === 0 ? __('General', 'erm') : (EntityConfig::categoriesVisibleFrom($entityId)[(int) $categoryId]['name'] ?? (string) $categoryId);
        return match ($error['code']) {
            'invalid_days' => sprintf(__('The number of days for events must be a whole number from %1$d to %2$d.', 'erm'), 1, 365),
            'not_allowed' => __('You do not have the right to make this change.', 'erm'),
            'unknown_category' => sprintf(__('Unknown risk category "%s".', 'erm'), $cell),
            'unknown_level' => sprintf(__('Unknown risk level "%1$s" (category "%2$s").', 'erm'), $level, $name),
            default => sprintf(
                __('The months between reviews must be a whole number from %1$d to %2$d (category "%3$s", level %4$s).', 'erm'),
                ReviewPolicy::MIN_MONTHS,
                ReviewPolicy::MAX_MONTHS,
                $name,
                $level
            ),
        };
    }

    /** @return array{code:string, field:null, message:string} */
    private static function forbidden(): array
    {
        return ['code' => 'not_allowed', 'field' => null, 'message' => __('You do not have the right to make this change.', 'erm')];
    }

    /** @param array{code:string, field:?string, message:string} ...$errors */
    private static function refuse(bool $dryRun, array ...$errors): Response
    {
        return ApiWriter::response(ApiWriter::rejected($dryRun, array_values($errors)), 200);
    }

    /**
     * @param list<array{code:string, field:?string, message:string}> $errors
     * @param list<int> $ids
     * @param list<int> $skippedIds
     */
    private static function outcome(bool $dryRun, array $errors, int $moved = 0, int $skipped = 0, array $ids = [], array $skippedIds = []): Response
    {
        $codes = array_column($errors, 'code');
        $status = match (true) {
            $errors === [] => 200,
            in_array('not_allowed', $codes, true) => 403,
            default => 422,
        };
        return new JSONResponse(['ok' => $errors === [], 'dryRun' => $dryRun, 'id' => null, 'moved' => $moved, 'skipped' => $skipped,
            'ids' => $ids, 'skippedIds' => $skippedIds, 'errors' => $errors, 'warnings' => []], $status);
    }
}
