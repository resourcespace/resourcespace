<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

test('a guest accepts upload share terms before uploading and the resource log records acceptance', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        ResourceSpaceTestEnvironment::setUpDefaultTestUser();
        setTestConfiguration('$terms_upload = true; $upload_review_in_sheet = false;');
        $username = 'terms' . generateRandomTestID(12);
        $owner_password = generateSecureKey(20);
        $group = $fixtures->group('Upload sharers ' . $username, 's,g,c,d,e0,e-2,e-1,f*,exup');
        $owner = $fixtures->user($username, $group);
        expect(save_user($owner, [
            'approved' => 1, 'fullname' => 'Upload collection owner', 'password' => $owner_password,
        ]))->toBeTrue();
        $fixtures->onCleanup(static function () use ($fixtures, $owner): void {
            $reviews = ps_array('SELECT ref AS value FROM collection WHERE user = ? AND type = ?', [
                'i', $owner, 'i', COLLECTION_TYPE_SHARE_UPLOAD,
            ]);
            foreach ($reviews as $review) {
                $fixtures->trackCollection((int) $review);
            }
        });
        $collection = $fixtures->collection($owner, 'Upload terms ' . generateRandomTestID(12));
        $creator = $this->loginAs($username, $owner_password);
        $create_url = generateURL($this->browserUrl('/pages/share_upload.php'), ['share_collection' => $collection]);
        (new BrowserPage($creator))->openAndWaitFor($create_url, '#shareuploadform #sharepassword');
        $password = generateSecureKey(20);
        $expires = date('Y-m-d', strtotime('+5 days'));
        $creator->fill('#sharepassword', $password)->fill('input[name=shareexpires]', $expires);
        $creator->page()->locator('#shareuploadform input[type=submit]')->click(['noWaitAfter' => true]);
        $result = $creator->page()->locator('.PageInformal a');
        $result->waitFor(['state' => 'visible']);
        $url = $result->getAttribute('href');
        expect($url)->toStartWith($this->browserUrl('/?'));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        expect($params['c'])->toBe((string) $collection)->and($params['k'])->not->toBeEmpty();
        $key = $params['k'];
        $share = get_external_shares(['share_collection' => $collection, 'access_key' => $key, 'share_type' => 1]);
        expect($share)->toHaveCount(1)->and(substr($share[0]['expires'], 0, 10))->toBe($expires);

        $page = visit($url)->assertPathIs('/pages/share_access.php')->assertVisible('#share_password');
        $page->assertNotPresent('#uploader')->fill('#share_password', $password);
        $page->page()->locator('form:has(#share_password) input[type=submit]')->click(['noWaitAfter' => true]);
        $page->page()->locator('#iaccept')->waitFor(['state' => 'visible']);
        $direct = generateURL($this->browserUrl('/pages/upload_batch.php'), [
            'collection_add' => $collection, 'k' => $key,
        ]);
        $status = $page->page()->evaluate('async url => (await fetch(url)).status', $direct);
        expect($status)->toBe(403)->and(get_collection_resources($collection))->toBeEmpty();
        $browser = new BrowserPage($page);
        $page->check('#iaccept');
        $page->page()->locator('form:has(#iaccept) [name=save]')->click(['noWaitAfter' => true]);
        $page->page()->locator('.uppy-Dashboard')->waitFor(['state' => 'visible', 'timeout' => 15000]);
        $image = testFixture('Images/image_1.jpg');
        $browser->addFileToUppy($image)->uploadAndWaitFor('#mainform');
        $uploaded = get_collection_resources($collection);
        foreach ($uploaded as $ref) {
            $fixtures->trackResource($ref);
        }
        expect($uploaded)->toHaveCount(1)
            ->and(ps_array('SELECT notes AS value FROM resource_log WHERE resource = ? AND type = ?', [
                'i', $uploaded[0], 's', LOG_CODE_EXTERNAL_UPLOAD,
            ]))->toContain('Terms accepted');
        $original = get_resource_path($uploaded[0], true, '', false, 'jpg');
        expect($original)->toBeFile()->and(hash_file('sha256', $original))->toBe(hash_file('sha256', $image));

        expect(edit_collection_external_access(
            $key,
            -1,
            date('Y-m-d', strtotime('-2 days')),
            $share[0]['usergroup'],
            $password,
            ['upload' => true, 'collection' => $collection]
        ))->toBeTrue();
        $page->page()->goto($url, ['waitUntil' => 'domcontentloaded']);
        $page->assertPathIs('/login.php')->assertNotPresent('#uploader');
    } finally {
        setTestConfiguration('');
        $fixtures->cleanUp();
    }
});
