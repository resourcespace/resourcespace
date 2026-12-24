<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures(['user_rating_only_once']);
    $configuration = getTestConfiguration();
    $fixtures->onCleanup(static fn () => setTestConfiguration($configuration, false));
    setTestConfiguration(<<<'PHP'
        $user_rating = true;
        $user_rating_only_once = true;
        $user_rating_stats = true;
        $open_access_for_contributor = false;
        PHP);
    $GLOBALS['user_rating_only_once'] = true;
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('rates the parent after attached metadata and before Location', function (bool $dark) use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $ref = $fixtures->resource(1, 0);
    $attachment = $fixtures->resource(1, 0);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM user_rating WHERE ref = ?', ['i', $ref]));
    $push = ps_value('SELECT push_metadata AS value FROM resource_type WHERE ref = 1', [], 0);
    $fixtures->onCleanup(static fn () => save_resource_type(1, ['push_metadata' => $push]));
    save_resource_type(1, ['push_metadata' => 1]);
    expect(update_related_resource($ref, $attachment))->toBeTrue();
    setTestConfiguration('$user_pref_appearance = "device"; $disable_geocoding = false;');
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login->inLightMode());
    $url = $this->browserUrl("/pages/view.php?ref=$ref");
    $stars = '.resource-rating-stars button';
    $remove = '.resource-view-rating button[value="0"]';
    $page->resize($dark ? 390 : 1366, 850)->navigate($url)
        ->assertPresent('.resource-attached-resources + .resource-view-rating + .resource-view-location')
        ->assertCount($stars, 5)->assertPresent($remove . '[hidden]')
        ->assertSeeIn('#RatingCount a', '0 ' . $GLOBALS['lang']['ratings'])
        ->click($stars . '[value="4"]')
        ->assertSeeIn('.resource-view-rating [role=status]', $GLOBALS['lang']['ratingthankyou'])
        ->assertSeeIn('#RatingCount a', '1 ' . $GLOBALS['lang']['rating_lowercase'])
        ->assertCount($stars . '.rated', 4)->assertVisible($remove);
    expect((int) get_resource_data($ref, false)['user_rating'])->toBe(4)
        ->and((int) get_resource_data($attachment, false)['user_rating_count'])->toBe(0);

    $page->page()->locator($stars . '[value="2"]')->press('Enter');
    $page->assertPresent($stars . '[value="2"][aria-pressed=true]')->assertCount($stars . '.rated', 2)
        ->navigate($url)->assertVisible($remove)->click($remove)
        ->assertSeeIn('.resource-view-rating [role=status]', $GLOBALS['lang']['ratingremoved'])
        ->assertPresent($remove . '[hidden]')->assertSeeIn('#RatingCount', '0 ' . $GLOBALS['lang']['ratings']);
    expect((int) get_resource_data($ref, false)['user_rating_count'])->toBe(0);
})->with(['light' => false, 'dark' => true]);

it('honours the rating settings and hides ratings from external viewers', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $ref = $fixtures->resource(1, 0);
    $key = generate_resource_access_key($ref, $GLOBALS['userref'], RESOURCE_ACCESS_FULL, '', 'URL');
    $fixtures->onCleanup(static fn () => delete_resource_access_key($ref, $key));
    setTestConfiguration('unset($anonymous_login); $disable_geocoding = true;');
    visit($this->browserUrl("/?r=$ref&k=$key"))->assertVisible('.resource-metadata-section')
        ->assertNotPresent('.resource-view-rating');

    $page = $this->loginAsAdmin();
    $url = $this->browserUrl("/pages/view.php?ref=$ref");
    setTestConfiguration('$user_rating_only_once = false;');
    $page->navigate($url)->assertVisible('.resource-view-rating')->assertNotPresent('.resource-view-location')
        ->assertNotPresent('#RatingCount a')->assertNotPresent('.resource-view-rating button[value="0"]')
        ->click('.resource-rating-stars button[value="3"]')->assertSeeIn('#RatingCount', '1 ');
    setTestConfiguration('$user_rating = false;');
    $page->navigate($url)->assertVisible('.resource-metadata-section')->assertNotPresent('.resource-view-rating');
});

it('enforces resource access on rating details', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $suffix = generateRandomTestID(12);
    $group = $fixtures->group('Rating readers ' . $suffix, 's,g,f*');
    $username = 'ratingreader' . $suffix;
    $password = 'Reader!' . $suffix;
    $reader = $fixtures->user($username, $group);
    expect(save_user($reader, [
        'fullname' => 'Rating Reader ' . $suffix,
        'password' => $password,
        'approved' => 1,
    ]))->toBeTrue();

    $rater_username = 'rater' . $suffix;
    $rater_name = 'Test Rater ' . $suffix;
    $rater = $fixtures->user($rater_username, $group);
    expect(save_user($rater, ['fullname' => $rater_name]))->toBeTrue();
    $rater_label = $rater_name . ' (' . $rater_username . ')';

    $confidential = $fixtures->resource(1, 0);
    $restricted = $fixtures->resource(1, 0);
    expect(put_resource_data($confidential, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue()
        ->and(put_resource_data($restricted, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
    foreach ([$confidential, $restricted] as $ref) {
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM user_rating WHERE ref = ?', ['i', $ref]));
        user_rating_save($rater, $ref, 4);
    }

    $rating_link = '#RatingCount a';
    $rating_row = '#CentralSpace .InfoTable tr:has(.RatingStars)';
    $check_rating = function (BrowserPage $browser, int $ref) use (
        $rating_link,
        $rating_row,
        $rater_label,
    ): void {
        $browser->openAndWaitFor($this->browserUrl('/pages/view.php?ref=' . $ref), $rating_link)
            ->click($rating_link)->waitForAjax()
            ->assertPathIs('/pages/user_ratings.php')
            ->assertSeeIn($rating_row, $rater_label)
            ->assertCount($rating_row . ' .IconUserRatingStar', 4);
    };

    $check_rating(new BrowserPage($this->loginAsAdmin()), $confidential);

    $reader_page = $this->loginAs($username, $password);
    $missing = 2147483647;
    expect(get_resource_data($missing, false))->toBeFalse();
    $response = <<<'JS'
        async url => {
            const response = await fetch(url);
            return {status: response.status, body: await response.text()};
        }
        JS;
    $denied = $reader_page->page()->evaluate($response, '/pages/user_ratings.php?ref=' . $confidential);
    $not_found = $reader_page->page()->evaluate($response, '/pages/user_ratings.php?ref=' . $missing);
    expect($denied)->toBe($not_found)
        ->and($denied['status'])->toBe(404)
        ->and($denied['body'])->toBe(escape($GLOBALS['lang']['resourcenotfound']));

    $check_rating(new BrowserPage($reader_page), $restricted);

    setTestConfiguration('$CSRF_enabled = true;');
    $reader_page->navigate($this->browserUrl("/pages/view.php?ref=$restricted"))
        ->assertVisible('.resource-view-rating form');
    $statuses = $reader_page->page()->evaluate(<<<'JS'
        async ([confidential, restricted, rater, token]) => {
            const form = document.querySelector('.resource-view-rating form');
            const statuses = [(await fetch(form.action)).status];
            for (const [ref, rating, csrf] of [
                [confidential, '5', true], [restricted, '6', true], [restricted, '1.5', true],
                [restricted, '3', false], [restricted, '3', 'invalid'], [restricted, '2', true]
            ]) {
                const body = new URLSearchParams(new FormData(form));
                body.set('ref', ref);
                body.set('rating', rating);
                body.set('userref', rater);
                if (!csrf) body.delete(token);
                if (csrf === 'invalid') body.set(token, 'invalid');
                statuses.push((await fetch(form.action, {method: 'POST', body})).status);
            }
            return statuses;
        }
        JS, [$confidential, $restricted, $rater, $GLOBALS['CSRF_token_identifier']]);
    expect($statuses)->toBe([405, 403, 403, 403, 400, 400, 200])
        ->and((int) get_resource_data($confidential, false)['user_rating_total'])->toBe(4)
        ->and((int) get_resource_data($restricted, false)['user_rating_total'])->toBe(6);
});
