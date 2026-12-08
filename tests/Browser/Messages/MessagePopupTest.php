<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

test('the header message popup opens the original message and marks it read', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $admin = (int) $GLOBALS['userref'];
    $id = generateRandomTestID(16);
    $username = 'reader' . $id;
    $reader = $fixtures->user($username);
    expect(save_user($reader, ['fullname' => 'Popup reader', 'approved' => 1, 'password' => $id]))->toBeTrue();
    $text = 'Popup message ' . $id;
    message_add(
        $reader,
        $text,
        $this->browserUrl('/pages/home.php'),
        $admin,
        MESSAGE_ENUM_NOTIFICATION_TYPE_USER_MESSAGE
    );
    $message = (int) ps_value('SELECT ref AS value FROM message WHERE message = ?', ['s', $text], 0);
    expect($message)->toBeGreaterThan(0);
    $fixtures->onCleanup(static fn () => message_remove($message));

    $page = $this->loginAs($username, $id);
    $browser = $page->page();
    $browser->locator('#header-container a[href*="/pages/user/user_messages_quick.php"]')
        ->click(['noWaitAfter' => true]);
    $item = "#message-list #message{$message}";
    $browser->locator($item)->waitFor(['state' => 'visible', 'timeout' => 15_000]);
    $page->assertSeeIn($item, $text)
        ->assertPresent('#messages-list h1 a[href$="/pages/user/user_messages.php"]')
        ->assertVisible('#message-list > .message-viewall:last-child #viewall-link');

    $browser->locator($item)->click(['noWaitAfter' => true]);
    $browser->locator('#message-detail .message-full-text')->waitFor(['state' => 'visible']);
    $page->assertSeeIn('#message-detail .message-full-text', $text)
        ->assertVisible('#message-detail .message_link[href$="/pages/home.php"]')
        ->assertVisible("#reply-link[href$='/pages/user/user_message.php?msgto={$admin}']");

    $browser->locator('#message-detail h2 a')->click(['noWaitAfter' => true]);
    $browser->locator($item)->waitFor(['state' => 'visible']);
    $page->assertVisible($item . ':not(.unread)');
    expect((int) ps_value(
        'SELECT seen AS value FROM user_message WHERE message = ? AND user = ?',
        ['i', $message, 'i', $reader],
        0
    ))->toBe(1);

    $page->click('#messages-list h1 a')->assertVisible('#messages-select-all')
        ->assertPathIs('/pages/user/user_messages.php')
        ->assertSeeIn('#CentralSpace', $text);
});

it('shows the sender profile image, user icon and system icon in the message popup', function () use (
    &$fixtures
): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Profile image processing requires ImageMagick.');
    }
    $suffix = generateRandomTestID(16);
    $username = 'popup' . $suffix;
    $recipient = $fixtures->user($username);
    $account = ['fullname' => 'Popup recipient', 'approved' => 1, 'password' => $suffix];
    expect(save_user($recipient, $account))->toBeTrue();
    $sender = $fixtures->user('avatar' . $suffix);
    $directory = get_temp_dir(false, 'avatar' . $suffix);
    $fixtures->onCleanup(static fn () => rcRmdir($directory));
    $upload = $directory . '/avatar.jpg';
    expect(copy(testFixture('Images/image_1.jpg'), $upload))->toBeTrue();
    $fixtures->onCleanup(static fn () => delete_profile_image($sender));
    expect(set_user_profile($sender, '', $upload))->toBeTrue();
    $avatar = basename(get_profile_image($sender));
    expect($avatar)->not->toBeEmpty();

    $selectors = [];
    foreach (['avatar' => $sender, 'user' => $recipient, 'system' => 0] as $kind => $owner) {
        $GLOBALS['userref'] = $owner ?: $recipient;
        $text = $kind . ' message ' . $suffix;
        if ($kind === 'system') {
            message_add($recipient, $text);
        } else {
            message_add($recipient, $text, '', $owner, MESSAGE_ENUM_NOTIFICATION_TYPE_USER_MESSAGE);
        }
        $ref = (int) ps_value('SELECT ref AS value FROM message WHERE message = ?', ['s', $text], 0);
        expect($ref)->toBeGreaterThan(0);
        $fixtures->onCleanup(static fn () => message_remove($ref));
        $selectors[$kind] = "#message-list #message{$ref} .message-icon";
    }
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();

    $page = $this->loginAs($username, $suffix);
    $page->click('#header-container a[href*="/pages/user/user_messages_quick.php"]')
        ->assertVisible($selectors['user'] . ' .icon-user-round')
        ->assertVisible($selectors['system'] . ' .icon-settings')
        ->assertVisible($selectors['avatar'] . ' img[src$="/' . $avatar . '"]');
    $width = $page->page()->evaluate(<<<'JS'
        async selector => {
            const image = document.querySelector(selector);
            await image.decode();
            return image.naturalWidth;
        }
        JS, $selectors['avatar'] . ' img');
    expect($width)->toBeGreaterThan(0);
});
