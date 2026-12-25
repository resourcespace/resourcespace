<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;

beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures([
        'comments_resource_enable', 'comments_flat_view', 'comments_policy_enable',
        'comments_policy_external_url', 'regex_email', 'always_make_previews', 'preview_tiles', 'preview_tile_size',
    ]);
});

afterEach(function () use (&$fixtures): void {
    setTestConfiguration('');
    $fixtures?->cleanUp();
    $_POST = [];
});

it('preserves alternative manager retry and selection with rendered controls', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    foreach (['First version', 'Second version'] as $name) {
        expect(add_alternative_file($resource, $name, '', 'fixture.txt', 'txt', 0))->toBeGreaterThan(0);
    }

    $page = $this->loginAsAdmin();
    $route = encode_js_value('/pages/view/alternative_files.php?ref=' . $resource);
    $markup = $page->script(
        "fetch($route, {headers: {'X-Modal-Request': '1'}}).then(response => response.text())"
    );
    expect($markup)->toBeString()->toContain('data-alternative-manager');
    $template = file_get_contents(testFixture('resource_alternative_manager.html', 'ResourceView'));
    $html = str_replace('__MANAGER_HTML__', encode_js_value($markup), $template);

    $path = saveResourceViewBrowserFixture($fixtures, $html, $this->browserUrl('/'));
    $page->navigate($this->browserUrl($path))->assertSeeIn('#result', 'PASS:');
});

it('clears the badge until a different author comments again', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $ref = $fixtures->resource(1, 0);
    $author = $fixtures->user(generateRandomTestID(16));
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $ref]));
    $add = static function (int $user, int $hidden = 0) use ($ref): void {
        ps_query(
            'INSERT INTO comment (resource_ref, user_ref, body, hide) VALUES (?, ?, ?, ?)',
            ['i', $ref, 'i', $user, 's', generateRandomTestID(16), 'i', $hidden]
        );
    };
    setTestConfiguration('$comments_resource_enable = true;');
    $add($author);
    $add($author, 1);
    $button = '#single-resource-comments-button';
    $url = $this->browserUrl("/pages/view.php?ref=$ref");
    $page = $this->loginAsAdmin();
    $page->navigate($url)->assertVisible($button . '[data-unread-comments="1"]')
        ->click($button)->assertVisible('#single-resource-comments #comments_container')
        ->assertPresent($button . '[data-unread-comments="0"]')
        ->assertDontSeeIn('#single-resource-comments-title', '*');
    $add((int) $GLOBALS['userref']);
    $page->navigate($url)->assertVisible($button . '[data-unread-comments="0"]');
    $add($author);
    $page->navigate($url)->assertVisible($button . '[data-unread-comments="1"]');
});

it('preserves comment composers, focus and drawer layout with rendered controls', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/comment_functions.php';

    $resource = $fixtures->resource(1, 0);
    $GLOBALS['comments_resource_enable'] = true;
    $GLOBALS['comments_flat_view'] = false;
    $GLOBALS['comments_policy_enable'] = true;
    $GLOBALS['comments_policy_external_url'] = 'https://example.org/policy';
    $GLOBALS['regex_email'] = '[a-zA-Z0-9._%-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,4}';
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $resource]));

    $_POST = ['resource_ref' => (string) $resource, 'body' => 'Browser comment'];
    comments_submit();
    $parent = (int) ps_value('SELECT ref AS value FROM comment WHERE resource_ref = ?', ['i', $resource], 0);
    expect($parent)->toBeGreaterThan(0);
    $_POST['body'] = 'Browser reply';
    $_POST['ref_parent'] = (string) $parent;
    comments_submit();
    $_POST = [];

    ob_start();
    render_resource_comments(get_resource_data($resource));
    $comments = ob_get_clean();
    $comments = preg_replace('/<script src="[^"]*"><\/script>|<img\b[^>]*>/i', '', $comments);
    ob_start();
    render_resource_comments_overlay();
    $overlay = ob_get_clean();

    $overrides = file_get_contents(RESOURCESPACE_BASE_PATH . '/css/css_override.php');
    preg_match('/:root\s*\{[^}]*\}/', $overrides, $tokens);
    $dark_css = $tokens[0];
    foreach (['comment_form_container', 'CommentFormBody', 'CommentEntry', 'CommentBody'] as $class) {
        preg_match('/\.' . $class . '\s*\{[^}]*\}/', $overrides, $rule);
        $dark_css .= $rule[0];
    }

    $template = file_get_contents(testFixture('resource_comments.html', 'ResourceView'));
    $html = strtr($template, [
        '<!-- COMMENTS_FIXTURE -->' => $comments,
        '<!-- OVERLAY_FIXTURE -->' => $overlay,
        '<!-- DARK_COMMENTS_STYLES -->' => '<style id="dark-comments-styles" media="not all">' . $dark_css . '</style>',
    ]);

    $path = saveResourceViewBrowserFixture($fixtures, $html, $this->browserUrl('/'));
    visit($this->browserUrl($path))->assertSeeIn('#result', 'PASS:');
});

it('centres the image above the open collection bar', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $ref = createResourceViewPhoto($fixtures);
    setTestConfiguration('$thumbs_default = "show"; $user_pref_appearance = "device";');
    $page = $this->loginAsAdmin(dark: true);
    $page->resize(1904, 710)->navigate($this->browserUrl("/pages/view.php?ref=$ref"))
        ->assertVisible('#viewoverlay .preview-image-container > img')
        ->assertVisible('.collection-bar-holder.state-thumbs .show-thumbs-button');
    $centred = <<<'JS'
        () => {
            const box = selector => document.querySelector(selector).getBoundingClientRect();
            const top = box('#viewoverlay .single-resource-preview').top;
            const image = box('#viewoverlay .preview-image-container > img');
            const bottom = Math.min(innerHeight, box('.collection-bar-actions-section').top);
            return !document.querySelector('.collection-bar-holder').getAnimations().length
                && Math.abs(box('#viewoverlay .single-resource-content').bottom - bottom) < 2
                && image.bottom <= bottom && Math.abs((image.top - top) - (bottom - image.bottom)) < 2;
        }
        JS;
    $page->assertScript($centred)
        ->click('.show-thumbs-button')->assertVisible('.collection-bar-holder.state-actions')
        ->assertScript($centred)
        ->click('.collection-bar-toggle-button')->assertVisible('.collection-bar-holder.state-closed')
        ->assertScript($centred)
        ->assertScript(<<<'JS'
            () => {
                const bar = document.querySelector('.collection-bar-holder');
                const overlay = document.querySelector('#viewoverlay');
                bar.querySelector('.collection-bar-toggle-button').click();
                for (const animation of [...bar.getAnimations(), ...overlay.getAnimations()]) {
                    animation.currentTime = animation.effect.getTiming().duration / 2;
                }
                const edge = bar.querySelector('.collection-bar-actions-section').getBoundingClientRect().top;
                return Math.abs(overlay.querySelector('.single-resource').getBoundingClientRect().bottom - edge) < 2
                    && overlay.contains(document.elementFromPoint(innerWidth / 2, edge - 2));
            }
            JS)
        ->assertVisible('.collection-bar-holder.state-actions')->assertScript($centred)
        ->click('.show-thumbs-button')->assertVisible('.collection-bar-holder.state-thumbs')
        ->assertScript($centred)
        ->resize(390, 844)->assertScript(<<<'JS'
            () => {
                const view = document.querySelector('#viewoverlay .single-resource').getBoundingClientRect();
                const bar = document.querySelector('.collection-bar-actions-section').getBoundingClientRect();
                return Math.abs(view.bottom - bar.top) < 2 && view.right <= innerWidth;
            }
            JS);
});

it('scrolls the preview and tab content together on tablets and phones', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $ref = createResourceViewPhoto($fixtures);
    expect(update_field($ref, $GLOBALS['view_title_field'], 'Photo ' . generateRandomTestID(16)))->toBeTrue();
    setTestConfiguration('$download_summary = true; $image_preview_zoom = true; $preview_tiles = false;');
    $view = $this->browserUrl("/pages/view.php?ref=$ref");
    $shortcut = '#viewoverlay .tab-info-container > .tab-info + .tab-info + [data-resource-workflow-open]';
    $page = $this->loginAsAdmin();
    $side_by_side = <<<'JS'
        document.querySelector('#viewoverlay .single-resource-preview').getBoundingClientRect().right ===
            document.querySelector('#viewoverlay .single-resource-content').getBoundingClientRect().left
        JS;
    $page->resize(1024, 844)->navigate($view)->assertVisible('#viewoverlay .info-global-detail')
        ->assertVisible($shortcut)->assertCount('#viewoverlay .single-resource-header-card-status', 1)
        ->assertScript("document.querySelector('#viewoverlay .preview-image-container > img').naturalWidth > 0")
        ->assertScript($side_by_side)
        ->assertScript(<<<'JS'
            () => {
                const panel = document.querySelector('#viewoverlay .single-resource-preview');
                const image = panel.querySelector('.preview-image-container > img').getBoundingClientRect();
                const bounds = panel.getBoundingClientRect();
                return Math.abs((image.top - bounds.top) - (bounds.bottom - image.bottom)) < 2;
            }
            JS);

    $stacked = <<<'JS'
        () => {
            const root = document.querySelector('#viewoverlay');
            const box = selector => root.querySelector(selector).getBoundingClientRect();
            const preview = box('.single-resource-preview');
            const status = box('[data-resource-workflow-open]');
            const close = box('[data-resource-close]');
            const remove = box('[data-resource-delete]');
            return close.bottom <= remove.top && close.right === remove.right
                && status.top >= box('.single-resource-header').bottom
                && status.bottom <= box('.tabs-container').top
                && preview.width === root.querySelector('.preview-content-container').clientWidth
                && box('.preview-image-toolbar').top >= box('.preview-image-container > img').bottom
                && box('.single-resource-content').top >= preview.bottom;
        }
        JS;
    $padding = "getComputedStyle(document.querySelector('#viewoverlay .single-resource-preview')).paddingLeft";
    foreach ([768 => 24, 390 => 16] as $width => $inset) {
        $page->resize($width, 844)->assertScript($stacked)
            ->assertScript($padding, "{$inset}px")
            ->click($shortcut)->assertVisible('#viewoverlay .resource-workflow')
            ->assertVisible('#viewoverlay #workflow.active')
            ->assertScript($stacked)
            ->click('#viewoverlay #info')->assertVisible('#viewoverlay .info-global-detail')->assertScript($stacked);
    }

    // Opening the viewer resets the preview position until the toolbar returns.
    $workspace = "document.querySelector('#viewoverlay .preview-content-container')";
    $page->script("$workspace.scrollTop = 70");
    $page->click('#viewoverlay [data-resource-image-panel-target="zoom"]')
        ->assertVisible('#viewoverlay .openseadragon-canvas')->assertScript("$workspace.scrollTop === 0")
        ->click('#viewoverlay [data-resource-image-panel="zoom"] [data-resource-image-panel-close]')
        ->assertVisible('#viewoverlay .preview-image-toolbar')->assertScript("$workspace.scrollTop === 70");

    // Scrolling Info moves the image with it, leaving clearance for the floating collection button.
    $page->assertScript(<<<'JS'
        () => {
            const workspace = document.querySelector('#viewoverlay .preview-content-container');
            const preview = workspace.querySelector('.single-resource-preview');
            const content = workspace.querySelector('.single-resource-content');
            workspace.scrollTop = 0;
            const top = preview.getBoundingClientRect().top;
            workspace.scrollTop = workspace.scrollHeight;
            return preview.getBoundingClientRect().top < top && content.scrollHeight <= content.clientHeight
                && getComputedStyle(content).paddingBottom === '96px';
        }
        JS);

    // A direct link must reveal the tab and keep the preview above the charts.
    resource_log($ref, LOG_CODE_DOWNLOADED, 0);
    $page->navigate($view . '&tab=analytics')->assertVisible('#viewoverlay .resource-analytics')
        ->assertVisible('#viewoverlay .single-resource-preview')->assertScript($stacked)
        ->assertScript(<<<'JS'
            () => {
                const tabs = document.querySelector('#viewoverlay .tabs-container');
                const active = tabs.querySelector('#analytics.active').getBoundingClientRect();
                return tabs.scrollWidth > tabs.clientWidth && active.left >= tabs.getBoundingClientRect().left
                    && active.right <= tabs.getBoundingClientRect().right + 1;
            }
            JS);

    $charts = <<<'JS'
        () => {
            const grid = document.querySelector('#viewoverlay .resource-analytics-grid');
            const cards = [...grid.querySelectorAll('.resource-analytics-card')];
            return grid.querySelectorAll('resource-analytics-chart.chart-ready').length >= 2
                && grid.scrollWidth <= grid.clientWidth
                && cards.every(card => card.offsetWidth === grid.clientWidth);
        }
        JS;
    $page->assertScript($charts)
        ->resize(768, 844)->assertScript($stacked)->assertScript($charts)
        ->resize(1366, 844)->assertVisible('#viewoverlay .single-resource-preview')
        ->assertScript($side_by_side)->assertScript($charts);
});

it('opens OpenSeadragon in the preview and restores the image toolbar on close', function (
    int $width,
    bool $tiles
) use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $GLOBALS['preview_tiles'] = $tiles;
    $GLOBALS['preview_tile_size'] = 256;
    $ref = createResourceViewPhoto($fixtures);

    $view = $this->browserUrl("/pages/view.php?ref=$ref");
    $image = '#viewoverlay .preview-image-container > img';
    $toolbar = '#viewoverlay .preview-image-toolbar';
    $lightbox = $toolbar . ' .image-toolbar-button[data-lightbox]';
    $zoom = $toolbar . ' [data-resource-image-panel-target="zoom"]';
    $panel = '#viewoverlay .single-resource-preview [data-resource-image-panel="zoom"]';
    $close = $panel . ' [data-resource-image-panel-close]';
    $canvas = $panel . ' .openseadragon-canvas canvas';
    setTestConfiguration('$image_preview_zoom = false; $preview_tile_size = 256;');
    setTestConfiguration('$preview_tiles = ' . var_export($tiles, true) . ';');
    $page = $this->loginAsAdmin();
    $page->resize($width, 844)->navigate($view)->assertVisible($lightbox)->assertNotPresent($zoom);

    setTestConfiguration('$image_preview_zoom = true;');
    $page->navigate($view)->assertVisible($image)->assertVisible($lightbox)
        ->assertVisible($zoom . ' i.icon-zoom-in')->assertAttribute($zoom, 'aria-label', $GLOBALS['lang']['zoom'])
        ->click($zoom)->assertVisible($canvas)->assertVisible($close)
        ->assertMissing($toolbar)->assertMissing($image)->assertMissing('#lightbox');

    // An empty viewer also has a canvas. Wait for the JPEG to be painted.
    $selector = encode_js_value($canvas);
    $page->assertScript(<<<JS
        (() => {
            const canvas = document.querySelector($selector);
            return canvas.getContext('2d').getImageData(canvas.width / 2, canvas.height / 2, 1, 1).data[3] > 0;
        })()
        JS);
    $requests = $page->script(<<<'JS'
        () => performance.getEntriesByType('resource').map(entry => new URL(entry.name))
            .filter(url => url.pathname.endsWith('/pages/download.php') && url.searchParams.get('size') === '')
            .map(url => url.searchParams.get('tile_region'))
        JS);
    if ($tiles) {
        expect($requests)->not->toBeEmpty()->each->toBe('1');
    } else {
        expect($requests)->toBeEmpty();
    }
    $page->click($close)->assertNotPresent($canvas)
        ->assertVisible($image)->assertVisible($lightbox)->assertVisible($zoom . ':focus')
        ->click($image)->assertVisible('#lightbox .lb-image')->click('#lightbox .lb-close')
        ->assertMissing('#lightbox')->assertVisible($image . ':focus');
})->with(['desktop with tiles' => [1366, true], 'phone with screen preview' => [390, false]]);

it('shows styled resource toolbar and header tooltips', function (int $width) use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource = $fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $page->resize($width, 800)
        ->navigate($this->browserUrl('/pages/view.php?ref=' . $resource))
        ->assertVisible('#viewoverlay #view_replace_link');
    $tooltip = '.resource-view-tooltip[role="tooltip"]';
    ob_start();
    render_image_toolbar([['icon' => 'icon-image', 'label' => '<b>Plugin preview</b>']]);
    $toolbar = encode_js_value(ob_get_clean());
    $page->script("const fixture = document.createElement('template'); fixture.innerHTML = $toolbar;
        document.querySelector('.image-toolbar').append(fixture.content.querySelector('button'));");
    if ($width === 390) {
        // Simulate a toolbar crowded by plugin actions.
        $page->script("document.querySelector('.preview-image-toolbar').style.maxWidth = '80px'");
    }

    $controls = ['#view_replace_link', '.image-toolbar button', '[data-resource-delete]', '[data-resource-close]'];
    foreach ($controls as $selector) {
        $control = encode_js_value($selector);
        $label = $page->script("document.querySelector($control).getAttribute('aria-label')");
        $page->hover($selector)->assertSeeIn($tooltip, $label);
        if ($selector === '#view_replace_link') {
            $decoration = $page->script("getComputedStyle(document.querySelector($control)).textDecorationLine");
            expect($decoration)->toBe('none');
        }
        $background = $page->script("getComputedStyle(document.querySelector($control)).backgroundColor");
        expect($background)->toBe($selector === '[data-resource-delete]' ? 'rgb(194, 1, 1)' : 'rgb(74, 76, 72)');
        expect($page->script(<<<'JS'
            (() => {
                const tip = document.querySelector('.resource-view-tooltip');
                const box = tip.getBoundingClientRect();
                const style = getComputedStyle(tip);
                return box.height === 25 && box.left >= 0 && box.right <= innerWidth
                    && style.backgroundColor === 'rgb(74, 76, 72)' && style.borderRadius === '16px'
                    && tip.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2));
            })()
            JS))->toBeTrue();
    }

    $page->keys('#viewoverlay', 'Escape')
        ->assertNotPresent($tooltip)
        ->assertVisible('#viewoverlay [data-resource-close]');
    $shortcut = '#viewoverlay .tab-info-container > [data-resource-workflow-open]';
    $page->hover($shortcut)
        ->keys('[data-resource-close]', 'Tab')
        ->assertVisible($shortcut . ':focus-visible')
        ->keys($shortcut, 'Shift+Tab')
        ->assertVisible('[data-resource-close]:focus-visible')
        ->assertSeeIn($tooltip, $GLOBALS['lang']['close'])
        ->keys('[data-resource-close]', 'Escape')
        ->assertNotPresent($tooltip)
        ->assertVisible('[data-resource-close]:focus-visible');
})->with([1366, 390]);

it('keeps toolbar tooltips closed after cancelling Delete or closing Replace', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource = $fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $tip = '.resource-view-tooltip';
    $delete = '[data-resource-delete]';
    $replace = '#view_replace_link';
    $page->navigate($this->browserUrl("/pages/view.php?ref=$resource"))->assertVisible($replace);
    $page->script('window.confirm = () => { window.cancelledDelete++; return false; }; window.cancelledDelete = 0');
    $page->hover($delete)->assertVisible($tip)->click($delete)->assertNotPresent($tip);
    expect($page->script('window.cancelledDelete'))->toBe(1);
    $page->hover('.single-resource-header-text')->keys($delete, 'Tab')->keys(':focus', 'Shift+Tab')
        ->assertVisible($delete . ':focus-visible')->assertSeeIn($tip, $GLOBALS['lang']['action-delete'])
        ->keys($delete, 'Enter')->assertNotPresent($tip)->assertVisible($delete . ':focus');
    expect($page->script('window.cancelledDelete'))->toBe(2);
    $page->hover('.single-resource-header-text')->hover($delete)->assertVisible($tip)
        ->hover($replace)->assertVisible($tip)->click($replace)->assertNotPresent($tip)
        ->click('[data-resource-image-panel=replace] [data-resource-image-panel-close]')
        ->assertVisible($replace . ':focus')->assertNotPresent($tip)
        ->keys($replace, 'Tab')->keys(':focus', 'Shift+Tab')
        ->assertVisible($replace . ':focus-visible')->assertVisible($tip)
        ->keys($replace, 'Escape')->assertNotPresent($tip)
        ->hover($replace)->assertVisible($tip)->hover('.single-resource-header-text')
        ->assertNotPresent($tip)->assertNotPresent($replace . '[aria-describedby]');
});

/**
 * Generate a photo and its screen preview for the resource view.
 *
 * @param IntegrationFixtures $fixtures Restores the preview sizes and removes the photo after the test.
 * @return int Resource reference.
 */
function createResourceViewPhoto(IntegrationFixtures $fixtures): int
{
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $GLOBALS['always_make_previews'][] = 'scr';
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    expect(copy(testFixture('Images/simple_with_embedded_metadata.jpg'), $original))->toBeTrue();
    expect(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
    expect(get_resource_path($ref, true, 'scr', false, 'jpg'))->toBeFile();
    return $ref;
}

/**
 * Serve a rendered fixture only from the isolated browser runner's runtime directory.
 *
 * @param IntegrationFixtures $fixtures Test cleanup registry.
 * @param string $html Rendered browser fixture.
 * @param string $base_url Browser server base URL for fixture assets.
 * @return string Relative URL of the temporary fixture.
 */
function saveResourceViewBrowserFixture(IntegrationFixtures $fixtures, string $html, string $base_url): string
{
    $path = '/tests/.runtime/resource-view-' . generateRandomTestID(16) . '.html';
    $file = RESOURCESPACE_BASE_PATH . $path;
    $contents = str_replace('__RS_ROOT__', rtrim($base_url, '/'), $html);
    expect(file_put_contents($file, $contents))->toBe(strlen($contents));
    $fixtures->onCleanup(static fn () => unlink($file));
    return $path;
}

it('fits provider players inside the resource preview as the available space changes', function (
    string $plugin,
    string $url,
    bool $dark
) use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $fixtures->plugin($plugin);
    $field = $fixtures->field('Provider URL');
    set_plugin_config($plugin, [$plugin . '_field_id' => $field]);
    $ref = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($ref, $field, $url, $errors))->toBeTrue();
    // Exercise the real iframe layout without making a request to the external provider.
    setTestConfiguration(<<<'CONFIG'
        $thumbs_default = "show";
        $user_pref_appearance = "device";
        $ffmpeg_preview_max_width = 700;
        $ffmpeg_preview_max_height = 394;
        if (PHP_SAPI !== 'cli') {
            header("Content-Security-Policy: frame-src 'self'");
        }
        CONFIG);
    $page = $this->loginAsAdmin(dark: $dark);
    $fits = <<<'JS'
        () => {
            const box = selector => document.querySelector(selector).getBoundingClientRect();
            const panel = box('#viewoverlay .preview-image-container');
            const player = box('#videoContainer iframe');
            return player.width > 200 && player.width <= 701 && player.height <= 395
                && Math.abs(player.height - player.width * 394 / 700) < 1
                && player.left >= panel.left - 1 && player.right <= panel.right + 1
                && player.top >= panel.top - 1 && player.bottom <= panel.bottom + 1
                && player.right <= innerWidth && document.documentElement.scrollWidth <= innerWidth;
        }
        JS;
    $page->resize(1366, 720)->navigate($this->browserUrl("/pages/view.php?ref=$ref"))
        ->assertVisible('#videoContainer iframe')->assertScript($fits)
        ->resize(390, 844)->assertScript($fits)
        ->resize(1366, 720)->assertScript($fits)
        ->click('.show-thumbs-button')->assertVisible('.collection-bar-holder.state-actions')
        ->click('.collection-bar-toggle-button')->assertVisible('.collection-bar-holder.state-closed')
        ->assertScript($fits)
        ->resize(390, 844)->assertScript($fits)
        ->resize(1920, 1080)->assertScript($fits);
})->with([
    'YouTube light' => ['yt2rs', 'https://www.youtube.com/watch?v=video123abc', false],
    'Vimeo dark' => ['vm2rs', 'https://vimeo.com/92066943', true],
]);
