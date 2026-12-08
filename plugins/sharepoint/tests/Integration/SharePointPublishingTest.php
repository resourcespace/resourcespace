<?php

declare(strict_types=1);

use Montala\ResourceSpace\Plugins\SharePoint\GraphException;
use Montala\ResourceSpace\Plugins\SharePoint\Tests\PublishingLibrary;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

require_once dirname(__DIR__, 2) . '/include/bootstrap.php';

require_once dirname(__DIR__) . '/Support/PublishingLibrary.php';

$case = new class () {
    public IntegrationFixtures $fixtures;
    public int $collection;
    public int $photo;
    public string $file;
    public int $rule;
    public PublishingLibrary $library;
};

beforeEach(function () use ($case): void {
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
    $case->fixtures = new IntegrationFixtures([
        'offline_job_in_progress', 'allow_share', 'resource_type_config_override_last',
    ]);
    $suffix = generateRandomTestID(12);
    $group = $case->fixtures->group('SharePoint editors ' . $suffix, 's,g,t,e0,f*');
    $user = $case->fixtures->user('sp_publish_' . $suffix, $group);
    setup_user(get_user($user));
    $GLOBALS['offline_job_in_progress'] = true;
    $GLOBALS['allow_share'] = true;
    $case->collection = $case->fixtures->collection($user, 'Publish ' . generateRandomTestID(12));
    $case->photo = $case->fixtures->resource(1, 0, $user, file_extension: 'jpg');
    $case->file = get_resource_path($case->photo, true, '', true, 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), $case->file))->toBeTrue();
    add_resource_to_collection($case->photo, $case->collection);
    ps_query(
        'INSERT INTO sharepoint_rule (name, direction, site_id, drive_id, folder_id, config)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['s', 'test publish', 's', 'publish', 's', 'site', 's', 'drive', 's', 'folder',
         's', json_encode(['collection' => $case->collection, 'columns' => ['Title' => 8]], JSON_THROW_ON_ERROR)]
    );
    $case->rule = (int) sql_insert_id();
    $case->library = new PublishingLibrary();
});

afterEach(function () use ($case): void {
    if (isset($case->rule)) {
        foreach (['sharepoint_activity', 'sharepoint_map'] as $table) {
            ps_query("DELETE FROM {$table} WHERE rule_id = ?", ['i', $case->rule]);
        }
        ps_query('DELETE FROM sharepoint_rule WHERE ref = ?', ['i', $case->rule]);
    }
    if (isset($case->fixtures)) {
        $case->fixtures->cleanUp();
    }
});

it('publishes once, updates metadata and retracts archived assets by ID', function () use ($case): void {
    expect(update_field($case->photo, 8, 'Original title'))->toBeTrue();
    expect(sharepoint_run_publish(sharepoint_rule($case->rule), $case->library))->toBeTrue();
    $map = sharepoint_resource_mapping($case->rule, $case->photo);
    expect($map)->not->toBeNull();
    $id = $map['item_id'];
    expect($case->library->files[$id]['contents'])->toBe(file_get_contents($case->file))
        ->and($case->library->fields[$id])->toBe(['Title' => 'Original title']);
    $uploads = $case->library->uploads;
    sharepoint_run_publish(sharepoint_rule($case->rule), $case->library);
    update_field($case->photo, 8, 'Manual title');
    sharepoint_run_publish(sharepoint_rule($case->rule), $case->library);
    expect($case->library->uploads)->toBe($uploads)
        ->and($case->library->fields[$id])->toBe(['Title' => 'Manual title']);

    file_put_contents($case->file, 'replacement contents');
    sharepoint_run_publish(sharepoint_rule($case->rule), $case->library);
    expect($case->library->uploads)->toBe($uploads + 1)
        ->and($case->library->files[$id]['contents'])->toBe('replacement contents');
    update_archive_status($case->photo, 2);
    sharepoint_run_publish(sharepoint_rule($case->rule), $case->library);
    expect($case->library->files)->toBeEmpty()
        ->and(sharepoint_resource_mapping($case->rule, $case->photo))->toBeNull();
});

it('recovers a lost response without adopting an unrelated file', function () use ($case): void {
    $existing_name = 'RS-' . $case->rule . '-' . $case->photo . '.jpg';
    $unrelated = $case->library->upload('drive', 'folder', $existing_name, $case->file)['id'];
    $case->library->interrupt = true;
    expect(fn () => sharepoint_run_publish(sharepoint_rule($case->rule), $case->library))
        ->toThrow(GraphException::class);
    $pending = sharepoint_resource_mapping($case->rule, $case->photo);
    expect($pending['data']['name'])->not->toBe($existing_name);
    expect($case->library->files)->toHaveCount(2);
    sharepoint_run_publish(sharepoint_rule($case->rule), $case->library);
    expect($case->library->files)->toHaveCount(2);
    $map = sharepoint_resource_mapping($case->rule, $case->photo);
    expect($map['item_id'])->not->toBe($unrelated);
    remove_resource_from_collection($case->photo, $case->collection);
    sharepoint_run_publish(sharepoint_rule($case->rule), $case->library);
    expect(array_keys($case->library->files))->toBe([$unrelated]);
});

it('reconciles publishing from a named filter without a collection', function () use ($case): void {
    $settings = new IntegrationFixtures(['open_access_for_contributor', 'custom_access_overrides_search_filter']);
    $case->fixtures->onCleanup(static fn () => $settings->cleanUp());
    $GLOBALS['open_access_for_contributor'] = true;
    $GLOBALS['custom_access_overrides_search_filter'] = true;
    remove_resource_from_collection($case->photo, $case->collection);
    $field = $case->fixtures->field('Publish option ' . generateRandomTestID(10), 0, FIELD_TYPE_CHECK_BOX_LIST);
    $yes = set_node(null, $field, 'Yes', null, 10);
    $filter = save_filter(0, 'SharePoint approval ' . generateRandomTestID(10), (string) RS_FILTER_ALL);
    $case->fixtures->onCleanup(static fn () => delete_filter($filter));
    save_filter_rule('new', $filter, [[1, [$yes]]]);

    $rule = sharepoint_rule($case->rule);
    sharepoint_save_rule(array_replace($rule, [
        'source' => 'filter', 'filter' => $filter, 'removed' => 'remove',
        'ineligible' => 'remove', 'columns' => '{"Title":8}',
    ]));
    $rule = sharepoint_rule($case->rule);
    expect($rule['config']['collection'])->toBe(0);
    expect(sharepoint_run_publish($rule, $case->library))->toBeTrue()->and($case->library->files)->toBeEmpty();

    add_resource_nodes($case->photo, [$yes]);
    expect(sharepoint_run_publish($rule, $case->library))->toBeTrue()->and($case->library->files)->toHaveCount(1);
    $mapping = sharepoint_resource_mapping($case->rule, $case->photo);
    $uploads = $case->library->uploads;
    update_field($case->photo, 8, 'Metadata update');
    expect(sharepoint_run_publish($rule, $case->library))->toBeTrue()
        ->and($case->library->uploads)->toBe($uploads)
        ->and($case->library->fields[$mapping['item_id']])->toBe(['Title' => 'Metadata update']);

    delete_resource_nodes($case->photo, [$yes]);
    $retain = $rule;
    $retain['config']['removed'] = 'retain';
    expect(sharepoint_run_publish($retain, $case->library))->toBeTrue()->and($case->library->files)->toHaveCount(1);
    expect(sharepoint_run_publish($rule, $case->library))->toBeTrue()->and($case->library->files)->toBeEmpty();

    add_resource_nodes($case->photo, [$yes]);
    expect(sharepoint_run_publish($rule, $case->library))->toBeTrue()->and($case->library->files)->toHaveCount(1);
    delete_node($yes);
    expect(fn () => sharepoint_run_publish($rule, $case->library))
        ->toThrow(UnexpectedValueException::class, 'sharepoint_filter_unavailable')
        ->and($case->library->files)->toHaveCount(1);
    delete_filter($filter);
    expect(fn () => sharepoint_run_publish($rule, $case->library))
        ->toThrow(UnexpectedValueException::class, 'sharepoint_filter_unavailable')
        ->and($case->library->files)->toHaveCount(1);
});

it('selects active resources for an all-eligible rule without a collection', function () use ($case): void {
    remove_resource_from_collection($case->photo, $case->collection);
    $rule = sharepoint_rule($case->rule);
    sharepoint_save_rule(array_replace($rule, [
        'source' => 'all', 'removed' => 'remove', 'ineligible' => 'remove', 'columns' => '{}',
    ]));
    $rule = sharepoint_rule($case->rule);
    [$rows, $known] = sharepoint_publish_candidates($rule, $case->photo - 1, 1);
    expect($known)->toBeTrue()->and((int) $rows[0]['ref'])->toBe($case->photo);
    update_archive_status($case->photo, 2);
    [$rows] = sharepoint_publish_candidates($rule, $case->photo - 1, 1);
    expect(array_map('intval', array_column($rows, 'ref')))->not->toContain($case->photo);
});

it('enforces publication and withdrawal rules when synchronising as an administrator', function () use ($case): void {
    $case->fixtures->plugin('sharepoint');
    $state = new IntegrationFixtures(['plugins', 'hook_cache', 'sharepoint_service_user', 'userdata']);
    $case->fixtures->onCleanup(static fn() => $state->cleanUp());
    $group = $case->fixtures->group('SharePoint admin ' . generateRandomTestID(10), 'a,v,s,g,t,e0,f*');
    $admin = $case->fixtures->user('sp_admin_' . generateRandomTestID(10), $group);
    ps_query('UPDATE user SET approved = 1 WHERE ref = ?', ['i', $admin]);
    expect(update_collection_user($case->collection, $admin))->toBeTrue();
    $GLOBALS['plugins'] = get_global_plugin_names();
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['sharepoint_service_user'] = $admin;
    expect(sharepoint_service_identity())->toBeTrue()->and(checkperm('a'))->toBeTrue();

    $expiry = $case->fixtures->field('Expiry test ' . generateRandomTestID(10), 0, FIELD_TYPE_EXPIRY_DATE);
    $rule = sharepoint_rule($case->rule);
    $publish = fn() => sharepoint_run_publish($rule, $case->library);
    expect($publish())->toBeTrue()->and($case->library->files)->toHaveCount(1);

    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $case->photo]);
    expect($publish())->toBeTrue()->and($case->library->files)->toBeEmpty();
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_FULL, 'i', $case->photo]);
    expect($publish())->toBeTrue()->and($case->library->files)->toHaveCount(1);

    update_archive_status($case->photo, 2);
    expect($publish())->toBeTrue()->and($case->library->files)->toBeEmpty();
    update_archive_status($case->photo, 0);
    expect($publish())->toBeTrue()->and($case->library->files)->toHaveCount(1);

    expect(update_field($case->photo, $expiry, '2001-04-01'))->toBeTrue();
    expect($publish())->toBeTrue()->and($case->library->files)->toBeEmpty();

    ps_query('UPDATE user SET approved = 0 WHERE ref = ?', ['i', $admin]);
    expect(sharepoint_service_identity())->toBeFalse();
    ps_query("UPDATE user SET approved = 1, account_expires = '2001-04-01' WHERE ref = ?", ['i', $admin]);
    expect(sharepoint_service_identity())->toBeFalse();
});

it('withdraws expired and restricted assets under the retain policy', function () use ($case): void {
    $rule = sharepoint_rule($case->rule);
    $rule['config']['removed'] = 'retain';
    sharepoint_run_publish($rule, $case->library);
    expect($case->library->files)->toHaveCount(1);
    $expiry = $case->fixtures->field('Expiry test ' . generateRandomTestID(10), 0, FIELD_TYPE_EXPIRY_DATE);
    expect(update_field($case->photo, $expiry, '2001-04-01'))->toBeTrue();
    sharepoint_run_publish($rule, $case->library);
    expect($case->library->files)->toBeEmpty();
    update_field($case->photo, $expiry, '');
    sharepoint_run_publish($rule, $case->library);
    expect($case->library->files)->toHaveCount(1);
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $case->photo]);
    sharepoint_run_publish($rule, $case->library);
    expect($case->library->files)->toBeEmpty();
});

it('withdraws managed copies when the service user loses source collection access', function () use ($case): void {
    $rule = sharepoint_rule($case->rule);
    $rule['config']['removed'] = 'retain';
    expect(sharepoint_run_publish($rule, $case->library))->toBeTrue()
        ->and($case->library->files)->toHaveCount(1);

    $owner = $case->fixtures->user('sp_other_' . generateRandomTestID(10), $GLOBALS['usergroup']);
    ps_query('UPDATE collection SET user = ? WHERE ref = ?', ['i', $owner, 'i', $case->collection]);
    expect(fn() => sharepoint_run_publish($rule, $case->library))
        ->toThrow(RuntimeException::class, 'Source collection or saved search is unavailable.')
        ->and($case->library->files)->toBeEmpty()
        ->and(sharepoint_resource_mapping($case->rule, $case->photo))->toBeNull();
});

it('publishes saved search renditions and protects hidden metadata', function () use ($case): void {
    $case->fixtures->onCleanup(
        fn () => ps_query('DELETE FROM collection_savedsearch WHERE collection = ?', ['i', $case->collection])
    );
    ps_query(
        'INSERT INTO collection_savedsearch (collection, search, restypes, archive, result_limit)
         VALUES (?, ?, ?, ?, ?)',
        ['i', $case->collection, 's', '!resource' . $case->photo, 's', '', 's', '0', 'i', 1]
    );
    $saved = (int) sql_insert_id();
    $rule = sharepoint_rule($case->rule);
    $rule['config']['saved_search'] = $saved;
    $rule['config']['rendition'] = 'scr';
    $path = get_resource_path($case->photo, true, 'scr', true, 'jpg');
    file_put_contents($path, 'Public screen rendition');
    remove_resource_from_collection($case->photo, $case->collection);
    sharepoint_run_publish($rule, $case->library);
    $id = sharepoint_resource_mapping($case->rule, $case->photo)['item_id'];
    expect($case->library->files[$id]['contents'])->toBe('Public screen rendition');

    $case->library->files[$id]['parentReference']['id'] = 'another-folder';
    sharepoint_run_publish($rule, $case->library);
    $new_id = sharepoint_resource_mapping($case->rule, $case->photo)['item_id'];
    expect($case->library->files)->toHaveCount(1)
        ->and($new_id)->not->toBe($id)
        ->and($case->library->files[$new_id]['parentReference']['id'])->toBe('folder');

    $private = $case->fixtures->field('Internal title ' . generateRandomTestID(12));
    ps_query('UPDATE resource_type_field SET external_user_access = 0 WHERE ref = ?', ['i', $private]);
    clear_query_cache('schema');
    $rule['config']['columns'] = ['Title' => $private];
    expect(sharepoint_run_publish($rule, $case->library))->toBeTrue()
        ->and($case->library->files)->toBeEmpty();
});
