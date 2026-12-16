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
use PHPUnit\Framework\Attributes\DataProvider;

/** Formal acceptance: revocation when the accepted risk changes and segregation of duties. */
final class AcceptanceTest extends IntegrationTestCase
{
    /** An accepted risk owned by $ownerId (accepted by a Risk Committee member who is not linked to it). */
    private function acceptedRisk(int $ownerId, int $groupId = 0): int
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $id = (new Risk())->add(['name' => 'Accepted risk', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId(),
            'users_id' => $ownerId, 'groups_id' => $groupId, 'treatment' => 'accept', 'residual_impact' => 2, 'residual_probability' => 2]);
        $this->assertGreaterThan(0, $id, 'risk created');
        $committee = $this->createUser('committee');
        $this->loginAs($committee);
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($id));
        $this->assertTrue($risk->update(['id' => $id, 'status' => 'accepted']), $this->messages());
        $this->assertSame('accepted', $this->field($id, 'status'));
        $this->assertSame($committee, (int) $this->field($id, 'users_id_acceptance'));
        return $id;
    }

    private function field(int $id, string $name): mixed
    {
        $risk = new Risk();
        $risk->getFromDB($id);
        return $risk->fields[$name];
    }

    /** @return array<string, array{array<string,mixed>}> */
    public static function coveredChanges(): array
    {
        return [
            'residual impact'  => [['residual_impact' => 4]],
            'treatment'        => [['treatment' => 'mitigate']],
            'another owner'    => [['users_id' => 1]],
        ];
    }

    #[DataProvider('coveredChanges')]
    public function testChangingWhatWasAcceptedRevokesTheAcceptance(array $change): void
    {
        $id = $this->acceptedRisk($this->createUser('owner'));
        $this->loginAsSuperAdmin();
        $risk = new Risk();
        $risk->getFromDB($id);
        $risk->update(['id' => $id] + $change);
        $this->assertSame('assessed', $this->field($id, 'status'));
        $this->assertSame(0, (int) $this->field($id, 'users_id_acceptance'));
        $this->assertNull($this->field($id, 'acceptance_valid_until'));
        $this->assertNotSame('[]', $this->messages(), 'the user is told that the acceptance was revoked');
    }

    public function testChangingTheResponsibleGroupRevokesTheAcceptance(): void
    {
        $id = $this->acceptedRisk($this->createUser('owner'));
        $group = $this->createGroup([$this->createUser('owner')]);
        $this->loginAsSuperAdmin();
        $risk = new Risk();
        $risk->getFromDB($id);
        $risk->update(['id' => $id, 'groups_id' => $group]);
        $this->assertSame('assessed', $this->field($id, 'status'));
    }

    public function testEditingADescriptionKeepsTheAcceptance(): void
    {
        $id = $this->acceptedRisk($this->createUser('owner'));
        $this->loginAsSuperAdmin();
        $risk = new Risk();
        $risk->getFromDB($id);
        $risk->update(['id' => $id, 'description' => 'Clarified wording']);
        $this->assertSame('accepted', $this->field($id, 'status'));
    }

    public function testCommitteeMemberOfTheResponsibleGroupCannotAccept(): void
    {
        $committee = $this->createUser('committee');
        $group = $this->createGroup([$committee]);
        $this->loginAsSuperAdmin();
        $id = (new Risk())->add(['name' => 'Group risk', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId(),
            'groups_id' => $group, 'treatment' => 'accept']);
        $this->loginAs($committee);
        $risk = new Risk();
        $risk->getFromDB($id);
        $this->assertFalse($risk->update(['id' => $id, 'status' => 'accepted']));
        $this->assertNotSame('[]', $this->messages(), 'the user is told why it was refused');
        $this->assertNotSame('accepted', $this->field($id, 'status'));
    }

    public function testResponsibleOfAnActionCannotAccept(): void
    {
        global $DB;
        $committee = $this->createUser('committee');
        $this->loginAsSuperAdmin();
        $id = (new Risk())->add(['name' => 'Action risk', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId(), 'treatment' => 'accept']);
        $DB->insert('glpi_plugin_erm_actions', ['plugin_erm_risks_id' => $id, 'name' => 'Do it', 'status' => 'planned',
            'users_id' => $committee, 'entities_id' => 0, 'is_recursive' => 1]);
        $this->loginAs($committee);
        $risk = new Risk();
        $risk->getFromDB($id);
        $this->assertFalse($risk->update(['id' => $id, 'status' => 'accepted']));
        $this->assertNotSame('accepted', $this->field($id, 'status'));
    }

    public function testHandingTheRiskOverInTheSameRequestDoesNotClearTheActor(): void
    {
        $committee = $this->createUser('committee');
        $this->loginAsSuperAdmin();
        $id = (new Risk())->add(['name' => 'Own risk', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId(),
            'users_id' => $committee, 'treatment' => 'accept']);
        $this->loginAs($committee);
        $risk = new Risk();
        $risk->getFromDB($id);
        $risk->update(['id' => $id, 'status' => 'accepted', 'users_id' => 1]);
        $this->assertNotSame('accepted', $this->field($id, 'status'), 'the stored owner still counts');
    }
}
