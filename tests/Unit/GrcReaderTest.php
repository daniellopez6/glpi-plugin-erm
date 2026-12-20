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
     * glpi_plugin_grcmanager_ in the plugin's code (src/, front/, ajax/, hook.php, setup.php), not a table name built
     * at runtime. No file is exempt today: ERM's own installer and migrations never touch GRC Manager tables.
     */
    public function testNoGrcTableIsReadBySource(): void
    {
        $root = dirname(__DIR__, 2);
        $paths = [];
        foreach (['src', 'front', 'ajax'] as $dir) {
            if (!is_dir($root . '/' . $dir)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() === 'php') {
                    $paths[] = $file->getPathname();
                }
            }
        }
        $paths = array_merge($paths, [$root . '/hook.php', $root . '/setup.php']);
        $offenders = [];
        foreach ($paths as $path) {
            if (is_file($path) && preg_match('/glpi_plugin_grcmanager_/', (string) file_get_contents($path))) {
                $offenders[] = substr($path, strlen($root) + 1);
            }
        }
        $this->assertSame([], $offenders, 'These files name a GRC Manager table; read it through its classes instead');
    }
}
