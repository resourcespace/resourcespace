<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('navigates an embedded slideshow and preserves image proportions when its host resizes', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->systemSwitch('embedslideshow');
        $user = $fixtures->user('embedded' . generateRandomTestID(12), 3);
        $collection = $fixtures->collection($user, 'Embedded pictures');
        foreach ([[720, 480], [480, 720]] as [$width, $height]) {
            $ref = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
            $image = imagecreatetruecolor($width, $height);
            expect(imagejpeg($image, get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue()
                ->and(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue()
                ->and(add_resource_to_collection($ref, $collection))->toBeTrue();
        }
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
        $headers = $server->signInFixtureUser($user);
        $share_path = '/pages/collection_share.php?ref=' . $collection . '&embedslideshow=true';
        $form = $server->request($share_path, headers: $headers);
        $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="collectionform"]');
        $response = $server->request($share_path, [
            'generateslideshow' => '1', 'size' => 'pre', 'transition' => '0',
        ] + $fields, $headers);
        $document = new DOMDocument();
        $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $embed = (new DOMXPath($document))->evaluate('string(//textarea[contains(.,"<iframe")])');
        expect($embed)->toContain('embedslideshow_' . $collection);
        $directory = get_temp_dir(false, 'embed-host-' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => rcRmdir($directory));
        $url = $server->url . substr($directory, strlen(RESOURCESPACE_BASE_PATH));
        file_put_contents($directory . '/empty.html', '<!doctype html><main>' . $embed . '</main>');
        file_put_contents($directory . '/sidebar.html', '<!doctype html><style>body{display:flex}aside{width:160px;flex:none}'
            . 'main{flex:1;min-width:0}iframe{max-width:100%}</style><aside>Sidebar</aside><main>' . $embed . '</main>');
        // Establish the ordinary visitor's browser-check cookie before opening the embedded application.
        $tab = visit($server->url . '/login.php');
        $page = $tab->page();
        $page->locator('#username')->waitFor(['state' => 'attached', 'timeout' => 10000]);
        $page->goto($url . '/empty.html');
        $tab->assertScript(<<<'JS'
            () => document.querySelector('iframe')?.contentDocument
                ?.querySelectorAll('.embedslideshow_preview_inner img').length === 2
            JS);
        $check_slide = static function (int $number) use ($tab): void {
            $tab->assertScript(<<<JS
                () => {
                    const number = {$number};
                    const doc = document.querySelector('iframe')?.contentDocument;
                    const image = doc?.querySelector('#embedslideshow_preview' + number + ' img');
                    if (!image) return 'Missing slide ' + number;
                    if (!image.complete) return 'Loading slide ' + number;
                    if (image.naturalWidth === 0) return 'Unreadable media at ' + new URL(image.src).pathname;
                    const box = image.getBoundingClientRect();
                    if (Number(doc.querySelector('#embedslideshow_page_box')?.value) !== number) return 'Wrong slide';
                    if (box.height <= 0 || box.width <= 0) return 'Slide is hidden';
                    // With contain the browser letterboxes the bitmap to preserve its natural aspect ratio.
                    const fit = doc.defaultView.getComputedStyle(image).objectFit;
                    if (fit === 'contain' || fit === 'scale-down') return true;
                    const ratio = (box.width / box.height) / (image.naturalWidth / image.naturalHeight);
                    return Math.abs(ratio - 1) < 0.015 ? true : 'Aspect ratio changed by a factor of ' + ratio;
                }
                JS);
        };
        $check_slide(1);
        $navigate = static function (string $control) use ($page): void {
            $page->evaluate("control => document.querySelector('iframe').contentDocument.querySelector('.embedslideshow_' + control).click()", $control);
        };
        $navigate('next');
        $check_slide(2);
        $navigate('prev');
        $check_slide(1);
        $navigate('end');
        $check_slide(2);
        $navigate('begn');
        $check_slide(1);
        $page->evaluate("() => document.querySelector('iframe').contentDocument.querySelector('#embedslideshow_page_box').value = 2");
        $navigate('jump');
        $check_slide(2);
        $page->goto($url . '/sidebar.html');
        foreach ([900, 420] as $width) {
            $page->setViewportSize($width, 700);
            $check_slide(1);
            $navigate('next');
            $check_slide(2);
            $navigate('prev');
        }
        $frames = ['<section id="paused">' . $embed . '</section>'];
        foreach ([1, 2] as $seconds) {
            $generated = $server->request($share_path, [
                'generateslideshow' => '1', 'size' => 'pre', 'transition' => (string) $seconds,
            ] + $fields, $headers);
            expect($generated['status'])->toBe(200);
            $document->loadHTML($generated['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $frame = (new DOMXPath($document))->evaluate('string(//textarea[contains(.,"<iframe")])');
            expect($frame)->toContain('<iframe');
            $frames[] = '<section id="timed' . $seconds . '">' . $frame . '</section>';
        }
        file_put_contents($directory . '/playback.html', '<!doctype html>' . implode('', $frames));
        $page->goto($url . '/playback.html');
        $page->setViewportSize(1100, 1100);
        $tab->assertScript(<<<'JS'
            () => [...document.querySelectorAll('iframe')].every(frame =>
                frame.contentDocument?.querySelector('#embedslideshow_page_box')?.value === '1'
                || frame.contentDocument?.querySelector('#embedslideshow_page_box')?.value === '2')
            JS);
        $timing = $page->evaluate(<<<'JS'
            async () => {
                const inputs = ['paused', 'timed1', 'timed2'].map(id =>
                    document.querySelector('#' + id + ' iframe').contentDocument.querySelector('#embedslideshow_page_box'));
                const last = inputs.map(input => input.value);
                const changes = [[], [], []];
                const start = performance.now();
                return new Promise((resolve, reject) => {
                    const sample = now => {
                        inputs.forEach((input, index) => {
                            if (input.value !== last[index]) {
                                changes[index].push(now);
                                last[index] = input.value;
                            }
                        });
                        if (changes[1].length >= 2 && changes[2].length >= 2) {
                            resolve([changes[0].length, ...changes.slice(1).map(times => times[1] - times[0])]);
                        } else if (now - start > 6500) {
                            reject(new Error('Both automatic slideshows must advance twice'));
                        } else {
                            requestAnimationFrame(sample);
                        }
                    };
                    requestAnimationFrame(sample);
                });
            }
            JS);
        expect($timing[0])->toBe(0)
            ->and($timing[1])->toBeBetween(850, 1850)
            ->and($timing[2])->toBeBetween(1850, 3200);

        $server->configure(['baseurl' => $server->url . '/rs']);
        foreach (['/pages/embedslideshow/viewer.php', '/plugins/embedslideshow/pages/viewer.php'] as $viewer) {
            $frame = str_replace('/pages/embedslideshow/viewer.php', '/rs' . $viewer, $embed);
            file_put_contents($directory . '/nested.html', '<!doctype html><main>' . $frame . '</main>');
            $page->goto($url . '/nested.html');
            $tab->assertScript(<<<'JS'
                () => {
                    const frame = document.querySelector('iframe');
                    return typeof frame.contentWindow.jQuery === 'function'
                        && [...frame.contentDocument.scripts].some(script => script.src.includes('/rs/lib/js/jquery-'));
                }
                JS);
            $check_slide(1);
            $navigate('next');
            $check_slide(2);
        }
    } finally {
        $fixtures->cleanUp();
    }
});
