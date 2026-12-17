<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

it('matches panorama controls and stereo notice to the resource metadata', function (
    string $sample,
    bool $dark
): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures(['plugins']);
    $config = getTestConfiguration();
    try {
        $fixtures->plugin('panoramic_viewer');
        $field = $fixtures->field('Panoramic format', 0, FIELD_TYPE_CHECK_BOX_LIST);
        $node = set_node(null, $field, 'Horizontal stereo', null, 10);
        expect(set_plugin_config('panoramic_viewer', [
            'panoramic_viewer_restypes' => [1, 3],
            'panoramic_viewer_autopan' => false,
            'panoramic_viewer_stereo_field' => $field,
            'panoramic_viewer_stereo_value' => 'Horizontal stereo',
            'panoramic_viewer_yaw_only_field' => $field,
            'panoramic_viewer_yaw_only_value' => 'Horizontal stereo',
        ]))->toBeTrue();

        $extension = pathinfo($sample, PATHINFO_EXTENSION);
        $ref = $fixtures->resource($extension === 'jpg' ? 1 : 3, 0, file_extension: $extension);
        $original = get_resource_path($ref, true, '', true, $extension);
        expect(copy(dirname(__DIR__, 2) . '/samples/' . $sample, $original))->toBeTrue();
        setTestConfiguration('$user_pref_appearance = "device";');
        $login = visit($this->browserUrl('/login.php'));
        $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login);
        $browser = new BrowserPage($page);
        $preview = $this->browserUrl("/pages/preview.php?ref={$ref}");
        $viewer = "document.querySelector('.panoramic-viewer').photoSphereViewer";
        $browser->openAndWaitFor($preview, '.panoramic-viewer canvas');
        $page->assertScript("{$viewer}.state.ready")
            ->assertScript("document.querySelectorAll('.psv-move-button').length", 4)
            ->assertMissing('.panoramic-viewer-wrapper > [role=status]');

        add_resource_nodes($ref, [$node]);
        $browser->openAndWaitFor($preview, '.panoramic-viewer-wrapper > [role=status]');
        $page->assertScript("{$viewer}?.state.ready")
            ->assertScript("document.querySelectorAll('.psv-move-button').length", 2)
            ->assertScript("['moveLeft', 'moveRight'].every(id => {$viewer}.navbar.getButton(id)?.isVisible())");
        $page->script("{$viewer}.rotate({yaw: 1, pitch: 0.6})");
        $page->assertScript("{$viewer}.getPosition().pitch", 0);
        $left = $page->page()->locator('.psv-move-button')->first();
        $left->hover();
        $left->focus();
        $left->press('Enter');
        $page->assertScript("{$viewer}.getPosition().yaw !== 1");

        foreach ([390, 1280] as $width) {
            $page->page()->setViewportSize($width, 844);
            if ($width === 1280) {
                $browser->openAndWaitFor($this->browserUrl("/pages/view.php?ref={$ref}"), '#CentralSpace');
                $page->page()->evaluate('url => ModalLoad(url, false, true)', $preview);
                $page->assertVisible('#modal .panoramic-viewer canvas')
                    ->assertScript("{$viewer}?.state.ready")
                    ->assertScript("document.querySelectorAll('#modal .psv-move-button').length", 2);
            }
            $page->assertScript(<<<'JS'
                () => {
                    const notice = document.querySelector('.panoramic-viewer-wrapper > [role=status]');
                    const style = getComputedStyle(notice);
                    return parseFloat(style.paddingLeft) > 0 && parseFloat(style.paddingRight) > 0
                        && notice.getBoundingClientRect().right <= window.innerWidth;
                }
                JS);
        }
        $page->script("() => { window.previousPanorama = {$viewer}; ModalClose(); }");
        $page->assertScript('window.previousPanorama.children.length', 0);
        $page->assertNoJavaScriptErrors();
    } finally {
        $fixtures->cleanUp();
        setTestConfiguration($config, false);
    }
})->with([
    'image' => ['venice-sunset.jpg', false],
    'video' => ['ess-na-crub-waterfall.mp4', true],
]);
