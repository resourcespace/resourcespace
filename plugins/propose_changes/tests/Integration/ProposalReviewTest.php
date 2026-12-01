<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('keeps proposed metadata separate until the reviewer accepts or deletes the change', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('propose_changes');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        $id = generateRandomTestID(12);
        $group = $fixtures->group('Reviewers ' . $id, 's,g,t,e0,f*,f-2');
        $reviewer = $fixtures->user('reviewer' . $id, $group);
        $reader = $fixtures->user('proposer' . $id, $fixtures->group('Readers ' . $id, 's,g,f*'));
        $ref = $fixtures->resource(1, 0, $reviewer);
        $field = $GLOBALS['view_title_field'];
        expect(update_field($ref, $field, 'Original title'))->toBeTrue();
        $fixtures->onCleanup(static function () use ($ref, $reviewer, $reader): void {
            ps_query('DELETE FROM propose_changes_data WHERE resource = ?', ['i', $ref]);
            foreach (ps_array('SELECT message AS value FROM user_message WHERE user IN (?, ?)', ['i', $reader, 'i', $reviewer]) as $message) {
                message_remove($message);
            }
        });
        expect(save_user($reviewer, ['fullname' => 'Catalogue reviewer', 'email' => 'editor' . $id . '@example.invalid', 'approved' => 1]))->toBeTrue();
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'email_notify_usergroups' => [$group]]);
        $author = $server->signInFixtureUser($reader);
        $manager = $server->signInFixtureUser($reviewer);
        $path = '/plugins/propose_changes/pages/propose_changes.php?ref=' . $ref;
        $selector = '//form[@id="propose_changes_form"]';
        $current = 'Original title';
        foreach (['accept' => 'Approved title', 'delete' => 'Discarded title'] as $decision => $proposed) {
            $page = $server->request($path, headers: $author);
            $form = LocalTestServer::hiddenFields($page['body'], $selector);
            expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
            $server->request($path, array_replace($form, ['submitted' => 'true', 'field_' . $field => $proposed]), $author);
            expect(get_data_by_field($ref, $field))->toBe($current);
            $review = $server->request($path . '&proposeuser=' . $reader, headers: $manager);
            expect($review['body'])->toContain($proposed, 'accept_change_' . $field, 'delete_change_' . $field);
            $fields = LocalTestServer::hiddenFields($review['body'], $selector);
            $server->request($path, array_replace($fields, [
                'submitted' => 'true', 'proposeuser' => $reader, 'field_' . $field => $proposed,
                $decision . '_change_' . $field => 'on',
            ]), $manager);
            if ($decision === 'accept') {
                $current = $proposed;
            }
            expect(get_data_by_field($ref, $field))->toBe($current)
                ->and((int) ps_value('SELECT COUNT(*) AS value FROM propose_changes_data WHERE resource = ? AND resource_type_field = ?', [
                    'i', $ref, 'i', $field,
                ], -1))->toBe(0);
        }
    } finally {
        $fixtures->cleanUp();
    }
});
