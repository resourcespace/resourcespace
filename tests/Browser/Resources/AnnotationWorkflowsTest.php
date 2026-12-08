<?php

declare(strict_types=1);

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
    $browser = new BrowserPage($page);
    $view = $this->browserUrl('/pages/view.php?ref=' . $resource);
    $toggle = '#PreviewToolsOptionsWrapper .AnnotationsOption';
    $canvas = '.annotorious-annotationlayer canvas';
    $display = $page->page()->locator($canvas . ':first-of-type');
    $drawing = $page->page()->locator($canvas . ':last-of-type');
    $enable = static function () use ($page, $browser, $toggle, $display): void {
        $page->assertScript(<<<'JS'
            typeof window.anno?.makeAnnotatable === 'function'
                && typeof window.annotorious?.plugin?.RSTagging === 'function'
                && document.querySelector('#previewimage')?.naturalWidth > 0
            JS);
        $page->click($toggle)->assertVisible($toggle . '.Enabled');
        $display->waitFor(['state' => 'visible']);
        $browser->waitForAjax();
    };
    $draw = static function (int $x) use ($page, $display, $drawing): void {
        // Press on the display canvas. Annotorious then raises its drawing canvas to receive the drag.
        $display->dragTo($drawing, [
            'steps' => 8,
            'sourcePosition' => ['x' => $x, 'y' => 20],
            'targetPosition' => ['x' => $x + 45, 'y' => 55],
        ]);
        $page->assertVisible('.annotorious-editor');
    };
    $text = '.annotorious-editor-text';
    $save = '.annotorious-editor-button-save';
    $selected = '#RSTagging-tags .RSTagging-tag[data-ref="' . $tag . '"]';
    $popup = '.annotorious-popup';
    $metadata = '#Metadata';
    $comment = 'Identify the figure beside the doorway';
    $browser->openAndWaitFor($view, $toggle);
    $enable();
    $draw(20);
    $page->select('#RSTagging-field-selector', (string) $field);
    $page->page()->locator($text)->type('Scot');
    $page->click($selected . '.suggested')->assertVisible($selected . ':not(.suggested)');
    $browser->click($save)->waitForAjax();
    expect(get_resource_nodes($resource, $field))->toEqualCanonicalizing([$other, $tag]);
    $annotations = getResourceAnnotations($resource);
    expect($annotations)->toHaveCount(1)
        ->and((int) $annotations[0]['resource_type_field'])->toBe($field)
        ->and((float) $annotations[0]['width'])->toBeGreaterThan(0)
        ->and((float) $annotations[0]['height'])->toBeGreaterThan(0);

    // The new rectangle defaults back to Comment after a field-bound annotation.
    $draw(110);
    $page->assertSelected('#RSTagging-field-selector', '0')->fill($text, $comment);
    $browser->click($save)->waitForAjax();
    $annotations = array_column(getResourceAnnotations($resource), null, 'resource_type_field');
    expect($annotations)->toHaveKeys([0, $field])
        ->and($annotations[0]['text'])->toBe($comment);

    $page->click($toggle)->assertNotPresent('.annotorious-annotationlayer')->assertVisible('#previewimagelink');
    $browser->openAndWaitFor($view, $toggle)->assertSeeIn($metadata, 'Scotland')->assertSeeIn($metadata, 'Wales');
    $comments_tab = '#Titles1 [panel="Comments"]';
    $browser->click($comments_tab)->waitForAjax();
    $page->assertSeeIn('#CommentsContainer .CommentBody', $comment);
    $enable();
    $display->hover(['position' => ['x' => 39, 'y' => 35]]);
    $page->assertSeeIn('#RSTagging-popup-tags', 'Scotland');
    $page->page()->locator($popup)->hover();
    $page->click('.annotorious-popup-button-edit');
    $page->click($selected . ':not(.suggested)')->assertVisible($selected . '.suggested');
    $browser->click($save)->waitForAjax();
    expect(get_resource_nodes($resource, $field))->toBe([$other])
        ->and(getAnnotationTags(getAnnotation($annotations[$field]['ref'])))->toBeEmpty();

    $display->hover(['position' => ['x' => 129, 'y' => 35]]);
    $page->assertSeeIn('.annotorious-popup-text', $comment);
    $page->page()->locator($popup)->hover();
    $browser->click('.annotorious-popup-button-delete')->waitForAjax();
    expect(getAnnotation($annotations[0]['ref']))->toBeEmpty()
        ->and(getResourceAnnotations($resource))->toHaveCount(1);
    $browser->openAndWaitFor($view, $toggle)->assertSeeIn($metadata, 'Wales')->assertDontSeeIn($metadata, 'Scotland');
    $browser->click($comments_tab)->waitForAjax();
    $page->assertVisible('#CommentsContainer')->assertDontSeeIn('#CommentsContainer', $comment);
});
