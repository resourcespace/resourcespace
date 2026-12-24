<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures(['valid_upload_paths']);
    $configuration = getTestConfiguration();
    $fixtures->onCleanup(static fn () => setTestConfiguration($configuration, false));
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('draws tagged and text annotations and removes their metadata and comment from View', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $resource = $fixtures->resource(1, 0);
    $image = testFixture('Images/simple_with_embedded_metadata.jpg');
    $GLOBALS['valid_upload_paths'][] = dirname($image);
    expect(upload_file($resource, no_exif: true, file_path: $image, deletesource: false))->toBeTrue();
    $field = $fixtures->field('Place depicted', 1, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $tag = set_node(null, $field, 'Scotland', null, 10);
    $other = set_node(null, $field, 'Wales', null, 20);
    add_resource_nodes($resource, [$other], false);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $resource]));
    setTestConfiguration(<<<'CONFIG'
        $annotate_enabled = true;
        $annotate_text_adds_comment = true;
        $annotate_exclude_restypes = [];
        $comments_resource_enable = true;
        $view_panels = true;
        CONFIG);
    setTestConfiguration('$annotate_fields = [' . $field . '];');
    $page = $this->loginAsAdmin();
    $view = $this->browserUrl('/pages/view.php?ref=' . $resource);
    $toggle = '#viewoverlay [data-resource-image-panel-target=annotations]';
    $panel = '#resource-image-panel-annotations';
    $frame = $panel . ' iframe';
    $canvas = '.annotorious-annotationlayer canvas:first-of-type';
    $save = '.annotorious-editor-button-save';
    $selected = '#RSTagging-tags .RSTagging-tag[data-ref="' . $tag . '"]';
    $metadata = '#viewoverlay .resource-metadata-section';
    $comments = '#single-resource-comments #comments_container';
    $comment = 'Identify the figure beside the doorway';
    // Keep edits outside withinFrame's retry loop so waiting for a tag cannot repeat a drag or save.
    $open_editor = static function () use ($page, $toggle, $frame, $canvas): BrowserPage {
        $page->click($toggle)->assertVisible($frame);
        $browser = null;
        $page->withinFrame($frame, static function ($editor) use (&$browser): void {
            $browser = new BrowserPage($editor);
        });
        return $browser->assertVisible('[data-annotation-mode=draw]:enabled')->assertVisible($canvas)->waitForAjax();
    };
    $page->navigate($view)->assertVisible($toggle);
    $browser = $open_editor();
    $browser->assertScript(<<<'JS'
        typeof window.anno?.makeAnnotatable === 'function'
            && typeof window.annotorious?.plugin?.RSTagging === 'function'
            && document.querySelector('#PreviewImageLarge')?.naturalWidth > 0
        JS);
    $display = $browser->getPage()->page()->locator($canvas);
    $drawing = $browser->getPage()->page()->locator('.annotorious-annotationlayer canvas:last-of-type');
    $draw = static function (int $x) use ($browser, $display, $drawing): void {
        // Press on the display canvas. Annotorious then raises its drawing canvas to receive the drag.
        $start = ['x' => $x, 'y' => 20];
        $display->hover(['position' => $start]);
        $display->dragTo($drawing, [
            'steps' => 8,
            'timeout' => 10_000,
            'sourcePosition' => $start,
            'targetPosition' => ['x' => $x + 45, 'y' => 55],
        ]);
        $browser->assertVisible('.annotorious-editor');
    };
    $text = '.annotorious-editor-text';
    $draw(20);
    $browser->select('#RSTagging-field-selector', (string) $field);
    $browser->getPage()->page()->locator($text)->type('Scot', ['timeout' => 10_000]);
    $browser->click($selected . '.suggested')->assertVisible($selected . ':not(.suggested)');
    $browser->click($save)->waitForAjax();
    expect(get_resource_nodes($resource, $field))->toEqualCanonicalizing([$other, $tag]);
    $annotations = getResourceAnnotations($resource);
    expect($annotations)->toHaveCount(1)
        ->and((int) $annotations[0]['resource_type_field'])->toBe($field)
        ->and((float) $annotations[0]['width'])->toBeGreaterThan(0)
        ->and((float) $annotations[0]['height'])->toBeGreaterThan(0);

    // The new rectangle defaults back to Comment after a field-bound annotation.
    $draw(110);
    $browser->assertSelected('#RSTagging-field-selector', '0')->fill($text, $comment);
    $browser->click($save)->waitForAjax();
    $annotations = array_column(getResourceAnnotations($resource), null, 'resource_type_field');
    expect($annotations)->toHaveKeys([0, $field])
        ->and($annotations[0]['text'])->toBe($comment);

    $tip = '.resource-view-tooltip';
    $view_mode = '[data-annotation-mode=view]';
    $draw_mode = '[data-annotation-mode=draw]';
    $pdf = '[data-annotations-pdf]';
    $browser->hover($view_mode)->assertVisible($tip)->assertSeeIn($tip, $GLOBALS['lang']['view'])
        ->click($view_mode)->assertNotPresent($tip)
        ->keys($view_mode, 'Tab')->assertVisible($draw_mode . ':focus-visible')
        ->assertVisible($tip)->assertSeeIn($tip, $GLOBALS['lang']['annotate_annotation_label'])
        ->keys($draw_mode, 'Escape')->assertNotPresent($tip)
        ->keys($draw_mode, 'Enter')->assertVisible($draw_mode . '[aria-pressed=true]')
        ->hover($pdf)->assertVisible($tip)->assertSeeIn($tip, $GLOBALS['lang']['annotate_pdf_sheet_tool'])
        ->click($pdf)->assertNotPresent($tip);
    $page->click('#resource-image-panel-annotations-pdf [data-resource-image-panel-close]');
    $browser->assertVisible($pdf . ':focus')->assertNotPresent($tip);
    $page->click($panel . ' [data-resource-image-panel-close]')->assertNotPresent($frame)
        ->assertVisible($toggle . ':focus')->assertNotPresent($tip)
        ->assertVisible('#viewoverlay .preview-image-container > img');
    $page->navigate($view)->assertSeeIn($metadata, 'Scotland')->assertSeeIn($metadata, 'Wales')
        ->click('#single-resource-comments-button')->assertSeeIn($comments, $comment)
        ->click('#single-resource-comments-button');
    $browser = $open_editor();
    $display = $browser->getPage()->page()->locator($canvas);
    $popup = '.annotorious-popup';
    $display->hover(['timeout' => 10_000, 'position' => ['x' => 39, 'y' => 35]]);
    $browser->assertSeeIn('#RSTagging-popup-tags', 'Scotland');
    $browser->getPage()->page()->locator($popup)->hover(['timeout' => 10_000]);
    $browser->click('.annotorious-popup-button-edit');
    $browser->click($selected . ':not(.suggested)')->assertVisible($selected . '.suggested');
    $browser->click($save)->waitForAjax();
    expect(get_resource_nodes($resource, $field))->toBe([$other])
        ->and(getAnnotationTags(getAnnotation($annotations[$field]['ref'])))->toBeEmpty();

    $display->hover(['timeout' => 10_000, 'position' => ['x' => 129, 'y' => 35]]);
    $browser->assertSeeIn('.annotorious-popup-text', $comment);
    $browser->getPage()->page()->locator($popup)->hover(['timeout' => 10_000]);
    $browser->click('.annotorious-popup-button-delete')->waitForAjax();
    expect(getAnnotation($annotations[0]['ref']))->toBeEmpty()
        ->and(getResourceAnnotations($resource))->toHaveCount(1);
    $page->navigate($view)->assertSeeIn($metadata, 'Wales')->assertDontSeeIn($metadata, 'Scotland')
        ->click('#single-resource-comments-button')->assertVisible($comments)->assertDontSeeIn($comments, $comment);
});
