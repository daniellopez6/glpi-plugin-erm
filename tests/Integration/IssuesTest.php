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

use GlpiPlugin\Erm\Action;
use GlpiPlugin\Erm\IndicatorValue;
use GlpiPlugin\Erm\Issues;
use GlpiPlugin\Erm\Review;
use GlpiPlugin\Erm\Risk;

/** Every rejection or warning of the business rules leaves a stable code that API callers can act on. */
final class IssuesTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Issues::reset();
    }

    /** @param array<string,mixed> $extra */
    private function risk(array $extra = []): Risk
    {
        $this->loginAsSuperAdmin();
        $id = (new Risk())->add($extra + ['name' => 'Coded risk', 'entities_id' => 0, 'plugin_erm_categories_id' => $this->categoryId()]);
        $this->assertGreaterThan(0, $id, 'risk created');
        Issues::reset();
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($id));
        return $risk;
    }

    /** Asserts that exactly one error, with this code and field, was reported since the last call. */
    private function assertError(string $code, ?string $field): void
    {
        $issues = Issues::drain();
        $this->assertSame([['code' => $code, 'field' => $field]], array_map(
            fn(array $e) => ['code' => $e['code'], 'field' => $e['field']],
            $issues['errors']
        ));
        $this->assertNotSame('', $issues['errors'][0]['message']);
        $this->assertSame([], $issues['warnings']);
    }

    /** @param array<string,mixed> $input */
    private function assertUpdateRejected(Risk $risk, array $input, string $code, ?string $field): void
    {
        $this->assertFalse($risk->update(['id' => $risk->getID()] + $input));
        $this->assertError($code, $field);
    }

    public function testRulesReportCodes(): void
    {
        $this->loginAsSuperAdmin();
        $this->assertFalse((new Risk())->add(['name' => '', 'entities_id' => 0]));
        $this->assertNotSame('[]', $this->messages(), 'the screen still gets its message');
        $this->assertError('name_required', 'name');

        $mitigated = $this->risk(['treatment' => 'mitigate']);
        $this->assertUpdateRejected($mitigated, ['status' => 'closed'], 'treatment_plan_required', 'status');

        $manager = $this->createUser('manager');
        $risk = $this->risk(['treatment' => 'accept']);
        $this->loginAs($manager);
        $this->assertUpdateRejected($risk, ['status' => 'accepted'], 'acceptance_right_missing', 'status');

        $committee = $this->createUser('committee');
        $own = $this->risk(['treatment' => 'accept', 'users_id' => $committee]);
        $this->loginAs($committee);
        $this->assertUpdateRejected($own, ['status' => 'accepted'], 'segregation_of_duties', 'status');

        $this->loginAsSuperAdmin();
        $this->assertFalse((new Review())->add(['plugin_erm_risks_id' => $risk->getID(), 'comment' => ' ']));
        $this->assertError('comment_required', 'comment');

        $reviewId = (new Review())->add(['plugin_erm_risks_id' => $risk->getID(), 'comment' => 'Reviewed']);
        $this->assertGreaterThan(0, $reviewId);
        $this->messages();
        $this->assertFalse((new Review())->update(['id' => $reviewId, 'comment' => 'Changed']));
        $this->assertSame('[]', $this->messages(), 'no new message on screen');
        $this->assertError('review_immutable', null);

        $this->assertSame(['errors' => [], 'warnings' => []], Issues::drain());
    }

    public function testAcceptanceCodes(): void
    {
        $committee = $this->createUser('committee');
        $risk = $this->risk(['treatment' => 'mitigate']);
        $this->loginAs($committee);
        $this->assertUpdateRejected($risk, ['status' => 'accepted'], 'acceptance_treatment_required', 'treatment');
        $this->assertUpdateRejected(
            $risk,
            ['status' => 'accepted', 'treatment' => 'accept', 'acceptance_valid_until' => '2000-01-01'],
            'acceptance_date_invalid',
            'acceptance_valid_until'
        );
        $this->assertTrue($risk->update(['id' => $risk->getID(), 'status' => 'accepted', 'treatment' => 'accept']));
        $this->assertSame(['errors' => [], 'warnings' => []], Issues::drain());

        $this->loginAsSuperAdmin();
        $risk->getFromDB($risk->getID());
        $this->assertTrue($risk->update(['id' => $risk->getID(), 'residual_impact' => 5]));
        $issues = Issues::drain();
        $this->assertSame([], $issues['errors']);
        $this->assertSame(['acceptance_revoked'], array_column($issues['warnings'], 'code'));
        $this->assertSame(['status'], array_column($issues['warnings'], 'field'));
    }

    public function testInputCodes(): void
    {
        $first = $this->risk(['code' => 'IT-CODE-1']);
        $this->assertFalse((new Risk())->add(['name' => 'Twin', 'entities_id' => 0, 'code' => 'IT-CODE-1']));
        $this->assertError('code_taken', 'code');
        $this->assertUpdateRejected($first, ['review_date' => 'soon'], 'invalid_date', 'review_date');
        $this->assertUpdateRejected($first, ['economic_impact_min' => 'much'], 'invalid_amount', 'economic_impact_min');
        $this->assertUpdateRejected($first, ['entities_id' => 999999], 'entity_not_allowed', 'entities_id');

        $this->assertFalse((new Action())->add(['name' => '', 'plugin_erm_risks_id' => $first->getID()]));
        $this->assertError('name_required', 'name');
        $this->assertFalse((new Action())->add(['name' => 'Orphan', 'plugin_erm_risks_id' => 0]));
        $this->assertError('invalid_risk', 'plugin_erm_risks_id');

        $this->assertFalse((new IndicatorValue())->add(['value' => 'high']));
        $this->assertError('invalid_value', 'value');
        $this->assertFalse((new IndicatorValue())->add(['value' => '1', 'value_date' => 'soon']));
        $this->assertError('invalid_date', 'value_date');
    }

    public function testRefusedReviewsReportWhy(): void
    {
        $risk = $this->risk();
        $this->assertFalse((new Review())->add(['plugin_erm_risks_id' => 0, 'comment' => 'x']));
        $this->assertError('invalid_risk', 'plugin_erm_risks_id');

        $this->loginAs($this->createUser('audit'));
        $this->assertFalse((new Review())->add(['plugin_erm_risks_id' => $risk->getID(), 'comment' => 'x']));
        $this->assertError('not_allowed', null);
    }
}
