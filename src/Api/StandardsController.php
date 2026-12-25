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
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\StandardsConfig;
use GlpiPlugin\Erm\StandardsReader;
use Session;

/**
 * The standards catalogue in the high-level API: the standards of an entity, their coverage by the risks, the areas
 * of a risk and the activation of standards per entity. The rules are the ones of the screens; only risks the user can
 * read are counted or listed. Custom standards are defined in the entity configuration screen, not through the API.
 */
#[Route(path: '/ERM', requirements: ['id' => '\d+'], tags: ['ERM'])]
#[Doc\Route(
    parameters: [
        new Doc\Parameter(name: 'id', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER), location: Doc\Parameter::LOCATION_PATH),
    ]
)]
final class StandardsController extends AbstractController
{
    protected static function getRawKnownSchemas(string $api_version): array
    {
        return [
            'ERMStandard' => Schemas::standard(),
            'ERMStandardCoverage' => Schemas::standardCoverage(),
            'ERMStandardsOverview' => Schemas::standardsOverview(),
            'ERMStandardLinks' => Schemas::standardLinks(),
            'ERMStandardLinksResult' => Schemas::standardLinksResult(),
            'ERMStandardActivation' => Schemas::standardActivation(),
        ];
    }

    private static function language(): string
    {
        return (string) ($_SESSION['glpilanguage'] ?? 'en_GB');
    }

    #[Route(path: '/Standards', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Standards available to an entity (the active entity of the token, or entities_id) with whether they are active there and how many areas each has. '
            . 'Names follow the language of the user. The shipped content is a draft to be validated by someone who knows the standard and a guide that does not replace it. '
            . 'An entity out of reach is answered 403, an unknown parameter 422',
        parameters: [new Doc\Parameter(name: 'entities_id', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER))],
        responses: [new Doc\Response(new Doc\SchemaReference('ERMStandard[]'))]
    )]
    public function listStandards(Request $request): Response
    {
        if (!Rights::canReadSome()) {
            return self::getAccessDeniedErrorResponse();
        }
        ['entity' => $entity, 'errors' => $errors] = self::entityFilter($request->getQueryParams());
        if ($errors !== []) {
            return new JSONResponse(['errors' => $errors], self::statusOf($errors));
        }
        $active = StandardsConfig::activeKeys($entity);
        $items = [];
        foreach (StandardsConfig::catalog($entity, self::language()) as $key => $standard) {
            $items[] = [
                'key' => (string) $key, 'number' => $standard['number'], 'title' => $standard['title'],
                'managed_in_grc' => $standard['managed_in_grc'], 'custom' => $standard['custom'],
                'active' => in_array($key, $active, true), 'area_count' => count($standard['areas']),
            ];
        }
        return new JSONResponse($items);
    }

    #[Route(path: '/Standards/Overview', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Summary of every active standard of the entity: how many areas (or, for a standard managed in GRC Manager, controls by their last effectiveness test) are fully covered, partially covered or not covered. '
            . 'Rows of GRC standards carry themes (Annex A.5 to A.8) and appear only when the user may read the controls and their tests. Only risks the user can read are counted. Filter: entities_id (the entity and its children)',
        parameters: [new Doc\Parameter(name: 'entities_id', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER))],
        responses: [new Doc\Response(new Doc\SchemaReference('ERMStandardsOverview'))]
    )]
    public function overview(Request $request): Response
    {
        if (!Rights::canReadSome()) {
            return self::getAccessDeniedErrorResponse();
        }
        ['entity' => $entity, 'errors' => $errors] = self::entityFilter($request->getQueryParams());
        if ($errors !== []) {
            return new JSONResponse(['errors' => $errors], self::statusOf($errors));
        }
        return new JSONResponse(['standards' => StandardsReader::overview($entity, null, self::language())]);
    }

    #[Route(path: '/Standards/{key}/Coverage', methods: ['GET'], requirements: ['key' => '[A-Za-z0-9:_\-]+'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Coverage of an active standard by the risks of the register: per area its state (uncovered, at_risk, covered), the counts of treated, untreated and pending risks and those risks. '
            . 'Each area also says whether its covered state is backed by evidence (proven or unproven, null when it is not covered) and each risk lists the gaps (review, work) that stop it from counting as proven; evidence_summary counts the areas of each kind. '
            . 'Only risks the user can read are counted or listed. A standard managed in GRC Manager has no areas. Unknown or inactive standard: 404. Filter: entities_id (the entity and its children)',
        parameters: [
            new Doc\Parameter(name: 'key', schema: new Doc\Schema(type: Doc\Schema::TYPE_STRING), location: Doc\Parameter::LOCATION_PATH),
            new Doc\Parameter(name: 'entities_id', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER)),
        ],
        responses: [new Doc\Response(new Doc\SchemaReference('ERMStandardCoverage'))]
    )]
    public function coverage(Request $request): Response
    {
        if (!Rights::canReadSome()) {
            return self::getAccessDeniedErrorResponse();
        }
        ['entity' => $entity, 'errors' => $errors] = self::entityFilter($request->getQueryParams());
        if ($errors !== []) {
            return new JSONResponse(['errors' => $errors], self::statusOf($errors));
        }
        $data = StandardsReader::coverage((string) $request->getAttribute('key'), ['entities_id' => $entity], null, self::language());
        if ($data === []) {
            return new JSONResponse(['errors' => [ApiInput::error('not_found', null, __('Unknown or inactive standard.', 'erm'))]], 404);
        }
        return new JSONResponse([
            'standard' => $data['standard'],
            'summary' => $data['summary'] ?? ['uncovered' => 0, 'at_risk' => 0, 'covered' => 0],
            'evidence_summary' => $data['evidence_summary'] ?? ['proven' => 0, 'unproven' => 0],
            'areas' => $data['areas'] ?? [],
        ]);
    }

    #[Route(path: '/Risk/{id}/StandardAreas', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Standard areas linked to a risk, with those whose area left the catalog (orphan) or whose standard is not active (standard_active false), '
            . 'and the areas the active standards suggest for its category. A suggestion is a proposal: nothing is linked until it is sent with PUT. Needs read access to the risk',
        responses: [new Doc\Response(new Doc\SchemaReference('ERMStandardLinks'))]
    )]
    public function getLinks(Request $request): Response
    {
        if (!Rights::canReadSome()) {
            return self::getAccessDeniedErrorResponse();
        }
        $id = (int) $request->getAttribute('id');
        $data = StandardsReader::forRisk($id, self::language());
        if ($data === []) {
            return new JSONResponse(['errors' => [self::notFound()]], 404);
        }
        $links = [];
        foreach (StandardsReader::linksOf($id, self::language()) as $l) {
            $links[] = [
                'standard' => $l['standard_key'], 'area' => $l['area_key'], 'standard_number' => $l['standard_number'],
                'standard_title' => $l['standard_title'], 'area_name' => $l['area_name'], 'summary' => $l['summary'],
                'orphan' => $l['orphan'], 'standard_active' => $l['active'],
            ];
        }
        $suggestions = [];
        foreach ($data['suggestions'] as $s) {
            $suggestions[] = [
                'standard' => $s['standard_key'], 'area' => $s['area_key'], 'standard_number' => $s['standard_number'],
                'standard_title' => $s['standard_title'], 'area_name' => $s['area_name'], 'summary' => $s['summary'],
            ];
        }
        return new JSONResponse(['risk_id' => $id, 'links' => $links, 'suggestions' => $suggestions]);
    }

    #[Route(path: '/Risk/{id}/StandardAreas', methods: ['PUT'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Replaces the whole set of standard areas of a risk with the links sent. It is a simulation unless dry_run is sent as false: a simulation validates and changes nothing. '
            . 'Needs the right to update the risk. A pair is valid when the area exists in the catalog of the entity of the risk and its standard is active there '
            . '(pairs already linked are kept even if the standard was deactivated or the area left the catalog since: GET flags those links as orphan or standard_active false, sending them back keeps them and leaving them out removes them, and every removed pair is listed in removedLinks). A new pair must exist and be active. Errors come as {code, standard, area, field, message}: unknown_area, standard_inactive, invalid_pair, not_allowed',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\Schema(type: Doc\Schema::TYPE_OBJECT, properties: [
                'links' => new Doc\Schema(type: Doc\Schema::TYPE_ARRAY, items: new Doc\Schema(type: Doc\Schema::TYPE_OBJECT, properties: [
                    'standard' => new Doc\Schema(type: Doc\Schema::TYPE_STRING),
                    'area' => new Doc\Schema(type: Doc\Schema::TYPE_STRING),
                ])),
            ]), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN), description: 'true when absent'),
        ],
        responses: [new Doc\Response(new Doc\SchemaReference('ERMStandardLinksResult'))]
    )]
    public function putLinks(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request, true);
        if ($dryRun === null) {
            return self::linksFailure(true, [ApiInput::invalid('dry_run')]);
        }
        $id = (int) $request->getAttribute('id');
        if (!Rights::canReadSome()) {
            return self::linksFailure($dryRun, [self::forbidden()]);
        }
        // Not readable and not existing are answered the same way
        if (StandardsReader::forRisk($id) === []) {
            return self::linksFailure($dryRun, [self::notFound()]);
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        $pairs = [];
        foreach ($body as $field => $value) {
            if ((string) $field !== 'links') {
                $errors[] = ApiInput::error('unknown_field', (string) $field, sprintf(__('Unknown field: %s', 'erm'), $field));
            } elseif (!is_array($value) || !array_is_list($value)) {
                $errors[] = ApiInput::invalid('links');
            } else {
                foreach ($value as $i => $link) {
                    if (is_array($link) && is_string($link['standard'] ?? null) && is_string($link['area'] ?? null) && count($link) === 2) {
                        $pairs[] = [$link['standard'], $link['area']];
                    } else {
                        $errors[] = ApiInput::invalid('links.' . $i);
                    }
                }
            }
        }
        if (!array_key_exists('links', $body) && $errors === []) {
            $errors[] = ApiInput::invalid('links');
        }
        if ($errors !== []) {
            return self::linksFailure($dryRun, $errors);
        }
        global $DB;
        $stored = [];
        foreach ($DB->request(['FROM' => 'glpi_plugin_erm_risks_standardareas', 'WHERE' => ['plugin_erm_risks_id' => $id], 'ORDER' => 'id']) as $row) {
            $stored[$row['standard_key'] . '/' . $row['area_key']] = ['standard' => (string) $row['standard_key'], 'area' => (string) $row['area_key']];
        }
        StandardsConfig::resetCache();
        $result = StandardsConfig::linkAreas($id, $pairs, $dryRun);
        StandardsConfig::resetCache();
        if ($result['errors'] !== []) {
            return self::linksFailure($dryRun, array_map(self::linkError(...), $result['errors']));
        }
        $sent = [];
        foreach ($pairs as [$standard, $area]) {
            $sent[$standard . '/' . $area] = true;
        }
        $removedLinks = array_values(array_diff_key($stored, $sent));
        return new JSONResponse(['ok' => true, 'dryRun' => $dryRun, 'saved' => $result['saved'], 'removed' => $result['removed'],
            'removedLinks' => $removedLinks, 'errors' => []]);
    }

    #[Route(path: '/Entity/{id}/Standards', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Activation of the standards of an entity: for each standard explicit (this entity\'s own choice: true, false, or null when it inherits), effective (what applies) '
            . 'and source_entity (the entity whose choice applies, null when none has chosen: a standard is inactive by default). Needs the ERM configuration right and access to the entity',
        responses: [new Doc\Response(new Doc\SchemaReference('ERMStandardActivation'))]
    )]
    public function getActivation(Request $request): Response
    {
        $id = (int) $request->getAttribute('id');
        $entity = new \Entity();
        if (!Session::haveRight(Rights::CONFIG, READ) || !Session::haveAccessToEntity($id) || !$entity->getFromDB($id)) {
            return new JSONResponse(['errors' => [self::forbidden()]], 403);
        }
        StandardsConfig::resetCache();
        $catalog = StandardsConfig::catalog($id, self::language());
        $standards = [];
        foreach (StandardsConfig::activationView($id) as $row) {
            $standard = $catalog[$row['key']];
            $standards[] = [
                'key' => $row['key'], 'number' => $standard['number'], 'title' => $standard['title'],
                'custom' => $standard['custom'], 'managed_in_grc' => $standard['managed_in_grc'],
                'explicit' => $row['explicit'], 'effective' => $row['effective'], 'source_entity' => $row['source_entity'],
            ];
        }
        return new JSONResponse(['entity' => ['id' => $id, 'name' => (string) $entity->fields['name']], 'standards' => $standards]);
    }

    #[Route(path: '/Entity/{id}/Standards', methods: ['PUT'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Switches standards on or off for an entity. Body {"standards": {"<key>": true|false|null}}: null removes the entity\'s own choice so that it inherits; '
            . 'keys not sent are not touched. Errors come as {code, field, message}: unknown_key. With dry_run it is validated and nothing is stored. '
            . 'dry_run is false when absent (unlike the links PUT, where it is true). Needs the ERM configuration right on the entity. Custom standards cannot be created or changed through the API in this version: use the entity configuration screen',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\Schema(type: Doc\Schema::TYPE_OBJECT, properties: [
                'standards' => new Doc\Schema(type: Doc\Schema::TYPE_OBJECT, extra_data: ['description' => '{standardKey: true|false|null}']),
            ]), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function putActivation(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request);
        if ($dryRun === null) {
            return self::refuse(true, ApiInput::invalid('dry_run'));
        }
        $id = (int) $request->getAttribute('id');
        if (!StandardsConfig::canConfigure($id) || !(new \Entity())->getFromDB($id)) {
            return self::refuse($dryRun, self::forbidden());
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        $map = [];
        foreach ($body as $field => $value) {
            if ((string) $field !== 'standards') {
                $errors[] = ApiInput::error('unknown_field', (string) $field, sprintf(__('Unknown field: %s', 'erm'), $field));
            } elseif (!is_array($value) || ($value !== [] && array_is_list($value))) {
                $errors[] = ApiInput::invalid('standards');
            } else {
                $map = $value;
            }
        }
        foreach ($map as $key => $on) {
            if ($on !== null && !is_bool($on)) {
                $errors[] = ApiInput::invalid('standards.' . $key);
            }
        }
        if (!array_key_exists('standards', $body) && $errors === []) {
            $errors[] = ApiInput::invalid('standards');
        }
        if ($errors !== []) {
            return self::refuse($dryRun, ...$errors);
        }
        return ApiWriter::response(ApiWriter::run($dryRun, static function () use ($id, $map): int|false {
            $result = StandardsConfig::setActive($id, $map);
            foreach ($result['errors'] as $error) {
                $field = $error['key'] !== null ? 'standards.' . $error['key'] : null;
                Issues::record(
                    $error['code'],
                    $field,
                    $error['code'] === 'unknown_key'
                        ? sprintf(__('Unknown standard "%s".', 'erm'), (string) $error['key'])
                        : __('You do not have the right to make this change.', 'erm')
                );
            }
            return $result['errors'] === [] ? $id : false;
        }), 200);
    }

    /**
     * The entity of a request, with the rules of the screen: absent means the active entity of the token, an entity out of
     * reach and one that does not exist are answered the same way.
     *
     * @param array<array-key,mixed> $in
     * @return array{entity:int, errors:list<array{code:string, field:?string, message:string}>}
     */
    private static function entityFilter(array $in): array
    {
        $errors = [];
        $entity = (int) Session::getActiveEntity();
        foreach ($in as $name => $value) {
            $name = (string) $name;
            if ($name !== 'entities_id') {
                $errors[] = ApiInput::error('unknown_field', $name, sprintf(__('Unknown field: %s', 'erm'), $name));
                continue;
            }
            $id = ApiInput::id($value);
            if ($id === null) {
                $errors[] = ApiInput::invalid($name);
            } elseif (!Session::haveAccessToEntity($id)) {
                $errors[] = self::forbidden();
            } else {
                $entity = $id;
            }
        }
        return ['entity' => $entity, 'errors' => $errors];
    }

    /** @param list<array{code:string, field:?string, message:string}> $errors */
    private static function statusOf(array $errors): int
    {
        return in_array('not_allowed', array_column($errors, 'code'), true) ? 403 : 422;
    }

    /**
     * @param array{code:string, key:?string} $error key = "standard/area" when the error is about a pair
     * @return array{code:string, standard:?string, area:?string, field:?string, message:string}
     */
    private static function linkError(array $error): array
    {
        [$standard, $area] = $error['key'] !== null && str_contains($error['key'], '/') ? explode('/', $error['key'], 2) : [null, null];
        $ref = (string) $error['key'];
        return ['code' => $error['code'], 'standard' => $standard, 'area' => $area, 'field' => null, 'message' => match ($error['code']) {
            'unknown_area' => sprintf(__('Unknown area "%s".', 'erm'), $ref),
            'standard_inactive' => sprintf(__('The standard of "%s" is not active for the entity of the risk.', 'erm'), $ref),
            'invalid_pair' => __('Each link needs a standard and an area.', 'erm'),
            default => __('You do not have the right to make this change.', 'erm'),
        }];
    }

    /** @param list<array{code:string, message:string, field?:?string, standard?:?string, area?:?string}> $errors */
    private static function linksFailure(bool $dryRun, array $errors): Response
    {
        $out = [];
        foreach ($errors as $e) {
            $out[] = ['code' => $e['code'], 'standard' => $e['standard'] ?? null, 'area' => $e['area'] ?? null,
                'field' => $e['field'] ?? null, 'message' => $e['message']];
        }
        $status = match (true) {
            in_array('not_found', array_column($out, 'code'), true) => 404,
            in_array('not_allowed', array_column($out, 'code'), true) => 403,
            default => 422,
        };
        return new JSONResponse(['ok' => false, 'dryRun' => $dryRun, 'saved' => 0, 'removed' => 0, 'removedLinks' => [], 'errors' => $out], $status);
    }

    /** @return array{code:string, field:null, message:string} */
    private static function forbidden(): array
    {
        return ['code' => 'not_allowed', 'field' => null, 'message' => __('You do not have the right to make this change.', 'erm')];
    }

    /** @return array{code:string, field:null, message:string} */
    private static function notFound(): array
    {
        return ['code' => 'not_found', 'field' => null, 'message' => __('The risk does not exist or you cannot read it.', 'erm')];
    }

    /** @param array{code:string, field:?string, message:string} ...$errors */
    private static function refuse(bool $dryRun, array ...$errors): Response
    {
        return ApiWriter::response(ApiWriter::rejected($dryRun, array_values($errors)), 200);
    }
}
