<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

require_once dirname(__DIR__, 2) . '/include/adobe_link_functions.php';

it('keeps Adobe download keys out of the upload endpoint', function (): void {
    $fixtures = new IntegrationFixtures(['user_select_sql', 'ref', 'session_hash', 'usercredentialsprovided']);
    $original_get = $_GET;
    $original_post = $_POST;
    try {
        $user = $fixtures->user('adobecap' . generateRandomTestID(10));
        $resource = $fixtures->resource(1, 0);
        $_POST = [];
        $_GET = [
            'ref' => (string) $resource,
            'replace_resource' => (string) $resource,
            'adb_key' => $user . ':' . adobe_link_genkey($user, $resource),
        ];
        expect(adobe_link_check_credentials('download'))->toBeTrue()
            ->and(adobe_link_check_credentials('upload'))->toBeFalse();

        $_GET['adb_key'] = $user . ':' . adobe_link_genkey($user, $resource, 'upload');
        expect(adobe_link_check_credentials('upload'))->toBeTrue()
            ->and(adobe_link_check_credentials('download'))->toBeFalse();
        $_GET['replace_resource'] = (string) ($resource + 1);
        expect(adobe_link_check_credentials('upload'))->toBeFalse();
    } finally {
        $_GET = $original_get;
        $_POST = $original_post;
        $fixtures->cleanUp();
    }
});

it('issues an upload capability in document replacement URLs', function (): void {
    $fixtures = new IntegrationFixtures(['baseurl', 'urlparams', 'CSRF_token_identifier', 'usersession']);
    $original_get = $_GET;
    try {
        $user = $fixtures->user('adobeupload' . generateRandomTestID(10));
        $resource = $fixtures->resource(1, 0);
        $GLOBALS['baseurl'] = 'https://example.invalid';
        $GLOBALS['urlparams'] = ['ref' => $resource];
        $GLOBALS['CSRF_token_identifier'] = 'csrf_token';
        $GLOBALS['usersession'] = 'test-session';
        $download_parameters = ['adb_key' => $user . ':' . adobe_link_genkey($user, $resource)];
        $url = adobe_link_document_upload_url($user, $resource, $download_parameters);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $_GET);
        expect($_GET['adb_key'])->not->toBe($download_parameters['adb_key'])
            ->and(adobe_link_check_credentials('upload'))->toBeTrue()
            ->and(adobe_link_check_credentials('download'))->toBeFalse();
    } finally {
        $_GET = $original_get;
        $fixtures->cleanUp();
    }
});
