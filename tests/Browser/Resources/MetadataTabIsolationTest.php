<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

test('changing a metadata tab in the resource modal preserves the background resource tab', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/tab_functions.php';
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $original = getTestConfiguration();
    try {
        setTestConfiguration('$resource_view_modal = true; $thumbs_default = "show";');
        $user = (int) $GLOBALS['userref'];
        $previous = (int) get_user($user)['current_collection'];
        $suffix = generateRandomTestID(12);
        $collection = $fixtures->collection($user, 'Tab comparison ' . $suffix);
        $fixtures->onCleanup(static fn () => set_user_collection($user, $previous));
        $ref = $fixtures->resource(1, 0);
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        $tab_column = ['tab' => get_resource_type_field_columns()['tab']];
        foreach (['Catalogue', 'Rights'] as $label) {
            $tab = create_tab(['name' => $label . ' ' . $suffix]);
            expect($tab)->toBeInt()->toBeGreaterThan(0);
            $fixtures->onCleanup(static fn () => delete_tabs([$tab]));
            $field = $fixtures->field($label . ' reference ' . $suffix, 1, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
            expect(save_resource_type_field($field, $tab_column, ['tab' => $tab]))->toBeTrue()
                ->and(update_field($ref, $field, $label . ' value ' . $suffix))->toBeTrue();
        }

        $page = $this->loginAsAdmin();
        $browser = new BrowserPage($page);
        $browser->waitForAjax();
        set_user_collection($user, $collection);
        $background = '#CentralSpace';
        $modal = '#modal';
        $tab = static fn (string $scope, string $name): string =>
            $scope . ' .Tab a:text-is("' . $name . ' ' . $suffix . '")';
        $value = static fn (string $scope, string $name): string =>
            $scope . ' .TabbedPanel p:text-is("' . $name . ' value ' . $suffix . '")';
        $browser->openAndWaitFor($this->browserUrl('/pages/view.php?ref=' . $ref), $tab($background, 'Catalogue'));
        $page->click($tab($background, 'Catalogue'))->assertVisible($value($background, 'Catalogue'));
        $page->click("#CollectionDiv #ResourceShell{$ref} .collection-bar-resource-card-link");
        $page->click($tab($modal, 'Rights'))->assertVisible($value($modal, 'Rights'))
            ->assertMissing($value($modal, 'Catalogue'))->assertVisible($value($background, 'Catalogue'))
            ->assertMissing($value($background, 'Rights'));
        $page->click($tab($modal, 'Catalogue'))->assertVisible($value($modal, 'Catalogue'))
            ->assertMissing($value($modal, 'Rights'));
        $page->page()->locator('#modal .closeLink:visible')->first()->click();
        $page->assertMissing($value($modal, 'Catalogue'))->assertVisible($value($background, 'Catalogue'));
        $page->click($tab($background, 'Rights'))->assertVisible($value($background, 'Rights'))
            ->assertMissing($value($background, 'Catalogue'));
    } finally {
        setTestConfiguration($original, false);
        $fixtures->cleanUp();
    }
});
