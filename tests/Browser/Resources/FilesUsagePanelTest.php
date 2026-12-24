<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
    setTestConfiguration('');
});

it('opens an original PDF inline and keeps terms and usage in the new tab', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$download_usage = $terms_download = $save_as = $exiftool_write = false;');
    $pdf = testFixture('Documents/basic.pdf');
    $ref = $fixtures->resource(1, 0, file_extension: 'pdf');
    expect(copy($pdf, get_resource_path($ref, true, '', true, 'pdf')))->toBeTrue();
    $files = $this->browserUrl("/pages/view.php?ref=$ref&tab=files");
    $eye = '#viewoverlay .resource-content-row:has(#resource-download-original) a.icon-eye';
    $label = 'View in browser (opens in a new tab)';
    $page = $this->loginAsAdmin();
    $page->navigate($files)->assertVisible($eye)
        ->assertAttribute($eye, 'title', $label)->assertAttribute($eye, 'aria-label', $label)
        ->assertAttribute($eye, 'target', '_blank');

    // Read the original in this session since the native PDF viewer has no application DOM.
    $selector = encode_js_value($eye);
    $response = $page->script(<<<JS
        async () => {
            const url = new URL(document.querySelector($selector).href);
            const view = await fetch(url);
            const bytes = await crypto.subtle.digest('SHA-256', await view.arrayBuffer());
            url.searchParams.delete('noattach');
            const download = await fetch(url);
            return [view.status, view.headers.get('content-type'), view.headers.get('content-disposition'),
                Array.from(new Uint8Array(bytes), b => b.toString(16).padStart(2, '0')).join(''),
                download.headers.get('content-disposition')];
        }
        JS);
    expect($response[0])->toBe(200)->and($response[1])->toStartWith('application/pdf')
        ->and($response[2])->toStartWith('inline')->and($response[3])->toBe(hash_file('sha256', $pdf))
        ->and($response[4])->toStartWith('attachment');

    // Pest has no popup handle. Observe the actual form navigation in the second tab.
    setTestConfiguration('$download_usage = $terms_download = true;');
    $page->page()->context()->addInitScript(<<<'JS'
        document.addEventListener('DOMContentLoaded', () => {
            if (location.pathname.endsWith('/pages/terms.php')) {
                document.getElementById('iaccept').click();
                document.querySelector('input[name=save]').click();
            } else if (location.pathname.endsWith('/pages/download_usage.php')) {
                const url = new URL(document.getElementById('usage').form.elements.url.value);
                if (window === window.top && url.searchParams.get('noattach')) {
                    new BroadcastChannel('pdf-usage').postMessage(url.searchParams.get('ref'));
                }
            }
        });
        JS);
    $page->resize(390, 844)->navigate($files)
        ->assertAttributeContains($eye, 'href', '/pages/terms.php')
        ->assertAttribute($eye, 'target', '_blank')->assertAttributeMissing($eye, 'data-resource-content-link');
    $page->script(<<<'JS'
        () => {
            window.pdfChannel = new BroadcastChannel('pdf-usage');
            window.pdfChannel.onmessage = event => window.pdfUsage = event.data;
        }
        JS);
    $page->click($eye)->assertScript('window.pdfUsage', (string) $ref)
        ->assertVisible($eye)->assertNotPresent('#viewoverlay #usage');
});

it('keeps the image preview in a modal and hides View for an unsupported original', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    setTestConfiguration('$download_usage = $terms_download = $save_as = false;');
    $doc = $fixtures->resource(1, 0, file_extension: 'docx');
    expect(copy(testFixture('Documents/sample.docx'), get_resource_path($doc, true, '', true, 'docx')))->toBeTrue();
    $eye = '#viewoverlay .resource-content-row:has(#resource-download-original) a.icon-eye';
    $page = $this->loginAsAdmin();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$doc&tab=files"))
        ->assertVisible('#resource-download-original')->assertNotPresent($eye);

    $photo = $fixtures->resource(1, 0, file_extension: 'jpg');
    $path = get_resource_path($photo, true, '', true, 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), $path))->toBeTrue();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$photo&tab=files"))
        ->assertAttributeContains($eye, 'href', '/pages/download.php?')->assertAttribute($eye, 'target', '_blank');
    expect(create_previews($photo, extension: 'jpg', onlysizes: ['thm', 'pre']))->toBeTrue();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$photo&tab=files"))
        ->assertVisible($eye)->click($eye)->assertVisible('#modal #PreviewImageLarge')
        ->assertScript("document.querySelector('#modal #PreviewImageLarge').naturalWidth > 0")
        ->assertAttributeDoesntContain('#modal #PreviewImageLarge', 'src', 'gfx/no_preview');
});

it('shows View for playable media and filters unsupported alternatives', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$download_usage = $terms_download = $save_as = false;');
    $ref = $fixtures->resource(1, 0, file_extension: 'mp4');
    expect(copy(testFixture('Videos/short_5seconds.mp4'), get_resource_path($ref, true, '', true, 'mp4')))->toBeTrue();
    foreach (['mp3', 'ai', 'zip', 'psd', 'pdf'] as $ext) {
        $alt = add_alternative_file($ref, $ext, '', "file.$ext", $ext);
        // PDF-compatible artwork and a mislabelled PDF must not get an inline link.
        $file = in_array($ext, ['mp3', 'pdf'], true) ? 'Audio/simple_short.mp3' : 'Documents/basic.pdf';
        expect(copy(testFixture($file), get_resource_path($ref, true, '', true, $ext, alternative: $alt)))->toBeTrue();
    }

    $files = $this->browserUrl("/pages/view.php?ref=$ref&tab=files");
    $video = '#viewoverlay a[data-view-media="video/mp4"]';
    $audio = '#viewoverlay a[data-view-media="audio/mpeg"]';
    $page = $this->loginAsAdmin();
    $page->navigate($files)->assertVisible($video)->assertAttribute($video, 'target', '_blank')
        ->assertVisible($audio)->assertAttributeContains($audio, 'href', 'alternative=')
        ->assertCount('#viewoverlay .resource-content-row a.icon-eye', 2);
    $page->page()->context()->addInitScript(<<<'JS'
        const canPlay = HTMLMediaElement.prototype.canPlayType;
        HTMLMediaElement.prototype.canPlayType = function (type) {
            return type === 'video/mp4' ? '' : canPlay.call(this, type);
        };
        JS);
    $page->refresh()->assertVisible($audio)->assertNotPresent($video)->assertVisible('#resource-download-original');
});

it('downloads the original from the header and opens Files from the size menu', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$download_usage = $save_as = $terms_download = $exiftool_write = false;');
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    foreach (['' => 192, 'hpr' => 144, 'lpr' => 96, 'scr' => 48] as $size => $width) {
        $path = get_resource_path($ref, true, $size, true, 'jpg');
        expect(imagejpeg(imagecreatetruecolor($width, intdiv($width, 2)), $path))->toBeTrue();
    }

    $main = '#viewoverlay [data-resource-download]';
    $toggle = '#viewoverlay [data-resource-download-toggle]';
    $menu = '#viewoverlay [data-resource-download-menu]';
    $small = $menu . ' [data-download-size="scr"]';
    $page = $this->loginAsAdmin();
    $page->resize(1366, 850)->navigate($this->browserUrl("/pages/view.php?ref=$ref"))
        ->assertVisible('#viewoverlay #info.active')
        ->click($main)->assertAttributeContains('#dlIFrm', 'src', '/pages/download_progress.php')
        ->assertScript(<<<'JS'
            () => {
                const params = new URL(document.getElementById('dlIFrm').src).searchParams;
                return [params.get('ref'), params.get('size')];
            }
            JS, [(string) $ref, ''])
        ->assertVisible('#viewoverlay #info.active')->assertMissing($menu);

    foreach ([1366, 390] as $width) {
        $page->resize($width, 844)->keys($toggle, 'Enter')
            ->assertAttribute($toggle, 'aria-expanded', 'true')->assertVisible($small)
            ->assertScript(<<<'JS'
                () => {
                    const menu = document.querySelector('#viewoverlay [data-resource-download-menu]');
                    const box = menu.getBoundingClientRect();
                    const trigger = document.querySelector('#viewoverlay [data-resource-download-toggle]');
                    return box.top >= trigger.getBoundingClientRect().bottom
                        && box.left >= 0 && box.right <= innerWidth && box.bottom <= innerHeight;
                }
                JS)
            ->keys(':focus', 'Escape')->assertMissing($menu)
            ->assertAttribute($toggle, 'aria-expanded', 'false')->assertVisible($toggle . ':focus');
    }

    $page->click($toggle)->assertVisible($small);
    expect($page->script(<<<'JS'
        () => Array.from(document.querySelectorAll('#viewoverlay [data-resource-download-menu] [data-download-size]'),
            row => row.dataset.downloadSize)
        JS))->toBe(['', 'hpr', 'lpr', 'scr']);
    $bytes = filesize(get_resource_path($ref, true, 'scr', false, 'jpg'));
    $page->assertSeeIn($small, 'JPG')->assertSeeIn($small, formatfilesize($bytes, false))
        ->assertSeeIn($small, "48 \u{00D7} 24")
        ->click($menu . ' [data-resource-download-files]')->assertMissing($menu)
        ->assertVisible('#viewoverlay #files.active')->assertVisible('#viewoverlay #resource-download-original');
});

it('rechecks the selected download size when opening and submitting usage', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$download_usage = true; $terms_download = $save_as = false;');
    $id = generateRandomTestID(16);
    $group = $fixtures->group('Readers ' . $id, 's,g,f*');
    $user = $fixtures->user('reader' . $id, $group);
    expect(save_user($user, ['fullname' => 'Reader', 'password' => $id, 'approved' => 1]))->toBeTrue();
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    foreach (['' => 80, 'scr' => 40] as $size => $width) {
        $path = get_resource_path($ref, true, $size, true, 'jpg');
        expect(imagejpeg(imagecreatetruecolor($width, $width), $path))->toBeTrue();
    }

    $page = $this->loginAs('reader' . $id, $id);
    $main = '#viewoverlay [data-resource-download]';
    $panel = '#viewoverlay .single-resource-content';
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref"))
        ->assertVisible('#viewoverlay #info.active')
        ->assertAttribute($main, 'aria-label', $GLOBALS['lang']['download_header_original']);

    // The original has been revoked since the header was loaded. Small is still allowed.
    expect(save_usergroup($group, ['permissions' => 's,g,f*,X1_']))->toBeTrue();
    $page->click($main)->assertVisible('#modal_dialog')
        ->assertNotPresent($panel . ' #usage')->assertVisible('#viewoverlay #info.active')
        ->click('.ui-dialog:has(#modal_dialog) .ui-dialog-buttonset button')
        ->click('#viewoverlay [data-resource-download-toggle]')
        ->click('#viewoverlay [data-download-size="scr"]')
        ->assertVisible($panel . ' #usage')
        ->select($panel . ' #usage', '0')->fill($panel . ' #usagecomment', $id);

    expect(save_usergroup($group, ['permissions' => 's,g,f*,X1_,X1_scr']))->toBeTrue();
    $page->click($panel . ' input[type=submit]')
        ->assertVisible('#modal_dialog')->assertNotPresent('#dlIFrm')
        ->assertDontSeeIn($panel, $GLOBALS['lang']['downloadinprogress']);
});

it('collects download usage inside Files and delivers the selected attachment', function (
    bool $alternative,
    bool $terms,
    bool $manual,
    bool $header
) use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$download_usage = true; $usage_comment_blank = false; $exiftool_write = false;'
        . '$terms_download = ' . var_export($terms, true) . '; $save_as = ' . var_export($manual, true) . ';'
        . '$download_usage_email = ' . var_export($manual, true) . '; $usage_textbox_below = ' . var_export($manual, true) . ';');
    $ref = $fixtures->resource(1, 0, file_extension: 'txt');
    $alt = add_alternative_file($ref, 'Other text', '', 'other.txt', 'txt', 17);
    foreach ([-1, $alt] as $id) {
        file_put_contents(get_resource_path($ref, true, '', true, 'txt', alternative: $id), 'Usage fixture ' . $id);
    }

    $page = $this->loginAsAdmin();
    if ($manual) {
        $page->page()->setViewportSize(390, 844);
    }
    $page->navigate($this->browserUrl('/pages/view.php?ref=' . $ref . '&tab=' . ($header ? 'info' : 'files')));
    $panel = '.single-resource-content';
    $link = $panel . ($alternative ? ' .resource-content-button.icon-download' : ' #resource-download-original');
    $start = $header ? '#viewoverlay [data-resource-download]' : $link;
    $page->assertVisible($start);
    $page->script('window.filesShell = document.querySelector(".single-resource");');
    $page->click($start)->assertVisible('#viewoverlay #files.active');
    if ($terms) {
        $page->assertPresent($panel . ' .resource-form-choice input.form-checkbox:required')
            ->assertPresent($panel . ' .resource-form-actions button[name=decline]')
            ->check($panel . ' #iaccept')->click($panel . ' input[type=submit]');
    }
    $form = $panel . ' form[action*="download_usage.php"]';
    $page->assertPresent($form . ' .field-input label[for=usage]')
        ->assertPresent($form . ' .field-input label[for=usagecomment]')
        ->assertPresent($form . ' .resource-form-actions input[type=submit]');
    expect($page->script(<<<'JS'
        (() => {
            const form = document.querySelector('.single-resource-content .resource-plugin-form form');
            const field = form.elements.usage.closest('.field-input');
            return getComputedStyle(field).flexDirection === 'column'
                && getComputedStyle(form.elements.usage).appearance === 'none'
                && form.elements.usage.getBoundingClientRect().right <= form.getBoundingClientRect().right + 1;
        })()
        JS))->toBeTrue();
    if ($manual) {
        $page->assertPresent($form . ' .field-input label[for=download-usage-email]')
            ->fill($form . ' input[name=email]', 'invalid');
    }
    $page->assertPresent($form)->assertNotPresent($panel . ' #CentralSpace')
        ->select($form . ' select[name=usage]', '0')->click($form . ' input[type=submit]')
        ->assertSeeIn($form . ' #usagecomment-error', $GLOBALS['lang']['usageincorrect'])
        ->assertAttributeContains($form . ' #usagecomment', 'aria-describedby', 'usagecomment-error');
    if ($manual) {
        $page->assertSeeIn($form . ' #download-email-error', $GLOBALS['lang']['error_invalid_email'])
            ->fill($form . ' input[name=email]', 'overlay@example.test');
    }
    $page->assertValue($form . ' select[name=usage]', '0')
        ->fill($form . ' textarea[name=usagecomment]', 'Files browser fixture')
        ->click($form . ' input[type=submit]');
    $page->assertSeeIn($panel . ' h1', $GLOBALS['lang'][$manual ? 'downloadresource' : 'downloadinprogress']);
    $back = $panel . ' .resource-form-actions button[type=button]';
    $page->assertSeeIn($back, $GLOBALS['lang']['backtofilesoverview'])
        ->assertDontSeeIn($panel, $GLOBALS['lang']['download_progress__introtext']);
    expect($page->script('window.filesShell === document.querySelector(".single-resource")'))->toBeTrue();
    if ($manual) {
        $selector = $panel . ' a[href*="pages/download.php"]';
        $page->assertPresent($selector)->assertDontSeeIn($panel, $GLOBALS['lang']['download_progress__files_introtext']);
        $url = $page->script('document.querySelector(' . encode_js_value($selector) . ').href');
    } else {
        $page->assertPresent('#dlIFrm')->assertSeeIn($panel, $GLOBALS['lang']['download_progress__files_introtext']);
        $url = $page->script('document.getElementById("dlIFrm").src');
    }
    $response = $page->script('fetch(' . encode_js_value($url) . ').then(async r => [r.status, r.headers.get("content-disposition"), await r.text()])');
    expect($response[0])->toBe(200)
        ->and($response[1])->toContain('attachment')
        ->and($response[2])->toBe('Usage fixture ' . ($alternative ? $alt : -1));
    $notes = $manual ? 'Files browser fixture Downloaded by overlay@example.test' : 'Files browser fixture';
    expect((int) ps_value(
        'SELECT COUNT(*) AS value FROM resource_log WHERE resource = ? AND type = ? AND usageoption = 0 AND notes = ?',
        ['i', $ref, 's', LOG_CODE_DOWNLOADED, 's', $notes],
        0
    ))->toBeGreaterThan(0);
    $page->click($back)->assertPresent($link);
    expect($page->script('window.filesShell === document.querySelector(".single-resource")'))->toBeTrue();
    if (!$manual) {
        expect($page->script('document.getElementById("dlIFrm").src'))->toBe($url);
    }
    $page->navigate($this->browserUrl('/pages/download_usage.php?ref=' . $ref))
        ->assertPresent('#CentralSpace form[action*="download_usage.php"]')
        ->assertPresent('#CentralSpace .Question select[name=usage]')
        ->assertNotPresent('[data-resource-files-back]');
})->with([
    'original' => [false, false, false, false],
    'alternative after terms' => [true, true, false, false],
    'save as without terms' => [true, false, true, false],
    'header original after terms' => [false, true, false, true],
]);

it('downloads a resized image with an external collection key', function (bool $header) use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$download_usage = true; $save_as = false; $terms_download = false; $exiftool_write = false;');
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    foreach (['' => 80, 'scr' => 40] as $size => $width) {
        $path = get_resource_path($ref, true, $size, true, 'jpg');
        expect(imagejpeg(imagecreatetruecolor($width, $width), $path))->toBeTrue();
    }
    $collection = $fixtures->collection($GLOBALS['userref'], 'Usage ' . generateRandomTestID(12));
    expect(add_resource_to_collection($ref, $collection))->toBeTrue();
    $key = generate_collection_access_key($collection, access: RESOURCE_ACCESS_FULL);
    $fixtures->onCleanup(static fn () => delete_collection_access_key($collection, $key));
    $page = visit(generateURL($this->browserUrl('/pages/view.php'), [
        'ref' => $ref, 'tab' => $header ? 'info' : 'files', 'k' => $key, 'search' => '!collection' . $collection
    ]));
    $panel = '.single-resource-content';
    if ($header) {
        $page->assertVisible('#viewoverlay #info.active')->click('#viewoverlay [data-resource-download-toggle]')
            ->click('#viewoverlay [data-resource-download-menu] [data-download-size="scr"]');
    } else {
        $page->click($panel . ' #resource-download-scr');
    }
    $page->assertPresent($panel . ' #usage')->assertVisible('#viewoverlay #files.active')
        ->assertAttributeContains($panel . ' [data-resource-files-back]', 'href', 'k=' . $key)
        ->select($panel . ' #usage', '0')
        ->fill($panel . ' textarea[name=usagecomment]', 'External size fixture')
        ->click($panel . ' input[type=submit]')
        ->assertSeeIn($panel . ' h1', $GLOBALS['lang']['downloadinprogress'])
        ->assertAttributeContains('#dlIFrm', 'src', 'size=scr')
        ->assertAttributeContains('#dlIFrm', 'src', 'k=' . $key);
    $digest = $page->script('fetch(document.getElementById("dlIFrm").src).then(r => r.arrayBuffer())
        .then(b => crypto.subtle.digest("SHA-256", b)).then(b => Array.from(new Uint8Array(b), n => n.toString(16).padStart(2, "0")).join(""))');
    expect($digest)->toBe(hash_file('sha256', get_resource_path($ref, true, 'scr', false, 'jpg')));
    $page->click($panel . ' .resource-form-actions button[type=button]')
        ->assertAttributeContains($panel . ' #resource-download-scr', 'href', 'k=' . $key);
})->with(['Files tab' => [false], 'header menu' => [true]]);
