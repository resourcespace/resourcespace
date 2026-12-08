<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\EditPage;
use Montala\ResourceSpace\Tests\Support\Browser\UiElementSelector;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

beforeAll(fn() => setTestConfiguration(<<<'PHP'
    $upload_then_edit = false;
PHP));

afterAll(fn() => setTestConfiguration(''));

beforeEach(fn() => clear_resource_data(-1));

test('users can set metadata before uploading', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    (new EditPage($this->loginAsAdmin()->click(UiElementSelector::HeaderUploadButton->value)))
        ->waitForAjax()
        ->assertPathIs('/pages/edit.php')
        ->assertQueryStringHas('ref', '-1')
        ->assertQueryStringHas('collection_add', '');
});

test('changing the resource type displays the associated metadata fields', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    (new EditPage($this->loginAsAdmin()->click(UiElementSelector::HeaderUploadButton->value)))
        ->waitForAjax()
        ->selectResourceType('Video')
        ->assertSee('Video size')
        ->assertDontSee('Keywords - Landmark');
});

test('users can copy metadata from an existing resource when uploading', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource = create_resource(1, 0, 1);
    expect($resource)->toBeInt();

    $title = 'Test copy data from this resource';
    bypass_permissions(
        ['e0', 'ert1'],
        update_field(...),
        [$resource, $GLOBALS['view_title_field'], $title],
    );
    update_field($resource, 3, '181', nodevalues: true);
    update_field($resource, 73, '274', nodevalues: true);

    (new EditPage($this->loginAsAdmin()->click(UiElementSelector::HeaderUploadButton->value)))
        ->waitForAjax()
        ->fill('copyfrom', (string) $resource)
        ->click('Copy')
        ->waitForAjax()
        ->assertValue("input[name=field_{$GLOBALS['view_title_field']}]", $title)
        ->assertPresent('#nodeselected181')
        ->assertChecked('#nodes_274');
});

test('users cannot proceed when a required field is left blank', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    (new EditPage($this->loginAsAdmin()->click(UiElementSelector::HeaderUploadButton->value)))
        ->waitForAjax()
        ->click('Next')
        ->waitForAjax()
        ->assertPathIs('/pages/edit.php')
        ->assertSee('This is a required field');
});

test('users cannot proceed when multiple required fields are left blank', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $field = create_resource_type_field('Test required field');
    expect($field)->toBeInt();
    try {
        expect(save_resource_type_field(
            $field,
            get_resource_type_field_columns(),
            array_merge(get_resource_type_field($field), ['required' => 1, 'order_by' => 15]),
        ))->toBeTrue();

        (new EditPage($this->loginAsAdmin()->click(UiElementSelector::HeaderUploadButton->value)))
            ->waitForAjax()
            ->click('Next')
            ->waitForAjax()
            ->assertPathIs('/pages/edit.php')
            ->assertPresent(".Question.FieldSaveError:has(> label[for='field_{$field}'])")
            ->assertPresent(".Question.FieldSaveError:has(> label[for='field_{$GLOBALS['view_title_field']}'])")
            ->assertSee('This is a required field');
    } finally {
        delete_resource_type_field($field);
    }
});

test('uploaded resources can be added to an existing collection', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource_title = 'EditThenUpload - ' . generateRandomTestID(16);

    (new EditPage($this->loginAsAdmin()->click(UiElementSelector::HeaderUploadButton->value)))
        ->waitForAjax()
        ->fillTitle($resource_title)
        ->select('collection_add', 'Default Collection')
        ->click('Next')
        ->waitForAjax()
        ->addFileToUppy(testFixture('Images/image_1.jpg'))
        ->uploadSavedMetadata()
        ->click(UiElementSelector::CollectionBarToggleButton->value)
        ->click(UiElementSelector::CollectionBarShowThumbsButton->value)
        ->assertSeeIn('.collection-bar-resource-card-title', $resource_title);
});

test('uploaded resources can be added to a new named collection', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $test_id = generateRandomTestID(16);
    $collection_name = "Collection - {$test_id}";
    $resource_title = "EditThenUpload - {$test_id}";

    (new EditPage($this->loginAsAdmin()->click(UiElementSelector::HeaderUploadButton->value)))
        ->waitForAjax()
        ->selectResourceType('Photo')
        ->fillTitle($resource_title)
        ->select('collection_add', 'new')
        ->fill('entercolname', $collection_name)
        ->click('Next')
        ->waitForAjax()
        ->addFileToUppy(testFixture('Images/image_1.jpg'))
        ->uploadSavedMetadata()
        ->click(UiElementSelector::CollectionBarToggleButton->value)
        ->click(UiElementSelector::CollectionBarShowThumbsButton->value)
        ->assertSelectedOptions('.collection-bar-actions-section #collection', [$collection_name])
        ->assertSeeIn('.collection-bar-resource-card-title', $resource_title);
});

test('uploading without a collection records the Web Uploader in the resource log', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $resource_title = 'EditThenUpload - ' . generateRandomTestID(16);

    $fixtures = new IntegrationFixtures();
    $previous_configuration = getTestConfiguration();
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Upload defaults ' . $id, get_usergroup(3)['permissions']);
    $username = 'upload_defaults_' . $id;
    $user = $fixtures->user($username, $group);
    $password = 'Upload!' . $id;
    $note_name = 'uploadnote' . $id;
    $note = $fixtures->field('Upload note ' . $id, 1, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $note_name);
    $defaults = get_resource_type_field($GLOBALS['view_title_field'])['name'] . '=' . $resource_title
        . ';' . $note_name . '=Catalogue';
    $fixtures->onCleanup(static function () use ($fixtures, $user): void {
        foreach (ps_array('SELECT ref AS value FROM resource WHERE created_by = ? AND ref > 0', ['i', $user]) as $ref) {
            $fixtures->trackResource($ref);
        }
    });
    try {
        expect(save_usergroup($group, ['resource_defaults' => $defaults]))->toBeTrue();
        expect(save_user($user, ['fullname' => $username, 'approved' => 1, 'password' => $password]))->toBeTrue();
        setTestConfiguration(<<<'PHP'
            $upload_then_edit = false;
            $override_status_default = -1;
            $override_access_default = 1;
            $show_status_and_access_on_upload = true;
            PHP);
        $page = (new EditPage($this->loginAs($username, $password, visit($this->browserUrl('/login.php')))->click(UiElementSelector::HeaderUploadButton->value)))
            ->waitForAjax()
            ->assertValue("input[name=field_{$GLOBALS['view_title_field']}]", $resource_title)
            ->assertValue("input[name=field_{$note}]", 'Catalogue')
            ->assertSelected('#status', '-1')
            ->assertSelected('#access', '1')
            ->select('collection_add', 'false')
            ->click('Next')
            ->waitForAjax()
            ->addFileToUppy(testFixture('Images/image_1.jpg'))
            ->uploadSavedMetadata();

        $ref = $this->expectResourceIdByNodeName($resource_title);

        $data = get_resource_data($ref, false);
        expect((int) $data['archive'])->toBe(-1)->and((int) $data['access'])->toBe(RESOURCE_ACCESS_RESTRICTED)
            ->and(get_data_by_field($ref, $note))->toBe('Catalogue');
        expect(ps_array(
            'SELECT collection AS value FROM collection_resource WHERE resource = ?',
            ['i', $ref]
        ))->toBe([]);
        $page
            ->navigate($this->browserUrl("/pages/view.php?ref={$ref}"))
            ->waitForAjax()
            ->assertSee($resource_title)
            ->click('#view_log_link')
            ->waitForAjax()
            ->assertSee('Created from Web Uploader');
    } finally {
        $fixtures->cleanUp();
        setTestConfiguration($previous_configuration, false);
    }
});

test('embedded metadata is not imported when disabled for an upload', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource_title = 'EditThenUpload - ' . generateRandomTestID(16);

    // Upload a file
    $page = (new EditPage($this->loginAsAdmin()->click(UiElementSelector::HeaderUploadButton->value)))
        ->waitForAjax()
        ->fillTitle($resource_title)
        ->check('no_exif')
        ->select('collection_add', 'false')
        ->click('Next')
        ->waitForAjax()
        ->addFileToUppy(testFixture('Images/simple_with_embedded_metadata.jpg'))
        ->uploadSavedMetadata();

    $resource = $this->expectResourceIdByNodeName($resource_title);

    // Check embedded metadata is missing on the resource view page
    $page
        ->navigate($this->browserUrl("/pages/view.php?ref={$resource}"))
        ->waitForAjax()
        ->assertSee($resource_title)
        ->assertDontSee('Example image')
        ->assertDontSee('A description of the image');
});
