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

use Glpi\Application\View\TemplateRenderer;
use PHPUnit\Framework\TestCase;

/** Guardrail: every template of the plugin compiles in GLPI's Twig environment (a syntax error fails here). */
final class TemplatesCompileTest extends TestCase
{
    public function testEveryTemplateCompiles(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/templates/*.twig') ?: [];
        $this->assertNotEmpty($files);
        $env = TemplateRenderer::getInstance()->getEnvironment();
        foreach ($files as $file) {
            $name = '@erm/' . basename($file);
            // compileSource() and not load(): load() may serve a previously compiled copy from GLPI's cache
            $this->assertNotSame('', $env->compileSource($env->getLoader()->getSourceContext($name)), $name);
        }
    }
}
