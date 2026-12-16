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
use GlpiPlugin\Erm\Category;
use GlpiPlugin\Erm\Event;
use GlpiPlugin\Erm\Indicator;
use GlpiPlugin\Erm\IndicatorValue;
use GlpiPlugin\Erm\Review;
use GlpiPlugin\Erm\Rights;
use GlpiPlugin\Erm\Risk;

/** Read routes of the high-level API: nothing may be read that the screen does not show. */
final class ApiReadTest extends ApiTestCase
{
    /** Lists of the items with a GraphQL type */
    private const LISTS = ['Risk', 'Action', 'Indicator', 'Event', 'Category'];

    private function entity(): int
    {
        $this->loginAsSuperAdmin();
        $id = (new \Entity())->add(['name' => 'api' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /**
     * A risk with one action, one KRI with one measurement and one review.
     *
     * @return array{risk:int, action:int, kri:int, value:int, review:int}
     */
    private function riskSet(int $ownerId, int $entityId = 0): array
    {
        $current = $_SESSION;
        $this->loginAsSuperAdmin();
        $ids = ['risk' => (int) (new Risk())->add(['name' => 'Risk of ' . $ownerId, 'entities_id' => $entityId,
            'is_recursive' => 0, 'plugin_erm_categories_id' => $this->categoryId(), 'users_id' => $ownerId,
            'inherent_probability' => 3, 'inherent_impact' => 4])];
        $ids['action'] = (int) (new Action())->add(['plugin_erm_risks_id' => $ids['risk'], 'name' => 'Act']);
        $ids['kri'] = (int) (new Indicator())->add(['plugin_erm_risks_id' => $ids['risk'], 'name' => 'KRI']);
        $ids['value'] = (int) (new IndicatorValue())->add(['plugin_erm_indicators_id' => $ids['kri'], 'value' => '7.5']);
        $ids['review'] = (int) (new Review())->add(['plugin_erm_risks_id' => $ids['risk'], 'comment' => 'Reviewed']);
        foreach ($ids as $what => $id) {
            $this->assertGreaterThan(0, $id, "$what created");
        }
        $_SESSION = $current;
        return $ids;
    }

    private function eventIn(int $entityId): int
    {
        $current = $_SESSION;
        $this->loginAsSuperAdmin();
        $id = (int) (new Event())->add(['name' => 'Loss', 'entities_id' => $entityId, 'is_recursive' => 0,
            'occurrence_date' => '2026-01-10', 'gross_loss' => '100', 'recoveries' => '40']);
        $this->assertGreaterThan(0, $id);
        $_SESSION = $current;
        return $id;
    }

    /** @return list<int> ids of a list route */
    private function ids(string $what, array $query = []): array
    {
        $r = $this->call('GET', '/ERM/' . $what, [], $query);
        $this->assertContains($r['status'], [200, 206], "$what: " . json_encode($r['body']));
        return array_map('intval', array_column($r['body'], 'id'));
    }

    /** @return array<string,mixed> decoded GraphQL answer */
    private function graphql(string $query): array
    {
        $r = $this->call('POST', '/GraphQL', ['query' => $query]);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        return $r['body'];
    }

    /** @return list<int> */
    private function graphqlIds(string $type, string $args = ''): array
    {
        $body = $this->graphql("{ $type$args { id } }");
        $this->assertArrayNotHasKey('errors', $body, json_encode($body));
        return array_map('intval', array_column($body['data'][$type], 'id'));
    }

    public function testListAndGetRisk(): void
    {
        $owner = $this->createUser('owner');
        $set = $this->riskSet($owner);
        $event = $this->eventIn(0);
        $this->loginAsSuperAdmin();

        $this->assertContains($set['risk'], $this->ids('Risk'));
        $r = $this->call('GET', '/ERM/Risk/' . $set['risk']);
        $this->assertSame(200, $r['status'], json_encode($r['body']));
        $risk = $r['body'];
        $this->assertSame('Risk of ' . $owner, $risk['name']);
        $this->assertNotSame('', $risk['code']);
        $this->assertSame(0, $risk['entity']['id']);
        $this->assertSame($this->categoryId(), $risk['category']['id']);
        $this->assertSame($owner, $risk['owner']['id']);
        $this->assertNull($risk['group']);
        $this->assertSame(12, $risk['inherent_score']);
        $this->assertArrayNotHasKey('users_id', $risk);

        $this->assertContains($set['action'], $this->ids('Action'));
        $this->assertSame($set['risk'], $this->call('GET', '/ERM/Action/' . $set['action'])['body']['plugin_erm_risks_id']);
        $this->assertContains($set['kri'], $this->ids('Indicator'));
        $this->assertSame('KRI', $this->call('GET', '/ERM/Indicator/' . $set['kri'])['body']['name']);
        $this->assertContains($event, $this->ids('Event'));
        $this->assertEquals(60.0, $this->call('GET', '/ERM/Event/' . $event)['body']['net_loss']);

        $reviews = $this->call('GET', '/ERM/Risk/' . $set['risk'] . '/Review');
        $this->assertSame(200, $reviews['status'], json_encode($reviews['body']));
        $this->assertSame([$set['review']], array_column($reviews['body'], 'id'));
        $this->assertSame('Reviewed', $reviews['body'][0]['comment']);
        $this->assertSame(['id' => 2, 'name' => 'glpi'], $reviews['body'][0]['owner']);
        $this->assertSame(12, $reviews['body'][0]['inherent_score']);

        $values = $this->call('GET', '/ERM/Indicator/' . $set['kri'] . '/Value');
        $this->assertSame(200, $values['status'], json_encode($values['body']));
        $this->assertSame([$set['value']], array_column($values['body'], 'id'));
        $this->assertEquals(7.5, $values['body'][0]['value']);

        foreach (['/ERM/Risk/999999', '/ERM/Action/999999', '/ERM/Risk/999999/Review', '/ERM/Indicator/999999/Value', '/ERM/Risk/0/Review'] as $path) {
            $this->assertSame(404, $this->call('GET', $path)['status'], $path);
        }
    }

    /** Every category is listed with its own fields, parents included (they share the table with the children). */
    public function testCategoriesKeepTheirFields(): void
    {
        global $DB;
        $this->loginAsSuperAdmin();
        $list = $this->call('GET', '/ERM/Category');
        $this->assertContains($list['status'], [200, 206], json_encode($list['body']));
        $byId = array_column($list['body'], null, 'id');
        $this->assertCount(countElementsInTable(Category::getTable()), $byId);
        $parents = 0;
        foreach ($DB->request(['FROM' => Category::getTable()]) as $row) {
            $item = $byId[(int) $row['id']];
            $this->assertSame($row['completename'], $item['completename']);
            $this->assertSame((int) $row['plugin_erm_categories_id'], $item['plugin_erm_categories_id']);
            $parents += $row['plugin_erm_categories_id'] > 0 ? 1 : 0;
        }
        $this->assertGreaterThan(0, $parents, 'the taxonomy has subcategories');
    }

    public function testOwnOnlyUserSeesOnlyOwn(): void
    {
        $me = $this->createUser('owner');
        $mine = $this->riskSet($me);
        $theirs = $this->riskSet($this->createUser('owner'));
        $this->loginAs($me);

        foreach (['Risk' => 'risk', 'Action' => 'action', 'Indicator' => 'kri'] as $what => $key) {
            $this->assertSame([$mine[$key]], $this->ids($what), $what);
            $this->assertSame(200, $this->call('GET', "/ERM/$what/{$mine[$key]}")['status'], $what);
            $this->assertSame(404, $this->call('GET', "/ERM/$what/{$theirs[$key]}")['status'], $what);
            // Neither a filter nor the reserved internal scope widens the list
            $this->assertSame([], $this->ids($what, ['filter' => 'id==' . $theirs[$key]]), $what);
            $this->assertSame([$mine[$key]], $this->ids($what, ['filter' => "id=={$theirs[$key]},id=gt=0"]), $what);
            $this->assertNotContains($theirs[$key], $this->ids($what, ['_mandatory_filter' => "id=={$theirs[$key]},id=gt=0"]), $what);
        }
        foreach (["/ERM/Risk/%d/Review" => 'risk', '/ERM/Indicator/%d/Value' => 'kri'] as $path => $key) {
            $this->assertSame(200, $this->call('GET', sprintf($path, $mine[$key]))['status'], $path);
            $this->assertSame(404, $this->call('GET', sprintf($path, $theirs[$key]))['status'], $path);
        }
    }

    /** The other ways a risk is "own": its group and the responsibility for an action or a KRI. */
    public function testGroupAndResponsiblesSeeTheRisk(): void
    {
        $me = $this->createUser('treatment');
        $owner = $this->createUser('owner');
        [$byAction, $byKri, $byGroup, $none] = [$this->riskSet($owner), $this->riskSet($owner), $this->riskSet($owner), $this->riskSet($owner)];
        $group = $this->createGroup([$me]);
        $this->loginAsSuperAdmin();
        $this->assertTrue((new Action())->update(['id' => $byAction['action'], 'users_id' => $me]));
        $this->assertTrue((new Indicator())->update(['id' => $byKri['kri'], 'users_id' => $me]));
        $this->assertTrue((new Risk())->update(['id' => $byGroup['risk'], 'groups_id' => $group]));
        $this->loginAs($me);

        $mine = [$byAction['risk'], $byKri['risk'], $byGroup['risk']];
        $this->assertEqualsCanonicalizing($mine, $this->ids('Risk'));
        $this->assertEqualsCanonicalizing($mine, $this->graphqlIds('ERMRisk'));
        $this->assertEqualsCanonicalizing([$byAction['kri'], $byKri['kri'], $byGroup['kri']], $this->ids('Indicator'));
        $this->assertSame(404, $this->call('GET', '/ERM/Risk/' . $none['risk'])['status']);
        $this->assertSame(404, $this->call('GET', '/ERM/Risk/' . $none['risk'] . '/Review')['status']);
    }

    /** As on screen, a recursive risk of a parent entity is read from its sub-entities, with its children. */
    public function testRecursiveRiskOfAParentEntityIsVisible(): void
    {
        global $DB;
        $child = $this->entity();
        $set = $this->riskSet($this->createUser('owner'));
        $this->assertTrue((new Risk())->update(['id' => $set['risk'], 'is_recursive' => 1]));
        $user = $this->createUser('committee');
        $DB->update('glpi_profiles_users', ['entities_id' => $child, 'is_recursive' => 0], ['users_id' => $user]);
        $this->loginAs($user);

        foreach (['Risk' => 'risk', 'Action' => 'action', 'Indicator' => 'kri'] as $what => $key) {
            $this->assertContains($set[$key], $this->ids($what), $what);
        }
        $this->assertSame(200, $this->call('GET', "/ERM/Risk/{$set['risk']}/Review")['status']);
        $this->assertSame(200, $this->call('GET', "/ERM/Indicator/{$set['kri']}/Value")['status']);
    }

    public function testOtherEntityIsHidden(): void
    {
        global $DB;
        $visible = $this->entity();
        $hidden = $this->entity();
        $owner = $this->createUser('owner');
        $mine = $this->riskSet($owner, $visible);
        $theirs = $this->riskSet($owner, $hidden);
        $myEvent = $this->eventIn($visible);
        $theirEvent = $this->eventIn($hidden);
        $this->loginAsSuperAdmin();
        $category = (int) (new Category())->add(['name' => 'Hidden', 'entities_id' => $hidden, 'is_recursive' => 0]);
        $this->assertGreaterThan(0, $category);

        // Sees the whole register, but of one entity only
        $user = $this->createUser('committee');
        $DB->update('glpi_profiles_users', ['entities_id' => $visible, 'is_recursive' => 0], ['users_id' => $user]);
        $this->loginAs($user);

        $expected = ['Risk' => [$mine['risk'], $theirs['risk']], 'Action' => [$mine['action'], $theirs['action']],
            'Indicator' => [$mine['kri'], $theirs['kri']], 'Event' => [$myEvent, $theirEvent]];
        foreach ($expected as $what => [$in, $out]) {
            $this->assertSame([$in], $this->ids($what), $what);
            $this->assertSame(404, $this->call('GET', "/ERM/$what/$out")['status'], $what);
            $this->assertSame([$in], $this->graphqlIds('ERM' . $what), "GraphQL $what");
            $this->assertSame([], $this->graphqlIds('ERM' . $what, "(id: $out)"), "GraphQL $what by id");
        }
        $this->assertNotContains($category, $this->ids('Category'));
        $this->assertNotContains($category, $this->graphqlIds('ERMCategory'));
        $this->assertSame(404, $this->call('GET', "/ERM/Category/$category")['status']);
        $this->assertSame(404, $this->call('GET', "/ERM/Risk/{$theirs['risk']}/Review")['status']);
        $this->assertSame(404, $this->call('GET', "/ERM/Indicator/{$theirs['kri']}/Value")['status']);
    }

    public function testNoRightIsDenied(): void
    {
        $set = $this->riskSet($this->createUser('owner'));
        $event = $this->eventIn(0);
        $this->loginAs($this->createUser('audit'));
        foreach ([Rights::RISK, Rights::EVENT, Rights::CONFIG] as $right) {
            $_SESSION['glpiactiveprofile'][$right] = 0;
        }

        $paths = ['/ERM/Risk', '/ERM/Risk/' . $set['risk'], '/ERM/Action', '/ERM/Action/' . $set['action'], '/ERM/Indicator',
            '/ERM/Indicator/' . $set['kri'], '/ERM/Event', '/ERM/Event/' . $event, '/ERM/Category',
            '/ERM/Category/' . $this->categoryId(), "/ERM/Risk/{$set['risk']}/Review",
            "/ERM/Indicator/{$set['kri']}/Value", '/ERM/ReviewCompliance'];
        foreach ($paths as $path) {
            $this->assertSame(403, $this->call('GET', $path)['status'], $path);
        }
        // In GraphQL the refusal comes from the schema conditions
        foreach (self::LISTS as $what) {
            $body = $this->graphql("{ ERM$what { id } }");
            $this->assertNotEmpty($body['errors'] ?? [], "$what: " . json_encode($body));
            $this->assertEmpty($body['data']['ERM' . $what] ?? [], "$what: " . json_encode($body));
        }
    }

    public function testFilterAndPagination(): void
    {
        $owner = $this->createUser('owner');
        $first = $this->riskSet($owner);
        $second = $this->riskSet($owner);
        $this->loginAsSuperAdmin();
        $this->assertTrue((new Risk())->update(['id' => $second['risk'], 'status' => 'assessed']));

        $both = "id=in=({$first['risk']},{$second['risk']})";
        $this->assertSame([$second['risk']], $this->ids('Risk', ['filter' => "$both;status==assessed"]));
        $page = $this->call('GET', '/ERM/Risk', [], ['filter' => $both, 'limit' => 1, 'sort' => 'id']);
        $this->assertSame(206, $page['status']);
        $this->assertSame([$first['risk']], array_column($page['body'], 'id'));

        $current = $_SESSION;
        $this->assertGreaterThan(0, (new Review())->add(['plugin_erm_risks_id' => $first['risk'], 'comment' => 'Second']));
        $_SESSION = $current;
        $path = "/ERM/Risk/{$first['risk']}/Review";
        $page = $this->call('GET', $path, [], ['limit' => 1]);
        $this->assertSame(206, $page['status']);
        $this->assertSame([$first['review']], array_column($page['body'], 'id'));
        $last = $this->call('GET', $path, [], ['start' => 1]);
        $this->assertSame(200, $last['status']);
        $this->assertSame(['Second'], array_column($last['body'], 'comment'));
    }

    public function testGraphQlHonoursOwnOnly(): void
    {
        $me = $this->createUser('owner');
        $mine = $this->riskSet($me);
        $theirs = $this->riskSet($this->createUser('owner'));
        $this->loginAs($me);

        foreach (['ERMRisk' => 'risk', 'ERMAction' => 'action', 'ERMIndicator' => 'kri'] as $type => $key) {
            $this->assertSame([$mine[$key]], $this->graphqlIds($type), $type);
            $this->assertSame([], $this->graphqlIds($type, "(id: {$theirs[$key]})"), $type);
            $this->assertSame([], $this->graphqlIds($type, "(filter: \"id=={$theirs[$key]}\")"), $type);
        }
        // Reviews and measurements have no restriction of their own: they must not be queryable
        foreach (['ERMReview', 'ERMIndicatorValue'] as $type) {
            $body = $this->graphql("{ $type { id } }");
            $this->assertNotEmpty($body['errors'] ?? [], "$type: " . json_encode($body));
        }
        $body = $this->graphql('{ ERMRisk { id name category { id name } owner { id name } } }');
        $this->assertArrayNotHasKey('errors', $body, json_encode($body));
        $this->assertSame([$me], array_map(static fn($r) => (int) $r['owner']['id'], $body['data']['ERMRisk']));
        $this->assertStringStartsWith('it-owner', $body['data']['ERMRisk'][0]['owner']['name']);
        // The owner is only a reference: the user record cannot be expanded from here
        $body = $this->graphql('{ ERMRisk { owner { password_forget_token } } }');
        $this->assertNotEmpty($body['errors'] ?? [], json_encode($body));
    }

    /** A related object is only {id,name}: neither a filter nor a GraphQL selection reaches its other fields. */
    public function testRelatedObjectsExposeOnlyIdAndName(): void
    {
        global $DB;
        $visible = $this->entity();
        $hidden = $this->entity();
        $this->assertTrue((new \Entity())->update(['id' => $visible, 'comment' => 'entitytext']));
        $category = (int) (new Category())->add(['name' => 'Elsewhere', 'entities_id' => $hidden, 'is_recursive' => 0,
            'appetite_statement' => 'appetitetext']);
        $this->assertGreaterThan(0, $category);
        $DB->insert('glpi_groups', ['name' => 'it-related', 'entities_id' => 0, 'is_recursive' => 1, 'comment' => 'grouptext']);
        $group = (int) $DB->insertId();
        $set = $this->riskSet($this->createUser('owner'), $visible);
        $DB->update(Risk::getTable(), ['plugin_erm_categories_id' => $category, 'groups_id' => $group], ['id' => $set['risk']]);
        $user = $this->createUser('committee');
        $DB->update('glpi_profiles_users', ['entities_id' => $visible, 'is_recursive' => 0], ['users_id' => $user]);
        $this->loginAs($user);

        // The answer must not depend on whether the guessed value is right
        $guesses = ['group.comment' => 'grouptext', 'category.appetite_statement' => 'appetitetext', 'entity.comment' => 'entitytext'];
        foreach ($guesses as $property => $value) {
            $rest = [];
            $graphql = [];
            foreach ([$value, 'wrong'] as $guess) {
                $r = $this->call('GET', '/ERM/Risk', [], ['filter' => "$property==$guess"]);
                $rest[] = [$r['status'], $r['body']];
                $graphql[] = $this->graphql("{ ERMRisk(filter: \"$property==$guess\") { id } }");
            }
            $this->assertSame($rest[1], $rest[0], "REST $property");
            $this->assertSame($graphql[1], $graphql[0], "GraphQL $property");
        }
        foreach (['category { appetite_statement }', 'group { comment }', 'entity { comment }', 'owner { comment }'] as $selection) {
            $body = $this->graphql("{ ERMRisk { $selection } }");
            $this->assertNotEmpty($body['errors'] ?? [], "$selection: " . json_encode($body));
        }
        $body = $this->graphql('{ ERMRisk { group { id name } entity { id name } } }');
        $this->assertArrayNotHasKey('errors', $body, json_encode($body));
        $this->assertSame('it-related', $body['data']['ERMRisk'][0]['group']['name']);
        $this->assertSame($visible, (int) $body['data']['ERMRisk'][0]['entity']['id']);
        $this->assertSame('it-related', $this->call('GET', '/ERM/Risk/' . $set['risk'])['body']['group']['name']);
    }

    /** Related objects stay {id,name} in every schema. */
    public function testNoSchemaExpandsARelatedObject(): void
    {
        $this->loginAsSuperAdmin();
        foreach (['risk', 'action', 'indicator', 'event', 'category', 'review', 'indicatorValue'] as $name) {
            $schema = \GlpiPlugin\Erm\Api\Schemas::$name();
            $this->assertStringNotContainsString('x-full-schema', (string) json_encode($schema), $name);
        }
    }

    public function testReviewCompliance(): void
    {
        global $DB;
        $visible = $this->entity();
        $hidden = $this->entity();
        $me = $this->createUser('owner');
        $mine = $this->riskSet($me, $visible);
        $late = $this->riskSet($me, $visible);
        $theirs = $this->riskSet($this->createUser('owner'), $visible);
        $away = $this->riskSet($me, $hidden);
        foreach ([$late, $theirs, $away] as $set) {
            $DB->update(Review::getTable(), ['due_date' => '2000-01-01'], ['id' => $set['review']]);
            $DB->update(Risk::getTable(), ['review_date' => '2000-01-01'], ['id' => $set['risk']]);
        }
        $DB->update(Risk::getTable(), ['review_date' => '2999-01-01'], ['id' => $mine['risk']]);
        $DB->update('glpi_profiles_users', ['entities_id' => $visible, 'is_recursive' => 0], ['users_id' => $me]);
        $this->loginAs($me);

        foreach ([[], ['entity' => $visible]] as $query) {
            $r = $this->call('GET', '/ERM/ReviewCompliance', [], $query);
            $this->assertSame(200, $r['status'], json_encode($r['body']));
            $this->assertSame(2, $r['body']['reviewed']);
            $this->assertSame(1, $r['body']['onTime']);
            $this->assertSame([$late['risk']], $r['body']['lateReviewIds']);
            $this->assertSame([$late['risk']], $r['body']['notCurrentIds']);
        }
        $this->assertSame(403, $this->call('GET', '/ERM/ReviewCompliance', [], ['entity' => $hidden])['status']);
        $this->assertSame(400, $this->call('GET', '/ERM/ReviewCompliance', [], ['entity' => 'x'])['status']);
        $this->assertSame(400, $this->call('GET', '/ERM/ReviewCompliance', [], ['entity' => [(string) $visible]])['status']);
    }

    public function testOpenApiListsRoutes(): void
    {
        $this->loginAsSuperAdmin();
        $r = $this->call('GET', '/doc.json');
        $this->assertSame(200, $r['status']);
        $paths = array_keys($r['body']['paths']);
        $expected = ['Risk', 'Risk/{id}', 'Action', 'Action/{id}', 'Indicator', 'Indicator/{id}', 'Event', 'Event/{id}',
            'Category', 'Category/{id}', 'Risk/{id}/Review', 'Indicator/{id}/Value', 'ReviewCompliance'];
        foreach ($expected as $path) {
            $this->assertContains('/ERM/' . $path, $paths);
        }
        foreach (['ERMRisk', 'ERMReview', 'ERMIndicatorValue'] as $schema) {
            $this->assertArrayHasKey($schema, $r['body']['components']['schemas']);
        }
    }
}
