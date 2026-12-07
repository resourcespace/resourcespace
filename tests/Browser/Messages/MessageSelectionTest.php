<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('enables message actions for one selection and selects or clears the entire inbox', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $id = generateRandomTestID(12);
    $name = 'inbox' . $id;
    $user = $fixtures->user($name);
    expect(save_user($user, ['fullname' => 'Catalogue user', 'password' => $id, 'approved' => 1]))->toBeTrue();
    $checkboxes = [];
    foreach (['First', 'Second', 'Third'] as $label) {
        $text = "{$label} message {$id}";
        message_add($user, $text);
        $message = (int) ps_value('SELECT ref AS value FROM message WHERE message = ?', ['s', $text], 0);
        expect($message)->toBeGreaterThan(0);
        $fixtures->onCleanup(static fn () => message_remove($message));
        $recipient_ref = (int) ps_value(
            'SELECT ref AS value FROM user_message WHERE message = ? AND user = ?',
            ['i', $message, 'i', $user],
            0
        );
        expect($recipient_ref)->toBeGreaterThan(0);
        $checkboxes[] = '#message-checkbox-' . $recipient_ref;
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

    foreach ([$checkboxes[0], '#messages-select-all'] as $selection) {
        $selected = $selection === '#messages-select-all' ? array_slice($checkboxes, 1) : [$checkboxes[0]];
        foreach (['read' => '.icon-mail-open', 'unread' => '.icon-mail'] as $state => $icon) {
            $page->click($selection)->click("#messages-mark-selected-{$state} i");
            foreach ($selected as $checkbox) {
                $page->assertVisible("tr:has({$checkbox}) td > {$icon}");
            }
            $page->assertNotChecked($selected[0]);
        }
        $page->click($selection)->click('#messages-delete-selected');
        foreach ($selected as $checkbox) {
            $page->assertMissing($checkbox);
        }
        if ($selection === $checkboxes[0]) {
            foreach (array_slice($checkboxes, 1) as $remaining) {
                $page->assertVisible("tr:has({$remaining}) td > .icon-mail");
            }
        }
    }
});

it('sends a new message and delivers a reply from the inbox', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $id = generateRandomTestID(16);
    $username = 'conversation' . $id;
    $recipient = $fixtures->user($username);
    expect(save_user($recipient, ['fullname' => $username, 'password' => $id, 'approved' => 1]))->toBeTrue();
    $original = 'Inbox conversation ' . $id;
    $reply = 'Inbox reply ' . $id;
    $fixtures->onCleanup(static function () use ($original, $reply, $recipient): void {
        $messages = ps_array(
            'SELECT ref AS value FROM message WHERE owner = ? AND message IN (?, ?)',
            ['i', $recipient, 's', $original, 's', $reply]
        );
        foreach ($messages as $message) {
            message_remove($message);
        }
    });

    $browser = new BrowserPage($this->loginAs($username, $id));
    $inbox = $this->browserUrl('/pages/user/user_messages.php');
    $new_message = '.VerticalNav a[href$="/pages/user/user_message.php"]';
    $browser->openAndWaitFor($inbox, $new_message)->click($new_message)
        ->fill('#message_autocomplete', $username)->click(".userselect .ui-menu-item:has-text('{$username}')")
        ->fill('#messagetext', $original)->click('input[name=send]')
        ->assertSeeIn('#message_conversation', $original);
    $original_row = "tr:has-text('{$original}')";
    $browser->openAndWaitFor($inbox, $original_row)
        ->click($original_row . " a[href$='user_message.php?msgto={$recipient}']")
        ->assertSeeIn('#message_conversation', $original)
        ->fill('#messagetext', $reply)->click('input[name=send]')
        ->assertSeeIn('#message_conversation', $reply);
    $browser->openAndWaitFor($inbox, "tr:has-text('{$reply}') .icon-mail");
    $reply_type = (int) ps_value(
        'SELECT type AS value FROM message WHERE message = ? AND owner = ?',
        ['s', $reply, 'i', $recipient],
        0
    );
    expect($reply_type & MESSAGE_ENUM_NOTIFICATION_TYPE_SCREEN)->toBe(MESSAGE_ENUM_NOTIFICATION_TYPE_SCREEN);
});
