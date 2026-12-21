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
use GlpiPlugin\Erm\Escalation;
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\Neglected;
use GlpiPlugin\Erm\NeglectConfig;
use GlpiPlugin\Erm\NeglectedRisks;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Scale;
use Session;

/**
 * Neglected risks in the high-level API: the list, the on-demand escalation and the deadlines matrix.
 *
 * The rules are the ones of the screen and the daily automatic action; nothing here depends on the browser session.
 * A real escalation needs the right to change the ERM settings and never the right to accept risks, so service and AI
 * accounts, which do not have it, cannot be given a way to accept anything through this route.
 */
#[Route(path: '/ERM', requirements: ['id' => '\d+'], tags: ['ERM'])]
#[Doc\Route(
    parameters: [
        new Doc\Parameter(name: 'id', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER), location: Doc\Parameter::LOCATION_PATH),
    ]
)]
final class NeglectController extends AbstractController
{
    private const FILTERS = ['entities_id', 'level', 'reason'];

    protected static function getRawKnownSchemas(string $api_version): array
    {
        return [
            'ERMNeglectedRisk' => Schemas::neglectedRisk(),
            'ERMEscalationRun' => Schemas::escalationRun(),
        ];
    }

    #[Route(path: '/Risk/Neglected', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Risks that the people responsible leave untreated (stalled state, overdue review or action, no treatment), most urgent first. '
            . 'Only risks the user can read. Filters: entities_id (the entity and its children), level (low, medium, high, critical), '
            . 'reason (stalled_state, overdue_review, overdue_action, no_treatment). An invalid filter is answered 422, an entity out of reach 403',
        parameters: [
            new Doc\Parameter(name: 'entities_id', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER)),
            new Doc\Parameter(name: 'level', schema: new Doc\Schema(type: Doc\Schema::TYPE_STRING)),
            new Doc\Parameter(name: 'reason', schema: new Doc\Schema(type: Doc\Schema::TYPE_STRING)),
        ],
        responses: [new Doc\Response(new Doc\SchemaReference('ERMNeglectedRisk[]'))]
    )]
    public function listNeglected(Request $request): Response
    {
        if (!Rights::canReadSome()) {
            return self::getAccessDeniedErrorResponse();
        }
        ['filters' => $filters, 'errors' => $errors] = self::filters($request->getQueryParams());
        if ($errors !== []) {
            return new JSONResponse(['errors' => $errors], self::statusOf($errors));
        }
        $items = [];
        foreach (NeglectedRisks::list($filters) as $r) {
            $items[] = [
                'id' => $r['risk_id'], 'name' => $r['name'], 'entities_id' => $r['entities_id'], 'level' => $r['level'],
                'owner_id' => $r['owner_id'], 'deadline_days' => $r['deadline'], 'escalation_level' => $r['escalation_level'],
                'urgency' => (float) $r['urgency'], 'reasons' => $r['reasons'],
            ];
        }
        return new JSONResponse($items);
    }

    #[Route(path: '/Risk/Neglected/Escalate', methods: ['POST'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Notices of the escalation of neglected risks: who would be told, at which level and why. It is a simulation unless dry_run is sent as false: '
            . 'a simulation needs read access only and sends and writes nothing. A real run needs the right to change the ERM settings of the entities '
            . '(never the right to accept risks), tells the people of the plan if the administrator enabled notifications, and records each notice. '
            . 'The daily automatic action does this for every entity; this call is for on-demand use and runs with the rights of the user. '
            . 'Optional filters in the body: entities_id, level, reason, as in GET /Risk/Neglected',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\Schema(type: Doc\Schema::TYPE_OBJECT, properties: [
                'entities_id' => new Doc\Schema(type: Doc\Schema::TYPE_INTEGER),
                'level' => new Doc\Schema(type: Doc\Schema::TYPE_STRING),
                'reason' => new Doc\Schema(type: Doc\Schema::TYPE_STRING),
            ]), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN), description: 'true when absent'),
        ],
        responses: [new Doc\Response(new Doc\SchemaReference('ERMEscalationRun'))]
    )]
    public function escalate(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request, true);
        if ($dryRun === null) {
            return self::failure(true, [ApiInput::invalid('dry_run')]);
        }
        if (!Rights::canReadSome()) {
            return self::failure($dryRun, [self::forbidden()]);
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        ['filters' => $filters, 'errors' => $more] = self::filters($body);
        $errors = array_merge($errors, $more);
        if ($errors !== []) {
            return self::failure($dryRun, $errors);
        }
        $today = date('Y-m-d');
        if (!$dryRun && !self::mayRun($filters, $today)) {
            return self::failure($dryRun, [ApiInput::error(
                'not_allowed',
                null,
                __('You do not have the right to change the ERM settings of every entity that would be notified.', 'erm')
            )]);
        }
        $result = Escalation::run($today, $dryRun, $filters);
        return new JSONResponse(['ok' => true, 'dryRun' => $dryRun, 'sent' => $result['sent'] ?? 0, 'plan' => $result['plan']]);
    }

    #[Route(path: '/Entity/{id}/NeglectPolicy', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(description: 'Deadlines matrix of neglected risks of an entity: days by root category (key * is the general row) and risk level, with the effective value and where it comes from (own, inherited or starter)')]
    public function getPolicy(Request $request): Response
    {
        $id = (int) $request->getAttribute('id');
        $entity = new \Entity();
        if (!Session::haveRight(Rights::CONFIG, READ) || !Session::haveAccessToEntity($id) || !$entity->getFromDB($id)) {
            return new JSONResponse(['errors' => [self::forbidden()]], 403);
        }
        return new JSONResponse([
            'entity' => ['id' => $id, 'name' => (string) $entity->fields['name']],
            'rows' => NeglectConfig::matrixView($id),
        ]);
    }

    #[Route(path: '/Entity/{id}/NeglectPolicy', methods: ['PUT'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Save cells of the neglected risks deadlines of an entity. Cells not sent are not touched, a null cell inherits, days go from 1 to 365. '
            . 'Errors come as {code, field}: invalid_days, unknown_level, unknown_category. With dry_run it is validated and nothing is stored',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\Schema(type: Doc\Schema::TYPE_OBJECT, properties: [
                'cells' => new Doc\Schema(type: Doc\Schema::TYPE_OBJECT, extra_data: ['description' => '{categoryKey:{level:days|null}}; key * is the general row']),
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
        if (!NeglectConfig::canConfigure($id) || !(new \Entity())->getFromDB($id)) {
            return self::refuse($dryRun, self::forbidden());
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        $cells = [];
        foreach ($body as $field => $value) {
            if ((string) $field !== 'cells') {
                $errors[] = ApiInput::error('unknown_field', (string) $field, sprintf(__('Unknown field: %s', 'erm'), $field));
            } elseif (!is_array($value)) {
                $errors[] = ApiInput::invalid('cells');
            } else {
                $cells = $value;
            }
        }
        foreach ($cells as $key => $levels) {
            if (!is_array($levels)) {
                $errors[] = ApiInput::invalid('cells.' . $key);
            }
        }
        if ($errors !== []) {
            return self::refuse($dryRun, ...$errors);
        }
        return ApiWriter::response(ApiWriter::run($dryRun, static function () use ($id, $cells): int|false {
            $result = NeglectConfig::saveMatrix($id, $cells);
            foreach ($result['errors'] as $error) {
                Issues::record($error['code'], $error['cell'] !== null ? 'cells.' . $error['cell'] : null, self::message($error));
            }
            return $result['errors'] === [] ? $id : false;
        }), 200);
    }

    /**
     * Filters of a request, checked with the rules of the screen (Neglected::filters): a value it would drop is an error.
     *
     * @param array<array-key,mixed> $in
     * @return array{filters:array{entities_id?:int, level?:string, reason?:string}, errors:list<array{code:string, field:?string, message:string}>}
     */
    private static function filters(array $in): array
    {
        $errors = [];
        $clean = [];
        foreach ($in as $name => $value) {
            $name = (string) $name;
            if (!in_array($name, self::FILTERS, true)) {
                $errors[] = ApiInput::error('unknown_field', $name, sprintf(__('Unknown field: %s', 'erm'), $name));
            } elseif (is_int($value) || is_string($value)) {
                $clean[$name] = $value;
            } else {
                $errors[] = ApiInput::invalid($name);
            }
        }
        $filters = Neglected::filters($clean);
        foreach ($clean as $name => $value) {
            if (array_key_exists($name, $filters)) {
                continue;
            }
            // An entity that is out of reach and one that does not exist are answered the same way
            $entity = $name === 'entities_id' ? ApiInput::id($value) : null;
            $errors[] = $entity !== null ? self::forbidden() : ApiInput::invalid($name);
        }
        return ['filters' => $filters, 'errors' => $errors];
    }

    /**
     * The user may run it for real when they can change the ERM settings of every entity of the notices that are due
     * (the risks that would be notified), not of every risk they can see.
     */
    private static function mayRun(array $filters, string $today): bool
    {
        if (!Session::haveRight(Rights::CONFIG, UPDATE)) {
            return false;
        }
        $due = array_column(Escalation::plan($today, $filters), 'risk_id');
        if ($due === []) {
            return true;
        }
        $entities = [];
        foreach (NeglectedRisks::list($filters, $today) as $row) {
            if (in_array($row['risk_id'], $due, true)) {
                $entities[$row['entities_id']] = true;
            }
        }
        foreach (array_keys($entities) as $entity) {
            if (!NeglectConfig::canConfigure((int) $entity)) {
                return false;
            }
        }
        return true;
    }

    /** @param list<array{code:string, field:?string, message:string}> $errors */
    private static function statusOf(array $errors): int
    {
        return in_array('not_allowed', array_column($errors, 'code'), true) ? 403 : 422;
    }

    /** @param list<array{code:string, field:?string, message:string}> $errors */
    private static function failure(bool $dryRun, array $errors): Response
    {
        return new JSONResponse(['ok' => false, 'dryRun' => $dryRun, 'sent' => 0, 'plan' => [], 'errors' => $errors], self::statusOf($errors));
    }

    /** @param array{code:string, cell:?string} $error */
    private static function message(array $error): string
    {
        [$key, $level] = array_pad(explode('.', (string) $error['cell'], 2), 2, '');
        $name = $key === NeglectConfig::GENERAL ? __('General', 'erm') : $key;
        return match ($error['code']) {
            'not_allowed' => __('You do not have the right to make this change.', 'erm'),
            'unknown_category' => sprintf(__('Unknown risk category "%s".', 'erm'), (string) $error['cell']),
            'unknown_level' => sprintf(__('Unknown risk level "%1$s" (category "%2$s").', 'erm'), $level, $name),
            default => sprintf(
                __('The days must be a whole number from %1$d to %2$d (category "%3$s", level %4$s).', 'erm'),
                1,
                365,
                $name,
                (string) (Scale::levels()[$level] ?? $level)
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
}
