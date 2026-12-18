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
use Glpi\Api\HL\ResourceAccessor;
use Glpi\Api\HL\Route;
use Glpi\Api\HL\RouteVersion;
use Glpi\Http\JSONResponse;
use Glpi\Http\Request;
use Glpi\Http\Response;
use GlpiPlugin\Erm\Action;
use GlpiPlugin\Erm\Action_Item;
use GlpiPlugin\Erm\ActionExecution;
use GlpiPlugin\Erm\Dashboard;
use GlpiPlugin\Erm\Indicator;
use GlpiPlugin\Erm\IndicatorValue;
use GlpiPlugin\Erm\Review;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Risk;
use Session;

/**
 * Read routes of the ERM plugin in the high-level API.
 *
 * Lists and items go through GLPI's search, restricted by the conditions of the schemas. Reviews and measurements
 * do not (measurements have no entity column): the parent is checked and its rows are read here.
 */
#[Route(path: '/ERM', requirements: ['id' => '\d+'], tags: ['ERM'])]
#[Doc\Route(
    parameters: [
        new Doc\Parameter(name: 'id', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER), location: Doc\Parameter::LOCATION_PATH),
    ]
)]
final class ReadController extends AbstractController
{
    protected static function getRawKnownSchemas(string $api_version): array
    {
        return [
            'ERMRisk' => Schemas::risk(),
            'ERMAction' => Schemas::action(),
            'ERMIndicator' => Schemas::indicator(),
            'ERMEvent' => Schemas::event(),
            'ERMCategory' => Schemas::category(),
            'ERMReview' => Schemas::review(),
            'ERMIndicatorValue' => Schemas::indicatorValue(),
            'ERMActionExecution' => Schemas::actionExecution(),
            'ERMActionItem' => Schemas::actionItem(),
        ];
    }

    #[Route(path: '/Risk', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\SearchRoute(schema_name: 'ERMRisk')]
    public function searchRisks(Request $request): Response
    {
        return $this->search('ERMRisk', $request);
    }

    #[Route(path: '/Risk/{id}', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\GetRoute(schema_name: 'ERMRisk')]
    public function getRisk(Request $request): Response
    {
        return $this->getOne('ERMRisk', $request);
    }

    #[Route(path: '/Action', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\SearchRoute(schema_name: 'ERMAction')]
    public function searchActions(Request $request): Response
    {
        return $this->withExecution($this->search('ERMAction', $request));
    }

    #[Route(path: '/Action/{id}', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\GetRoute(schema_name: 'ERMAction')]
    public function getAction(Request $request): Response
    {
        return $this->withExecution($this->getOne('ERMAction', $request));
    }

    #[Route(path: '/Action/{id}/Item', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'List the work (tickets and project tasks) associated to an action. Only the work the user can see is listed, the rest is counted in hiddenCount. Each item has the shape of the schema ERMActionItem',
        responses: [new Doc\Response(new Doc\Schema(type: Doc\Schema::TYPE_OBJECT, properties: [
            'items' => new Doc\Schema(type: Doc\Schema::TYPE_ARRAY, items: new Doc\Schema(
                type: Doc\Schema::TYPE_OBJECT,
                properties: [
                    'id' => new Doc\Schema(type: Doc\Schema::TYPE_INTEGER),
                    'itemtype' => new Doc\Schema(type: Doc\Schema::TYPE_STRING),
                    'items_id' => new Doc\Schema(type: Doc\Schema::TYPE_INTEGER),
                    'state' => new Doc\Schema(type: Doc\Schema::TYPE_STRING),
                    'dueDate' => new Doc\Schema(type: Doc\Schema::TYPE_STRING, format: Doc\Schema::FORMAT_STRING_DATE, extra_data: ['nullable' => true]),
                    'closedOn' => new Doc\Schema(type: Doc\Schema::TYPE_STRING, format: Doc\Schema::FORMAT_STRING_DATE, extra_data: ['nullable' => true]),
                    'comment' => new Doc\Schema(type: Doc\Schema::TYPE_STRING),
                ]
            )),
            'hiddenCount' => new Doc\Schema(type: Doc\Schema::TYPE_INTEGER),
        ]))]
    )]
    public function listActionItems(Request $request): Response
    {
        if (!Action::canView()) {
            return self::getAccessDeniedErrorResponse();
        }
        $id = (int) $request->getAttribute('id');
        $action = new Action();
        if ($id <= 0 || !$action->getFromDB($id) || !$this->canReadRisk((int) $action->fields['plugin_erm_risks_id']) || !$action->can($id, READ)) {
            return self::getNotFoundErrorResponse();
        }
        // Type, id and state of work the user cannot see are not told either: they are only counted
        $links = Action_Item::linksForDisplay($id);
        $keys = array_flip(['id', 'itemtype', 'items_id', 'state', 'dueDate', 'closedOn', 'comment']);
        // Dates as the documentation says (a ticket's due date and closing time carry a time of day)
        $day = static fn(?string $date): ?string => $date === null ? null : substr($date, 0, 10);
        return new JSONResponse([
            'items' => array_map(static fn(array $item): array => array_intersect_key(
                array_replace($item, ['dueDate' => $day($item['dueDate']), 'closedOn' => $day($item['closedOn'])]),
                $keys
            ), $links['items']),
            'hiddenCount' => $links['hiddenCount'],
        ]);
    }

    #[Route(path: '/Indicator', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\SearchRoute(schema_name: 'ERMIndicator')]
    public function searchIndicators(Request $request): Response
    {
        return $this->search('ERMIndicator', $request);
    }

    #[Route(path: '/Indicator/{id}', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\GetRoute(schema_name: 'ERMIndicator')]
    public function getIndicator(Request $request): Response
    {
        return $this->getOne('ERMIndicator', $request);
    }

    #[Route(path: '/Event', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\SearchRoute(schema_name: 'ERMEvent')]
    public function searchEvents(Request $request): Response
    {
        return $this->search('ERMEvent', $request);
    }

    #[Route(path: '/Event/{id}', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\GetRoute(schema_name: 'ERMEvent')]
    public function getEvent(Request $request): Response
    {
        return $this->getOne('ERMEvent', $request);
    }

    #[Route(path: '/Category', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\SearchRoute(schema_name: 'ERMCategory')]
    public function searchCategories(Request $request): Response
    {
        return $this->search('ERMCategory', $request);
    }

    #[Route(path: '/Category/{id}', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\GetRoute(schema_name: 'ERMCategory')]
    public function getCategory(Request $request): Response
    {
        return $this->getOne('ERMCategory', $request);
    }

    #[Route(path: '/Risk/{id}/Review', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'List the reviews of a risk, oldest first',
        parameters: [new Doc\ParameterReference('start'), new Doc\ParameterReference('limit')],
        responses: [new Doc\Response(new Doc\SchemaReference('ERMReview[]'))]
    )]
    public function listReviews(Request $request): Response
    {
        if (!Risk::canView()) {
            return self::getAccessDeniedErrorResponse();
        }
        $id = (int) $request->getAttribute('id');
        if (!$this->canReadRisk($id)) {
            return self::getNotFoundErrorResponse();
        }
        return $this->children($request, 'ERMReview', Review::getTable(), ['plugin_erm_risks_id' => $id], 'review_date');
    }

    #[Route(path: '/Indicator/{id}/Value', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'List the measurements of a KRI, oldest first',
        parameters: [new Doc\ParameterReference('start'), new Doc\ParameterReference('limit')],
        responses: [new Doc\Response(new Doc\SchemaReference('ERMIndicatorValue[]'))]
    )]
    public function listIndicatorValues(Request $request): Response
    {
        if (!Indicator::canView()) {
            return self::getAccessDeniedErrorResponse();
        }
        $id = (int) $request->getAttribute('id');
        $indicator = new Indicator();
        if (
            $id <= 0 || !$indicator->getFromDB($id)
            || !$this->canReadRisk((int) $indicator->fields['plugin_erm_risks_id']) || !$indicator->can($id, READ)
        ) {
            return self::getNotFoundErrorResponse();
        }
        return $this->children($request, 'ERMIndicatorValue', IndicatorValue::getTable(), ['plugin_erm_indicators_id' => $id], 'value_date');
    }

    #[Route(path: '/ReviewCompliance', methods: ['GET'])]
    #[RouteVersion(introduced: '2.0')]
    #[Doc\Route(
        description: 'Reviews done and on time in the last 12 months, over the risks that are neither deleted nor closed',
        parameters: [
            new Doc\Parameter(name: 'entity', schema: new Doc\Schema(type: Doc\Schema::TYPE_INTEGER), description: 'Only this entity (default: the active ones)'),
        ]
    )]
    public function reviewCompliance(Request $request): Response
    {
        global $DB;
        if (!Risk::canView()) {
            return self::getAccessDeniedErrorResponse();
        }
        $where = ['is_deleted' => 0, 'NOT' => ['status' => 'closed'], 'id' => Rights::visibleRisksSubQuery()];
        if ($request->hasParameter('entity')) {
            $entity = $request->getParameter('entity');
            if (!is_scalar($entity) || !ctype_digit((string) $entity)) {
                return self::getInvalidParametersErrorResponse(['invalid' => [['name' => 'entity']]]);
            }
            if (!Session::haveAccessToEntity((int) $entity)) {
                return self::getAccessDeniedErrorResponse();
            }
            $where['entities_id'] = (int) $entity;
        }
        $risks = iterator_to_array($DB->request(['SELECT' => ['id', 'review_date'], 'FROM' => Risk::getTable(),
            'WHERE' => $where, 'ORDER' => 'id']), false);

        return new JSONResponse(Dashboard::reviewCompliance($risks) + [
            'lateReviewIds' => Dashboard::reviewsLate($risks),
            'notCurrentIds' => Dashboard::reviewsNotCurrent($risks),
        ]);
    }

    private function search(string $schema, Request $request): Response
    {
        return ResourceAccessor::searchBySchema($this->getKnownSchema($schema, $this->getAPIVersion($request)), $request->getParameters());
    }

    private function getOne(string $schema, Request $request): Response
    {
        return ResourceAccessor::getOneBySchema(
            $this->getKnownSchema($schema, $this->getAPIVersion($request)),
            $request->getAttributes(),
            $request->getParameters()
        );
    }

    /**
     * Adds the execution of each action of a page, computed in one batch for all of them (and not at all for an
     * empty page). Anything that is not a successful read is returned as it came.
     */
    private function withExecution(Response $response): Response
    {
        if (!in_array($response->getStatusCode(), [200, 206], true)) {
            return $response;
        }
        $data = json_decode((string) $response->getBody(), true);
        if (!is_array($data) || $data === []) {
            return $response;
        }
        $isList = array_is_list($data);
        $rows = $isList ? $data : [$data];
        $ids = [];
        foreach ($rows as $row) {
            if (is_array($row) && isset($row['id'])) {
                $ids[] = (int) $row['id'];
            }
        }
        if ($ids === []) {
            return $response;
        }
        $executions = ActionExecution::forActions($ids, ActionExecution::now());
        foreach ($rows as $i => $row) {
            if (is_array($row) && isset($row['id'])) {
                $rows[$i]['execution'] = $executions[(int) $row['id']] ?? null;
            }
        }
        // Same status and headers (Content-Range included); only the body is rebuilt
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            if (!in_array(strtolower((string) $name), ['content-type', 'content-length'], true)) {
                $headers[$name] = $values;
            }
        }
        return new JSONResponse($isList ? $rows : $rows[0], $response->getStatusCode(), $headers);
    }

    private function canReadRisk(int $id): bool
    {
        $risk = new Risk();
        return $id > 0 && $risk->getFromDB($id) && $risk->can($id, READ);
    }

    /**
     * Rows of a child table in the shape of its schema, paginated with `start` and `limit` as GLPI's lists are.
     *
     * @param array<string,mixed> $where rows of a parent already checked
     */
    private function children(Request $request, string $schemaName, string $table, array $where, string $order): Response
    {
        global $DB;
        $schema = $this->getKnownSchema($schemaName, $this->getAPIVersion($request));
        $number = static fn(string $name): int
            => $request->hasParameter($name) && is_numeric($request->getParameter($name)) ? max(0, (int) $request->getParameter($name)) : 0;
        $total = countElementsInTable($table, $where);
        $start = $number('start');
        $limit = $number('limit') ?: max(1, $total);

        $items = [];
        foreach ($DB->request(['FROM' => $table, 'WHERE' => $where, 'ORDER' => [$order, 'id'], 'START' => $start, 'LIMIT' => $limit]) as $row) {
            $item = [];
            foreach ($schema['properties'] as $name => $property) {
                if ($property['type'] === Doc\Schema::TYPE_OBJECT) {
                    $userId = (int) $row[$property['x-field']];
                    $item[$name] = $userId > 0 ? ['id' => $userId, 'name' => \Dropdown::getDropdownName('glpi_users', $userId)] : null;
                } else {
                    $item[$name] = $row[$name];
                }
            }
            Doc\Schema::castProperties($item, Doc\Schema::flattenProperties($schema['properties']));
            $items[] = $item;
        }
        $end = max($start, $start + count($items) - 1);
        return new JSONResponse($items, $start + count($items) < $total ? 206 : 200, ['Content-Range' => "$start-$end/$total"]);
    }
}
