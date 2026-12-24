<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'annotate_fields', 'annotate_text_adds_comment', 'annotate_public_view',
        'annotate_exclude_restypes', 'anonymous_login', 'k', 'edit_only_own_contributions',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('deletes comment threads and associated annotations according to permissions', function () use (&$fixtures): void {
    include_once dirname(__DIR__, 2) . '/include/comment_functions.php';
    $saved = $GLOBALS['userpermissions'];
    $resource = $fixtures->resource(1, 0);
    $_GET = [];
    $_POST = ['resource_ref' => $resource, 'body' => 'Parent café'];
    comments_submit();
    $parent = ps_value('SELECT ref value FROM comment WHERE resource_ref = ?', ['i', $resource], 0);
    expect($parent > 0)->toBeTrue('Comment creation failed');
    $_POST = ['ref_parent' => $parent, 'resource_ref' => $resource, 'body' => 'Child reply'];
    comments_submit();
    $child = ps_value('SELECT ref value FROM comment WHERE ref_parent = ?', ['i', $parent], 0);
    expect($child > 0)->toBeTrue('Threaded reply not linked');
    $GLOBALS['userpermissions'] = [];
    $before = ps_query('SELECT * FROM comment WHERE resource_ref = ? ORDER BY ref', ['i', $resource]);
    expect(!hide_delete_comment($parent))->toBeTrue('Comment moderation allowed without permission');
    expect(ps_query('SELECT * FROM comment WHERE resource_ref = ? ORDER BY ref', ['i', $resource]) === $before)->toBeTrue('Rejected moderation changed comments');
    $GLOBALS['userpermissions'] = array_unique(array_merge($saved, ['o']));
    $moderator = $fixtures->user('comments' . generateRandomTestID(12), 3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($moderator);
    $path = '/pages/ajax/comments_handler.php?ref=' . $resource;
    $thread = $server->request($path, headers: $headers);
    $remove = static function (array $response, int $ref) use ($server, $path, $headers): array {
        $form = LocalTestServer::hiddenFields($response['body'], '//form[input[@name="comment_to_hide" and @value="' . $ref . '"]]');
        expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        return $server->request($path, $form, $headers);
    };
    $hidden = $remove($thread, $parent);
    $document = new DOMDocument();
    $document->loadHTML($hidden['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $placeholder = text('comments_removal_message') ?: '[' . $GLOBALS['lang']['deleted'] . ']';
    expect($xpath->evaluate('string(//*[@id="comment' . $parent . '"]//div[@class="CommentBody"])'))->toBe($placeholder)
        ->and($xpath->evaluate('string(//*[@id="comment' . $child . '"]//div[@class="CommentBody"])'))->toBe('Child reply');
    expect(ps_value('SELECT hide value FROM comment WHERE ref = ?', ['i', $parent], 0) == 1)->toBeTrue('Parent with reply not hidden');
    $pruned = $remove($hidden, $child);
    $document->loadHTML($pruned['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query('//div[@class="CommentEntry"]')->length)->toBe(0);
    expect(ps_value('SELECT COUNT(*) value FROM comment WHERE resource_ref = ?', ['i', $resource], -1) == 0)->toBeTrue('Empty hidden thread not cleaned');
    $field = $fixtures->field('Deletion annotation', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST, 'deletionannotation');
    $GLOBALS['annotate_fields'] = [$field];
    $node = set_node(null, $field, 'Annotation tag', '', 10);
    $input = ['resource' => $resource, 'resource_type_field' => $field, 'tags' => [['ref' => $node, 'name' => 'Annotation tag']],
        'shapes' => [['type' => 'rect', 'geometry' => ['x' => 0.1, 'y' => 0.2, 'width' => 0.3, 'height' => 0.4]]]];
    $id = createAnnotation($input, []);
    expect($id > 0)->toBeTrue('Annotation fixture creation failed');
    $annotation = getAnnotation($id);
    $GLOBALS['userpermissions'] = [];
    expect(!deleteAnnotation($annotation, []))->toBeTrue('Annotation deletion permitted without access');
    expect(getAnnotation($id) !== [])->toBeTrue('Rejected annotation deletion changed row');
    $GLOBALS['userpermissions'] = $saved;
    expect(deleteAnnotation($annotation, []))->toBeTrue('Authorized annotation deletion failed');
    expect(getAnnotation($id) === []
        && ps_value('SELECT COUNT(*) value FROM annotation_node WHERE annotation = ?', ['i', $id], -1) == 0
        && ps_value('SELECT COUNT(*) value FROM resource_node WHERE resource = ? AND node = ?', ['i', $resource, 'i', $node], -1) == 0)->toBeTrue('Annotation deletion left tags or mappings');
});

it('persists annotation geometry, tag changes and their matching resource metadata', function () use (&$fixtures): void {
    $field = $fixtures->field('Annotation tag lifecycle', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $GLOBALS['annotate_fields'] = [$field];
    $resource = $fixtures->resource(1, 0);
    $tag_a = [];
    $tag_b = [];
    expect(get_node(set_node(null, $field, 'First tag', null, 10), $tag_a))->toBeTrue()
        ->and(get_node(set_node(null, $field, 'Second tag', null, 20), $tag_b))->toBeTrue();
    $input = [
        'resource' => $resource,
        'resource_type_field' => $field,
        'tags' => [],
        'text' => 'Metadata annotation cannot also be a comment',
        'shapes' => [['type' => 'rect', 'geometry' => ['x' => 0.1, 'y' => 0.2, 'width' => 0.3, 'height' => 0.4]]],
    ];

    $ref = createAnnotation($input, []);
    expect($ref)->toBeInt()->toBeGreaterThan(0);
    $geometry = getAnnotation($ref);
    expect((float) $geometry['x'])->toBe(0.1)
        ->and((float) $geometry['height'])->toBe(0.4)
        ->and(addAnnotationNodes($ref, []))->toBeFalse()
        ->and(getAnnotationTags($geometry))->toBeEmpty();

    expect(addAnnotationNodes($ref, [$tag_a, $tag_b]))->toBeTrue();
    $tags = getAnnotationTags($geometry);
    expect(array_column($tags, 'ref'))->toEqualCanonicalizing([$tag_a['ref'], $tag_b['ref']])
        ->and(array_column($tags, 'tag_searchable'))->toBe([null, null]);
    expect(get_resource_nodes($resource, $field))->toBeEmpty();

    $input['tags'] = [$tag_a];
    expect(updateAnnotation($input, []))->toBeFalse();
    $created_with_tag = createAnnotation($input, []);
    expect($created_with_tag)->toBeInt()->toBeGreaterThan(0)
        ->and(get_resource_nodes($resource, $field))->toBe([$tag_a['ref']])
        ->and(array_column(getAnnotationTags(getAnnotation($created_with_tag)), 'tag_searchable'))->toBe(['yes']);
    $input['ref'] = $created_with_tag;
    $input['user'] = (int) $GLOBALS['userref'];
    $input['tags'] = [$tag_b];
    $input['shapes'][0]['geometry']['width'] = 0.5;
    expect(updateAnnotation($input, []))->toBeTrue();
    $updated = getAnnotation($created_with_tag);
    expect((float) $updated['width'])->toBe(0.5)
        ->and(array_column(getAnnotationTags($updated), 'ref'))->toBe([$tag_b['ref']])
        ->and(get_resource_nodes($resource, $field))->toBe([$tag_b['ref']])
        ->and(ps_value('SELECT COUNT(*) AS value FROM comment WHERE annotation = ?', ['i', $created_with_tag], -1))
        ->toBe(0);
});

it('does not update a protected annotation through a different editable resource', function () use (&$fixtures): void {
    $field = $fixtures->field('Annotation update scope', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $GLOBALS['annotate_fields'] = [$field];
    $group = $fixtures->group('Annotation editors ' . generateRandomTestID(10), 's,e0,f*');
    $editor = $fixtures->user('annotationeditor' . generateRandomTestID(10), $group);
    $protected_resource = $fixtures->resource(1, 0);
    $editable_resource = $fixtures->resource(1, 0, $editor);
    $geometry = ['x' => 0.1, 'y' => 0.2, 'width' => 0.3, 'height' => 0.4];
    $protected_annotation = createAnnotation([
        'resource' => $protected_resource,
        'resource_type_field' => $field,
        'tags' => [],
        'shapes' => [['type' => 'rect', 'geometry' => $geometry]],
    ], []);
    expect($protected_annotation)->toBeInt()->toBeGreaterThan(0)
        ->and(put_resource_data($protected_resource, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $before = getAnnotation($protected_annotation);

    $original_user = (int) $GLOBALS['userref'];
    $fixtures->onCleanup(static function () use ($original_user): void {
        setup_user(get_user($original_user));
    });
    setup_user(get_user($editor));
    $GLOBALS['edit_only_own_contributions'] = true;
    expect(get_edit_access($editable_resource))->toBeTrue()
        ->and(get_edit_access($protected_resource))->toBeFalse();

    $forged = [
        'ref' => $protected_annotation,
        'resource' => $editable_resource,
        'resource_type_field' => $field,
        'tags' => [],
        'shapes' => [['type' => 'rect', 'geometry' => ['x' => 0.6] + $geometry]],
    ];
    expect(updateAnnotation($forged, []))->toBeFalse()
        ->and(getAnnotation($protected_annotation))->toBe($before);

    $own_annotation = createAnnotation([
        'resource' => $editable_resource,
        'resource_type_field' => $field,
        'tags' => [],
        'shapes' => [['type' => 'rect', 'geometry' => $geometry]],
    ], []);
    expect($own_annotation)->toBeInt()->toBeGreaterThan(0);
    $forged['ref'] = $own_annotation;
    expect(updateAnnotation($forged, []))->toBeTrue()
        ->and((float) getAnnotation($own_annotation)['x'])->toBe(0.6);
});

it('shows and removes the linked comment for a text annotation and preserves its original text', function () use (&$fixtures): void {
    require_once dirname(__DIR__, 2) . '/include/comment_functions.php';
    $GLOBALS['annotate_text_adds_comment'] = true;
    $GLOBALS['annotate_exclude_restypes'] = [];
    $GLOBALS['userpermissions'][] = 'o';
    $resource = $fixtures->resource(1, 0);
    $fixtures->onCleanup(static function () use ($resource): void {
        ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $resource]);
    });
    $input = [
        'resource' => $resource,
        'resource_type_field' => 0,
        'text' => 'Text annotation original comment',
        'shapes' => [['type' => 'rect', 'geometry' => ['x' => 0.1, 'y' => 0.2, 'width' => 0.3, 'height' => 0.4]]],
    ];
    $ref = createAnnotation($input, []);
    expect($ref)->toBeInt()->toBeGreaterThan(0);
    $annotations = array_column(getAnnotoriousResourceAnnotations($resource), null, 'ref');
    expect($annotations[$ref]['text'])->toBe($input['text']);

    $input['ref'] = $ref;
    $input['user'] = (int) $GLOBALS['userref'];
    $input['text'] = 'Should not modify an existing comment';
    expect(updateAnnotation($input, []))->toBeFalse();
    expect(getResourceAnnotations($resource)[0]['text'])->toBe('Text annotation original comment');

    $comment = ps_value('SELECT ref AS value FROM comment WHERE annotation = ?', ['i', $ref], 0);
    expect($comment)->toBeInt()->toBeGreaterThan(0);
    expect(hide_delete_comment($comment))->toBeTrue()
        ->and(getResourceAnnotations($resource))->toBeEmpty()
        ->and(ps_value('SELECT COUNT(*) AS value FROM comment WHERE annotation = ?', ['i', $ref], -1))->toBe(0);
});

it('applies resource, field, author and share permissions to annotations', function (
    bool $as_text,
    string $author,
    array $remove_permissions,
    array $add_permissions,
    bool $text_enabled,
    string $context,
    bool $expected,
) use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $field = $fixtures->field('Annotation permission fixture', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $user = (int) $GLOBALS['userref'];
    $GLOBALS['annotate_text_adds_comment'] = $text_enabled;
    $GLOBALS['annotate_public_view'] = true;
    $GLOBALS['annotate_exclude_restypes'] = $context === 'excluded type' ? [1] : [];
    $GLOBALS['anonymous_login'] = '';
    $GLOBALS['userpermissions'] = array_values(array_diff(['a', 't', 'v', 's', 'e0', 'f*', 'o'], $remove_permissions));
    $GLOBALS['userpermissions'] = array_merge(
        $GLOBALS['userpermissions'],
        array_map(static fn (string $permission): string => $permission === 'deny field' ? 'F' . $field : $permission, $add_permissions)
    );
    $annotation = ['resource' => $resource, 'resource_type_field' => $as_text ? 0 : $field];
    if ($author !== 'new') {
        $annotation['user'] = $author === 'owner' ? $user : $user + 1;
    }
    $request = [];
    if ($context === 'external share') {
        $key = generate_resource_access_key($resource, $user, RESOURCE_ACCESS_FULL, '', '');
        expect($key)->toBeString()->not->toBeEmpty();
        $request['k'] = $key;
    }

    expect(annotationEditable($annotation, $request))->toBe($expected);
})->with([
    'admin can create metadata annotation' => [false, 'new', [], [], true, '', true],
    'editor can create metadata annotation' => [false, 'new', ['a'], [], true, '', true],
    'viewer cannot create metadata annotation' => [false, 'new', ['a', 'e0'], [], true, '', false],
    'viewer can create a comment annotation' => [true, 'new', ['a', 'e0', 'o'], [], true, '', true],
    'comment annotations can be disabled' => [true, 'new', [], [], false, '', false],
    'excluded types reject metadata annotations' => [false, 'new', [], [], true, 'excluded type', false],
    'excluded types reject existing comment edits' => [true, 'owner', [], [], true, 'excluded type', false],
    'editor can edit their own metadata annotation' => [false, 'owner', ['a'], [], true, '', true],
    'admin cannot edit a denied field' => [false, 'owner', [], ['deny field'], true, '', false],
    'editor cannot edit a denied field' => [false, 'owner', ['a'], ['deny field'], true, '', false],
    'editor must retain resource edit access' => [false, 'owner', ['a', 'e0'], [], true, '', false],
    'moderator can manage own comments' => [true, 'owner', [], [], true, '', true],
    'author without moderation cannot edit a comment annotation' => [true, 'owner', ['a', 'o'], [], true, '', false],
    'admin can manage another user metadata annotation' => [false, 'other', [], [], true, '', true],
    'editor cannot manage another user metadata annotation' => [false, 'other', ['a'], [], true, '', false],
    'admin without resource edit access cannot update metadata annotation' => [false, 'other', ['e0'], [], true, '', false],
    'admin with moderation can manage another user comment' => [true, 'other', [], [], true, '', true],
    'admin without moderation cannot manage another user comment' => [true, 'other', ['o'], [], true, '', false],
    'external shares cannot create metadata annotations' => [false, 'new', [], [], true, 'external share', false],
    'external shares cannot create comment annotations' => [true, 'new', [], [], true, 'external share', false],
    'external shares cannot manage metadata annotations' => [false, 'other', [], [], true, 'external share', false],
    'external shares cannot manage comment annotations' => [true, 'other', [], [], true, 'external share', false],
]);

it('renders the annotation control only for enabled and eligible resource views', function () use (
    &$fixtures,
): void {
    $user = $fixtures->user('annotation_view_' . generateRandomTestID(12), 3);
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
        's', $session, 'i', $user,
    ]);
    $resource = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
    ps_query('UPDATE resource SET has_image = 1, preview_extension = ? WHERE ref = ?', [
        's', 'jpg', 'i', $resource,
    ]);
    foreach (['', 'pre'] as $size) {
        expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($resource, true, $size, true, 'jpg')))
            ->toBeTrue();
    }
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'session_autologout' => false,
        'annotate_enabled' => true,
        'annotate_text_adds_comment' => true,
        'annotate_public_view' => false,
        'annotate_exclude_restypes' => [],
    ]);
    $path = '/pages/view.php?ajax=true&modal=true&ref=' . $resource;
    $headers = $server->sessionHeaders($session);
    $has_control = static function (array $view, bool $visible): void {
        expect($view['status'])->toBe(200)
            ->and($view['body'])->toContain('class="single-resource-preview"')
            ->and(str_contains($view['body'], 'data-resource-image-panel-target="annotations"'))->toBe($visible);
    };
    $has_control($server->request($path, headers: $headers), true);

    $server->configure(['annotate_exclude_restypes' => [1]]);
    $has_control($server->request($path, headers: $headers), false);
    $server->configure(['annotate_exclude_restypes' => [], 'annotate_enabled' => false]);
    $has_control($server->request($path, headers: $headers), false);

    $server->configure(['annotate_enabled' => true]);
    $key = generate_resource_access_key($resource, $user, RESOURCE_ACCESS_FULL, '', '');
    expect($key)->toBeString()->not->toBeEmpty();
    $fixtures->onCleanup(static fn () => delete_resource_access_key($resource, $key));
    $GLOBALS['annotate_text_adds_comment'] = true;
    $GLOBALS['annotate_exclude_restypes'] = [];
    $GLOBALS['userpermissions'][] = 'o';
    require_once RESOURCESPACE_BASE_PATH . '/include/comment_functions.php';
    $text = 'Internal annotation ' . generateRandomTestID(12);
    $annotation = createAnnotation([
        'resource' => $resource, 'resource_type_field' => 0, 'text' => $text,
        'shapes' => [['type' => 'rect', 'geometry' => ['x' => 0.1, 'y' => 0.2, 'width' => 0.3, 'height' => 0.4]]],
    ], []);
    expect($annotation)->toBeInt()->toBeGreaterThan(0);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $resource]));
    $annotations = '/pages/ajax/annotations.php?' . http_build_query([
        'action' => 'get_resource_annotations', 'resource' => $resource,
    ]);
    $internal = $server->request($annotations, headers: $headers);
    $objects = json_decode($internal['body'], true, flags: JSON_THROW_ON_ERROR);
    expect(array_column($objects['data'], 'text', 'ref')[$annotation] ?? null)->toBe($text);

    $share = '&k=' . urlencode($key);
    $guest_headers = $server->sessionHeaders('');
    $shared_view = $server->request($path . $share, headers: $guest_headers);
    $has_control($shared_view, false);
    expect($shared_view['body'])->not->toContain($text);
    $shared_data = $server->request($annotations . $share, headers: $guest_headers);
    expect(json_decode($shared_data['body'], true, flags: JSON_THROW_ON_ERROR)['data'])->toBe([]);
});

it('downloads a PDF with the annotation text from the annotations panel', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($resource, true, '', true, 'jpg')))->toBeTrue();
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    expect(create_previews($resource, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
    $title = 'Title' . generateRandomTestID(16);
    expect(update_field($resource, $GLOBALS['view_title_field'], $title))->toBeTrue();
    $field = $fixtures->field('PDF keywords', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $hidden = $fixtures->field('Restricted PDF keywords', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    ps_query('UPDATE resource_type_field SET hide_when_restricted = 1 WHERE ref = ?', ['i', $hidden]);
    clear_query_cache('schema');
    $GLOBALS['annotate_fields'] = [$field, $hidden];
    foreach ([$field => 'Window detail', $hidden => 'Restricted detail'] as $field_ref => $label) {
        $tag = [];
        expect(get_node(set_node(null, $field_ref, $label, null, 10), $tag))->toBeTrue();
        $annotation = createAnnotation([
            'resource' => $resource, 'resource_type_field' => $field_ref, 'tags' => [], 'text' => '',
            'shapes' => [['type' => 'rect', 'geometry' => ['x' => 0.2, 'y' => 0.1, 'width' => 0.3, 'height' => 0.2]]],
        ], []);
        expect($annotation)->toBeGreaterThan(0)->and(addAnnotationNodes($annotation, [$tag]))->toBeTrue();
    }
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'annotate_enabled' => true, 'annotate_fields' => [$field, $hidden],
        'annotate_text_adds_comment' => false,
        'annotate_exclude_restypes' => [], 'session_autologout' => false,
    ]);
    $headers = $server->signInFixtureUser($fixtures->user('pdfnotes' . generateRandomTestID(12), 3));
    $link = static function (array $response, string $attribute): string {
        expect($response['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $href = (new DOMXPath($document))->evaluate("string(//a[@{$attribute}]/@href)");
        expect($href)->not->toBeEmpty();
        $url = parse_url($href);
        return $url['path'] . '?' . $url['query'];
    };
    $view = $server->request('/pages/view.php?ajax=true&modal=true&ref=' . $resource, headers: $headers);
    $panel = $link($view, 'data-resource-image-panel-target="annotations"');
    $annotations = $server->request($panel . '&resource_image_panel=annotations', headers: $headers);
    $url = $link($annotations, 'data-annotations-pdf');
    $download = static function (array $headers, bool $show_title) use ($server, $url, $resource, $title): string {
        $config = $server->request($url, headers: $headers);
        expect($config['status'])->toBe(200)
            ->and(str_contains($config['body'], $title))->toBe($show_title);
        $action = '/pages/view/annotations_pdf.php';
        $form = LocalTestServer::hiddenFields($config['body'], "//form[contains(@action,'{$action}')]");
        expect((int) $form['ref'])->toBe($resource);
        $pdf = $server->request($action, ['size' => 'A4', 'output' => 'download'] + $form, $headers);
        expect($pdf['status'])->toBe(200)->and($pdf['body'])->toStartWith('%PDF-')
            ->and(str_contains($pdf['headers']['content-disposition'], $title))->toBe($show_title);
        $reader = new Symfony\Component\Process\Process(['pdftotext', '-', '-']);
        $reader->setInput($pdf['body']);
        $reader->mustRun();
        return $reader->getOutput();
    };
    expect($download($headers, true))->toContain($title, 'Window detail', 'Restricted detail');

    $id = generateRandomTestID(16);
    $group = $fixtures->group('Restricted PDF reader ' . $id, 's,f*,f-' . $GLOBALS['view_title_field']);
    $restricted = $server->signInFixtureUser($fixtures->user('pdfreader' . $id, $group));
    expect($download($restricted, false))->toContain('Window detail')->not->toContain('Restricted detail', $title);
    $server->configure(['annotate_fields' => [$hidden]]);
    expect($server->request($url, headers: $restricted)['status'])->toBe(403);
});

it('keeps annotation rows on the correct resource page in collection PDFs', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/comment_functions.php';
    $GLOBALS['annotate_text_adds_comment'] = true;
    $GLOBALS['annotate_exclude_restypes'] = [];
    $id = generateRandomTestID(16);
    $owner = $fixtures->user('pdfowner' . $id, 3);
    $collection = $fixtures->collection($owner, 'Annotated collection ' . $id);
    foreach (['North', 'South'] as $label) {
        $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $resource]));
        expect(update_field($resource, $GLOBALS['view_title_field'], "Image $label $id"))->toBeTrue()
            ->and(add_resource_to_collection($resource, $collection))->toBeTrue();
        $path = get_resource_path($resource, true, 'pre', true, 'jpg');
        expect(copy(testFixture('Images/image_1.jpg'), $path))->toBeTrue();
        foreach ([1, 2] as $number) {
            $geometry = ['x' => 0.3 * $number, 'y' => 0.2, 'width' => 0.2, 'height' => 0.3];
            $annotation = createAnnotation([
                'resource' => $resource, 'resource_type_field' => 0, 'text' => "$label note $number",
                'shapes' => [['type' => 'rect', 'geometry' => $geometry]],
            ], []);
            expect($annotation)->toBeInt()->toBeGreaterThan(0);
        }
    }

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'annotate_enabled' => true, 'annotate_text_adds_comment' => true,
        'annotate_exclude_restypes' => [], 'annotate_show_author' => false, 'session_autologout' => false,
    ]);
    $headers = $server->signInFixtureUser($owner);
    $config = $server->request('/pages/annotate_pdf_config.php?collection=' . $collection, headers: $headers);
    expect($config['status'])->toBe(200);
    $form = LocalTestServer::hiddenFields($config['body'], '//form[@id="annotateform"]');
    expect($form['ref'])->toBe('C' . $collection);
    $pdf = $server->request('/pages/annotate_pdf_gen.php', ['size' => 'A4'] + $form, $headers);
    expect($pdf['status'])->toBe(200)->and($pdf['body'])->toStartWith('%PDF-');
    $reader = new Symfony\Component\Process\Process(['pdftotext', '-layout', '-', '-']);
    $reader->setInput($pdf['body']);
    $reader->mustRun();
    $pages = explode("\f", rtrim($reader->getOutput(), "\f\r\n "));
    expect($pages)->toHaveCount(2);
    foreach (['North' => 'South', 'South' => 'North'] as $label => $other) {
        $matches = array_filter($pages, static fn ($page) => str_contains($page, "Image $label $id"));
        expect($matches)->toHaveCount(1);
        expect(reset($matches))->toContain("$label note 1", "$label note 2")->not->toContain("$other note");
    }
});
