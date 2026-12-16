<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $previous = getTestConfiguration();
    $fixtures->onCleanup(static fn () => setTestConfiguration($previous, false));
    setTestConfiguration('$view_panels = false; $comments_resource_enable = true; $enable_remote_apis = false;');
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('selects a suggested comment recipient and delivers the linked resource notification', function () use (&$fixtures): void {
    $prefix = 'mention' . strtr(generateRandomTestID(12), '0123456789', 'klmnopqrst');
    $username = $prefix . 'writer';
    $recipient = $fixtures->user($username);
    $other = $fixtures->user($prefix . 'reader');
    $resource = $fixtures->resource(1, 0);
    $fixtures->onCleanup(static function () use ($resource, $recipient, $other): void {
        ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $resource]);
        foreach ([$recipient, $other] as $user) {
            foreach (ps_array('SELECT message AS value FROM user_message WHERE user = ?', ['i', $user]) as $message) {
                message_remove($message);
            }
        }
    });
    foreach ([$recipient => $username, $other => $prefix . 'reader'] as $user => $name) {
        expect(save_user($user, ['fullname' => $name, 'approved' => 1]))->toBeTrue();
    }

    $login = visit($this->browserUrl('/login.php'));
    $browser = new BrowserPage($this->loginAsAdmin($login));
    $input = '#comment_form_body';
    $browser->openAndWaitFor($this->browserUrl('/pages/view.php?ref=' . $resource), $input);
    $browser->fill($input, 'Please review @' . $prefix);
    $browser->getPage()->page()->locator($input)->press('w');
    $hint = '#comment_form a.TaggingHint:text-is("' . $username . '")';
    $browser->click($hint)->assertValue($input, 'Please review @' . $username . ' ')
        ->assertNotPresent('#comment_form .TaggingHint')
        ->click('#comment_form .CommentFormSubmit');
    $profile = '#comments_container .CommentBody a:text-is("@' . $username . '")';
    $browser->assertAttributeContains($profile, 'href', 'username=' . $username);
    foreach ([$recipient => 1, $other => 0] as $user => $expected) {
        $messages = [];
        message_get($messages, $user);
        $matching = array_filter($messages, static fn (array $message): bool =>
            str_contains($message['message'], '@' . $username)
            && parse_url($message['url'], PHP_URL_QUERY) === 'r=' . $resource);
        expect($matching)->toHaveCount($expected);
    }
});

it('shows a stored username as text in comment mention suggestions', function () use (&$fixtures): void {
    $prefix = 'mh' . strtr(generateRandomTestID(6), '0123456789', 'klmnopqrst');
    $username = $prefix . 'w<svg id=rsHint onload=window.rsHint=1>';
    $recipient = $fixtures->user($username);
    expect(save_user($recipient, ['fullname' => $prefix . ' writer', 'approved' => 1]))->toBeTrue();
    $resource = $fixtures->resource(1, 0);

    $login = visit($this->browserUrl('/login.php'));
    $browser = new BrowserPage($this->loginAsAdmin($login));
    $input = '#comment_form_body';
    $browser->openAndWaitFor($this->browserUrl('/pages/view.php?ref=' . $resource), $input);
    $browser->fill($input, 'Please review @' . $prefix);
    $browser->getPage()->page()->locator($input)->press('w');
    $hint = $browser->getPage()->page()->locator('#comment_form a.TaggingHint');
    $hint->waitFor(['state' => 'visible']);
    $browser->getPage()->assertScript("document.querySelectorAll('#rsHint').length", 0)
        ->assertScript('window.rsHint === undefined', true);
    expect($hint->textContent())->toBe($username);
});
