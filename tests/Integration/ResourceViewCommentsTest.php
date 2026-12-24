<?php

declare(strict_types=1);

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('scopes resource comments and notifications to the permitted context', function () use (&$cleanup): void {
    include_once __DIR__ . '/../../include/comment_functions.php';
    $names = ['userpermissions', 'comments_resource_enable', 'comments_flat_view', 'comments_policy_enable',
        'comments_policy_external_url', 'open_access_for_contributor',
        'regex_email', 'username', 'anonymous_login', 'pagename', 'external_share_view_as_internal'];
    $saved = [];
    foreach ($names as $name) {
        if (array_key_exists($name, $GLOBALS)) {
            $saved[$name] = $GLOBALS[$name];
        }
    }
    $post = $_POST;
    $get = $_GET;
    $resources = [];
    $annotation = 0;
    $tagged_user = 0;
    $collection = 0;
    $check = static function (bool $condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };
    $add_comment = static function (int $resource, int $parent, string $body, int $hidden = 0): int {
        ps_query(
            'INSERT INTO comment (resource_ref, ref_parent, user_ref, body, hide) VALUES (?, ?, ?, ?, ?)',
            ['i', $resource, 'i', $parent === 0 ? null : $parent,
                'i', $GLOBALS['userref'], 's', $body, 'i', $hidden]
        );
        return (int) sql_insert_id();
    };
    $cleanup = static function () use (&$resources, &$annotation, &$tagged_user, &$collection, &$post, &$get, &$names, &$saved): void {
        foreach ($resources as $resource) {
            ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $resource]);
            delete_resource($resource);
        }
        if ($annotation > 0) {
            ps_query('DELETE FROM annotation WHERE ref = ?', ['i', $annotation]);
        }
        if ($tagged_user > 0) {
            $messages = ps_array('SELECT message value FROM user_message WHERE user = ?', ['i', $tagged_user]);
            foreach ($messages as $message) {
                message_remove($message);
            }
            ps_query('DELETE FROM user WHERE ref = ?', ['i', $tagged_user]);
        }
        if ($collection > 0) {
            ps_query('DELETE FROM comment WHERE collection_ref = ?', ['i', $collection]);
            delete_collection($collection);
        }
        $_POST = $post;
        $_GET = $get;
        foreach ($names as $name) {
            if (array_key_exists($name, $saved)) {
                $GLOBALS[$name] = $saved[$name];
            } else {
                unset($GLOBALS[$name]);
            }
        }
    };

    $_GET = $_POST = [];
    $GLOBALS['pagename'] = 'comments-test-caller';
    $GLOBALS['comments_resource_enable'] = true;
    $GLOBALS['external_share_view_as_internal'] = false;
    $GLOBALS['comments_policy_enable'] = true;
    $GLOBALS['comments_policy_external_url'] = 'https://example.org/policy?one=1&two=2';
    $GLOBALS['regex_email'] = '[a-zA-Z0-9._%-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,4}';
    $GLOBALS['open_access_for_contributor'] = false;
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0', 'o'];
    $resource = create_resource(1, 0);
    $other = create_resource(1, 0);
    $resources = [$resource, $other];
    $record = get_resource_data($resource);
    $parent = $add_comment($resource, 0, 'Comments <escaped & quoted>');
    $child = $add_comment($resource, $parent, 'Nested reply r123 c456');
    $foreign = $add_comment($other, $parent, 'Foreign child must stay private', 1);
    foreach ([false, true] as $flat) {
        $GLOBALS['comments_flat_view'] = $flat;
        $comments = get_comments_by_ref($resource);
        $check(
            array_column($comments, 'ref') == [$parent, $child]
            || array_column($comments, 'ref') == [$child, $parent],
            'Comment reads escaped their resource scope'
        );
    }
    $GLOBALS['comments_flat_view'] = false;
    $collection = create_collection($GLOBALS['userref'], 'Comment scope fixture');
    ps_query(
        'INSERT INTO comment (collection_ref, user_ref, body) VALUES (?, ?, ?)',
        ['i', $collection, 'i', $GLOBALS['userref'], 's', 'Collection-only fixture']
    );
    ps_query(
        'INSERT INTO comment (collection_ref, resource_ref, user_ref, body) VALUES (?, ?, ?, ?)',
        ['i', $collection, 'i', $other, 'i', $GLOBALS['userref'], 's', 'Ambiguous scope fixture']
    );
    $collection_comments = get_comments_by_ref($collection, true);
    $check(
        count($collection_comments) === 1 && $collection_comments[0]['body'] === 'Collection-only fixture',
        'Collection reads exposed a comment assigned to a resource'
    );
    $_POST = ['resource_ref' => (string) $resource, 'body' => 'Valid reply', 'ref_parent' => (string) $parent];
    $check(resource_comment_request_is_valid($resource), 'A valid reply was rejected');
    $_POST['ref_parent'] = (string) $foreign;
    $check(!resource_comment_request_is_valid($resource), 'A foreign reply target was accepted');
    unset($_POST['ref_parent']);
    ps_query('INSERT INTO annotation (resource, user) VALUES (?, ?)', ['i', $other, 'i', $GLOBALS['userref']]);
    $annotation = (int) sql_insert_id();
    $_POST['annotation_ref'] = (string) $annotation;
    $check(!resource_comment_request_is_valid($resource), 'A foreign annotation was accepted');
    unset($_POST['annotation_ref']);
    $GLOBALS['comments_resource_enable'] = false;
    $check(!resource_comments_available($record), 'Disabled comments remained available');
    $GLOBALS['comments_resource_enable'] = true;
    $_GET['k'] = 'external';
    $check(!resource_comments_available($record), 'External share comments remained available');
    $_GET = $_POST = [];
    ob_start();
    try {
        render_resource_comments($record);
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $check($GLOBALS['pagename'] === 'comments-test-caller', 'Comment rendering leaked its legacy hook context');
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check(
        str_contains($html, 'Comments &lt;escaped &amp; quoted&gt;')
        && !str_contains($html, 'Foreign child must stay private')
        && $xpath->query('//*[@id="comments_container" and @data-resource-comment-count="2"]')->length === 1
        && $xpath->query('//a[@href="https://example.org/policy?one=1&two=2"]')->length === 1,
        'Comment rendering lost encoding, policy or its visible count'
    );
    $check(
        $xpath->query('//form[.//input[@name="comment_flag_ref"]]//input[@name="resource_ref"'
            . ' and @value="' . $resource . '"]')->length === 2,
        'Flag forms did not identify their resource'
    );
    $linked = comments_tags_to_links(escape('@reader123 r123 c456 @reader&name'));
    $document->loadHTML($linked, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check(
        $xpath->query('//a')->length === 4
        && str_contains($linked, 'username=reader123') && str_contains($linked, 'username=reader%26name'),
        'Comment tags corrupted generated links or failed to encode usernames'
    );
    $tagged_name = 'comments2170_' . generateRandomTestID(10);
    $tagged_user = new_user($tagged_name);
    comments_notify_tagged('Mention @' . $tagged_name, $GLOBALS['userref'], $resource);
    $notification_url = ps_value(
        'SELECT m.url value FROM message m JOIN user_message um ON um.message = m.ref WHERE um.user = ?',
        ['i', $tagged_user],
        ''
    );
    $check(
        str_contains($notification_url, 'ref=' . $resource) && str_contains($notification_url, 'comments=1'),
        'Tagged-user notification did not reopen the resource Comments panel'
    );
    // Optional browser artifact uses this actual renderer output and isolated fixture records.
    if (getenv('RS_COMMENTS_BROWSER_FIXTURE') === '1') {
        include_once __DIR__ . '/../../include/view_functions.php';
        $fixture = file_get_contents(testFixture('resource_comments.html', 'ResourceView'));
        $safe_html = preg_replace('/<script src="[^"]*"><\/script>|<img\b[^>]*>/i', '', $html);
        $fixture = str_replace('__RS_ROOT__', 'file://' . dirname(__DIR__, 2), $fixture);
        $fixture = str_replace('<!-- COMMENTS_FIXTURE -->', $safe_html, $fixture);
        ob_start();
        render_resource_comments_overlay();
        $overlay = ob_get_clean();
        $fixture = str_replace('<!-- OVERLAY_FIXTURE -->', $overlay, $fixture);
        $overrides = file_get_contents(__DIR__ . '/../../css/css_override.php');
        preg_match('/:root\s*\{[^}]*\}/', $overrides, $dark_tokens);
        $dark_css = $dark_tokens[0];
        foreach (['comment_form_container', 'CommentFormBody', 'CommentEntry', 'CommentBody'] as $class) {
            preg_match('/\.' . $class . '\s*\{[^}]*\}/', $overrides, $rule);
            $dark_css .= $rule[0];
        }
        $fixture = str_replace(
            '<!-- DARK_COMMENTS_STYLES -->',
            '<style id="dark-comments-styles" media="not all">' . $dark_css . '</style>',
            $fixture
        );
        file_put_contents(sys_get_temp_dir() . '/rs-resource-comments-browser.html', $fixture);
    }
    // Moderation must not traverse a malformed cross-resource child or parent.
    $check(hide_delete_comment($parent), 'Moderator could not hide a local parent');
    $check(hide_delete_comment($child), 'Moderator could not delete a local child');
    $check(
        (int) ps_value('SELECT COUNT(*) value FROM comment WHERE ref = ?', ['i', $foreign], 0) === 1,
        'Local moderation deleted a foreign child'
    );
    $foreign_parent = $add_comment($other, 0, 'Foreign parent', 1);
    $local_child = $add_comment($resource, $foreign_parent, 'Local malformed child');
    $check(find_root_comment($local_child) === $local_child, 'Root lookup crossed resource boundaries');
    $check(hide_delete_comment($local_child), 'Local malformed child could not be removed');
    $check(
        (int) ps_value('SELECT COUNT(*) value FROM comment WHERE ref = ?', ['i', $foreign_parent], 0) === 1,
        'Local moderation deleted a foreign parent'
    );
    $cycle = $add_comment($resource, 0, 'Cycle fixture');
    ps_query('UPDATE comment SET ref_parent = ? WHERE ref = ?', ['i', $cycle, 'i', $cycle]);
    $check(find_root_comment($cycle) === null && !hide_delete_comment($cycle), 'Cyclic thread was not rejected');
    $GLOBALS['username'] = $GLOBALS['anonymous_login'] = 'comments-test-anonymous';
    $_POST = ['resource_ref' => (string) $resource, 'body' => 'Anonymous comment',
        'fullname' => 'Test reader', 'email' => 'invalid'];
    $before = (int) ps_value('SELECT COUNT(*) value FROM comment WHERE resource_ref = ?', ['i', $resource], 0);
    comments_submit();
    $check(
        (int) ps_value('SELECT COUNT(*) value FROM comment WHERE resource_ref = ?', ['i', $resource], 0)
            === $before,
        'Anonymous submission accepted an invalid email'
    );
    $_POST['email'] = 'reader@example.org';
    comments_submit();
    $check(
        (int) ps_value('SELECT COUNT(*) value FROM comment WHERE resource_ref = ?', ['i', $resource], 0)
            === $before + 1,
        'Valid anonymous submission was rejected'
    );
});
