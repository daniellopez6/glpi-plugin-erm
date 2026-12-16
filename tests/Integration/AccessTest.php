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

use GlpiPlugin\Erm\Risk;
use GlpiPlugin\Erm\Rights;

/** Who can see, trash and purge which risks. */
final class AccessTest extends IntegrationTestCase
{
    private function riskOf(int $ownerId): int
    {
        $current = $_SESSION;
        $this->loginAsSuperAdmin();
        $id = (new Risk())->add(['name' => 'Risk of ' . $ownerId, 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => $ownerId]);
        $_SESSION = $current;
        return $id;
    }

    public function testSeeOwnUserCanTrashAndPurgeOnlyWhatTheySee(): void
    {
        $me = $this->createUser('owner');
        $other = $this->createUser('owner');
        $mine = $this->riskOf($me);
        $theirs = $this->riskOf($other);

        $this->loginAs($me);
        $_SESSION['glpiactiveprofile'][Rights::RISK] = READ_OWNED | UPDATE_OWNED | DELETE | PURGE;

        $this->assertTrue((new Risk())->can($mine, DELETE), 'own risk can be trashed');
        $this->assertTrue((new Risk())->can($mine, PURGE), 'own risk can be purged');
        $this->assertFalse((new Risk())->can($theirs, READ), 'another owner risk is not visible');
        $this->assertFalse((new Risk())->can($theirs, DELETE), 'and cannot be trashed');
        $this->assertFalse((new Risk())->can($theirs, PURGE), 'nor purged');
    }

    public function testAuditorSeesEverythingButChangesNothing(): void
    {
        $id = $this->riskOf($this->createUser('owner'));
        $this->loginAs($this->createUser('audit'));
        $this->assertTrue((new Risk())->can($id, READ));
        $this->assertFalse((new Risk())->can($id, UPDATE));
        $this->assertFalse((new Risk())->can($id, DELETE));
    }

    public function testOwnerProfileDoesNotSeeRisksOfOthersNorTheWholeRegister(): void
    {
        $me = $this->createUser('owner');
        $mine = $this->riskOf($me);
        $theirs = $this->riskOf($this->createUser('owner'));
        $this->loginAs($me);
        $this->assertTrue((new Risk())->can($mine, READ));
        $this->assertFalse((new Risk())->can($theirs, READ));
    }
}
