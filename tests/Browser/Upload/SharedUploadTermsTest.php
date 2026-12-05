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
        $owner = $fixtures->user('terms' . generateRandomTestID(12), $GLOBALS['usergroup']);
        expect(save_user($owner, ['approved' => 1, 'fullname' => 'Upload collection owner']))->toBeTrue();
        $fixtures->onCleanup(static function () use ($owner): void {
            $reviews = ps_array('SELECT ref AS value FROM collection WHERE user = ? AND type = ?', [
                'i', $owner, 'i', COLLECTION_TYPE_SHARE_UPLOAD,
            ]);
            foreach ($reviews as $review) {
                delete_collection($review);
            }
        });
        $collection = $fixtures->collection($owner, 'Upload terms ' . generateRandomTestID(12));
        $share = create_upload_link($collection, [
            'usergroup' => $GLOBALS['usergroup'], 'user' => $owner, 'expires' => date('Y-m-d', strtotime('+1 week')),
        ]);
        expect($share)->toBeArray();
        $url = generateURL($this->browserUrl('/'), ['c' => $collection, 'k' => $share[0]]);
        $page = visit($url)->assertPresent('#iaccept');
        $page->page()->locator('#iaccept')->waitFor(['state' => 'visible']);
        $direct = generateURL($this->browserUrl('/pages/upload_batch.php'), [
            'collection_add' => $collection, 'k' => $share[0],
        ]);
        $status = $page->page()->evaluate('async url => (await fetch(url)).status', $direct);
        expect($status)->toBe(403)->and(get_collection_resources($collection))->toBeEmpty();
        $browser = new BrowserPage($page);
        $page->check('#iaccept');
        $page->page()->locator('form:has(#iaccept) [name=save]')->click(['noWaitAfter' => true]);
        $page->page()->locator('.uppy-Dashboard')->waitFor(['state' => 'visible', 'timeout' => 15000]);
        $browser->addFileToUppy(testFixture('Images/image_1.jpg'))->uploadAndWaitFor('#mainform');
        $uploaded = get_collection_resources($collection);
        foreach ($uploaded as $ref) {
            $fixtures->trackResource($ref);
        }
        expect($uploaded)->toHaveCount(1)
            ->and(ps_array('SELECT notes AS value FROM resource_log WHERE resource = ? AND type = ?', [
                'i', $uploaded[0], 's', LOG_CODE_EXTERNAL_UPLOAD,
            ]))->toContain('Terms accepted');
    } finally {
        setTestConfiguration('');
        $fixtures->cleanUp();
    }
});
