<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures(['clip_service_url']);
    $fixtures->plugin('clip');
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('shows permitted CLIP actions below Resource details and stacks them on phones', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    require_once dirname(__DIR__, 2) . '/hooks/all.php';
    $id = generateRandomTestID(16);
    $group = $fixtures->group('CLIP readers ' . $id, 's,g,f*');
    $user = $fixtures->user('reader' . $id, $group);
    expect(save_user($user, ['fullname' => 'Reader', 'password' => $id, 'approved' => 1]))->toBeTrue();
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $url = $this->browserUrl("/pages/view.php?ref=$ref");
    $details = '#viewoverlay .info-global-detail';
    $search = $details . ' + .clip-smart-search';
    $links = '#viewoverlay a[href*="clipsimilar"], #viewoverlay a[href*="clipduplicate"]';
    $page = new BrowserPage($this->loginAs('reader' . $id, $id));
    $page->openAndWaitFor($url, $details)->assertNotPresent($search)->assertNotPresent($links);

    // Serve a local vector response so the real generator can index the fixture without a CLIP model.
    $directory = get_temp_dir(false, 'clip-view-' . $id);
    $fixtures->onCleanup(static fn () => rcRmdir($directory));
    $fixtures->onCleanup(static fn () => HookClipAllBeforedeleteresourcefromdb($ref));
    $GLOBALS['clip_service_url'] = convert_path_to_url($directory);
    expect(file_put_contents($directory . '/vector', json_encode(array_fill(0, 512, 0.5))))->toBeGreaterThan(0);
    expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, 'pre', true, 'jpg')))->toBeTrue();
    expect(clip_generate_vector($ref))->toBeTrue();

    $layout = <<<'JS'
        () => {
            const [similar, duplicate] = Array.from(
                document.querySelectorAll('#viewoverlay .clip-smart-search a'),
                link => link.getBoundingClientRect()
            );
            return similar.top === duplicate.top && similar.right <= duplicate.left ? 'row'
                : similar.bottom <= duplicate.top && similar.left === duplicate.left ? 'column' : 'overlap';
        }
        JS;
    $page->resize(1366, 844);
    $page->openAndWaitFor($url, $details)
        ->assertVisible($search)
        ->assertVisible($search . ' + .resource-metadata-section')
        ->assertCount($links, 2)
        ->assertSeeIn($search . " a[href$='search=%21clipsimilar$ref']", 'Visually similar images')
        ->assertSeeIn($search . " a[href$='search=%21clipduplicate$ref']", 'Duplicate images')
        ->assertScript($layout, 'row')
        ->resize(390, 844)->assertScript($layout, 'column')
        ->click('#viewoverlay #relations')->assertVisible('#viewoverlay .resource-related-resources')
        ->assertNotPresent($links)
        ->click('#viewoverlay #info')->assertVisible($search)->assertCount($links, 2);

    expect(save_usergroup($group, ['permissions' => 's,g,f*,clip-v']))->toBeTrue();
    $page->openAndWaitFor($url, $details)->assertNotPresent($search)->assertNotPresent($links);
    expect(save_usergroup($group, ['permissions' => 's,g,f*']))->toBeTrue();
    deactivate_plugin('clip');
    $page->openAndWaitFor($url, $details)->assertNotPresent($search)->assertNotPresent($links);
});
