<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $fixtures->plugin('autoassign_mrequests');
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
});

afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('saves several recipients and can replace them with a group', function (int $width) use (&$fixtures): void {
    $suffix = generateRandomTestID(8);
    $group = $fixtures->group('Requests ' . $suffix, 's,R,Rb');
    $first = $fixtures->user('first' . $suffix, $group);
    $second = $fixtures->user('second' . $suffix, $group);
    foreach ([$first, $second] as $user) {
        expect(save_user($user, ['fullname' => 'Request manager ' . $user, 'approved' => 1]))->toBeTrue();
    }
    $value = 'Reviews ' . $suffix;
    $field = $fixtures->field('Department ' . $suffix);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM assign_request_map WHERE field_value = ?', ['s', $value]));

    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($width < 600 ? $login->inDarkMode() : $login);
    $page->page()->setViewportSize($width, 900);
    $browser = new BrowserPage($page);
    $recipients = 'select[name="recipients[]"]';
    $new = $recipients . '[form="form1"]';
    $browser->openAndWaitFor($this->browserUrl('/plugins/autoassign_mrequests/pages/setup.php'), $new);
    $page->assertScript('document.documentElement.scrollWidth <= innerWidth + 1');
    expect($page->page()->evaluate(<<<'JS'
        selector => {
            const picker = document.querySelector(selector);
            return picker.clientHeight >= 64 && getComputedStyle(picker).backgroundImage === 'none';
        }
        JS, $new))->toBeTrue();
    $page->page()->locator($new)->selectOption(['u' . $first, 'u' . $second]);
    $dom = $page->page();
    expect($dom->locator('select[name="field_new"] option[value="' . $field . '"]')->count())->toBe(1);
    $dom->locator('select[name="field_new"]')->selectOption((string) $field);
    $dom->locator('input[name="field_value_new"]')->fill($value);
    $dom->locator('button[name="add_new"]')->click(['noWaitAfter' => true]);
    $row = 'tr:has([name="field_value_row"][value="' . $value . '"])';
    $edit = $row . ' ' . $recipients;
    $page->assertVisible($edit);
    $saved = static fn () => ps_query(
        'SELECT user_group_id, user_ids FROM assign_request_map WHERE field_value = ?',
        ['s', $value]
    )[0] ?? [];
    expect(json_decode($saved()['user_ids'], true))->toBe([$first, $second]);

    $page->page()->locator($edit)->selectOption('g' . $group);
    $dom->locator($row . ' [data-plugin-setup-form]:text-is("Saved")')
        ->waitFor(['state' => 'visible', 'timeout' => 10_000]);
    expect($saved())->toMatchArray(['user_group_id' => $group, 'user_ids' => '[]']);
})->with(['desktop light' => 1280, 'mobile dark' => 390]);
