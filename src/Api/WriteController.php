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
use GlpiPlugin\Erm\Action;
use GlpiPlugin\Erm\Action_Item;
use GlpiPlugin\Erm\Indicator;
use GlpiPlugin\Erm\IndicatorValue;
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\Review;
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
            return self::refuse($dryRun, self::notFound());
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

    #[Route(path: '/Action', methods: ['POST'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Create a treatment action of a risk, sent as "risk". It belongs to the entity of its risk. With dry_run it is validated and nothing is stored',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\SchemaReference('ERMAction'), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function createAction(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request);
        if ($dryRun === null) {
            return self::refuse(true, ApiInput::invalid('dry_run'));
        }
        if (!Action::canCreate()) {
            return self::refuse($dryRun, self::forbidden());
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        // The risk is the parent: the first thing asked, and a risk that cannot be seen is a risk that does not exist
        $riskId = ApiInput::id($body['risk'] ?? null);
        unset($body['risk']);
        $risk = new Risk();
        if ($riskId !== null && $riskId > 0 && (!$risk->getFromDB($riskId) || !$risk->can($riskId, READ))) {
            return self::refuse($dryRun, self::notFound());
        }
        if ($riskId === null || $riskId <= 0) {
            $errors[] = ApiInput::invalid('risk');
        }
        $schema = self::actionSchema();
        ['input' => $input, 'errors' => $invalid] = ApiInput::map($body, $schema, [], (int) ($risk->fields['entities_id'] ?? 0));
        if ($errors || $invalid) {
            return self::refuse($dryRun, ...$errors, ...$invalid);
        }
        $input['plugin_erm_risks_id'] = $riskId;

        return ApiWriter::response(ApiWriter::run($dryRun, static function () use ($input): int|false {
            $action = new Action();
            $checked = $input;
            if (!$action->can(-1, CREATE, $checked)) {
                return self::record(self::forbidden());
            }
            return $action->add($input);
        }), 201);
    }

    #[Route(path: '/Action/{id}', methods: ['PATCH'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Change the fields sent of a treatment action. Its risk and entity cannot be changed. With dry_run it is validated and nothing is stored',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\SchemaReference('ERMAction'), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function updateAction(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request);
        if ($dryRun === null) {
            return self::refuse(true, ApiInput::invalid('dry_run'));
        }
        if (!Action::canView() || !Action::canUpdate()) {
            return self::refuse($dryRun, self::forbidden());
        }
        $id = (int) $request->getAttribute('id');
        $action = new Action();
        if ($id <= 0 || !$action->getFromDB($id) || !self::canSeeRisk((int) $action->fields['plugin_erm_risks_id']) || !$action->can($id, READ)) {
            return self::refuse($dryRun, self::notFound());
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        $schema = self::actionSchema();
        ['input' => $input, 'errors' => $invalid] = ApiInput::map($body, $schema, $action->fields);
        if ($errors || $invalid) {
            return self::refuse($dryRun, ...$errors, ...$invalid);
        }

        return ApiWriter::response(ApiWriter::run($dryRun, static function () use ($action, $id, $input): int|false {
            if (!$action->can($id, UPDATE)) {
                return self::record(self::forbidden());
            }
            // An empty change is not saved at all
            return $input === [] || $action->update(['id' => $id] + $input) ? $id : false;
        }), 200);
    }

    #[Route(path: '/Action/{id}/Item', methods: ['POST'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Associate a ticket or a project task to an action. Sent as itemtype (Ticket or ProjectTask), items_id and an optional comment. '
            . 'The work must be visible to the user; a work that does not exist, cannot be seen or is a template is answered the same (invalid_target). '
            . 'Tickets are not created through this API. With dry_run it is validated and nothing is stored',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\SchemaReference('ERMActionItem'), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function linkWork(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request);
        if ($dryRun === null) {
            return self::refuse(true, ApiInput::invalid('dry_run'));
        }
        $id = self::workActionOrRefusal($dryRun, $request);
        if ($id instanceof Response) {
            return $id;
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        foreach (array_keys($body) as $field) {
            if (!in_array((string) $field, ['itemtype', 'items_id', 'comment'], true)) {
                $errors[] = ApiInput::error('unknown_field', (string) $field, sprintf(__('Unknown field: %s', 'erm'), $field));
            }
        }
        $comment = $body['comment'] ?? '';
        if (!is_string($comment) || mb_strlen($comment) > 255) {
            $errors[] = ApiInput::invalid('comment');
        }
        if ($errors) {
            return self::refuse($dryRun, ...$errors);
        }
        // The kind of work and its id are judged by the model, with the answers of the screen (a bad one is
        // invalid_itemtype or invalid_target, the same for work that does not exist, is not visible or is a template)
        $input = ['plugin_erm_actions_id' => $id, 'itemtype' => $body['itemtype'] ?? '', 'items_id' => $body['items_id'] ?? '',
            'comment' => (string) $comment];

        return ApiWriter::response(ApiWriter::run($dryRun, static function () use ($input): int|false {
            if (!is_string($input['itemtype'])) {
                return self::record(ApiInput::error('invalid_itemtype', 'itemtype', __('Select an item to link.', 'erm')));
            }
            return (new Action_Item())->add($input);
        }), 201);
    }

    #[Route(path: '/Action/{id}/Item/{linkId}', methods: ['DELETE'], requirements: ['linkId' => '\d+'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Remove the association of a ticket or project task with an action. The ticket or task is not touched. '
            . 'Work the user cannot see cannot be unlinked, unless it is in the trash or no longer exists. With dry_run nothing is removed',
        parameters: [
            new Doc\Parameter(name: 'linkId', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER), location: Doc\Parameter::LOCATION_PATH),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function unlinkWork(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request);
        if ($dryRun === null) {
            return self::refuse(true, ApiInput::invalid('dry_run'));
        }
        $id = self::workActionOrRefusal($dryRun, $request);
        if ($id instanceof Response) {
            return $id;
        }
        $linkId = (int) $request->getAttribute('linkId');
        $link = new Action_Item();
        // A link of another action is not found, as one that does not exist
        if ($linkId <= 0 || !$link->getFromDB($linkId) || (int) $link->fields['plugin_erm_actions_id'] !== $id) {
            return self::refuse($dryRun, self::notFound());
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        foreach (array_keys($body) as $field) {
            $errors[] = ApiInput::error('unknown_field', (string) $field, sprintf(__('Unknown field: %s', 'erm'), $field));
        }
        if ($errors) {
            return self::refuse($dryRun, ...$errors);
        }

        return ApiWriter::response(ApiWriter::run($dryRun, static function () use ($link, $linkId): int|false {
            if (!$link->canPurgeItem()) {
                return self::record(self::forbidden());
            }
            return $link->delete(['id' => $linkId], true) ? $linkId : false;
        }), 200);
    }

    /**
     * The checks that come before anything else on the routes of the work of an action, the same as updateAction:
     * the right to see and change actions (403), then an action that exists and whose risk is visible (404).
     *
     * @return int|Response the id of the action, or the refusal
     */
    private static function workActionOrRefusal(bool $dryRun, Request $request): int|Response
    {
        if (!Action::canView() || !Action::canUpdate()) {
            return self::refuse($dryRun, self::forbidden());
        }
        $id = (int) $request->getAttribute('id');
        $action = new Action();
        if ($id <= 0 || !$action->getFromDB($id) || !self::canSeeRisk((int) $action->fields['plugin_erm_risks_id']) || !$action->can($id, READ)) {
            return self::refuse($dryRun, self::notFound());
        }
        return $id;
    }

    #[Route(path: '/Indicator/{id}/Value', methods: ['POST'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Record a measurement of a key risk indicator. With dry_run it is validated and nothing is stored',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\SchemaReference('ERMIndicatorValue'), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function createValue(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request);
        if ($dryRun === null) {
            return self::refuse(true, ApiInput::invalid('dry_run'));
        }
        if (!IndicatorValue::canView() || !IndicatorValue::canCreate()) {
            return self::refuse($dryRun, self::forbidden());
        }
        $id = (int) $request->getAttribute('id');
        $indicator = new Indicator();
        if ($id <= 0 || !$indicator->getFromDB($id) || !self::canSeeRisk((int) $indicator->fields['plugin_erm_risks_id']) || !$indicator->can($id, READ)) {
            return self::refuse($dryRun, self::notFound());
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        $schema = self::writable(Schemas::indicatorValue(), ['value_date', 'value', 'comment'], ['plugin_erm_indicators_id']);
        ['input' => $input, 'errors' => $invalid] = ApiInput::map($body, $schema);
        if ($errors || $invalid) {
            return self::refuse($dryRun, ...$errors, ...$invalid);
        }
        $input['plugin_erm_indicators_id'] = $id;

        return ApiWriter::response(ApiWriter::run($dryRun, static function () use ($input): int|false {
            $value = new IndicatorValue();
            $checked = $input;
            if (!$value->can(-1, CREATE, $checked)) {
                return self::record(self::forbidden());
            }
            return $value->add($input);
        }), 201);
    }

    #[Route(path: '/Risk/{id}/Review', methods: ['POST'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Record a review of a risk. It is a snapshot of the risk and sets its last and next review dates. With dry_run it is validated and nothing is stored',
        parameters: [
            new Doc\Parameter(name: '_', schema: new Doc\SchemaReference('ERMReview'), location: Doc\Parameter::LOCATION_BODY),
            new Doc\Parameter(name: 'dry_run', schema: new Doc\Schema(type: Doc\Schema::TYPE_BOOLEAN)),
        ]
    )]
    public function createReview(Request $request): Response
    {
        $dryRun = ApiInput::dryRun($request);
        if ($dryRun === null) {
            return self::refuse(true, ApiInput::invalid('dry_run'));
        }
        // Reviewing a risk also needs the right to change risks (the class part of Review::canReview)
        if (!Review::canView() || !Risk::canUpdate()) {
            return self::refuse($dryRun, self::forbidden());
        }
        $id = (int) $request->getAttribute('id');
        if ($id <= 0 || !self::canSeeRisk($id)) {
            return self::refuse($dryRun, self::notFound());
        }
        ['body' => $body, 'errors' => $errors] = ApiInput::body($request);
        $schema = self::writable(Schemas::review(), ['review_date', 'next_review_date', 'conclusion', 'participants', 'comment'], ['plugin_erm_risks_id']);
        ['input' => $input, 'errors' => $invalid] = ApiInput::map($body, $schema);
        if ($errors || $invalid) {
            return self::refuse($dryRun, ...$errors, ...$invalid);
        }
        $input['plugin_erm_risks_id'] = $id;

        // The model asks whether the risk can be reviewed (and answers invalid_risk for one that cannot be seen)
        return ApiWriter::response(ApiWriter::run($dryRun, static fn(): int|false => (new Review())->add($input)), 201);
    }

    /**
     * The schema of what a route writes: what is not listed is refused as read only, and what is removed as unknown.
     *
     * @param array<string,mixed> $schema
     * @param list<string> $allowed
     * @param list<string> $unknown properties that are not part of the input at all
     * @return array<string,mixed>
     */
    private static function writable(array $schema, array $allowed, array $unknown = []): array
    {
        foreach ($unknown as $name) {
            unset($schema['properties'][$name]);
        }
        foreach ($schema['properties'] as $name => $property) {
            if (!in_array($name, $allowed, true)) {
                $schema['properties'][$name]['readOnly'] = true;
            }
        }
        return $schema;
    }

    /** @return array<string,mixed> */
    private static function actionSchema(): array
    {
        $writable = ['name', 'owner', 'due_date', 'status', 'completion_date', 'cost', 'comment'];
        // The risk is sent as "risk" when an action is created, and the entity is the one of the risk
        return self::writable(Schemas::action(), $writable, ['entity', 'plugin_erm_risks_id']);
    }

    private static function canSeeRisk(int $id): bool
    {
        $risk = new Risk();
        return $id > 0 && $risk->getFromDB($id) && $risk->can($id, READ);
    }

    /** @return array{code:string, field:null, message:string} */
    private static function notFound(): array
    {
        return ['code' => 'not_found', 'field' => null, 'message' => __('The item does not exist or you cannot see it.', 'erm')];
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
