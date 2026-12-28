<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
    setTestConfiguration('');
});

it('keeps the slideshow crop tools in a row and reopens the same slide on reload', function (
    string $action,
    int $width,
    bool $dark
) use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/slideshow_functions.php';
    $fixtures = new IntegrationFixtures();
    setTestConfiguration('$user_pref_appearance = "device"; $cropper_enable_replace_slideshow = true;');
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    expect(copy(testFixture('Images/simple_with_embedded_metadata.jpg'), $original))->toBeTrue()
        ->and(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();

    $slide = set_slideshow(null, $ref);
    expect($slide)->toBeInt()->toBeGreaterThan(0);
    $fixtures->onCleanup(static fn () => delete_slideshow($slide));
    expect(copy($original, RESOURCESPACE_BASE_PATH . '/' . $GLOBALS['homeanim_folder'] . "/{$slide}.jpg"))->toBeTrue();

    $page = $this->loginAsAdmin(dark: $dark);
    $browser = new BrowserPage($page);
    $page->resize($width, 850);
    $browser->openAndWaitFor($this->browserUrl('/pages/admin/admin_manage_slideshow.php'), '#add_new_slideshow');
    if ($action === 'recrop') {
        $page->click("button[form=RecropSlideshowImage_{$slide}]");
    } else {
        $new = $action === 'add_new';
        $form = $new ? '#new_slideshow_form' : "#replace_slideshow_image_form_{$slide}";
        $page->click($new ? '#add_new_slideshow > button' : "button[aria-controls=replace_slideshow_image_form_$slide]");
        $page->type("{$form} input[name=ref]", (string) $ref)->click("{$form} button[type=submit]");
    }
    $browser->waitForAjax()->assertVisible('#sequence_input')->assertScript('cropper?.ready', true);
    $sequence = $page->value('#sequence_input');
    $tools = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('#imagetool-toolbar :is(a, button)'), tool => {
            const box = tool.getBoundingClientRect();
            return [box.top, box.width, box.height];
        })
        JS);
    expect(count($tools))->toBeGreaterThanOrEqual(4)
        ->and(array_unique(array_column($tools, 0)))->toHaveCount(1)
        ->and(min(array_column($tools, 1)))->toBeGreaterThanOrEqual(36)
        ->and(min(array_column($tools, 2)))->toBeGreaterThanOrEqual(36);

    $page->page()->reload();
    $page->assertVisible('#sequence_input')
        ->assertValue('#sequence_input', $sequence)
        ->assertValue('#imagetools_form input[name=ref]', (string) $ref)
        ->assertValue('#saveaction_slideshow', 'slideshow')
        ->assertScript('cropper?.ready', true)
        ->assertNoJavaScriptErrors();
})->with([
    'recrop on desktop' => ['recrop', 1366, false],
    'replace on phone' => ['replace', 375, true],
    'add on desktop' => ['add_new', 1024, true],
]);
