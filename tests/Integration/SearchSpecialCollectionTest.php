<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userpermissions', 'hidden_fields_cache', 'collections_omit_archived']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * The collection's resources in every archive state with their collection columns, the collection ordering,
 * $collections_omit_archived, a node restriction, and access for a user who is not an administrator.
 */
it('returns the members of a collection in a !collection search', function () use (&$fixtures): void {
    $GLOBALS['collections_omit_archived'] = false;
    $id = generateRandomTestID(8);
    $node = set_node(null, $GLOBALS['view_title_field'], "collection search {$id}", '', 1000);
    expect($node)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_node($node));

    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    $archived = $fixtures->resource(1, 2);
    $resources = [$first, $second, $outside, $archived];
    add_resource_nodes($first, [$node]);

    $collection = $fixtures->collection($GLOBALS['userref'], "Searched collection {$id}");
    add_resource_to_collection($first, $collection, false, '', '', null, null, '', 2);
    add_resource_to_collection($second, $collection, false, '', '', null, null, '', 1);
    add_resource_to_collection($archived, $collection, false, '', '', null, null, '', 3);
    // Owned by another user and not public
    $other_collection = $fixtures->collection(999713, "Another user's collection {$id}");
    add_resource_to_collection($outside, $other_collection);

    $administrator = $GLOBALS['userpermissions'];
    $as = static function (array $permissions): void {
        $GLOBALS['userpermissions'] = $permissions;
        $GLOBALS['hidden_fields_cache'] = null;
    };
    // The fixture references a search returns, in result order
    $find = static function (
        string $search,
        string $order_by = 'relevance',
        string $sort = 'desc'
    ) use ($resources): array {
        $results = do_search($search, order_by: $order_by, sort: $sort, stats_logging: false);
        return is_array($results) ? array_values(array_intersect(array_column($results, 'ref'), $resources)) : [];
    };
    $search = "!collection{$collection}";
    $members = [$first, $second, $archived];

    // The collection's resources in every archive state: the archive filter does not apply to a collection
    expect($find($search))->toEqualCanonicalizing($members);

    // Rows carry the collection columns
    $rows = do_search($search, stats_logging: false);
    expect($rows)->toBeArray()->not->toBeEmpty()
        ->and($rows[0])->toHaveKeys(['date_added', 'comment']);

    // The collection ordering follows the sort order given when the resources were added
    expect($find($search, 'collection', 'asc'))->toBe([$second, $first, $archived])
        ->and($find($search, 'collection', 'desc'))->toBe([$archived, $first, $second]);

    // $collections_omit_archived hides archived resources only from users who cannot edit them
    $GLOBALS['collections_omit_archived'] = true;
    expect($find($search))->toEqualCanonicalizing($members, 'omit archived as an administrator');
    $as(['s']);
    expect($find($search))->toEqualCanonicalizing([$first, $second], 'omit archived as a user');
    $as($administrator);
    $GLOBALS['collections_omit_archived'] = false;

    // A node restriction applies
    expect($find($search . ',' . NODE_TOKEN_PREFIX . $node))->toBe([$first]);

    // A user who is not an administrator sees their own collection but not another user's private collection
    $as(['s']);
    expect($find($search))->toEqualCanonicalizing($members, 'own collection as a user')
        ->and($find("!collection{$other_collection}"))->toBe([], "another user's collection");
});
