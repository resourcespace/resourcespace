<?php

declare(strict_types=1);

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

it('enforces resource access on rating details', function () use (&$fixtures): void {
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
});
