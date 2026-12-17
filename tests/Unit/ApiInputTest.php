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

namespace GlpiPlugin\Erm\Tests\Unit;

use GlpiPlugin\Erm\Api\ApiInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The parts of the strict input reading that do not need GLPI (dryRun reads a request, so it is covered by the integration tests). */
final class ApiInputTest extends TestCase
{
    /** @return array<string,array{mixed, ?int}> */
    public static function ids(): array
    {
        return [
            'zero' => [0, 0], 'integer' => [7, 7], 'digits' => ['42', 42], 'negative' => [-1, null], 'signed text' => ['-1', null],
            'decimal text' => ['1.5', null], 'float' => [1.5, null], 'empty' => ['', null], 'text' => ['abc', null],
            'trailing newline' => ["5\n", null], 'too long' => ['12345678901', null], 'bool' => [true, null], 'null' => [null, null],
            'list' => [[1], null],
        ];
    }

    #[DataProvider('ids')]
    public function testId(mixed $value, ?int $expected): void
    {
        $this->assertSame($expected, ApiInput::id($value));
    }

    /** @return array<string,array{mixed, mixed, bool}> */
    public static function comparisons(): array
    {
        return [
            'same text' => ['a', 'a', false], 'other text' => ['a', 'b', true],
            'null is empty' => [null, '', false], 'NULL text is empty' => ['NULL', null, false], 'empty text is empty' => ['', null, false],
            'number as text' => ['3', 3, false], 'decimals' => ['1.50', '1.5', false], 'other number' => ['4', 3, true],
            'empty against value' => ['', 'x', true], 'value against empty' => ['x', null, true],
        ];
    }

    #[DataProvider('comparisons')]
    public function testDiffers(mixed $new, mixed $stored, bool $expected): void
    {
        $this->assertSame($expected, ApiInput::differs($new, $stored));
    }

    public function testFieldNamesFollowTheSchema(): void
    {
        $this->assertSame('entity', ApiInput::field('entities_id'));
        $this->assertSame('owner', ApiInput::field('users_id'));
        $this->assertSame('name', ApiInput::field('name'));
    }
}
