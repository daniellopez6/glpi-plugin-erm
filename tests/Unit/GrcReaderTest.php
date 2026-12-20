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

use GlpiPlugin\Erm\GrcReader;
use PHPUnit\Framework\TestCase;

final class GrcReaderTest extends TestCase
{
    public function testOnlyStableFieldsSurvive(): void
    {
        $this->assertSame(
            ['title', 'risk_level'],
            GrcReader::stableFields(GrcReader::NS . 'SupplierRisk', ['title', 'users_id', 'risk_level', 'secret'])
        );
        $this->assertSame([], GrcReader::stableFields(GrcReader::NS . 'Unknown', ['id']));
    }

    /**
     * ERM reads GRC Manager through its classes only. This is a safety net: it only detects the literal table prefix
     * glpi_plugin_grcmanager_ in src/, not a table name built at runtime.
     */
    public function testNoGrcTableIsReadBySource(): void
    {
        $offenders = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() === 'php' && preg_match('/glpi_plugin_grcmanager_/', (string) file_get_contents($file->getPathname()))) {
                $offenders[] = $file->getFilename();
            }
        }
        $this->assertSame([], $offenders, 'These files name a GRC Manager table; read it through its classes instead');
    }
}
