<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('removes expired anonymous session collections and their memberships when cron runs without a user', function (): void {
    global $anonymous_login;

    $this->fixtures = new IntegrationFixtures([
        'anonymous_login', 'anonymous_user_session_collection', 'rs_session', 'userref', 'username',
        'usergroup', 'userpermissions', 'k', 'get_collection_cache', 'sysvars',
    ]);
    $id = generateRandomTestID(16);
    $anonymous_login = 'guest_' . $id;
    $GLOBALS['anonymous_user_session_collection'] = true;
    $owner = $this->fixtures->user($anonymous_login);
    $expired = $this->fixtures->collection($owner, 'Expired ' . $id, extraparams: ['session_id' => 101]);
    $recent = $this->fixtures->collection($owner, 'Recent ' . $id, extraparams: ['session_id' => 102]);
    $resource = $this->fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $expired))->toBeTrue()
        ->and(get_collection_resources($expired))->toBe([$resource])
        ->and(get_session_collections(101, $owner))->toBe([$expired]);

    ps_query('UPDATE collection SET created = DATE_SUB(NOW(), INTERVAL 8 DAY) WHERE ref = ?', ['i', $expired]);
    $schedule = 'last_remove_anonymous_collections';
    $previous_run = get_sysvar($schedule, null);
    $this->fixtures->onCleanup(static fn () => set_sysvar($schedule, $previous_run));
    set_sysvar($schedule, '1970-01-01');

    // Cron loads boot.php without authenticating the test administrator.
    unset($GLOBALS['userref'], $GLOBALS['username'], $GLOBALS['usergroup'], $GLOBALS['userpermissions']);
    unset($GLOBALS['rs_session'], $GLOBALS['k']);
    ob_start();
    try {
        require RESOURCESPACE_BASE_PATH . '/batch/cron_jobs/010_remove_anonymous_collections.php';
    } finally {
        $output = ob_get_clean();
    }

    expect(get_sysvar($schedule))->not->toBe('1970-01-01');
    expect([
        'expired collection exists' => get_collection($expired) !== false,
        'remaining members' => get_collection_resources($expired),
    ])->toBe([
        'expired collection exists' => false,
        'remaining members' => [],
    ], $output);
    expect($output)->toContain("Deleted 1 collections for user {$anonymous_login}")
        ->and(get_session_collections(102, $owner))->toBe([$recent])
        ->and(get_resource_data($resource, false))->not->toBeFalse();
})->after(function (): void {
    $this->fixtures?->cleanUp();
});
