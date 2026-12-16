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

namespace GlpiPlugin\Erm;

use Session;

/**
 * Rejections and warnings of the business rules with a stable code. The screen keeps getting the translated message;
 * callers that cannot read session messages (the API) drain the list and answer with the codes.
 */
final class Issues
{
    /** @var list<array{code:string, field:?string, message:string}> */
    private static array $errors = [];

    /** @var list<array{code:string, field:?string, message:string}> */
    private static array $warnings = [];

    public static function error(string $code, ?string $field, string $message): void
    {
        self::record($code, $field, $message);
        Session::addMessageAfterRedirect($message, false, ERROR);
    }

    public static function warning(string $code, ?string $field, string $message): void
    {
        self::$warnings[] = ['code' => $code, 'field' => $field, 'message' => $message];
        Session::addMessageAfterRedirect($message, false, WARNING);
    }

    /** An error that is reported to the caller but not shown on screen. */
    public static function record(string $code, ?string $field, string $message): void
    {
        self::$errors[] = ['code' => $code, 'field' => $field, 'message' => $message];
    }

    /**
     * Returns what was reported since the last call and empties the list.
     *
     * @return array{errors: list<array{code:string, field:?string, message:string}>,
     *               warnings: list<array{code:string, field:?string, message:string}>}
     */
    public static function drain(): array
    {
        $issues = ['errors' => self::$errors, 'warnings' => self::$warnings];
        self::reset();
        return $issues;
    }

    public static function reset(): void
    {
        self::$errors = [];
        self::$warnings = [];
    }
}
