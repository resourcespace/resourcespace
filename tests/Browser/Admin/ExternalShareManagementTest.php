<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('purges expired links and revokes only the selected active shares', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $name = 'sharemanager' . $id;
    $password = 'Share1!' . $id;
    $owner = $fixtures->user($name, 3);
    expect(save_user($owner, [
        'approved' => 1, 'fullname' => 'Share manager ' . $id, 'password' => $password,
    ]))->toBeTrue();
    setup_user(get_user($owner));
    $resource = $fixtures->resource(1, 0, $owner);
    $collection = $fixtures->collection($owner, 'Managed links ' . $id);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $access = RESOURCE_ACCESS_FULL;
    $future = date('Y-m-d', strtotime('+3 days'));
    $resource_key = generate_resource_access_key($resource, $owner, $access, $future, '');
    $fixtures->onCleanup(static fn () => delete_resource_access_key($resource, $resource_key));
    $collection_key = generate_collection_access_key($collection, 0, '', $access, $future);
    $retained = generate_collection_access_key($collection, 0, '', $access, $future);
    $due = [];
    foreach ([1, 2] as $days) {
        $due[] = generate_collection_access_key($collection, 0, '', $access, date('Y-m-d', strtotime("-{$days} days")));
    }

    $admin = $this->loginAs($name, $password);
    $browser = new BrowserPage($admin);
    $path = generateURL($this->browserUrl('/pages/manage_external_shares.php'), ['share_user' => $owner]);
    $purge = 'a[onclick^="purge_expired_shares"]';
    $browser->openAndWaitFor($path, $purge);
    $admin->script('window.confirm = () => true');
    $browser->click($purge);
    $admin->page()->locator($purge)->waitFor(['state' => 'detached']);
    foreach ($due as $expired) {
        $admin->assertNotPresent("#access_key_{$expired}");
    }
    $admin->assertSee(str_replace('[deleted_count]', '2', $GLOBALS['lang']['shares_purged_message']));
    foreach ([$resource_key, $collection_key, $retained] as $active) {
        $admin->assertVisible("#access_key_{$active}");
    }

    $link = static fn (string $key): string => $admin->page()->locator("#access_key_{$key} a[href*='k=']")
        ->getAttribute('href');
    $resource_link = $link($resource_key);
    $collection_link = $link($collection_key);
    $retained_link = $link($retained);
    $visitor = visit($resource_link)->assertPathIs('/pages/view.php');
    $result = "#ResourceShell{$resource}";
    $visitor->page()->goto($collection_link, ['waitUntil' => 'domcontentloaded']);
    $visitor->assertVisible($result);

    $checkbox = "#access_key_{$resource_key} .deleteShareCheckBox";
    $admin->check($checkbox)->uncheck($checkbox)->assertPresent('#accesskeys-delete-selected.DisabledLink');
    $admin->check($checkbox)->check("#access_key_{$collection_key} .deleteShareCheckBox");
    $admin->script('window.confirm = () => true');
    $browser->click('#accesskeys-delete-selected');
    $admin->page()->locator("#access_key_{$resource_key}")->waitFor(['state' => 'detached']);
    $admin->assertNotPresent("#access_key_{$collection_key}")->assertVisible("#access_key_{$retained}");

    foreach ([$resource_link, $collection_link] as $removed) {
        $visitor->page()->goto($removed, ['waitUntil' => 'domcontentloaded']);
        $visitor->assertPathIs('/login.php');
    }
    $visitor->page()->goto($retained_link, ['waitUntil' => 'domcontentloaded']);
    $visitor->assertVisible($result);
});
