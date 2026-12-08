<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

beforeEach(function (): void {
    $this->fixtures = new IntegrationFixtures();
    $this->id = generateRandomTestID(12);
    $this->server = new LocalTestServer();
    $this->fixtures->onCleanup($this->server->close(...));
    $this->server->configure(['baseurl' => $this->server->url, 'enable_themes' => true, 'session_autologout' => false]);
});
afterEach(function (): void {
    $this->fixtures->cleanUp();
});

it('shows only own, parent and child users in the restricted message and share recipient picker', function (): void {
    $groups = [];
    $names = [];
    $users = [];
    foreach (['parent', 'own', 'child', 'mapped', 'approver', 'outside'] as $role) {
        $groups[$role] = $this->fixtures->group($role . $this->id, $role === 'own' ? 's,g,E' : 's,g');
        $names[$role] = 'recipient' . $this->id . $role;
        $user = $this->fixtures->user($names[$role], $groups[$role]);
        $users[$role] = $user;
        expect(save_user($user, ['approved' => 1, 'fullname' => $role . $this->id]))->toBeTrue();
    }
    expect(save_usergroup($groups['own'], ['parent' => $groups['parent']]))->toBeTrue()
        ->and(save_usergroup($groups['child'], ['parent' => $groups['own']]))->toBeTrue();
    $sender = $this->fixtures->user('sender' . $this->id, $groups['own']);
    $result = $this->server->request(generateURL('/pages/ajax/autocomplete_user.php', [
        'term' => 'recipient' . $this->id, 'nogroups' => 'yes', 'nosmartgroups' => 'yes',
    ]), headers: $this->server->signInFixtureUser($sender));
    $matches = array_column(json_decode($result['body'], true, flags: JSON_THROW_ON_ERROR), 'value');
    expect($matches)->toEqualCanonicalizing([$names['parent'], $names['own'], $names['child']]);

    setup_user(get_user($sender));
    $text = 'Catalogue update ' . $this->id;
    expect(send_user_message(array_values($names), $text))->toBeTrue();
    $message = (int) ps_value('SELECT ref AS value FROM message WHERE owner = ? AND message = ?', [
        'i', $sender, 's', $text,
    ], 0);
    expect($message)->toBeGreaterThan(0);
    $this->fixtures->onCleanup(static fn () => message_remove($message));
    $recipients = ps_array('SELECT user AS value FROM user_message WHERE message = ?', ['i', $message]);
    expect(array_map('intval', $recipients))->toEqualCanonicalizing([$users['parent'], $users['own'], $users['child']]);

    $this->server->configure([
        'baseurl' => $this->server->url, 'session_autologout' => false,
        'usergroup_approval_mappings' => [
            $groups['own'] => [$groups['mapped']], $groups['approver'] => [$groups['own']],
        ],
    ]);
    $mapped = $this->server->request(generateURL('/pages/ajax/autocomplete_user.php', [
        'term' => 'recipient' . $this->id, 'nogroups' => 'yes', 'nosmartgroups' => 'yes',
    ]), headers: $this->server->signInFixtureUser($sender));
    expect($mapped['status'])->toBe(200)
        ->and(array_column(json_decode($mapped['body'], true, flags: JSON_THROW_ON_ERROR), 'value'))
        ->toEqualCanonicalizing([$names['parent'], $names['own'], $names['child'], $names['mapped'], $names['approver']]);
});

it('applies the selected share group configuration to external resource and collection views', function (): void {
    $group = $this->fixtures->group('External ' . $this->id, 's,g,f*');
    $marker = 'Shared catalogue ' . $this->id;
    $code = '$applicationname = ' . var_export($marker, true) . ';';
    expect(save_usergroup($group, ['config_options' => '//SIG' . sign_code($code) . "\n" . $code]))->toBeTrue();
    $owner = (int) $GLOBALS['userref'];
    $resource = $this->fixtures->resource(1, 0);
    $collection = $this->fixtures->collection($owner, 'Group share ' . $this->id);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $resource_key = generate_resource_access_key($resource, $owner, RESOURCE_ACCESS_FULL, '', '', $group);
    $this->fixtures->onCleanup(static fn () => delete_resource_access_key($resource, $resource_key));
    $collection_key = generate_collection_access_key($collection, 0, '', RESOURCE_ACCESS_FULL, '', $group);
    foreach ([false, true] as $apply) {
        $this->server->configure([
            'baseurl' => $this->server->url, 'external_share_groups_config_options' => $apply,
            'anonymous_login' => null, 'applicationname' => 'Local catalogue',
        ]);
        $views = [
            generateURL('/pages/view.php', ['ref' => $resource, 'k' => $resource_key]),
            generateURL('/pages/search.php', ['search' => '!collection' . $collection, 'k' => $collection_key]),
        ];
        foreach ($views as $path) {
            $response = $this->server->request($path, headers: $this->server->sessionHeaders(''));
            $application = $apply ? $marker : 'Local catalogue';
            expect($response['status'])->toBe(200)
                ->and($response['body'])->toContain('var applicationname = "' . $application . '"');
        }
    }
});

it('publishes a collection into an accessible featured category with the publish permission', function (
    bool $publish
): void {
    $group = $this->fixtures->group('Featured publisher ' . $this->id, $publish ? 's,g,h,j*' : 's,g,j*');
    $owner = $this->fixtures->user('curator' . $this->id, $group);
    $collection = $this->fixtures->collection($owner, 'Selection ' . $this->id);
    $category = $this->fixtures->collection($owner, 'Category ' . $this->id);
    save_collection($category, ['type' => COLLECTION_TYPE_FEATURED]);
    $path = '/pages/collection_set_category.php?ref=' . $collection;
    $headers = $this->server->signInFixtureUser($owner);
    $page = $this->server->request($path, headers: $headers);
    if ($publish) {
        $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="collectionform"]');
        expect($form)->toHaveKey('submitted');
        $this->server->request($path, array_replace($form, [
            'update_parent' => 'true', 'selected_featured_collection_category_0' => $category,
            'force_featured_collection_type' => 'true',
        ]), $headers);
        $updated = get_collection($collection);
        expect((int) $updated['type'])->toBe(COLLECTION_TYPE_FEATURED)->and((int) $updated['parent'])->toBe($category);
    } else {
        expect($page['status'])->toBe(403)
            ->and((int) get_collection($collection)['type'])->toBe(COLLECTION_TYPE_STANDARD);
    }
})->with(['may publish' => [true], 'view permission alone' => [false]]);
