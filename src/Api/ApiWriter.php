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

use Glpi\Http\JSONResponse;
use Glpi\Http\Response;
use GlpiPlugin\Erm\EntityConfig;
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\ReviewPolicyConfig;

/**
 * Runs a write of the API inside a transaction and answers in the shape shared by all the write routes.
 *
 * A simulation (dry run) performs the real operation, so it goes through the same rules, and undoes it.
 */
final class ApiWriter
{
    /**
     * @param callable():(int|false) $operation returns the id of the written item, or false when it is refused;
     *                                          the reasons are reported through Issues
     * @return array{ok:bool, dryRun:bool, id:?int, errors:list<array{code:string, field:?string, message:string}>,
     *               warnings:list<array{code:string, field:?string, message:string}>}
     */
    public static function run(bool $dryRun, callable $operation): array
    {
        global $DB;
        Issues::reset();
        self::resetCaches();
        $DB->beginTransaction();
        $open = true;
        try {
            $id = $operation();
            ['errors' => $errors, 'warnings' => $warnings] = Issues::drain();
            if ($id === false && $errors === []) {
                $errors[] = ['code' => 'rule_rejected', 'field' => null, 'message' => __('The change was rejected.', 'erm')];
            }
            $ok = $errors === [];
            if ($ok && !$dryRun) {
                $DB->commit();
            } else {
                $DB->rollBack();
            }
            $open = false;
        } finally {
            // Also after an exception, which is left to reach the caller
            if ($open) {
                $DB->rollBack();
            }
            Issues::reset();
            // What was read while writing may no longer be what is stored
            self::resetCaches();
        }
        // Warnings describe what a write does: a refused one does nothing
        return ['ok' => $ok, 'dryRun' => $dryRun, 'id' => $ok && !$dryRun ? (int) $id : null,
            'errors' => $errors, 'warnings' => $ok ? $warnings : []];
    }

    /**
     * The result of a request refused before anything was attempted.
     *
     * @param list<array{code:string, field:?string, message:string}> $errors
     * @return array{ok:bool, dryRun:bool, id:null, errors:list<array{code:string, field:?string, message:string}>, warnings:list<never>}
     */
    public static function rejected(bool $dryRun, array $errors): array
    {
        return ['ok' => false, 'dryRun' => $dryRun, 'id' => null, 'errors' => $errors, 'warnings' => []];
    }

    /**
     * @param array{ok:bool, dryRun:bool, id:?int, errors:list<array{code:string, field:?string, message:string}>,
     *              warnings:list<array{code:string, field:?string, message:string}>} $result
     * @param int $successStatus status of an applied change; a successful simulation is always 200
     */
    public static function response(array $result, int $successStatus): Response
    {
        $codes = array_column($result['errors'], 'code');
        $status = match (true) {
            $result['ok'] => $result['dryRun'] ? 200 : $successStatus,
            in_array('not_found', $codes, true) => 404,
            in_array('not_allowed', $codes, true) => 403,
            default => 422,
        };
        return new JSONResponse($result, $status);
    }

    private static function resetCaches(): void
    {
        EntityConfig::resetCache();
        ReviewPolicyConfig::resetCache();
        \GlpiPlugin\Erm\NeglectConfig::resetCache();
        \GlpiPlugin\Erm\StandardsConfig::resetCache();
    }
}
