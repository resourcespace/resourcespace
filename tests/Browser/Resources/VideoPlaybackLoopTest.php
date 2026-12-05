<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('restarts video playback with looping enabled and stops at the end after toggling it off', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $ref = $fixtures->resource(3, 0, file_extension: 'mp4');
        foreach (['', 'pre'] as $size) {
            expect(copy(testFixture('Videos/short_5seconds.mp4'), get_resource_path($ref, true, $size, true, 'mp4')))
                ->toBeTrue();
        }
        $login = visit($this->browserUrl('/login.php'));
        $tab = $this->loginAsAdmin($login);
        $page = $tab->page();
        $page->goto($this->browserUrl('/pages/view.php?ref=' . $ref));
        $page->locator('.vjs-loop-button')->waitFor(['state' => 'attached']);
        $page->evaluate("() => { const video = document.querySelector('video'); video.muted = true; return video.play(); }");
        $tab->assertScript("() => document.querySelector('video').currentTime > 0");
        $page->evaluate("() => document.querySelector('.vjs-loop-button').click()");
        $page->evaluate("() => { const video = document.querySelector('video'); video.currentTime = video.duration - 0.4; }");
        $tab->assertScript(<<<'JS'
            () => {
                const video = document.querySelector('video');
                return video.loop && !video.paused && video.currentTime < 1;
            }
            JS);
        $page->evaluate("() => document.querySelector('.vjs-loop-button').click()");
        $page->evaluate("() => { const video = document.querySelector('video'); video.currentTime = video.duration - 0.4; }");
        $tab->assertScript(<<<'JS'
            () => {
                const video = document.querySelector('video');
                return !video.loop && video.ended && video.paused;
            }
            JS);
    } finally {
        $fixtures->cleanUp();
    }
});
