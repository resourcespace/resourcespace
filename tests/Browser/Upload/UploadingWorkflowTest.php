<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\EditPage;

beforeAll(function () {
    setTestConfiguration('$upload_then_edit = true;');

    $GLOBALS['shared_test_id'] = generateRandomTestID(16);
});

afterAll(function () {
    setTestConfiguration('');

    unset($GLOBALS['shared_test_id']);
});

test('general users can upload resources via Contributions and submit them for review', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $test_id = $GLOBALS['shared_test_id'];
    $username = "test-{$test_id}";
    $gen_user = new_user($username, 2);

    expect($gen_user)->toBeInt();
    expect(bypass_permissions(
        ['t', 'u'],
        save_user(...),
        [$gen_user, ['fullname' => "Test {$test_id}", 'password' => $test_id]]
    ))->toBeTrue();

    $resource_title = "UploadWorkflow - {$test_id}";

    (new EditPage($this->loginAs($username, $test_id)))
        ->click('Contributions')
        ->click('Upload resources')
        ->waitForAjax()
        ->addFileToUppy(testFixture('Images/image_1.jpg'))
        ->uploadAndWaitFor("#CentralSpace #mainform input[name='field_{$GLOBALS['view_title_field']}']")
        ->fillTitle($resource_title)
        ->refineMetadataSaveAndNext()
        ->waitForAjax()
        ->assertSeeIn('.ui-dialog-title', 'Submit for review')
        ->click('.ui-dialog[aria-describedby="modal_dialog"] .ui-dialog-buttonpane button:text-is("Submit for review")')
        ->waitForAjax()
        ->assertPathIs('/pages/search.php')
        ->assertPresent(
            ".resource-card:has(.resource-card-title[title='{$resource_title}'])"
            . ":has(.resource-card-status.pending span:text-is('Pending review'))",
        );
});

test('admins can review pending resources and change their status using the Edit page and workflow actions', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $test_id = $GLOBALS['shared_test_id'];
    $resource_title = "UploadWorkflow - {$test_id}";
    $resource = $this->expectResourceIdByNodeName($resource_title);
    $edit_action_selector = "#CentralSpace_resource_actions tr:has(td:nth-child(3) a[href*='ref={$resource}&']) a[title='Edit']";
    $badge = '#viewoverlay .single-resource-header-card-status';
    $workflow = '#viewoverlay .resource-workflow';
    $archive = 'input[name="workflowaction"][data-workflow-label="Archive"]';
    $submit = $workflow . ' button[data-workflow-submit]';

    (new EditPage($this->loginAsAdmin()))
        ->click('a.get-menu-content[title="My account"]')
        ->click('#user_actions_link')
        ->waitForAjax()
        ->assertPresent($edit_action_selector)
        ->click($edit_action_selector)
        ->waitForAjax()
        ->select('status', 'Active')
        ->waitForAjax()
        ->openAndWaitFor($this->browserUrl("/pages/view.php?ref={$resource}"), $badge . '[data-archive-state="0"]')
        ->assertSeeIn($badge, 'Active')
        ->click('#viewoverlay a.tab#workflow')
        ->waitForAjax()
        ->assertVisible($workflow)
        ->assertNotPresent($workflow . ' input[name="workflowaction"]:checked')
        ->assertDisabled($submit)
        ->assertSeeIn("{$workflow} label:has({$archive}) .resource-workflow-description", 'Archived')
        ->resize(1366, 768)
        ->assertScript(<<<'JS'
            document.querySelector('.single-resource-preview').getBoundingClientRect().right ===
                document.querySelector('.single-resource-content').getBoundingClientRect().left
            JS)
        ->resize(768, 1024)
        ->assertScript(<<<'JS'
            document.querySelector('.preview-image-toolbar').getBoundingClientRect().top >=
                document.querySelector('.preview-image-container > img').getBoundingClientRect().bottom &&
            document.querySelector('.single-resource-content').getBoundingClientRect().top >=
                document.querySelector('.single-resource-preview').getBoundingClientRect().bottom
            JS)
        ->resize(390, 844)
        ->assertScript(<<<'JS'
            document.querySelector('[data-workflow-submit]').offsetWidth ===
                document.querySelector('.resource-workflow').clientWidth
            JS)
        ->click("{$workflow} label:has({$archive})")
        ->assertChecked("{$workflow} {$archive}")
        ->assertEnabled($submit)
        ->click($submit)
        ->waitForAjax()
        ->assertVisible($badge . '[data-archive-state="2"]')
        ->assertSeeIn($badge, 'Archived');
    expect((int) get_resource_data($resource, false)['archive'])->toBe(2);
});
