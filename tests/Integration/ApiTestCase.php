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

namespace GlpiPlugin\Erm\Tests\Integration;

use Glpi\Api\HL\Middleware\InternalAuthMiddleware;
use Glpi\Api\HL\Router;
use Glpi\Http\Request;

/** Calls the routes of the GLPI high-level API in process, as the user logged in with loginAs(). */
abstract class ApiTestCase extends IntegrationTestCase
{
    private ?string $uri = null;

    protected function setUp(): void
    {
        global $CFG_GLPI, $GLPI_CACHE;
        parent::setUp();
        $CFG_GLPI['enable_hlapi'] = 1;
        $this->uri = $_SERVER['REQUEST_URI'] ?? null;
        // Routes and GraphQL queries cached before the plugin was (re)installed
        $GLPI_CACHE->delete('hlapi_routes');
        $GLPI_CACHE->delete('graphql_query_schema_info_' . Router::API_VERSION);
    }

    protected function tearDown(): void
    {
        Router::resetInstance();
        parent::tearDown();
    }

    /**
     * @param array<string,mixed> $body sent as JSON
     * @param array<string,mixed> $query request parameters that came in the URL
     * @param array{type?:string, body?:string, form?:array<string,mixed>} $raw a body of another type, or form fields
     * @return array{status:int, body:mixed}
     */
    protected function call(string $method, string $path, array $body = [], array $query = [], array $raw = []): array
    {
        // The plugin tells API requests apart by the path of the request (ApiSettings::isApiRequest)
        $_SERVER['REQUEST_URI'] = '/api.php' . $path;
        try {
            Router::resetInstance();
            $router = Router::getInstance();
            $router->registerAuthMiddleware(new InternalAuthMiddleware());
            $request = match (true) {
                isset($raw['type']) => new Request($method, $path, ['Content-Type' => $raw['type']], $raw['body'] ?? ''),
                $body !== [] => new Request($method, $path, ['Content-Type' => 'application/json'], (string) json_encode($body)),
                default => new Request($method, $path),
            };
            $request = $request->withQueryParams($query);
            foreach ($query + ($raw['form'] ?? []) as $name => $value) {
                $request->setParameter($name, $value);
            }
            $response = $router->handleRequest($request);
            return ['status' => $response->getStatusCode(), 'body' => json_decode((string) $response->getBody(), true)];
        } finally {
            if ($this->uri === null) {
                unset($_SERVER['REQUEST_URI']);
            } else {
                $_SERVER['REQUEST_URI'] = $this->uri;
            }
        }
    }
}
