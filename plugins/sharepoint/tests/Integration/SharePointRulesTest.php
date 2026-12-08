<?php

declare(strict_types=1);

use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;
use Montala\ResourceSpace\Plugins\SharePoint\GraphException;
use Montala\ResourceSpace\Plugins\SharePoint\Tests\PublishingLibrary;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

require_once dirname(__DIR__, 2) . '/include/bootstrap.php';
require_once dirname(__DIR__) . '/Support/PublishingLibrary.php';

$case = new class () {
    public IntegrationFixtures $fixtures;
    public array $definition;
    public int $rule_ref;
};

beforeEach(function () use ($case): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
    $case->fixtures = new IntegrationFixtures([
        'plugins', 'hook_cache', 'lang', 'userdata', 'allow_share', 'sharepoint_service_user',
        'offline_job_in_progress', 'resource_type_config_override_last', ...array_keys(CORE_FEATURES),
    ]);
    $collection = $case->fixtures->collection((int) $GLOBALS['userref'], 'SharePoint fixture');
    $case->definition = [
        'ref' => '0', 'name' => 'SharePoint fixture', 'direction' => 'import', 'resource_type' => '1',
        'site_id' => 'test-site', 'drive_id' => 'drive-' . generateRandomTestID(12), 'folder_id' => 'root',
        'interval_minutes' => '15', 'collection' => (string) $collection, 'initial_state' => '-2',
        'include_subfolders' => '1', 'update_existing' => '1', 'columns' => '{"Credit":8}',
    ];
    $case->rule_ref = sharepoint_save_rule($case->definition);
});

afterEach(function () use ($case): void {
    if (isset($case->rule_ref)) {
        $params = ['i', $case->rule_ref];
        foreach (['sharepoint_map', 'sharepoint_import_queue', 'sharepoint_activity'] as $table) {
            ps_query("DELETE FROM {$table} WHERE rule_id = ?", $params);
        }
        ps_query('DELETE FROM sharepoint_rule WHERE ref = ?', $params);
    }
    if (isset($case->fixtures)) {
        $case->fixtures->cleanUp();
    }
});

it('prevents circular rules and preserves ownership on rebuild and deletion', function () use ($case): void {
    $publish = array_replace($case->definition, [
        'direction' => 'publish', 'saved_search' => 0, 'removed' => 'remove', 'ineligible' => 'remove',
    ]);
    expect(fn() => sharepoint_save_rule($publish))->toThrow(InvalidArgumentException::class, 'sharepoint_overlap');
    $ref = $case->rule_ref;
    $asset = $case->fixtures->resource(1);
    sharepoint_put_mapping($ref, $asset, 'ABC', ['etag' => 'one']);
    expect(sharepoint_mapping($ref, 'abc'))->toBeNull()
        ->and(fn() => sharepoint_put_mapping($ref, $asset + 1, 'ABC', []))->toThrow(UnexpectedValueException::class)
        ->and(fn() => sharepoint_save_rule(array_replace($case->definition, ['ref' => $ref, 'folder_id' => 'other'])))
        ->toThrow(InvalidArgumentException::class, 'sharepoint_immutable');
    sharepoint_save_state($ref, ['delta' => 'previous']);
    sharepoint_rule_action($ref, 'rebuild');
    expect(sharepoint_rule($ref)['state'])->toBe([])
        ->and((int) sharepoint_mapping($ref, 'ABC')['resource'])->toBe($asset);
    sharepoint_rule_action($ref, 'delete');
    expect(sharepoint_rule($ref))->toBeNull()->and(sharepoint_mapping($ref, 'ABC'))->toBeNull()
        ->and(get_resource_data($asset, false))->toBeArray();
});

it('excludes a second worker and administrator while a rule is running', function () use ($case): void {
    $ref = $case->rule_ref;
    sharepoint_locked("rule-$ref", static function () use ($ref): void {
        $original = $GLOBALS['db'];
        try {
            sql_connect();
            expect(fn() => sharepoint_rule_action($ref, 'enable'))
                ->toThrow(RuntimeException::class, 'sharepoint_busy');
        } finally {
            foreach ($GLOBALS['db'] as $connection) {
                if (!in_array($connection, $original, true)) {
                    $connection->close();
                }
            }
            $GLOBALS['db'] = $original;
        }
    });
    sharepoint_rule_action($ref, 'enable');
    expect((int) sharepoint_rule($ref)['enabled'])->toBe(1);
});

it('dispatches queued rules through the standard ResourceSpace cron hook', function () use ($case): void {
    $case->fixtures->plugin('sharepoint');
    set_plugin_config('sharepoint', ['sharepoint_service_user' => 0]);
    $GLOBALS['plugins'] = ['sharepoint'];
    $GLOBALS['hook_cache'] = [];
    register_plugin('sharepoint');
    $ref = $case->rule_ref;
    sharepoint_rule_action($ref, 'enable');
    sharepoint_rule_action($ref, 'run');
    expect(sharepoint_rule($ref)['status'])->toBe('queued');

    // batch/cron.php fires this hook. The subprocess uses the same isolated test configuration.
    hook('cron');

    $rule = sharepoint_rule($ref);
    expect($rule['last_attempt'])->not->toBeNull()
        ->and($rule['status'])->toBe('error');
    $errors = ps_array(
        "SELECT message AS value FROM sharepoint_activity WHERE rule_id = ? AND level = 'error'",
        ['i', $ref]
    );
    expect($errors)->toContain('Configure an approved, unexpired ResourceSpace synchronisation account.');
});

it('records identity failures and retries throttled rules on schedule', function () use ($case): void {
    require dirname(__DIR__, 2) . '/languages/en.php';
    $ref = $case->rule_ref;
    $graph = new class ($case->definition['drive_id']) extends GraphClient {
        public bool $throttle = true;
        public function __construct(private string $drive)
        {
        }
        public function request(string $method, string $path, ?array $body = null, array $headers = []): array
        {
            expect($method)->toBe('GET');
            if ($this->throttle) {
                throw new GraphException('Microsoft requested backoff', 429, 1200);
            }
            if (str_contains($path, '/drives?')) {
                return ['value' => [['id' => $this->drive, 'name' => 'Test library']]];
            }
            if (str_contains($path, '/delta?')) {
                return ['value' => [], '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/test'];
            }
            return ['id' => 'root-item', 'folder' => []];
        }
    };
    sharepoint_rule_action($ref, 'enable');
    sharepoint_dispatch($ref, false, $graph);
    expect(sharepoint_rule($ref)['status'])->toBe('error')->and(sharepoint_rule($ref)['last_success'])->toBeNull();
    sharepoint_rule_action($ref, 'run');
    sharepoint_dispatch($ref, true, $graph);
    expect((int) ps_value(
        'SELECT TIMESTAMPDIFF(SECOND, NOW(), next_run) AS value FROM sharepoint_rule WHERE ref = ?',
        ['i', $ref],
        0
    ))->toBeGreaterThan(1100);
    $graph->throttle = false;
    sharepoint_dispatch($ref, true, $graph);
    expect(sharepoint_rule($ref)['last_success'])->toBeNull();
    sharepoint_rule_action($ref, 'run');
    sharepoint_dispatch($ref, true, $graph);
    $rule = sharepoint_rule($ref);
    expect($rule['status'])->toBe('complete')->and($rule['last_success'])->not->toBeNull()
        ->and($rule['state']['delta'])->toEndWith('/test');
});

it('previews import candidates with read-only requests while a rule is disabled', function () use ($case): void {
    $rule = sharepoint_rule($case->rule_ref);
    $graph = new class ($rule['drive_id']) extends GraphClient {
        public function __construct(private string $drive)
        {
        }
        public function request(string $method, string $path, ?array $body = null, array $headers = []): array
        {
            expect($method)->toBe('GET');
            if (str_contains($path, '/drives?')) {
                return ['value' => [['id' => $this->drive, 'name' => 'Shared files']]];
            }
            if (str_contains($path, '/children?')) {
                return ['value' => [['id' => 'a', 'name' => 'Photo.jpg', 'file' => []],
                    ['id' => 'b', 'name' => 'Nested', 'folder' => []]]];
            }
            return ['id' => 'folder', 'folder' => []];
        }
    };
    expect(sharepoint_rule_preview($rule, $graph))->toBe([['Photo.jpg', 'import'], ['Nested', 'scan']])
        ->and(sharepoint_rule($case->rule_ref)['state'])->toBe([])
        ->and(sharepoint_mapping($case->rule_ref, 'a'))->toBeNull();
});

it('uses the scheduled service account and its group sharing policy for publication', function () use ($case): void {
    $case->fixtures->plugin('sharepoint');
    $GLOBALS['plugins'] = get_global_plugin_names();
    $suffix = generateRandomTestID(10);
    $group = $case->fixtures->group('SharePoint policy ' . $suffix, 's,g,t,e0,f*');
    $user = $case->fixtures->user('sp_policy_' . $suffix, $group);
    $collection = $case->fixtures->collection($user, 'Publish ' . $suffix);
    $asset = $case->fixtures->resource(1, 0, $user, file_extension: 'jpg');
    $file = get_resource_path($asset, true, '', true, 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), $file))->toBeTrue();
    add_resource_to_collection($asset, $collection);
    $drive = 'destination-' . $suffix;
    $rule = sharepoint_save_rule(array_replace($case->definition, [
        'enabled' => '1', 'drive_id' => $drive, 'direction' => 'publish', 'collection' => $collection,
        'saved_search' => 0, 'removed' => 'remove', 'ineligible' => 'remove', 'columns' => '{}',
    ]));
    $case->fixtures->onCleanup(static function () use ($rule, $group): void {
        delete_config_option(['usergroup' => $group], 'allow_share');
        sharepoint_rule_action($rule, 'delete');
        ps_query('DELETE FROM sharepoint_activity WHERE rule_id = ?', ['i', $rule]);
    });
    $graph = new class ($drive) extends PublishingLibrary {
        public function __construct(private string $drive)
        {
        }
        public function request(string $method, string $path, ?array $body = null, array $headers = []): array
        {
            if (str_contains($path, '/drives?')) {
                return ['value' => [['id' => $this->drive, 'name' => 'Output']]];
            }
            if (str_contains($path, '/root?')) {
                return ['id' => 'root', 'folder' => []];
            }
            return parent::request($method, $path, $body, $headers);
        }
    };
    $GLOBALS['sharepoint_service_user'] = $user;
    $GLOBALS['allow_share'] = true;
    expect(set_usergroup_config_option($group, 'allow_share', '0'))->toBeTrue()
        ->and(sharepoint_service_identity())->toBeTrue()
        ->and((bool) $GLOBALS['allow_share'])->toBeFalse();
    sharepoint_dispatch($rule, true, $graph);
    expect($graph->uploads)->toBe(0)->and(sharepoint_rule($rule)['status'])->toBe('complete');

    expect(set_usergroup_config_option($group, 'allow_share', '1'))->toBeTrue();
    sharepoint_rule_action($rule, 'run');
    sharepoint_dispatch($rule, sharepoint_service_identity(), $graph);
    expect(sharepoint_resource_mapping($rule, $asset))->not->toBeNull()
        ->and(sharepoint_rule($rule)['status'])->toBe('complete');
});
