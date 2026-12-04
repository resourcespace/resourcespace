<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once dirname(__DIR__, 2) . '/inc/news_functions.php';
require_once dirname(__DIR__, 2) . '/hooks/home.php';

beforeAll(function (): void {
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
});

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['lang']);
    register_plugin_language('news');
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('lists a published headline on the Dashboard and reflects edits and deletion', function () use (&$fixtures): void {
    $title = 'News <update> ' . generateRandomTestID(14);
    $body = 'Original story';
    $date = '2099-03-01 00:00:00';
    $fixtures->plugin('news');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($fixtures->user('news_' . generateRandomTestID(12), 3));
    $edit = static function (string $ref, string $title, string $body) use ($server, $headers, $date): void {
        $path = '/plugins/news/pages/news_content_edit.php?ref=' . $ref;
        $page = $server->request($path, headers: $headers);
        expect($page['status'])->toBe(200);
        $fields = LocalTestServer::hiddenFields($page['body'], '//form[@id="mainform"]');
        expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $saved = $server->request($path, $fields + compact('title', 'body', 'date') + ['save' => 'yes'], $headers);
        expect($saved['status'])->toBe(302);
    };
    $edit('new', $title, $body);
    $found = get_news(findtext: $title);
    expect($found)->toHaveCount(1);
    $ref = $found[0]['ref'];
    $fixtures->onCleanup(static fn () => delete_news($ref));
    expect(get_news($ref))->toBe([['ref' => $ref, 'date' => $date, 'title' => $title, 'body' => $body]]);

    $render = static function () use ($server, $headers): string {
        $home = $server->request('/pages/home.php', headers: $headers);
        expect($home['status'])->toBe(200);
        return $home['body'];
    };
    $html = $render();
    expect($html)->toContain('id="NewsPanel"', 'news.php?ref=' . $ref, escape($title))
        ->not->toContain($title);

    $edited = $title . ' revised';
    $edit((string) $ref, $edited, 'Updated story');
    expect(get_news($ref)[0])->toMatchArray(['title' => $edited, 'body' => 'Updated story'])
        ->and($render())->toContain(escape($edited));

    $list = '/plugins/news/pages/news_edit.php';
    $page = $server->request($list, headers: $headers);
    $fields = LocalTestServer::hiddenFields($page['body'], '//form[@id="newsform"]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $deleted = $server->request($list, ['delete' => $ref] + $fields, $headers);
    expect($deleted['status'])->toBe(200);
    expect(get_news($ref))->toBeEmpty()
        ->and($render())->not->toContain('news.php?ref=' . $ref);
});
