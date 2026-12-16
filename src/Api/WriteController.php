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
use Glpi\Http\Request;
use Glpi\Http\Response;
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Risk;

/**
 * Write routes of the ERM plugin in the high-level API.
 *
 * They only translate the request: rights are asked to the items, the rules are those of the screen and ApiWriter
 * does the transaction.
 */
#[Route(path: '/ERM', requirements: ['id' => '\d+'], tags: ['ERM'])]
#[Doc\Route(
    parameters: [
        new Doc\Parameter(name: 'id', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER), location: Doc\Parameter::LOCATION_PATH),
    ]
)]
final class WriteController extends AbstractController
{
    #[Route(path: '/Risk', methods: ['POST'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Create a risk. With dry_run it is validated and nothing is stored',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\SchemaReference('ERMRisk'), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function createRisk(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request);
        if ($dryRun === null) {
            return self::refuse(true, ApiInput::invalid('dry_run'));
        }
        if (!Risk::canCreate()) {
            return self::refuse($dryRun, self::forbidden());
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        ['input' => $input, 'errors' => $invalid] = ApiInput::map($body, Schemas::risk());
        if ($errors || $invalid) {
            return self::refuse($dryRun, ...$errors, ...$invalid);
        }
        // Never wider than asked: without is_recursive the risk is not shared with the child entities
        $input += ['entities_id' => (int) ($_SESSION['glpiactive_entity'] ?? 0), 'is_recursive' => 0];

        return ApiWriter::response(ApiWriter::run($dryRun, static function () use ($input): int|false {
            $risk = new Risk();
            $checked = $input;
            if (!$risk->can(-1, CREATE, $checked)) {
                return self::record(self::forbidden());
            }
            return self::screenAllows($risk, $input, true) ? $risk->add($input) : false;
        }), 201);
    }

    #[Route(path: '/Risk/{id}', methods: ['PATCH'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Change the fields sent of a risk. With dry_run it is validated and nothing is stored',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\SchemaReference('ERMRisk'), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function updateRisk(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request);
        if ($dryRun === null) {
            return self::refuse(true, ApiInput::invalid('dry_run'));
        }
        if (!Risk::canView() || !Risk::canUpdate()) {
            return self::refuse($dryRun, self::forbidden());
        }
        $id = (int) $request->getAttribute('id');
        $risk = new Risk();
        if ($id <= 0 || !$risk->getFromDB($id) || !$risk->can($id, READ)) {
            return self::refuse($dryRun, ApiInput::error('not_found', null, __('The item does not exist or you cannot see it.', 'erm')));
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        ['input' => $input, 'errors' => $invalid] = ApiInput::map($body, Schemas::risk(), $risk->fields);
        if ($errors || $invalid) {
            return self::refuse($dryRun, ...$errors, ...$invalid);
        }

        return ApiWriter::response(ApiWriter::run($dryRun, static function () use ($risk, $id, $input): int|false {
            if (!$risk->can($id, UPDATE)) {
                return self::record(self::forbidden());
            }
            if (!self::screenAllows($risk, $input, false)) {
                return false;
            }
            // An empty change is not saved at all
            return $input === [] || $risk->update(['id' => $id] + $input) ? $id : false;
        }), 200);
    }

    /**
     * What the form of a risk does not let the user change, and the rules would drop without saying so or not check.
     *
     * @param array<string,mixed> $input
     */
    private static function screenAllows(Risk $risk, array $input, bool $isNew): bool
    {
        $allowed = true;
        $changes = static fn(string $column): bool
            => array_key_exists($column, $input) && ($isNew || ApiInput::differs($input[$column], $risk->fields[$column]));

        // With the acceptance right alone only the treatment decision can be edited
        if (!$isNew && !$risk->canEditAssessment()) {
            foreach (array_keys($input) as $column) {
                if (!in_array($column, Risk::ACCEPTANCE_FIELDS, true) && $changes($column)) {
                    $field = ApiInput::field($column);
                    $allowed = self::record(ApiInput::error('not_allowed', $field, sprintf(__('You are not allowed to change the field "%s".', 'erm'), $field)));
                }
            }
        }
        // The "child entities" switch
        // Not sharing with child entities is always allowed on a new risk
        $recursive = $isNew ? !empty($input['is_recursive']) : $changes('is_recursive');
        if ($recursive && (!$risk->canRecurs() || (!$isNew && !$input['is_recursive'] && !$risk->canUnrecurs()))) {
            $allowed = self::record(ApiInput::error('not_allowed', 'is_recursive', sprintf(__('You are not allowed to change the field "%s".', 'erm'), 'is_recursive')));
        }
        // The validity of an acceptance is only kept on an accepted risk, and only its holder of the right sets it
        $until = 'acceptance_valid_until';
        if (array_key_exists($until, $input) && ApiInput::differs($input[$until], $isNew ? null : $risk->fields[$until])) {
            $accepted = ($input['status'] ?? ($isNew ? '' : $risk->fields['status'])) === 'accepted';
            if ($accepted && $input[$until] !== '' && !Rights::canAccept()) {
                $allowed = self::record(ApiInput::error('acceptance_right_missing', $until, __('You are not allowed to accept risks: this is done by the Risk Committee or the Board.', 'erm')));
            } elseif ($accepted === ($input[$until] === '')) {
                $allowed = self::record(ApiInput::invalid($until));
            }
        }
        return $allowed;
    }

    /** @param array{code:string, field:?string, message:string} $error */
    private static function record(array $error): false
    {
        Issues::record($error['code'], $error['field'], $error['message']);
        return false;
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
