<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('enables message actions for one selection and selects or clears the entire inbox', function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $id = generateRandomTestID(12);
    $name = 'inbox' . $id;
    $user = $fixtures->user($name);
    expect(save_user($user, ['fullname' => 'Catalogue user', 'password' => $id, 'approved' => 1]))->toBeTrue();
    $checkboxes = [];
    foreach (['First', 'Second'] as $label) {
        $text = "{$label} message {$id}";
        message_add($user, $text);
        $message = (int) ps_value('SELECT ref AS value FROM message WHERE message = ?', ['s', $text], 0);
        expect($message)->toBeGreaterThan(0);
        $fixtures->onCleanup(static fn () => message_remove($message));
        $checkboxes[] = '#message-checkbox-' . $message;
    }
    $page = $this->loginAs($name, $id);
    (new BrowserPage($page))->openAndWaitFor($this->browserUrl('/pages/user/user_messages.php'), '#messages-select-all');
    $actions = ['#messages-delete-selected', '#messages-mark-selected-read', '#messages-mark-selected-unread'];
    foreach ($actions as $action) {
        $page->assertPresent($action . '.DisabledLink');
    }
    $page->click($checkboxes[0])->assertChecked($checkboxes[0])->assertNotChecked($checkboxes[1]);
    foreach ($actions as $action) {
        $page->assertPresent($action . ':not(.DisabledLink)');
    }
    $page->click('#messages-select-all')->assertChecked($checkboxes[0])->assertChecked($checkboxes[1])
        ->click('#messages-select-all')->assertNotChecked($checkboxes[0])->assertNotChecked($checkboxes[1]);
    foreach ($actions as $action) {
        $page->assertPresent($action . '.DisabledLink');
    }
});
