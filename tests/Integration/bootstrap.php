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

// Integration tests run inside a real GLPI 12 with the plugin installed and activated (see .github/workflows/ci.yml).
// They are separate from the unit tests, which stub the GLPI helpers and therefore cannot share a process with GLPI.
$glpiRoot = getenv('GLPI_ROOT') ?: dirname(__DIR__, 4);
chdir($glpiRoot);
require $glpiRoot . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/vendor/autoload.php';

// PHPUnit includes this file inside a function: GLPI services (TemplateRenderer) read the kernel from the global scope
global $kernel;
$kernel = new Glpi\Kernel\Kernel('production');
$kernel->boot();
