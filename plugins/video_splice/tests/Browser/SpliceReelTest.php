<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

it('reorders the splice reel and submitted video sequence by dragging its thumbnails', function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('video_splice');
        $user = (int) $GLOBALS['userref'];
        $previous = (int) get_user($user)['current_collection'];
        $collection = $fixtures->collection($user, 'Splice reel ' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => set_user_collection($user, $previous));
        set_user_collection($user, $collection);
        for ($i = 0; $i < 3; $i++) {
            $ref = $fixtures->resource(3, 0, $user, file_extension: 'mp4');
            expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        }
        $login = visit($this->browserUrl('/login.php'));
        $tab = $this->loginAsAdmin($login);
        $page = $tab->page();
        $page->goto($this->browserUrl('/plugins/video_splice/pages/splice.php?collection=' . $collection));
        $tab->assertPresent('#splice_reel_order')->assertPresent('#splice_reel img');
        $tab->assertScript("document.querySelectorAll('#splice_reel .splice_item').length", 3);
        $before = $page->evaluate("() => Array.from(document.querySelectorAll('#splice_reel img'), img => img.id)");
        $page->locator('#' . $before[2])->dragTo($page->locator('#' . $before[0]), [
            'targetPosition' => ['x' => 3, 'y' => 8],
        ]);
        $expected = [$before[2], $before[0], $before[1]];
        $tab->assertScript("document.querySelector('#splice_reel_order').value", implode(',', $expected));
        expect($page->evaluate("() => Array.from(document.querySelectorAll('#splice_reel img'), img => img.id)"))->toBe($expected);
    } finally {
        $fixtures->cleanUp();
    }
});

it('treats the supplied share key as JavaScript data', function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('video_splice');
        $user = (int) $GLOBALS['userref'];
        $previous = (int) get_user($user)['current_collection'];
        $collection = $fixtures->collection($user, 'Splice key ' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => set_user_collection($user, $previous));
        set_user_collection($user, $collection);

        for ($i = 0; $i < 2; $i++) {
            $ref = $fixtures->resource(3, 0, $user, file_extension: 'mp4');
            expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        }

        $login = visit($this->browserUrl('/login.php'));
        $tab = $this->loginAsAdmin($login);
        $key = 'globalThis.rsSpliceKeyProbe=true';
        $tab->page()->goto($this->browserUrl(
            '/plugins/video_splice/pages/splice.php?collection=' . $collection . '&k=' . rawurlencode($key)
        ));
        $tab->assertScript('globalThis.rsSpliceKeyProbe === undefined', true);
        expect($tab->page()->content())->toContain('var k = ' . encode_js_value($key) . ';');
    } finally {
        $fixtures->cleanUp();
    }
});
