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

/**
 * Who may read GLPI GRC Manager data inside ERM: whoever GRC Manager itself lets view that class. ERM never
 * mirrors GRC Manager's profile rights (they are split by section and may change); it asks the class.
 */
final class GrcAccess
{
    /**
     * The decision itself: the class exists and its own canView() says yes. A missing class, or one without a
     * callable canView(), is not readable (fail closed).
     *
     * @param callable|null $canView the class' canView() callable, null when the class or the method is absent
     */
    public static function decide(?callable $canView): bool
    {
        return $canView !== null && (bool) $canView();
    }

    /** The current user may view the GRC Manager class (e.g. its Risk, SupplierRisk or Control class). */
    public static function canRead(string $class): bool
    {
        $callable = null;
        if (class_exists($class) && method_exists($class, 'canView') && self::isPublicStatic($class)) {
            $callable = static fn() => $class::canView();
        }
        return self::decide($callable);
    }

    private static function isPublicStatic(string $class): bool
    {
        $method = new \ReflectionMethod($class, 'canView');
        return $method->isStatic() && $method->isPublic();
    }
}
