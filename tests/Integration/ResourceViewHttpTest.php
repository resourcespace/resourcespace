<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('enforces the resource view request lifecycle and persists authorised actions', function () use (&$cleanup): void {
    require_once __DIR__ . '/../../include/image_processing.php';

    $check = static function ($condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };

    // Run the real authentication and download entrypoints against the runner's isolated database/filestore.
    $directory = sys_get_temp_dir() . '/rs_http_' . generateRandomTestID(16);
    $server = null;
    $pipes = [];
    $group = save_usergroup(0, ['name' => 'HTTP lifecycle', 'permissions' => 's,g,c,e0']);
    $user = new_user('http_' . generateRandomTestID(12), $group);
    $name = get_user($user)['username'];
    $cookie_file = $directory . '/cookies';
    $edit_fields = [];
    $edit_tab = 0;
    $metadata_fixture_directory = $GLOBALS['storagedir'] . '/plugins/metadata_hooks_fixture';
    $metadata_share_key = '';
    $upload_share_key = '';
    $analytics_usage = null;
    $analytics_share_key = '';
    $rights_tables = [];
    $active_rights_plugins = null;
    $rights_records = [];
    $rights_files = [];
    $comment_resources = [];
    $resources = [];
    $collection = null;
    $features = new IntegrationFixtures();
    $cleanup = static function () use (
        $features,
        &$server,
        &$pipes,
        &$metadata_fixture_directory,
        &$metadata_share_key,
        &$upload_share_key,
        &$rights_records,
        &$comment_resources,
        &$resources,
        &$collection,
        &$rights_files,
        &$rights_tables,
        &$analytics_usage,
        &$analytics_share_key,
        &$active_rights_plugins,
        &$edit_fields,
        &$edit_tab,
        &$user,
        &$group,
        &$directory,
    ): void {
        $features->cleanUp();
        if (is_resource($server)) {
            proc_terminate($server);
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($server);
        }
        if (is_file($metadata_fixture_directory . '/hooks/all.php')) {
            unlink($metadata_fixture_directory . '/hooks/all.php');
        }
        if (is_file($metadata_fixture_directory . '/hooks/view.php')) {
            unlink($metadata_fixture_directory . '/hooks/view.php');
            rmdir($metadata_fixture_directory . '/hooks');
            rmdir($metadata_fixture_directory);
        }
        if ($metadata_share_key !== '') {
            ps_query('DELETE FROM external_access_keys WHERE access_key = ?', ['s', $metadata_share_key]);
        }
        if ($upload_share_key !== '') {
            ps_query('DELETE FROM external_access_keys WHERE access_key = ?', ['s', $upload_share_key]);
        }
        if ($analytics_share_key !== '') {
            ps_query('DELETE FROM external_access_keys WHERE access_key = ?', ['s', $analytics_share_key]);
        }
        if ($analytics_usage !== null) {
            ps_query('DELETE FROM resource_usage WHERE resource = ?', ['i', $analytics_usage]);
        }
        foreach ($rights_records as $table => $record) {
            ps_query('DELETE FROM resource_' . $table . ' WHERE ' . $table . ' = ?', ['i', $record]);
            ps_query('DELETE FROM ' . $table . ' WHERE ref = ?', ['i', $record]);
        }
        foreach ($comment_resources as $comment_resource) {
            ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $comment_resource]);
        }
        foreach ($rights_files as $rights_file) {
            if (is_file($rights_file)) {
                unlink($rights_file);
            }
        }
        if ($active_rights_plugins !== null) {
            setTestConfiguration('');
            foreach ($active_rights_plugins as $plugin) {
                activate_plugin($plugin);
            }
        }
        foreach ($rights_tables as $table) {
            ps_query('DROP TABLE ' . $table);
        }
        if ($collection !== null) {
            delete_collection($collection);
        }
        foreach ($resources as $resource) {
            if (get_resource_data($resource, false) !== false) {
                delete_resource($resource);
            }
        }
        foreach ($edit_fields as $field) {
            delete_resource_type_field($field);
        }
        if ($edit_tab > 0) {
            delete_tabs([$edit_tab]);
        }
        ps_query('DELETE FROM user WHERE ref = ?', ['i', $user]);
        delete_usergroup($group);
        if (is_dir($directory)) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                if ($file->isDir()) {
                    rmdir($file->getPathname());
                } else {
                    unlink($file->getPathname());
                }
            }
            rmdir($directory);
        }
    };

    mkdir($directory, 0700);
    // Multi-digit IDs exercise the runner's even-spread filestore layout.
    do {
        $resource = create_resource(1, 0);
        $resources[] = $resource;
    } while ($resource < 10);
    $edit_tab = create_tab(['name' => 'HTTP edit tab']);
    foreach (['First', 'Second', 'Forbidden'] as $label) {
        $edit_fields[] = create_resource_type_field('HTTP edit ' . $label, 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
    }
    [$first_field, $second_field, $forbidden_field] = $edit_fields;
    $specific_first = create_resource_type_field('HTTP specific first', 1, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
    $specific_second = create_resource_type_field('HTTP specific second', 1, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
    $edit_fields[] = $specific_first;
    $edit_fields[] = $specific_second;
    $public_field = create_resource_type_field('HTTP public metadata fixture');
    $dependent_field = create_resource_type_field('HTTP dependent metadata fixture');
    array_push($edit_fields, $public_field, $dependent_field);
    ps_query('UPDATE resource_type_field SET tab = ? WHERE ref = ?', ['i', $edit_tab, 'i', $specific_second]);
    // Interleave tab order and put a specific field before globals in configured order.
    ps_query('UPDATE resource_type_field SET order_by = 10 WHERE ref = ?', ['i', $specific_first]);
    ps_query('UPDATE resource_type_field SET order_by = 20 WHERE ref = ?', ['i', $second_field]);
    ps_query('UPDATE resource_type_field SET order_by = 30 WHERE ref = ?', ['i', $first_field]);
    ps_query(
        'UPDATE resource_type_field SET tab = ? WHERE ref IN (?, ?)',
        ['i', $edit_tab, 'i', $second_field, 'i', $forbidden_field]
    );
    ps_query('UPDATE resource_type_field SET required = 1 WHERE ref = ?', ['i', $first_field]);
    ps_query('UPDATE resource_type_field SET type = ? WHERE ref = ?', ['i', FIELD_TYPE_CHECK_BOX_LIST, 'i', $second_field]);
    $edit_node = set_node(null, $second_field, 'HTTP fixed-list option', null, 10);
    $controller = get_resource_type_field($second_field);
    ps_query(
        'UPDATE resource_type_field SET hide_when_restricted = 1, external_user_access = 0, display_condition = ? WHERE ref = ?',
        ['s', $controller['name'] . '=HTTP fixed-list option', 'i', $dependent_field]
    );
    clear_query_cache('schema');
    $edit_permissions = 's,g,c,e0,f*,F*,F-' . $first_field . ',F-' . $second_field
        . ',F-' . $specific_first . ',F-' . $specific_second;
    save_usergroup($group, ['permissions' => $edit_permissions]);
    update_field($resource, $first_field, 'Initial HTTP value');
    update_field($resource, $forbidden_field, 'Read only HTTP value');
    $collection = create_collection($user, 'HTTP selection');
    add_resource_to_collection($resource, $collection, true);
    $bytes = "HTTP download fixture\n" . generateRandomTestID(32);
    ps_query('UPDATE resource SET file_extension = ? WHERE ref = ?', ['s', 'txt', 'i', $resource]);
    $path = get_resource_path($resource, true, '', true, 'txt');
    file_put_contents($path, $bytes);
    $alternative = add_alternative_file($resource, 'HTTP alternative', '', 'fixture.txt', 'txt', strlen($bytes));
    $alternative_path = get_resource_path($resource, true, '', true, 'txt', true, 1, false, '', $alternative);
    file_put_contents($alternative_path, $bytes);
    $transform_resource = create_resource(1, 0);
    $resources[] = $transform_resource;
    ps_query(
        'UPDATE resource SET file_extension = ?, preview_extension = ?, has_image = ? WHERE ref = ?',
        ['s', 'jpg', 's', 'jpg', 'i', RESOURCE_PREVIEWS_ALL, 'i', $transform_resource]
    );
    $transform_image = imagecreatetruecolor(12, 8);
    foreach (['', 'scr'] as $size) {
        imagejpeg($transform_image, get_resource_path($transform_resource, true, $size, true, 'jpg'));
    }
    imagedestroy($transform_image);
    resource_log($resource, LOG_CODE_DOWNLOADED, '', 'Visible download', '', '', 1);
    resource_log($resource, LOG_CODE_DOWNLOADED, '', 'Other usage download', '', '', 2);
    resource_log($resource, LOG_CODE_EDITED, '', 'Private log fixture');
    ps_query('UPDATE user SET password = ?, approved = 1, last_active = NOW() WHERE ref = ?',
        ['s', rs_password_hash('RS' . $name . 'BrowserPassword1'), 'i', $user]);
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    $check($socket !== false, 'Unable to reserve HTTP port');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $configuration = [];
    foreach (['mysql_db', 'mysql_charset', 'mysql_server', 'mysql_server_port', 'mysql_username', 'mysql_password', 'read_only_db_username', 'read_only_db_password', 'storagedir', 'storageurl', 'scramble_key', 'api_scramble_key', 'password_hash_info', 'filestore_evenspread', 'originals_separate_storage', 'originals_separate_storage_ffmpegalts_as_previews', 'fstemplate_alt_threshold', 'fstemplate_alt_storagedir', 'fstemplate_alt_storageurl', 'fstemplate_alt_scramblekey', 'filestore_migrate', 'migrating_scrambled', 'scramble_key_old'] as $key) {
        if (array_key_exists($key, $GLOBALS)) {
            $configuration[$key] = $GLOBALS[$key];
        }
    }
    $configuration += ['baseurl' => 'http://' . $address, 'baseurl_short' => '/', 'CSRF_enabled' => true,
        'alternative_file_previews' => false, 'tabs_on_edit' => true, 'list_display_array' => [2, 4],
        'disable_browser_check' => true, 'session_autologout' => true, 'session_length' => 10,
        'terms_download' => false, 'download_usage' => false, 'exiftool_write' => false,
        'randomised_session_hash' => true, 'download_filename_format' => '%resource.%extension'];
    $configuration['tempdir'] = $directory . '/upload-tmp';
    $browser_upload = getenv('RS_UPLOAD_BROWSER_FIXTURE') === '1';
    $browser_files = getenv('RS_FILES_DOWNLOAD_BROWSER') === '1';
    $offline_previews = getenv('RS_REPLACEMENT_OFFLINE_PREVIEWS') === '1';
    $replacement_parity = getenv('RS_REPLACEMENT_PARITY') === '1';
    if ($browser_upload) {
        save_usergroup($group, ['permissions' => str_replace(',F*,', ',', $edit_permissions)]);
        $configuration['valid_upload_paths'] = [$configuration['tempdir']];
        $configuration['replace_resource_preserve_option'] = true;
        $configuration['metadata_read_default'] = false;
        $configuration['uploader_plugins'] = ['Webcam'];
        $configuration['offline_job_queue'] = $offline_previews;
        $configuration['hide_real_filepath'] = true;
    }
    if ($replacement_parity) {
        $configuration['valid_upload_paths'] = [$directory];
        $configuration['query_cache_enabled'] = false;
        $configuration['plugins'] = [];
        $configuration['rse_version_override_groups'] = [];
    }
    if (isset($GLOBALS['imagemagick_path'])) {
        $configuration['imagemagick_path'] = $GLOBALS['imagemagick_path'];
    }
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $root = dirname(__DIR__, 2);
    mkdir($directory . '/pages/ajax', 0700, true);
    mkdir($directory . '/include');
    mkdir($directory . '/pages/view');
    foreach (
        [
            'log', 'info', 'analytics', 'rights', 'comments', 'files', 'alternative_files', 'alternative_file',
            'workflow',
            'alternative_upload', 'edit', 'upload_preview', 'replace', 'share', 'relations', 'geo_edit', 'annotations_pdf',
        ] as $page
    ) {
        copy($root . '/pages/view/' . $page . '.php', $directory . '/pages/view/' . $page . '.php');
    }
    copy($root . '/pages/view.php', $directory . '/pages/view.php');
    copy($root . '/pages/annotate_pdf_config.php', $directory . '/pages/annotate_pdf_config.php');
    file_put_contents($directory . '/pages/video_player.php', '<?php include ' . var_export($root . '/pages/video_player.php', true) . ';');
    // Keep endpoint code intact; the router already bootstraps the isolated application.
    file_put_contents($directory . '/include/boot.php', '<?php');
    copy($root . '/include/tusconfig.php', $directory . '/include/tusconfig.php');
    foreach (['authenticate', 'ajax_functions', 'image_processing', 'comment_functions', 'map_functions', 'video_functions', 'resource_analytics_functions'] as $include) {
        file_put_contents($directory . '/include/' . $include . '.php', '<?php include_once ' . var_export($root . '/include/' . $include . '.php', true) . ';');
    }
    foreach (['header', 'footer'] as $include) {
        file_put_contents($directory . '/include/' . $include . '.php', '<?php');
    }
    if ($browser_upload) {
        // Standalone upload uses the normal uploader scripts with a minimal site shell.
        file_put_contents($directory . '/include/header.php', <<<'PHP'
<?php if (in_array($pagename, ['upload_batch', 'upload_preview'], true)) { ?>
<!doctype html>
<meta charset="utf-8">
<script src="/browser/jquery.js"></script>
<script src="/browser/uppy.js"></script>
<script src="/browser/toastify.js"></script>
<script>window.ResourceSpace = {Modules: {}};</script>
<script src="/browser/view.js"></script>
<script src="/browser/global.js"></script>
<script>
const scrolltopElementCentral = '#CentralSpace';
const baseurl_short = '/';
window.standaloneAlerts = [];
styledalert = (title, message) => standaloneAlerts.push(message);
CollectionDivLoad = () => {};
CentralSpaceShowProcessing = () => {};
CentralSpaceHideProcessing = () => {};
CentralSpaceLoad = ModalLoad = url => { window.location.assign(url); };
</script>
<div id="UICenter"><div id="CentralSpace">
<?php } ?>
PHP);
    }
    foreach (['consentmanager', 'licensemanager'] as $plugin) {
        $plugin_directory = $directory . '/plugins/' . $plugin;
        mkdir($plugin_directory . '/pages', 0700, true);
        mkdir($plugin_directory . '/include');
        mkdir($plugin_directory . '/upgrade');
        foreach (['edit', 'unlink'] as $page) {
            copy(
                $root . '/plugins/' . $plugin . '/pages/' . $page . '.php',
                $plugin_directory . '/pages/' . $page . '.php'
            );
        }
        file_put_contents($plugin_directory . '/include/file_functions.php', '<?php include_once '
            . var_export($root . '/plugins/' . $plugin . '/include/file_functions.php', true) . ';');
        if ($plugin === 'licensemanager') {
            file_put_contents($plugin_directory . '/include/license_functions.php', '<?php require_once '
                . var_export($root . '/plugins/licensemanager/include/license_functions.php', true) . ';');
            file_put_contents($plugin_directory . '/upgrade/upgrade.php', '<?php include '
                . var_export($root . '/plugins/licensemanager/upgrade/upgrade.php', true) . ';');
        }
    }
    $toolbar_routes = [
        '/toolbar-pdf' => 'pdf_split/pages/pdf_split.php',
        '/toolbar-bookend' => 'video_bookend/pages/bookend.php',
        '/toolbar-tracks' => 'video_tracks/pages/create_video.php',
        '/plugins/video_splice/pages/trim.php' => 'video_splice/pages/trim.php',
        '/plugins/openai_image_edit/pages/edit.php' => 'openai_image_edit/pages/edit.php',
        '/plugins/openai_image_edit/pages/get_png.php' => 'openai_image_edit/pages/get_png.php',
        '/plugins/openai_image_edit/pages/save_new.php' => 'openai_image_edit/pages/save_new.php',
        '/toolbar-ai' => 'openai_image_edit/pages/save_alternative.php',
    ];
    $toolbar_includes = [
        'openai_image_edit/include/openai_image_edit_functions.php',
        'pdf_split/include/pdf_split_functions.php',
        'video_bookend/include/bookend_functions.php',
        'video_splice/include/splice_functions.php',
        'video_splice/include/trim_functions.php',
    ];
    foreach (array_merge(array_values($toolbar_routes), $toolbar_includes) as $file) {
        $destination = $directory . '/plugins/' . $file;
        if (!is_dir(dirname($destination))) {
            mkdir(dirname($destination), 0700, true);
        }
        if (in_array($file, $toolbar_includes, true)) {
            file_put_contents($destination, '<?php require_once ' . var_export($root . '/plugins/' . $file, true) . ';');
        } else {
            copy($root . '/plugins/' . $file, $destination);
        }
    }
    copy($root . '/pages/download.php', $directory . '/pages/download.php');
    if ($browser_files) {
        foreach (['download_progress', 'resource_request'] as $page) {
            copy($root . '/pages/' . $page . '.php', $directory . '/pages/' . $page . '.php');
        }
        file_put_contents($directory . '/include/request_functions.php', '<?php include_once '
            . var_export($root . '/include/request_functions.php', true) . ';');
    }
    copy($root . '/pages/upload_preview.php', $directory . '/pages/upload_preview.php');
    copy($root . '/pages/upload_batch.php', $directory . '/pages/upload_batch.php');
    copy($root . '/pages/ajax/collections.php', $directory . '/pages/ajax/collections.php');
    copy($root . '/pages/ajax/comments_handler.php', $directory . '/pages/ajax/comments_handler.php');
    if ($replacement_parity) {
        mkdir($directory . '/api');
        copy($root . '/api/index.php', $directory . '/api/index.php');
        foreach (['api_functions', 'api_bindings', 'login_functions', 'dash_functions'] as $include) {
            file_put_contents($directory . '/include/' . $include . '.php', '<?php include_once '
                . var_export($root . '/include/' . $include . '.php', true) . ';');
        }
    }
    $router = '<?php ' . "\n" . 'define("RS_TEST_MODE", 1); $disable_browser_check = true; $rs_test_mysql_db = ' . var_export($GLOBALS['mysql_db'], true) . ';' . "\n"
        . 'function GlobalHookAftersaveresourcedata($ref) {'
        . '$field = (int) getval("autosave_field", 0, true);'
        . 'if (getval("field_" . $field, "") === "Value rewritten by plugin") {'
        . 'update_field($ref, $field, "Later plugin value"); return ["Plugin follow-up failed"]; }'
        . 'return getval("field_" . $field, "") === "Saved before plugin error" ? ["Plugin follow-up failed"] : false; }'
        . ($browser_upload
            ? 'if (($_SERVER["HTTP_ORIGIN"] ?? "") === ' . var_export('http://' . $address, true) . ') { '
                . '$_SERVER["HTTP_ORIGIN"] = ' . var_export($GLOBALS['baseurl'], true) . '; }' . "\n"
            : '')
        . 'require ' . var_export($root . '/include/boot.php', true) . ";\n"
        . 'include ' . var_export($root . '/include/config.default.php', true) . ";\n"
        . 'foreach (require __DIR__ . "/config.php" as $key => $value) { $GLOBALS[$key] = $value; }' . "\n"
        . 'foreach ($plugins as $plugin) { register_plugin($plugin); register_plugin_language($plugin); }' . "\n"
        . 'unset($anonymous_login); sql_connect();' . "\n"
        . 'include_once ' . var_export($root . '/include/image_processing.php', true) . ";\n"
        . '$endpoint = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);' . "\n"
        . 'if ($endpoint === "/ready") { echo "ready"; return; }' . "\n"
        . ($browser_files ? 'if ($endpoint === "/browser-files") {'
            . '$test_login = ' . var_export(['username' => $name, 'password' => 'BrowserPassword1'], true) . ';'
            . '$test_ref = ' . (int) $resource . ';'
            . '$test_alt = ' . (int) $alternative . ';'
            . 'include ' . var_export($root . '/tests/Fixtures/ResourceView/resource_downloads.php', true) . '; return; }'
            . '$files_assets = ' . var_export([
                '/browser/jquery.js' => $root . '/lib/js/jquery-4.1.0.min.js',
                '/browser/global.js' => $root . '/js/global.js',
            ], true) . ';'
            . 'if (isset($files_assets[$endpoint])) { header("Content-Type: application/javascript");'
            . 'readfile($files_assets[$endpoint]); return; }'
            . 'if (in_array($endpoint, ["/pages/download_progress.php", "/pages/resource_request.php"], true)) {'
            . 'chdir(__DIR__ . "/pages"); include __DIR__ . $endpoint; return; }'
            : '')
        . ($browser_upload ? 'if ($endpoint === "/browser-upload") {'
            . '$test_login = ' . var_export(['username' => $name, 'password' => 'BrowserPassword1'], true) . ';'
            . '$test_ref = ' . (int) $resource . ';'
            . '$test_image_ref = ' . (int) $transform_resource . ';'
            . 'include ' . var_export($root . '/tests/Fixtures/ResourceView/resource_uploads.php', true) . '; return; }'
            . '$assets = ' . var_export([
                '/browser/jquery.js' => $root . '/lib/js/jquery-4.1.0.min.js',
                '/browser/uppy.js' => $root . '/lib/js/uppy.js',
                '/browser/toastify.js' => $root . '/lib/toastify-js/src/toastify.js',
                '/browser/global.js' => $root . '/js/global.js',
                '/browser/view.js' => $root . '/js/view.js',
            ], true) . ';'
            . 'if ($endpoint === "/browser/view.css") { header("Content-Type: text/css"); readfile('
            . var_export($root . '/css/global.css', true) . '); return; }'
            . 'if (isset($assets[$endpoint])) { header("Content-Type: application/javascript");'
            . 'readfile($assets[$endpoint]); return; }'
            . 'if ($endpoint === "/browser-image-preview-job") {'
            . 'include_once ' . var_export($root . '/include/authenticate.php', true) . ';'
            . 'if ($userref != ' . (int) $user . ' || !enforcePostRequest(false)) { exit; }'
            . 'foreach (job_queue_get_jobs("create_previews", STATUS_ACTIVE, $userref) as $job) {'
            . 'if ((int) (json_decode($job["job_data"], true)["resource"] ?? 0) === ' . (int) $transform_resource . ') {'
            . 'echo job_queue_run_job($job, false); return; }} http_response_code(404); return; }'
            . 'if ($endpoint === "/browser-upload-lock") {'
            . 'include_once ' . var_export($root . '/include/authenticate.php', true) . ';'
            . 'if ($userref != ' . (int) $user . ' || !enforcePostRequest(false)) { exit; }'
            . 'ps_query("UPDATE resource SET lock_user = ? WHERE ref = ?",'
            . ' ["i", getval("locked", "") === "1" ? ' . (int) ($user + 1000) . ' : 0, "i", ' . (int) $resource . ']); return; }'
            : '')
        . 'if ($endpoint === "/view-resource" || $endpoint === "/pages/view.php") {'
        . '$_SERVER["HTTP_X_MODAL_REQUEST"] = "1";'
        . 'chdir(__DIR__ . "/pages"); include __DIR__ . "/pages/view.php"; return; }' . "\n"
        . 'if ($endpoint === "/pages/view/image_tools.php") { include '
        . var_export($root . '/pages/view/image_tools.php', true) . '; return; }' . "\n"
        . 'if ($endpoint === "/pages/view/annotations.php") { include '
        . var_export($root . '/pages/view/annotations.php', true) . '; return; }' . "\n"
        . 'if ($endpoint === "/pages/view/annotations_pdf.php") { include '
        . var_export($root . '/pages/view/annotations_pdf.php', true) . '; return; }' . "\n"
        . 'if ($endpoint === "/pages/annotate_pdf_config.php") { include __DIR__ . $endpoint; return; }' . "\n"
        . 'if ($endpoint === "/plugins/faces/pages/tag.php") { include '
        . var_export($root . '/plugins/faces/pages/tag.php', true) . '; return; }' . "\n"
        . 'if (in_array($endpoint, ["/pages/embedvideo/embed.php",'
        . '"/pages/embeddocument/embed.php", "/pages/embeddocument/viewer.php"], true)) { include '
        . var_export($root, true) . ' . $endpoint; return; }' . "\n"
        . 'if ($endpoint === "/landing-header") { include '
        . var_export($root . '/include/header.php', true) . '; return; }' . "\n"
        . 'if (preg_match("#^/plugins/(consentmanager|licensemanager)/pages/(edit|unlink)\\.php$#D"'
        . ', $endpoint, $route)) {'
        . 'include_plugin_config($route[1]);'
        . 'chdir(__DIR__ . "/plugins/" . $route[1] . "/pages");'
        . 'include $route[2] . ".php"; return; }' . "\n"
        . 'if (in_array($endpoint, ["/transform-panel", "/transform-crop", "/pages/transform/image_edit.php"], true)) {'
        . 'chdir(' . var_export($root . '/pages/transform', true) . ');'
        . 'include $endpoint === "/transform-crop" ? "crop.php" : "image_edit.php"; return; }' . "\n"
        . '$toolbar_endpoints = ' . var_export($toolbar_routes, true) . ';'
        . 'if (isset($toolbar_endpoints[$endpoint])) { $page = '
        . '__DIR__ . "/plugins/" . $toolbar_endpoints[$endpoint];'
        . 'include_plugin_config(explode("/", $toolbar_endpoints[$endpoint])[0]);'
        . 'chdir(dirname($page)); include $page; return; }' . "\n"
        . 'if ($endpoint === "/login") {' . "\n"
        . 'include_once ' . var_export($root . '/include/login_functions.php', true) . ";\n"
        . '$login = perform_login(getval("username", ""), getval("password", ""));'
        . 'if ($login["valid"]) { set_login_cookies($login["ref"], $login["session_hash"]); }'
        . 'header("Content-Type: application/json"); echo json_encode($login); return; }' . "\n"
        . 'if ($endpoint === "/download" || $endpoint === "/pages/download.php") { chdir(__DIR__ . "/pages"); include ' . var_export($directory . '/pages/download.php', true) . '; return; }' . "\n"
        . 'if ($endpoint === "/pages/upload_preview.php") { $pagename = "upload_preview";'
        . 'chdir(__DIR__ . "/pages"); include __DIR__ . "/pages/upload_preview.php"; return; }' . "\n"
        . 'if ($endpoint === "/upload-batch" || str_starts_with($endpoint, "/pages/upload_batch.php")) {'
        . '$_SERVER["SCRIPT_NAME"] = "/pages/upload_batch.php";'
        . '$_SERVER["SCRIPT_FILENAME"] = __DIR__ . "/pages/upload_batch.php";'
        . '$_SERVER["PHP_SELF"] = $endpoint;'
        . '$pagename = "upload_batch"; foreach ($plugins as $plugin) { register_plugin($plugin); }'
        . 'chdir(__DIR__ . "/pages"); include __DIR__ . "/pages/upload_batch.php"; return; }' . "\n"
        . 'if ($endpoint === "/comments") { include __DIR__ . "/pages/ajax/comments_handler.php"; return; }' . "\n"
        . ($replacement_parity
            ? 'if ($endpoint === "/replacement-api") {'
                . 'chdir(__DIR__ . "/api"); include __DIR__ . "/api/index.php"; return; }' . "\n"
            : '')
        . 'if (str_starts_with($endpoint, "/view/") || str_starts_with($endpoint, "/pages/view/")) {' . "\n"
        . '$page = basename($endpoint, ".php");'
        . 'if (!in_array($page, ["log", "info", "analytics", "rights", "comments", "files", "workflow",'
        . ' "alternative_files", "alternative_file",'
        . ' "alternative_upload", "edit", "upload_preview", "replace", "share", "relations", "geo_edit"], true)) { exit; }'
        . 'if (getval("fullpage", "") !== "true") { $_SERVER["HTTP_X_MODAL_REQUEST"] = "1"; }'
        . 'include __DIR__ . "/pages/view/" . $page . ".php"; return; }' . "\n"
        . 'include ' . var_export($root . '/include/authenticate.php', true) . ";\n"
        . 'if ($endpoint === "/identity") { header("Content-Type: application/json"); echo json_encode(["ref" => $userref, "token" => generateCSRFToken($usersession, "clear"), "identifier" => $CSRF_token_identifier]); return; }' . "\n"
        . '$USER_SELECTION_COLLECTION = ' . (int) $collection . ";\n"
        . 'if ($endpoint === "/clear") { include ' . var_export($directory . '/pages/ajax/collections.php', true) . '; return; }';
    file_put_contents($directory . '/router.php', $router);
    // This fixture rewrites its configuration between requests.
    $cache_args = getenv('RS_UPLOAD_FILE_CACHE') === '1' ? ['-d', 'apc.enabled=0'] : [];
    $server = proc_open([PHP_BINARY, '-d', 'opcache.enable=0', ...$cache_args, '-S', $address, $directory . '/router.php'],
        [['pipe', 'r'], ['file', $directory . '/server.log', 'a'], ['file', $directory . '/server.log', 'a']], $pipes);
    $check(is_resource($server), 'HTTP server failed to start');
    $request = static function (
        string $endpoint,
        ?array $post = null,
        ?string $cookie = null,
        array $extra_cookies = [],
        array $curl_options = []
    ) use (
        $address,
        $cookie_file
    ): array {
        $handle = curl_init('http://' . $address . $endpoint);
        $headers = [];
        curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'ResourceSpace automated tests',
            CURLOPT_HTTPHEADER => ['Origin: ' . $GLOBALS['baseurl']],
            CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$headers) {
                $headers[] = trim($line);
                return strlen($line);
            }]);
        if ($post !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        if ($cookie !== null) {
            curl_setopt($handle, CURLOPT_COOKIE, $cookie);
        } else {
            curl_setopt_array($handle, [CURLOPT_COOKIEFILE => $cookie_file, CURLOPT_COOKIEJAR => $cookie_file]);
            if ($extra_cookies !== []) {
                curl_setopt($handle, CURLOPT_COOKIE, http_build_query($extra_cookies, '', '; '));
            }
        }
        if ($curl_options !== []) {
            curl_setopt_array($handle, $curl_options);
        }
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);
        // Opt-in visual evidence contains isolated fixture HTML, never installation config or cookies.
        if (getenv('RS_FIGMA_BROWSER_FIXTURE') === '1' && $post === null && $status === 200
            && (str_starts_with($endpoint, '/view/') || str_starts_with($endpoint, '/view-resource'))) {
            $captures = sys_get_temp_dir() . '/rs-figma-pages';
            if (!is_dir($captures)) {
                mkdir($captures, 0700);
            }
            file_put_contents($captures . '/' . hash('sha256', $endpoint) . '.json', json_encode([
                'endpoint' => $endpoint, 'body' => $body,
            ]));
        }
        return ['status' => $status, 'body' => $body, 'headers' => $headers];
    };
    $ready = false;
    for ($attempt = 0; $attempt < 100; $attempt++) {
        if (($probe = $request('/ready'))['body'] === 'ready') {
            $ready = true;
            break;
        }
        usleep(20000);
    }
    $check($ready, 'HTTP server not ready: ' . json_encode($probe) . substr(file_get_contents($directory . '/server.log'), -2500));
    if ($browser_files) {
        ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $resource]);
        save_usergroup($group, ['permissions' => 's,g,q,f*']);
        $configuration['alt_files_visible_when_restricted'] = true;
        $download_count = static fn(): int => (int) ps_value(
            'SELECT COUNT(*) AS value FROM resource_log WHERE resource = ? AND alt_ref = ? AND user = ? AND type = ?',
            ['i', $resource, 'i', $alternative, 'i', $user, 's', LOG_CODE_DOWNLOADED],
            0
        );
        $before_downloads = $download_count();
        foreach ([true, false] as $allow_download) {
            $configuration['restricted_full_download'] = $allow_download;
            file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
            $mode = $allow_download ? 'allowed' : 'denied';
            $profile = $directory . '/chrome-files-' . $mode;
            $downloads = $directory . '/browser-downloads-' . $mode;
            mkdir($profile . '/Default', 0700, true);
            mkdir($downloads);
            file_put_contents($profile . '/Default/Preferences', json_encode(['download' => [
                'default_directory' => $downloads, 'prompt_for_download' => false,
            ]]));
            $chrome = proc_open([
                'google-chrome', '--headless', '--dump-dom', '--no-sandbox', '--disable-dev-shm-usage',
                '--virtual-time-budget=12000', '--user-data-dir=' . $profile, 'http://' . $address . '/browser-files',
            ], [['pipe', 'r'], ['file', $directory . '/chrome.html', 'w'], ['file', $directory . '/chrome.log', 'w']], $chrome_pipes);
            $check(is_resource($chrome), 'Chrome failed to start');
            fclose($chrome_pipes[0]);
            $deadline = microtime(true) + 25;
            while (proc_get_status($chrome)['running'] && microtime(true) < $deadline) {
                // An attachment navigation can leave headless Chrome running after it prints the DOM.
                if ($allow_download
                    && str_contains(file_get_contents($directory . '/chrome.html'), 'id="files-result">PASS')) {
                    $saved = glob($downloads . '/*.txt');
                    if (count($saved) === 1 && file_get_contents($saved[0]) === $bytes) {
                        break;
                    }
                }
                usleep(50000);
            }
            if (proc_get_status($chrome)['running']) {
                proc_terminate($chrome);
                usleep(250000);
                if (proc_get_status($chrome)['running']) {
                    proc_terminate($chrome, 9);
                }
            }
            proc_close($chrome);
            $html = file_get_contents($directory . '/chrome.html');
            $check(str_contains($html, 'id="files-result">PASS'),
                'Chrome Files ' . $mode . ' failed: ' . (preg_match('/<pre id="files-result">(.*?)<\/pre>/s', $html, $out)
                    ? $out[1] : substr(file_get_contents($directory . '/chrome.log'), -2200)));
            $delivered = glob($downloads . '/*');
            $check($allow_download ? count($delivered) === 1 && file_get_contents($delivered[0]) === $bytes
                : $delivered === [], 'Chrome received unexpected alternative bytes in the ' . $mode . ' case');
            $check($download_count() === $before_downloads + 1, 'Alternative download audit count was incorrect');
        }
        return;
    }
    if ($browser_upload) {
        $before_uploads = array_column(get_alternative_files($resource), 'ref');
        $last_log = ps_value('SELECT MAX(ref) value FROM resource_log WHERE resource = ?', ['i', $resource], 0);
        $resource_count = ps_value('SELECT COUNT(*) value FROM resource WHERE ref > 0', [], 0);
        $chrome = proc_open([
            'google-chrome', '--headless', '--dump-dom', '--no-sandbox', '--disable-dev-shm-usage',
            '--force-prefers-reduced-motion', '--virtual-time-budget=70000',
            '--user-data-dir=' . $directory . '/chrome', 'http://' . $address . '/browser-upload',
        ], [['pipe', 'r'], ['file', $directory . '/chrome.html', 'w'], ['file', $directory . '/chrome.log', 'w']], $chrome_pipes);
        $check(is_resource($chrome), 'Chrome failed to start');
        fclose($chrome_pipes[0]);
        proc_close($chrome);
        $html = file_get_contents($directory . '/chrome.html');
        $check(str_contains($html, 'id="upload-result">PASS'),
            'Browser upload failed: ' . (preg_match('/<pre id="upload-result">(.*?)<\/pre>/s', $html, $out)
                ? $out[1] : substr(file_get_contents($directory . '/chrome.log'), -2200)));
        $new = array_diff(array_column(get_alternative_files($resource), 'ref'), $before_uploads);
        $replacement_events = ps_array(
            'SELECT type AS value
               FROM resource_log
              WHERE resource = ? AND ref > ? AND (type = ? OR (type = ? AND diff = ?))
              ORDER BY ref',
            ['i', $resource, 'i', $last_log, 's', LOG_CODE_REPLACED, 's', LOG_CODE_TRANSFORMED, 's', $GLOBALS['lang']['exiftooltag']]
        );
        $check(
            $replacement_events === [LOG_CODE_REPLACED, LOG_CODE_TRANSFORMED, LOG_CODE_REPLACED],
            'Replacement must skip metadata extraction when checked and extract when unchecked'
        );
        $check(
            count($new) === 2 && file_get_contents($path) === 'Browser replacement bytes'
            && ps_value('SELECT COUNT(*) value FROM resource WHERE ref > 0', [], 0) === $resource_count,
            'Browser upload changed unexpected records or left the wrong original bytes'
        );
        $thumb = imagecreatefromjpeg(get_resource_path($resource, true, 'thm', false, 'jpg'));
        $colour = imagecolorsforindex($thumb, imagecolorat($thumb, 0, 0));
        $check($colour['green'] > 200 && $colour['red'] < 30, 'Uploaded preview thumbnail did not contain the selected JPEG');
        $uploaded = [];
        foreach ($new as $ref) {
            $uploaded[] = file_get_contents(get_resource_path($resource, true, '', false, 'txt', true, 1, false, '', $ref));
        }
        $check(in_array('Browser alternative bytes', $uploaded, true) && in_array($bytes, $uploaded, true),
            'Browser upload did not preserve the expected alternative and retained-original bytes');
        $image_path = get_resource_path($transform_resource, true, '', false, 'jpg');
        $check(array_slice(getimagesize($image_path), 0, 2) === [1600, 1000]
            && get_alternative_files($transform_resource) === [],
            'Standalone replacement did not store the replacement image without an alternative');
        if ($offline_previews) {
            $preview_jobs = array_values(array_filter(
                job_queue_get_jobs('create_previews', STATUS_ACTIVE, $user),
                static fn(array $job): bool => (int) (json_decode($job['job_data'], true)['resource'] ?? 0)
                    === $transform_resource
            ));
            $check(count($preview_jobs) === 1, 'Standalone replacement did not queue full previews');
            $job = $preview_jobs[0];
            $previous_user = get_user($GLOBALS['userref']);
            $previous_job_state = $GLOBALS['offline_job_in_progress'] ?? null;
            try {
                $check(job_queue_run_job($job, false) === 'Complete', 'Replacement preview worker did not finish');
                $remaining_job = job_queue_get_job($job['ref']);
                $check(!$remaining_job || (int) $remaining_job['status'] === STATUS_COMPLETE,
                    'Replacement preview job did not complete successfully');
            } finally {
                setup_user($previous_user);
                $GLOBALS['offline_job_in_progress'] = $previous_job_state;
                if (job_queue_get_job($job['ref'])) {
                    job_queue_delete($job['ref']);
                }
            }
        }
        $preview = get_resource_preview(get_resource_data($transform_resource, false), ['scr', 'pre', 'thm']);
        $check($preview !== false, 'Standalone replacement has no generated preview');
        $preview_image = imagecreatefromjpeg($preview['path']);
        $check($preview_image !== false && ((imagecolorat($preview_image, 1, 1) >> 16) & 255) > 200,
            'Standalone replacement did not regenerate the preview from the new image');
        imagedestroy($preview_image);
        return;
    }
    $login = $request('/login', ['username' => $name, 'password' => 'BrowserPassword1']);
    $result = json_decode($login['body'], true);
    $check(($result['valid'] ?? false) && $result['ref'] == $user, 'HTTP login failed: ' . $login['body']);
    $check(stripos(implode("\n", $login['headers']), 'HttpOnly') !== false, 'Login cookie missing HttpOnly');
    $identity = $request('/identity');
    $identity_data = json_decode($identity['body'], true);
    $check(($identity_data['ref'] ?? 0) == $user, 'Cookie did not authenticate subsequent request: ' . $identity['body']);
    $token = $identity_data['token'];
    $identifier = $identity_data['identifier'];
    if ($replacement_parity) {
        include_once $root . '/include/api_functions.php';
        $source = $directory . '/replacement-api.txt';
        file_put_contents($source, 'Native API replacement bytes');
        $replacement_parameters = [
            'function' => 'replace_resource_file',
            'ref' => $resource,
            'file_location' => $source,
            'keep_original' => '0',
        ];
        $api_key = get_api_key($user);
        $api_url = static function (bool $keep, $target = null) use ($name, $replacement_parameters, $api_key): string {
            $query = http_build_query(['user' => $name, 'keep_original' => $keep ? '1' : '0',
                'ref' => $target ?? $replacement_parameters['ref']]
                + $replacement_parameters);
            return '/replacement-api?' . $query . '&sign=' . hash('sha256', $api_key . $query);
        };
        $multipart_query = http_build_query([
            'user' => $name, 'function' => 'upload_multipart', 'ref' => $resource,
            'no_exif' => '1', 'revert' => '0',
        ]);
        $multipart_url = '/replacement-api?' . $multipart_query . '&sign='
            . hash('sha256', $api_key . $multipart_query);
        $multipart_upload = static fn(string $file): array => $request($multipart_url, null, '', [], [
            CURLOPT_POSTFIELDS => ['file' => new CURLFile($file, 'text/plain', 'multipart.txt')],
        ]);
        $native_url = '/replacement-api?authmode=native&' . http_build_query($replacement_parameters);
        $standalone = '/upload-batch?replace_resource=' . $resource;
        $overlay = '/view/replace?ref=' . $resource;
        $before = array_column(get_alternative_files($resource), 'ref');
        $original_configuration = $configuration;
        $write_configuration = static function (array $overrides = []) use ($directory, $original_configuration): void {
            file_put_contents(
                $directory . '/config.php',
                '<?php return ' . var_export($overrides + $original_configuration, true) . ';'
            );
        };
        $expect_denial = static function (string $case) use ($check, $request, $overlay, $standalone): void {
            $check($request($overlay)['status'] === 403 && $request($standalone)['status'] === 403,
                $case . ' could open a replacement form');
        };
        $check($request($overlay . '.5')['status'] === 404 && $request($standalone . '.5')['status'] === 400,
            'A malformed replacement reference was coerced by the web forms');
        ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $user + 1000, 'i', $resource]);
        try {
            $check($request('/view/replace?ref=' . $resource)['status'] === 403
                && $request($standalone)['status'] === 403,
                'Locked resource could open a replacement form');
            $native = $request($native_url);
            $check($native['status'] === 401,
                'Unexpected browser-native replacement response: ' . $native['status']);
            $denied = $request($api_url(true), ['call' => 'replace'], '');
            $check((json_decode($denied['body'], true)['Status'] ?? '') === 'FAILED'
                && file_get_contents($path) === $bytes && is_file($source),
                'Locked signed API replacement changed file state: ' . $denied['body']);
        } finally {
            ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $resource]);
        }
        $allowed_form = $request($standalone);
        $check($allowed_form['status'] === 200 && str_contains($allowed_form['body'], 'id="uploader"'),
            'Permitted standalone replacement form did not render');
        $write_configuration(['fstemplate_alt_threshold' => $resource + 1]);
        $expect_denial('Read-only resource');
        $readonly = $request($api_url(true), ['call' => 'replace'], '');
        $check((json_decode($readonly['body'], true)['Status'] ?? '') === 'FAILED'
            && file_get_contents($path) === $bytes && is_file($source),
            'Signed API replaced a read-only file');
        $write_configuration();
        save_usergroup($group, ['permissions' => $edit_permissions . ',XE1']);
        $expect_denial('Resource type excluded from editing');
        $type_denied = $request($api_url(true), ['call' => 'replace'], '');
        $check((json_decode($type_denied['body'], true)['Status'] ?? '') === 'FAILED'
            && file_get_contents($path) === $bytes && is_file($source),
            'Signed API ignored the resource-type edit restriction');
        save_usergroup($group, ['permissions' => $edit_permissions]);

        $metadata_share_key = generateRandomTestID(10);
        ps_query(
            'INSERT INTO external_access_keys (resource, access_key, user, usergroup, access) VALUES (?, ?, ?, ?, ?)',
            ['i', $resource, 's', $metadata_share_key, 'i', $user, 'i', $group, 'i', RESOURCE_ACCESS_FULL]
        );
        $share_query = '&k=' . $metadata_share_key;
        $write_configuration(['external_share_view_as_internal' => false]);
        $check($request($overlay . $share_query)['status'] === 403
            && $request($standalone . $share_query)['status'] === 403,
            'An external resource share exposed replacement controls');
        $write_configuration(['external_share_view_as_internal' => true]);
        $check($request($overlay . $share_query)['status'] === 200
            && $request($standalone . $share_query)['status'] === 200,
            'An authenticated internal share denied an otherwise permitted replacement');
        $write_configuration();
        $original_type_config = ps_value('SELECT config_options AS value FROM resource_type WHERE ref = ?', ['i', 1], '');
        $type_code = '$data_only_resource_types = [1];';
        $check(save_resource_type(1, ['config_options' => '//SIG' . sign_code($type_code) . "\n" . $type_code]),
            'Could not set the data-only resource-type fixture');
        try {
            $expect_denial('Data-only resource type');
            $data_only = $request($api_url(true), ['call' => 'replace'], '');
            $check((json_decode($data_only['body'], true)['Status'] ?? '') === 'FAILED'
                && file_get_contents($path) === $bytes && is_file($source)
                && array_column(get_alternative_files($resource), 'ref') === $before,
                'Signed API replacement changed a data-only resource');
        } finally {
            save_resource_type(1, ['config_options' => (string) $original_type_config]);
        }
        $invalid = $request($api_url(true, $resource . '.5'), ['call' => 'replace'], '');
        $check((json_decode($invalid['body'], true)['Status'] ?? '') === 'FAILED'
            && file_get_contents($path) === $bytes && is_file($source)
            && array_column(get_alternative_files($resource), 'ref') === $before,
            'Signed API accepted a fractional replacement resource ID');
        save_usergroup($group, ['permissions' => str_replace(',c,', ',', $edit_permissions)]);
        $no_upload = $request($api_url(true), ['call' => 'replace'], '');
        $check((json_decode($no_upload['body'], true)['Status'] ?? '') === 'FAILED'
            && file_get_contents($path) === $bytes && is_file($source)
            && array_column(get_alternative_files($resource), 'ref') === $before,
            'Signed API rejection for missing upload permission changed retained-original state');
        save_usergroup($group, ['permissions' => $edit_permissions]);
        $empty = $directory . '/replacement-empty.txt';
        file_put_contents($empty, '');
        $icc_path = get_resource_path($resource, true, '', false, 'icc');
        file_put_contents($icc_path, 'Existing ICC fixture');
        $log_before = get_resource_log($resource)['data'];
        $empty_upload = $multipart_upload($empty);
        $check($empty_upload['status'] === 500
            && (json_decode($empty_upload['body'], true)['status'] ?? '') === 'fail',
            'The multipart API did not reject the empty replacement: ' . $empty_upload['status']);
        $check(is_file($path) && file_get_contents($path) === $bytes, 'Empty multipart upload lost the original');
        $check(file_get_contents($icc_path) === 'Existing ICC fixture'
            && array_column(get_alternative_files($resource), 'ref') === $before
            && get_resource_log($resource)['data'] === $log_before,
            'Empty multipart upload altered the ICC sidecar, file history or resource log');
        $versioned = $request($api_url(false), ['call' => 'replace'], '');
        $versioned_result = json_decode($versioned['body'], true);
        $check(($versioned_result['Status'] ?? '') === 'FAILED'
            && str_contains($versioned_result['Message'] ?? '', 'keep_original=false')
            && file_get_contents($path) === $bytes && is_file($source),
            'Versioning did not preserve the original: ' . $versioned['body']);
        $write_configuration(['rse_version_override_groups' => [$group]]);
        $allowed = $request($api_url(false), ['call' => 'replace'], '');
        $check((json_decode($allowed['body'], true)['Status'] ?? '') === 'SUCCESS'
            && file_get_contents($path) === 'Native API replacement bytes'
            && array_column(get_alternative_files($resource), 'ref') === $before,
            'Signed API replacement did not honour keep_original=false: ' . $allowed['body']);
        file_put_contents($source, 'Native API retained replacement bytes');
        ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $user, 'i', $resource]);
        try {
            $retained = $request($api_url(true), ['call' => 'replace'], '');
        } finally {
            ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $resource]);
        }
        $new_alternatives = array_values(array_diff(array_column(get_alternative_files($resource), 'ref'), $before));
        $check((json_decode($retained['body'], true)['Status'] ?? '') === 'SUCCESS'
            && file_get_contents($path) === 'Native API retained replacement bytes' && count($new_alternatives) === 1,
            'Signed API replacement did not honour keep_original=true: ' . $retained['body']);
        $retained_path = get_resource_path($resource, true, '', false, 'txt', true, 1, false, '', $new_alternatives[0]);
        $check(file_get_contents($retained_path) === 'Native API replacement bytes',
            'Signed API did not retain the exact previous file');
        $multipart = $directory . '/replacement-multipart.txt';
        file_put_contents($multipart, 'Signed multipart replacement bytes');
        $successful_multipart = $multipart_upload($multipart);
        $check($successful_multipart['status'] === 204
            && file_get_contents($path) === 'Signed multipart replacement bytes',
            'Valid multipart replacement did not write the expected bytes: ' . $successful_multipart['status']);
        return;
    }
    $attachment_info_url = '/view/info?ref=' . $resource;
    $pushed = create_resource(1, 0);
    $resources[] = $pushed;
    $push_setting = (int) ps_value('SELECT push_metadata AS value FROM resource_type WHERE ref = 1', [], 0);
    try {
        save_resource_type(1, ['push_metadata' => 1]);
        update_field($pushed, $first_field, 'General attached metadata');
        update_field($pushed, $specific_second, 'Second attached metadata tab');
        $check(update_related_resource($resource, $pushed), 'Unable to relate the pushed metadata fixture');
        $attached = $request($attachment_info_url);
        $attachment_document = new DOMDocument();
        $attachment_document->loadHTML($attached['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($attachment_document);
        $card = $xpath->query('//article[@class="resource-attached-card"]')->item(0);
        if ($card !== null && getenv('RS_ATTACHMENTS_BROWSER_FIXTURE') === '1') {
            file_put_contents(sys_get_temp_dir() . '/rs-046-attached-card.html', $attachment_document->saveHTML($card));
        }
        $check(
            $attached['status'] === 200 && $card !== null,
            'Info did not render the attached-resource card (HTTP ' . $attached['status'] . ')'
        );
        $check(
            $xpath->query('./div[contains(@class, "resource-attached-heading")]/h6', $card)->length === 1
            && $xpath->query('./div/a[@data-resource-navigation]/i[@aria-hidden="true"]', $card)->length === 1
            && $xpath->query('./dl/div[@class="metadata-field"]/dd[@class="field-text"]', $card)->length === 3
            && $xpath->query('.//*[@role="tab"]', $card)->length === 2
            && str_contains($card->textContent, 'General attached metadata')
            && str_contains($card->textContent, 'Second attached metadata tab'),
            'Info did not render the attached-resource heading, details, and metadata tabs'
        );
        ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_CONFIDENTIAL, 'i', $pushed]);
        $check(
            !str_contains($request($attachment_info_url)['body'], 'resource-attached-card'),
            'Info exposed a confidential attachment'
        );
    } finally {
        update_related_resource($resource, $pushed, false);
        delete_resource($pushed);
        save_resource_type(1, ['push_metadata' => $push_setting]);
    }

    $location_resource = create_resource(1, 0);

    $resources[] = $location_resource;
    $location_url = '/view/geo_edit?ref=' . $location_resource . '&search=location+context&offset=2';
    $state = static fn () => get_resource_data($location_resource, false);
    $form = $request($location_url);
    $check(
        $form['status'] === 200 && str_contains($form['body'], 'data-resource-location-editor')
            && str_contains($form['body'], 'name="' . $identifier . '"')
            && str_contains($form['body'], 'search=location+context'),
        'Location editor did not render in the resource content context'
    );
    $landing = $request($location_url . '&fullpage=true');
    $check(
        $landing['status'] === 302 && str_contains(implode("\n", $landing['headers']), 'open_content_page=geo_edit'),
        'Location deep link did not open the editor in the resource view'
    );
    $post_location = ['save_location' => '1', 'geo-loc' => '0, -10.5', 'map-zoom' => '8'];
    $check(
        $request($location_url . '&' . http_build_query($post_location))['status'] === 405,
        'Location editor accepted a state-changing GET'
    );
    foreach ([[], [$identifier => 'invalid']] as $invalid_token) {
        $check($request($location_url, $post_location + $invalid_token)['status'] === 400, 'Location CSRF accepted');
    }
    ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $user + 1, 'i', $location_resource]);
    $denied_location = $request($location_url, $post_location + [$identifier => $token]);
    $check($denied_location['status'] === 403 && $state()['geo_lat'] === null, 'Locked location was changed');
    ps_query('UPDATE resource SET lock_user = NULL WHERE ref = ?', ['i', $location_resource]);
    $invalid_location = $request(
        $location_url,
        array_replace($post_location, ['geo-loc' => '91, 1', $identifier => $token])
    );
    $check(
        str_contains($invalid_location['body'], 'id="resource-location-error"') && $state()['geo_lat'] === null,
        'Location validation did not preserve the resource'
    );
    $saved_location = $request($location_url, $post_location + [$identifier => $token]);
    $location_redirect = json_decode($saved_location['body'], true)['redirecturl'] ?? '';
    $location_data = $state();
    $check(
        $saved_location['status'] === 200 && str_contains($location_redirect, '/pages/view/info.php')
            && str_contains($location_redirect, 'search=location+context') && str_contains($location_redirect, 'offset=2')
            && (float) $location_data['geo_lat'] === 0.0 && (float) $location_data['geo_long'] === -10.5
            && (int) $location_data['mapzoom'] === 8,
        'Location did not persist and return to Info: ' . $saved_location['body']
    );
    $location_info = $request('/view/info?ref=' . $location_resource);
    $check(
        str_contains($location_info['body'], '/pages/view/geo_edit.php')
            && str_contains($location_info['body'], 'data-latitude="0"'),
        'Info did not show the saved marker and inline editor link'
    );
    $cleared_location = $request(
        $location_url,
        array_replace($post_location, ['geo-loc' => '', $identifier => $token])
    );
    $location_data = $state();
    $check(
        $cleared_location['status'] === 200 && $location_data['geo_lat'] === null
            && $location_data['geo_long'] === null && $location_data['mapzoom'] === null,
        'Clearing the location did not remove the coordinates and zoom'
    );
    $location_config = file_get_contents($directory . '/config.php');
    try {
        file_put_contents($directory . '/config.php', '<?php return ' . var_export([
            'disable_geocoding' => true,
        ] + $configuration, true) . ';');
        $check(
            $request($location_url)['status'] === 403
                && $request($location_url, $post_location + [$identifier => $token])['status'] === 403
                && $state()['geo_lat'] === null,
            'Disabled geocoding allowed location edits'
        );
        file_put_contents($directory . '/config.php', '<?php return ' . var_export([
            'fstemplate_alt_threshold' => $location_resource + 1,
        ] + $configuration, true) . ';');
        $check(
            $request($location_url, $post_location + [$identifier => $token])['status'] === 403
                && $state()['geo_lat'] === null,
            'Read-only resource allowed location edits'
        );
        file_put_contents($directory . '/config.php', '<?php return ' . var_export([
            'edit_autosave' => true,
        ] + $configuration, true) . ';');
        $auto = $request($location_url, $post_location + ['location_autosave' => '1', $identifier => $token]);
        $check(
            $auto['status'] === 204 && (float) $state()['geo_long'] === -10.5,
            'Location autosave did not persist without replacing the editor'
        );
    } finally {
        file_put_contents($directory . '/config.php', $location_config);
    }
    $analytics_ref = create_resource(1, 0);
    $resources[] = $analytics_ref;
    $analytics_url = '/view/analytics?ref=' . $analytics_ref;
    $analytics_host = '/view-resource?ref=' . $analytics_ref . '&tab=analytics';
    $analytics_fixture = getenv('RS_ANALYTICS_FIXTURE');
    CheckDBStruct('plugins/resource_usage/dbstruct');
    $check($request($analytics_url)['status'] === 403
        && !str_contains($request($analytics_host)['body'], 'id="analytics"'), 'Disabled Analytics is visible');
    ps_query(
        'INSERT INTO resource_usage (resource, usage_location, usage_medium, description, usage_date)
         VALUES (?, ?, ?, ?, CURRENT_DATE)',
        ['i', $analytics_ref, 's', 'Website', 's', 'Retired medium', 's', 'Usage <example>']
    );
    $analytics_usage = $analytics_ref;
    $older_download = resource_log($analytics_ref, LOG_CODE_DOWNLOADED, 0, '', '', '', 1);
    ps_query(
        'UPDATE resource_log SET date = DATE_SUB(NOW(), INTERVAL 2 WEEK), user = ? WHERE ref = ?',
        ['i', $user, 'i', $older_download]
    );
    resource_log($analytics_ref, LOG_CODE_DOWNLOADED, 0);
    resource_log($analytics_ref, LOG_CODE_DOWNLOADED, 0, '', '', '', 42);
    $analytics_share_key = generate_resource_access_key($analytics_ref, $user, RESOURCE_ACCESS_FULL, '', 'Analytics test');
    $check(is_string($analytics_share_key) && $analytics_share_key !== '', 'Failed to create the resource share');
    foreach ([[true, false], [false, true], [true, true]] as [$summary, $plugin]) {
        $settings = [
            'plugins' => $plugin ? ['resource_usage'] : [],
            'external_share_view_as_internal' => false,
            'download_summary' => $summary,
            'log_resource_views' => true,
            'download_usage' => true,
            'download_usage_options' => [1 => 'Test & print'],
        ] + $configuration;
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($settings, true) . ';');
        $host = $request($analytics_host);
        $result = $request($analytics_url);
        $rights = $request('/view/rights?ref=' . $analytics_ref);
        $check(
            $result['status'] === ($summary ? 200 : 403)
            && str_contains($host['body'], 'data-resource-tab="analytics"') === $summary
            && (!$plugin || str_contains($host['body'], 'id="rights"'))
            && str_contains($rights['body'], 'id="resource-rights-' . $analytics_ref . '-usage"') === $plugin
            && str_contains($rights['body'], 'Usage &lt;example&gt;') === $plugin
            && !str_contains($host['body'], 'Usage &lt;example&gt;')
            && str_contains($result['body'], 'Test &amp; print') === $summary
            && str_contains($result['body'], 'class="resource-download-count">3<') === $summary
            && !str_contains($result['body'], 'Usage &lt;example&gt;')
            && str_contains($result['body'], 'Downloads by user group') === $summary
            && !str_contains($result['body'], 'Views by user group'),
            'Analytics mismatch (summary ' . (int) $summary . ', plugin ' . (int) $plugin
            . ', status ' . $result['status'] . ', host ' . $host['status'] . ', rights ' . $rights['status'] . ')'
        );
        $shared = $request($analytics_url . '&k=' . $analytics_share_key, null, '');
        $check($shared['status'] === 403 && !str_contains($shared['body'], 'Usage &lt;example&gt;')
            && !str_contains($shared['body'], 'Downloads by user group'), 'Share exposed internal Analytics');
    }
    save_usergroup($group, ['permissions' => $edit_permissions . ',v']);
    unset($settings['log_resource_views']);
    $settings['download_usage'] = false;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($settings, true) . ';');
    $result = $request($analytics_url);
    $check(
        str_contains($result['body'], 'Views by user group') && str_contains($result['body'], 'Views over time')
        && str_contains($result['body'], 'Downloads over time') && !str_contains($result['body'], 'Test &amp; print')
        && !str_contains($result['body'], 'Retired medium')
        && str_contains($request('/view/rights?ref=' . $analytics_ref)['body'], 'Retired medium'),
        'Historical views, chart series or usage medium in Rights lost'
    );
    $empty_ref = create_resource(1, 0);
    $resources[] = $empty_ref;
    $empty_host = $request('/view-resource?ref=' . $empty_ref . '&tab=analytics');
    $empty_tab = $request('/view/analytics?ref=' . $empty_ref);
    $check(
        str_contains($empty_host['body'], 'data-resource-tab="analytics"') && $empty_tab['status'] === 200
        && str_contains($empty_tab['body'], 'class="resource-download-count">0<')
        && !str_contains($empty_tab['body'], 'No usage has been recorded')
        && str_contains($request('/view/rights?ref=' . $empty_ref)['body'], 'No usage has been recorded')
        && !str_contains($empty_tab['body'], '<resource-analytics-chart'),
        'Empty Analytics or view logging switch failed'
    );
    if ($analytics_fixture && is_dir($analytics_fixture)) {
        file_put_contents($analytics_fixture . '/host.html', $host['body']);
        file_put_contents($analytics_fixture . '/analytics.html', $result['body']);
    }

    // Keep the same signed-in user with Log permission and change only how the share is viewed.
    $share_query = '?' . http_build_query(['ref' => $analytics_ref, 'k' => $analytics_share_key]);
    $share_url = '/view-resource' . $share_query . '&tab=analytics';
    $external = $request($share_url);
    $check(
        $external['status'] === 200 && str_contains($external['body'], 'data-resource-tab="info"')
        && !str_contains($external['body'], 'single-resource-header-card-status')
        && !str_contains($external['body'], 'data-resource-collection'),
        'External share did not fall back to Info with the reduced header'
    );
    foreach (['workflow', 'relations', 'rights', 'log', 'analytics'] as $tab) {
        $check(
            !str_contains($external['body'], 'id="' . $tab . '"')
            && $request('/view/' . $tab . $share_query)['status'] === 403,
            'External share exposed the ' . $tab . ' tab or its direct page'
        );
    }
    $settings['external_share_view_as_internal'] = true;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($settings, true) . ';');
    $internal = $request($share_url);
    $check(
        $internal['status'] === 200 && str_contains($internal['body'], 'data-resource-tab="analytics"')
        && str_contains($internal['body'], 'single-resource-header-card-status')
        && str_contains($internal['body'], 'data-resource-collection')
        && $request('/view/analytics' . $share_query)['status'] === 200
        && $request('/view/analytics' . $share_query, null, '')['status'] === 403,
        'Only a signed-in internal viewer should regain the full header and permitted Analytics tab'
    );
    save_usergroup($group, ['permissions' => $edit_permissions]);
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $id_routes = [
        ['/view-resource', 'ref', []],
        ['/view/info', 'ref', []], ['/view/edit', 'ref', []],
        ['/view/files', 'ref', []], ['/view/log', 'ref', []],
        ['/view/comments', 'ref', []], ['/view/rights', 'ref', []],
        ['/view/share', 'ref', []], ['/view/relations', 'ref', []],
        ['/view/replace', 'ref', []], ['/view/upload_preview', 'ref', []],
        ['/view/alternative_files', 'ref', []],
        ['/view/alternative_upload', 'alternative', []],
        ['/view/alternative_file', 'resource', ['ref' => $alternative]],
        ['/view/alternative_file', 'ref', ['resource' => $resource]],
        ['/view-resource', 'alternative_ref', ['ref' => $resource, 'content_page' => 'alternative_file']],
        ['/transform-panel', 'ref', ['ajax' => 'true']],
        ['/transform-crop', 'ref', ['ajax' => 'true']],
    ];
    foreach ($id_routes as [$id_route, $id_parameter, $id_context]) {
        $missing_id = $request(
            $id_route . '?' . http_build_query($id_context + [$id_parameter => 2147483647])
        );
        $check($missing_id['status'] === 404, 'Missing identifier did not return 404: ' . $id_route);
        $invalid_ids = [$resource . '.5', $resource . '.0', '1e1', 'invalid', '', '-1', '0', [$resource]];
        foreach ($invalid_ids as $invalid_id) {
            $invalid_id_response = $request(
                $id_route . '?' . http_build_query($id_context + [$id_parameter => $invalid_id])
            );
            $check(
                $invalid_id_response['status'] === 404 && $invalid_id_response['body'] === $missing_id['body'],
                'Invalid identifier response differs from missing resource: ' . $id_route . '/' . $id_parameter
            );
        }
        $invalid_id_post = $request(
            $id_route . '?' . http_build_query($id_context + [$id_parameter => $resource]),
            [$id_parameter => $resource . '.5']
        );
        $check(
            $invalid_id_post['status'] === 404 && $invalid_id_post['body'] === $missing_id['body'],
            'Invalid POST identifier overrode the missing-resource contract: ' . $id_route
        );
    }
    if (getenv('RS_FIGMA_BROWSER_FIXTURE') === '1') {
        $shell = $request('/view-resource?ref=' . $resource);
        $check($shell['status'] === 200 && str_contains($shell['body'], 'single-resource-header-card-status'),
            'Resource shell did not render the workflow status');
    }
    foreach (['open_resource', 'open_alternative_ref'] as $landing_parameter) {
        $landing_context = $landing_parameter === 'open_resource' ? []
            : ['open_resource' => $resource, 'open_content_page' => 'alternative_file'];
        $invalid_landing = $request('/landing-header?' . http_build_query(
            $landing_context + [$landing_parameter => $resource . '.5']
        ));
        $check(
            $invalid_landing['status'] === 404
            && $invalid_landing['body'] === escape($GLOBALS['lang']['resourcenotfound']),
            'Landing header emitted output before rejecting a non-integer identifier'
        );
    }
    $transform_panel = $request('/transform-panel?ajax=true&ref=' . $transform_resource);
    $check(
        $transform_panel['status'] === 200 && str_contains($transform_panel['body'], 'resource-image-edit')
        && str_contains($transform_panel['body'], 'data-resource-image-preview')
        && str_contains($transform_panel['body'], 'pages/transform/image_edit.php'),
        'Dedicated transform panel did not render its controls'
    );
    $legacy_transform = $request('/transform-crop?ajax=true&ref=' . $transform_resource);
    $check(
        $legacy_transform['status'] === 200 && str_contains($legacy_transform['body'], 'imagetools_form')
        && !str_contains($legacy_transform['body'], 'data-resource-image-preview'),
        'Standalone transform lost its original layout'
    );
    $transform_url = '/transform-panel?ajax=true&ref=' . $transform_resource;
    $crop_url = '/transform-crop?ajax=true&ref=' . $transform_resource;
    $transform_save = [
        'saveaction' => 'alternative', 'new_width' => 8, 'new_height' => 6, 'new_ext' => 'jpg',
        'filename' => 'Transformed fixture', $identifier => $token,
    ];
    $check($request($transform_url . '&saveaction=alternative')['status'] === 405,
        'Transform accepted a save without POST');
    save_usergroup($group, ['permissions' => 's,g,c,f*']);
    try {
        foreach (['alternative', 'preview'] as $denied_action) {
            $response = $request($crop_url, ['saveaction' => $denied_action] + $transform_save);
            $check($response['status'] === 403, 'Standalone transform allowed a non-editor to save ' . $denied_action);
        }
        $check(get_alternative_files($transform_resource) === [], 'Denied transform saved an alternative');
        $check($request($crop_url)['status'] === 200, 'Standalone transform denied a download-only user');
    } finally {
        save_usergroup($group, ['permissions' => $edit_permissions]);
    }
    $saved_transform = $request($transform_url, $transform_save);
    $transformed_files = get_alternative_files($transform_resource);
    $check(
        $saved_transform['status'] === 200
            && json_decode($saved_transform['body'], true) === ['resourceImagePanelComplete' => true]
            && count($transformed_files) === 1 && $transformed_files[0]['name'] === 'Transformed fixture',
        'Panel transform did not save an alternative and signal completion: ' . $saved_transform['body']
    );
    delete_alternative_file($transform_resource, $transformed_files[0]['ref']);
    $toolbar_config = [
        'annotate_enabled' => false,
        'video_tracks_permitted_video_extensions' => ['mp4'],
        'plugins' => array_merge($configuration['plugins'] ?? [], [
            'pdf_split', 'video_bookend', 'video_tracks', 'openai_gpt', 'openai_image_edit',
        ]),
    ] + $configuration;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($toolbar_config, true) . ';');
    $toolbar_query = '?ref=' . $transform_resource;
    try {
        save_usergroup($group, ['permissions' => 's,g,c,f*']);
        $ai_page = '/plugins/openai_image_edit/pages/edit.php' . $toolbar_query . '&resource_image_panel=edit';
        $ai_source = '/plugins/openai_image_edit/pages/get_png.php' . $toolbar_query;
        $check($request($ai_page)['status'] === 403, 'A non-editor opened the AI editor');
        $check($request($ai_source)['status'] === 403, 'A non-editor read the AI source');
        $check(
            $request($ai_page, ['ajax' => 'true', $identifier => $token])['status'] === 403,
            'AI generation accepted a non-editor'
        );
        $check(
            $request('/plugins/openai_image_edit/pages/save_new.php' . $toolbar_query)['status'] === 405,
            'Save New accepted a GET'
        );
        $check(
            $request('/plugins/openai_image_edit/pages/save_new.php' . $toolbar_query, [$identifier => $token])['status'] === 403,
            'Save New accepted a user without edit access'
        );
        $pdf = $request('/toolbar-pdf' . $toolbar_query, ['method' => 'alternativefile', $identifier => $token]);
        $check(
            $pdf['status'] === 403,
            'PDF alternative save returned ' . $pdf['status'] . ' for a non-editor'
        );
        $tracks = $request('/toolbar-tracks' . $toolbar_query, [
            'generate' => 'yes', 'video_track_format' => 'mp4', 'video_track_save_alt' => 'yes', $identifier => $token,
        ]);
        $check(
            $tracks['status'] === 403
                && get_alternative_files($transform_resource) === [],
            'Video Tracks did not show the expected permission denial for a non-editor'
        );
        $check(
            $request('/toolbar-ai' . $toolbar_query, [$identifier => $token])['status'] === 403,
            'AI alternative save accepted a non-editor'
        );
        $check($request('/toolbar-ai' . $toolbar_query)['status'] === 405, 'AI alternative save accepted a GET');
        save_usergroup($group, ['permissions' => $edit_permissions . ',A,XU1']);
        $ai = $request($ai_page);
        $check(
            $ai['status'] === 200 && str_contains($ai['body'], 'data-openai-editor=')
            && !str_contains($ai['body'], 'value="alternative"') && !str_contains($ai['body'], 'value="new"'),
            'The AI editor offered a save blocked by A or XU1'
        );
        ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $user + 1000, 'i', $transform_resource]);
        save_usergroup($group, ['permissions' => $edit_permissions]);
        $check(
            $request($ai_page)['status'] === 403 && $request($ai_source)['status'] === 403,
            'Locked resource exposed the AI editor or source'
        );
        foreach (['/toolbar-pdf', '/toolbar-bookend'] as $endpoint) {
            $check($request($endpoint . $toolbar_query)['status'] === 403, 'Locked resource opened ' . $endpoint);
        }
        $check(
            $request('/toolbar-ai' . $toolbar_query, [$identifier => $token])['status'] === 403,
            'AI alternative save accepted a locked resource'
        );
        ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $transform_resource]);
        $ai = $request($ai_page);
        $check(
            $ai['status'] === 200 && str_contains($ai['body'], 'data-openai-editor=')
            && str_contains($ai['body'], 'value="alternative"') && str_contains($ai['body'], 'value="new"'),
            'AI editor did not offer authorised saves'
        );
        $ai_png = $request($ai_source);
        $check(
            $ai_png['status'] === 200 && str_starts_with($ai_png['body'], "\x89PNG\r\n\x1a\n"),
            'AI editor did not return a PNG source for an editor'
        );
        foreach ([[], [$identifier => 'invalid']] as $invalid_token) {
            $denied = $request($ai_page, ['ajax' => 'true'] + $invalid_token);
            $check(
                $denied['status'] === 400 && isset(json_decode($denied['body'], true)['error']['title']),
                'AI generation did not reject missing or invalid CSRF before image validation'
            );
        }
        $check($request($ai_page . '&k=external')['status'] === 403, 'External share opened the AI editor');
        $check($request($ai_source . '&k=external')['status'] === 403, 'External share read the AI source');
        $restricted_formats = ['image_toolbar_allowed_extensions' => ['PNG']] + $toolbar_config;
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($restricted_formats, true) . ';');
        $check(
            $request($ai_page)['status'] === 403 && $request($ai_source)['status'] === 403
            && $request($transform_url)['status'] === 415 && $request($crop_url)['status'] === 415,
            'Direct editor requests ignored the shared image extension list'
        );
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($toolbar_config, true) . ';');
        $tools = $request('/transform-panel' . $toolbar_query);
        $check(str_contains($tools['body'], 'data-resource-image-tool-page'), 'AI plugin missing from Edit Image');
        $heic_ref = create_resource(1, 0);
        $resources[] = $heic_ref;
        ps_query(
            'UPDATE resource SET file_extension = ?, preview_extension = ?, has_image = ? WHERE ref = ?',
            ['s', 'heic', 's', 'jpg', 'i', RESOURCE_PREVIEWS_ALL, 'i', $heic_ref]
        );
        copy(
            get_resource_path($transform_resource, true, 'scr', false, 'jpg'),
            get_resource_path($heic_ref, true, 'scr', true, 'jpg')
        );
        $heic_tools_url = '/pages/view/image_tools.php?ref=' . $heic_ref . '&resource_image_panel=edit';
        $heic_view = $request('/view-resource?ref=' . $heic_ref);
        $document = new DOMDocument();
        $document->loadHTML($heic_view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $launchers = $xpath->query('//*[@data-resource-image-panel-target="edit"]');
        $check($heic_view['status'] === 200 && $launchers->length === 1
            && str_contains($launchers[0]->getAttribute('href'), '/pages/view/image_tools.php')
            && !str_contains($document->saveHTML($launchers[0]), 'icon-wand-sparkles'), 'Incorrect HEIC launcher');
        $standalone_tools = $request('/pages/view/image_tools.php?ref=' . $heic_ref);
        $check(
            $standalone_tools['status'] === 302
            && str_contains(implode("\n", $standalone_tools['headers']), '/plugins/openai_image_edit/pages/edit.php?ref=' . $heic_ref),
            'Standalone editor did not open the first permitted tool'
        );
        $heic_tools = $request($heic_tools_url);
        $check($heic_tools['status'] === 200 && str_contains($heic_tools['body'], 'data-resource-image-tools')
            && str_contains($heic_tools['body'], 'data-open-first-tool') && str_contains($heic_tools['body'], 'icon-wand-sparkles')
            && !str_contains($heic_tools['body'], 'data-image-crop-tool'), 'Incorrect HEIC toolbar');
        $check($request($heic_tools_url . '&k=external')['status'] === 403, 'External share exposed HEIC tools');
        $fixture_dir = getenv('RS_AI_EDITOR_FIXTURE');
        $trim_config = [
            'plugins' => array_merge($toolbar_config['plugins'], ['video_splice']),
            'ffmpeg_preview_extension' => 'mp4',
            'videosplice_allowed_extensions' => ['mp4'],
        ] + $toolbar_config;
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($trim_config, true) . ';');
        $video_ref = create_resource(3, 0);
        $resources[] = $video_ref;
        ps_query(
            'UPDATE resource SET file_extension = ?, preview_extension = ?, has_image = ? WHERE ref = ?',
            ['s', 'mp4', 's', 'jpg', 'i', RESOURCE_PREVIEWS_ALL, 'i', $video_ref]
        );
        $trim_dir = getenv('RS_VIDEO_TRIM_FIXTURE');
        if ($trim_dir && is_file($trim_dir . '/clip.mp4')) {
            foreach (['', 'pre'] as $size) {
                copy($trim_dir . '/clip.mp4', get_resource_path($video_ref, true, $size, true, 'mp4'));
            }
        }
        $trim_url = '/plugins/video_splice/pages/trim.php?ref=' . $video_ref . '&resource_image_panel=edit&resource_tool_frame=true';
        $trim = $request($trim_url);
        $check(
            $trim['status'] === 200 && str_contains($trim['body'], 'resource-video-trim-panel')
            && !str_contains($trim['body'], '<video') && !str_contains($trim['body'], 'id="question_file"')
            && str_contains($trim['body'], 'name="input_end"') && str_contains($trim['body'], 'name="output_type"'),
            'Trim frame must render only the editing controls, beside the resource preview'
        );
        if ($trim_dir && is_file($trim_dir . '/clip.mp4')) {
            file_put_contents($trim_dir . '/controls.html', $trim['body']);
            file_put_contents($trim_dir . '/view.html', $request('/view-resource?ref=' . $video_ref)['body']);
            file_put_contents($trim_dir . '/tools.html', $request('/pages/view/image_tools.php?ref=' . $video_ref . '&resource_image_panel=edit')['body']);
            $standalone = $request('/plugins/video_splice/pages/trim.php?ref=' . $video_ref . '&resource_image_panel=edit');
            $check($standalone['status'] === 200 && str_contains($standalone['body'], '<video')
                && str_contains($standalone['body'], 'id="question_file"'), 'Standalone Trim lost its player');
            $download_trim = $request($trim_url, [
                'input_start' => '0', 'input_end' => '2', 'output_type' => 'download', $identifier => $token,
            ]);
            $check(
                $download_trim['status'] === 200 && str_contains(substr($download_trim['body'], 0, 32), 'ftyp')
                && stripos(implode("\n", $download_trim['headers']), 'Content-Disposition: attachment') !== false,
                'Trim frame did not return a native MP4 download'
            );
        }
        $embed_url = '/pages/embedvideo/embed.php?ref=' . $video_ref . '&resource_image_panel=embed-video';
        $embed_view = '/view-resource?ref=' . $video_ref;
        $launcher = 'data-resource-image-panel-target="embed-video"';
        $features->systemSwitch('embedvideo', false);
        $disabled = $request($embed_url);
        $check(
            $disabled['status'] === 403
            && !str_contains($request($embed_view)['body'], $launcher),
            'Disabled Embed Video should deny access and omit the preview action (HTTP ' . $disabled['status'] . ')'
        );
        $features->systemSwitch('embedvideo');
        $embed_config = [
            'embedvideo' => $GLOBALS['embedvideo'],
            'embedvideo_resourcetype' => 3,
            'allow_share' => true,
            'video_preview_original' => false,
        ] + $trim_config;
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($embed_config, true) . ';');
        $video_path = get_resource_path($video_ref, true, 'pre', true, 'mp4');
        if (!file_exists($video_path)) {
            file_put_contents($video_path, "\x00\x00\x00\x18ftypisom");
        }
        $subtitle = add_alternative_file($video_ref, 'Subtitles', 'English & Spanish', 'subtitles.vtt', 'vtt');
        $captions = "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nSubtitle\n";
        file_put_contents(get_resource_path($video_ref, true, '', true, 'vtt', alternative: $subtitle), $captions);
        $keys = static fn() => (int) ps_value(
            'SELECT COUNT(*) AS value FROM external_access_keys WHERE resource = ?',
            ['i', $video_ref],
            0
        );
        $before = $keys();
        $shell = $request($embed_view);
        $form = $request($embed_url);
        $check(
            str_contains($shell['body'], $launcher) && $form['status'] === 200
            && str_contains($form['body'], 'Generate embed code') && $keys() === $before,
            'Opening the video or its embed panel should show the form without creating a share'
        );
        $check(
            !str_contains($request('/view-resource?ref=' . $transform_resource)['body'], $launcher)
            && $request(str_replace('ref=' . $video_ref, 'ref=' . $transform_resource, $embed_url))['status'] === 403
            && $request($embed_url . '&k=external')['status'] === 403,
            'Embed Video exposed an ineligible resource or shared session'
        );
        $check(
            $request($embed_url . '&generate=true')['status'] === 405
            && $request($embed_url, ['generate' => 'true'])['status'] === 400 && $keys() === $before,
            'Embed generation accepted GET or missing CSRF'
        );
        $generated = $request($embed_url, ['generate' => 'true', $identifier => $token]);
        $document = new DOMDocument();
        @$document->loadHTML($generated['body']);
        $snippet = $document->getElementsByTagName('textarea')->item(0)?->textContent ?? '';
        $check(
            $generated['status'] === 200 && $snippet !== '' && $keys() === $before + 1,
            'Explicit embed generation did not return one external share'
        );
        @$document->loadHTML($snippet);
        $source_url = $document->getElementsByTagName('source')->item(0)->getAttribute('src');
        $track = $document->getElementsByTagName('track')->item(0);
        $check(
            str_contains($source_url, 'size=pre') && str_contains($source_url, 'k=')
            && $request('/pages/download.php?' . parse_url($source_url, PHP_URL_QUERY), null, '')['body'] === file_get_contents($video_path)
            && $track?->getAttribute('label') === 'English & Spanish'
            && str_contains($track->getAttribute('src'), 'alternative=' . $subtitle)
            && $request('/pages/download.php?' . parse_url($track->getAttribute('src'), PHP_URL_QUERY), null, '')['body'] === $captions,
            'The generated video source or subtitle is incorrect'
        );
        if ($trim_dir && is_dir($trim_dir)) {
            file_put_contents($trim_dir . '/embed-host.html', $shell['body']);
            file_put_contents($trim_dir . '/embed-form.html', $form['body']);
            file_put_contents($trim_dir . '/embed-result.html', $generated['body']);
        }
        save_usergroup($group, ['permissions' => 's,g,c,f*,noex']);
        $check(!str_contains($request($embed_view)['body'], $launcher)
            && $request($embed_url, ['generate' => 'true', $identifier => $token])['status'] === 403
            && $keys() === $before + 1, 'Users without external sharing could generate embed code');
        save_usergroup($group, ['permissions' => 's,g,c,f*']);
        delete_alternative_file($video_ref, $subtitle);
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($toolbar_config, true) . ';');
        if ($fixture_dir && is_dir($fixture_dir)) {
            file_put_contents($fixture_dir . '/editor.html', $ai['body']);
            file_put_contents($fixture_dir . '/transform.html', $tools['body']);
            file_put_contents($fixture_dir . '/heic-launcher.html', $launchers[0]->ownerDocument->saveHTML($launchers[0]));
            file_put_contents($fixture_dir . '/heic-tools.html', $heic_tools['body']);
            file_put_contents($fixture_dir . '/source.png', $ai_png['body']);
        }
        CheckDBStruct('plugins/faces/dbstruct');
        ps_query(
            'INSERT INTO resource_face (resource, bbox, det_score, vector_blob) VALUES (?, ?, ?, ?)',
            ['i', $transform_resource, 's', '[0,0,8,6]', 's', '0.9', 's', 'fixture']
        );
        $face_ref = sql_insert_id();
        $name_field = create_resource_type_field('HTTP face tags', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
        $edit_fields[] = $name_field;
        $person = set_node(null, $name_field, 'HTTP person', null, 10);
        require_once $root . '/plugins/faces/include/faces_functions.php';
        $saved_face_field = $GLOBALS['faces_tag_field'] ?? null;
        $GLOBALS['faces_tag_field'] = $name_field;
        try {
            $check(api_faces_set_node($transform_resource, $face_ref, $person), 'Unable to tag detected face');
            $check(in_array($person, get_resource_nodes($transform_resource, $name_field)), 'Face metadata missing');
            $check(api_faces_set_node($transform_resource, $face_ref, 0), 'Unable to clear a detected face');
            $check(!in_array($person, get_resource_nodes($transform_resource, $name_field)), 'Removed face tag retained');
        } finally {
            $GLOBALS['faces_tag_field'] = $saved_face_field;
        }
        save_usergroup($group, ['permissions' => $edit_permissions . ',F-' . $name_field]);
        $selected = $toolbar_config;
        $selected['plugins'] = array_merge($selected['plugins'], ['faces', 'format_chooser']);
        $selected['annotate_enabled'] = $selected['annotate_text_adds_comment'] = true;
        $selected['download_usage'] = true;
        $selected['faces_tag_field'] = $name_field;
        $selected['format_chooser_input_formats'] = ['JPG'];
        $selected['format_chooser_output_formats'] = ['JPG', 'PNG'];
        $selected['format_chooser_profiles'] = ['Remove' => ''];
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($selected, true) . ';');
        $annotation_url = '/pages/view/annotations.php' . $toolbar_query;
        $faces_url = '/plugins/faces/pages/tag.php' . $toolbar_query;
        $selected_rail = $request('/pages/view/image_tools.php' . $toolbar_query . '&resource_image_panel=edit');
        $face_view = $request('/view-resource' . $toolbar_query)['body'];
        $face_panel = $request($faces_url . '&resource_image_panel=faces');
        $check(!str_contains($selected_rail['body'], 'faces/pages/tag.php')
            && !str_contains($selected_rail['body'], 'pages/view/annotations.php')
            && !str_contains($selected_rail['body'], 'format_chooser'), 'Unexpected Edit Image tool');
        $check(str_contains($face_view, 'data-resource-image-panel-target="faces"')
            && str_contains($face_view, 'data-resource-image-panel="faces"')
            && str_contains($face_view, 'data-resource-image-panel-target="annotations"'), 'Missing preview toolbar action');
        $check($face_panel['status'] === 200 && str_contains($face_panel['body'], 'data-resource-image-preview')
            && str_contains($face_panel['body'], 'plugins/faces/pages/tag.php'), 'Missing detected faces panel documents');
        $canvas = $request($annotation_url);
        $face_controls = $request($faces_url);
        $check(
            $canvas['status'] === 200 && str_contains($canvas['body'], 'anno.makeAnnotatable')
            && $face_controls['status'] === 200 && str_contains($face_controls['body'], 'data-face=')
            && str_contains($face_controls['body'], 'class="dynamickeywords ui-front"'),
            'Annotation canvas or face controls failed to render'
        );
        $check($request($faces_url . '&k=external')['status'] === 403
            && $request($annotation_url . '&k=external')['status'] === 403, 'External share exposed annotation tools');
        $files_picker = $request('/view/files' . $toolbar_query);
        $check($files_picker['status'] === 200 && str_contains($files_picker['body'], 'data-picker-size=')
            && str_contains($files_picker['body'], 'data-picker-download')
            && str_contains($files_picker['body'], '_downloadprofile'), 'Files format chooser missing');
        $preview_only = $selected;
        $preview_only['non_image_types_generate_preview_only'] = true;
        $preview_only['non_image_types'] = ['jpg'];
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($preview_only, true) . ';');
        $files_list = $request('/view/files' . $toolbar_query);
        $check($files_list['status'] === 200 && str_contains($files_list['body'], 'class="resource-content-row"')
            && !str_contains($files_list['body'], 'data-picker-size='), 'Preview-only resource exposed the size picker');
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($selected, true) . ';');
        if ($fixture_dir && is_dir($fixture_dir)) {
            file_put_contents($fixture_dir . '/picker.html', $files_picker['body']);
            file_put_contents($fixture_dir . '/canvas.html', $canvas['body']);
            file_put_contents($fixture_dir . '/face-view.html', $face_view);
            file_put_contents($fixture_dir . '/face-panel.html', $face_panel['body']);
            file_put_contents($fixture_dir . '/face-controls.html', $face_controls['body']);
        }
        $pdf_ref = create_resource(1, 0);
        $resources[] = $pdf_ref;
        require_once $root . '/include/comment_functions.php';
        update_field($pdf_ref, $GLOBALS['view_title_field'], 'Annotated proof');
        $previous_comment_option = $GLOBALS['annotate_text_adds_comment'];
        $GLOBALS['annotate_text_adds_comment'] = true;
        try {
            $note = createAnnotation([
                'resource' => $pdf_ref,
                'resource_type_field' => 0,
                'text' => 'Review the second page',
                'page' => 2,
                'shapes' => [['type' => 'rect', 'geometry' => ['x' => 0.1, 'y' => 0.2, 'width' => 0.4, 'height' => 0.3]]],
            ], []);
            $check($note > 0, 'Unable to create the PDF annotation fixture');
        } finally {
            $GLOBALS['annotate_text_adds_comment'] = $previous_comment_option;
        }
        ps_query(
            'UPDATE resource SET file_extension = ?, preview_extension = ?, has_image = ? WHERE ref = ?',
            ['s', 'pdf', 's', 'jpg', 'i', RESOURCE_PREVIEWS_ALL, 'i', $pdf_ref]
        );
        foreach ([['scr', 1, 240, 320], ['lpr', 1, 960, 1280], ['scr', 2, 1200, 800]] as [$size, $page, $w, $h]) {
            $image = imagecreatetruecolor($w, $h);
            imagejpeg($image, get_resource_path($pdf_ref, true, $size, true, 'jpg', page: $page));
            imagedestroy($image);
        }
        $features->systemSwitch('embeddocument', false);
        $pdf_view = $request('/view-resource?ref=' . $pdf_ref);
        $sheet_url = '/pages/view/annotations_pdf.php?ref=' . $pdf_ref;
        $sheet = $request($sheet_url . '&resource_image_panel=annotations-pdf');
        $legacy_resource = $request('/pages/annotate_pdf_config.php?ref=' . $pdf_ref);
        $legacy_collection = $request('/pages/annotate_pdf_config.php?collection=' . $collection);
        $check(
            $legacy_resource['status'] === 200 && str_contains($legacy_resource['body'], 'Create PDF')
            && $legacy_collection['status'] === 200 && str_contains($legacy_collection['body'], 'id="annotateform"'),
            'Existing annotation sheet links did not open the resource or collection form'
        );
        $check(
            $sheet['status'] === 200 && str_contains($sheet['body'], 'Create PDF')
            && str_contains($pdf_view['body'], 'data-resource-image-panel="annotations-pdf"')
            && !str_contains($pdf_view['body'], 'data-resource-image-panel-target="annotations-pdf"'),
            'Annotations PDF must have a content panel and no general preview toolbar button'
        );
        $check(
            $request($sheet_url . '&output=download')['status'] === 405
            && $request($sheet_url . '&k=external')['status'] === 403
            && $request($sheet_url, ['output' => 'download', 'size' => 'A4'])['status'] === 400
            && $request($sheet_url, ['output' => 'download', 'size' => 'unknown', $identifier => $token])['status'] === 400,
            'Annotations PDF request checks failed'
        );
        foreach (['preview' => 'inline', 'download' => 'attachment'] as $output => $disposition) {
            $document = $request($sheet_url, ['output' => $output, 'size' => 'A3', $identifier => $token]);
            $check(
                $document['status'] === 200 && str_starts_with($document['body'], '%PDF-')
                && str_contains(implode("\n", $document['headers']), 'Content-Disposition: ' . $disposition),
                'Annotations PDF ' . $output . ' failed, HTTP ' . $document['status'] . ' ' . substr(strip_tags($document['body']), 0, 250)
            );
        }
        $pdf_canvas = $request('/pages/view/annotations.php?ref=' . $pdf_ref . '&resource_image_panel=annotations');
        $pdf_second = $request('/pages/view/annotations.php?ref=' . $pdf_ref . '&resource_image_panel=annotations&page=2');
        $check(
            $pdf_canvas['status'] === 200 && str_contains($pdf_canvas['body'], 'page=2')
            && str_contains($pdf_canvas['body'], 'data-annotations-pdf')
            && str_contains($pdf_second['body'], 'data-annotations-pdf')
            && str_contains($pdf_canvas['body'], '--annotation-preview-width: 240px')
            && str_contains($pdf_second['body'], '--annotation-preview-width: 1200px')
            && $pdf_second['status'] === 200 && str_contains($pdf_second['body'], 'page=1')
            && str_contains($pdf_view['body'], 'data-resource-image-panel-target="annotations"')
            && !str_contains($pdf_view['body'], 'data-resource-image-panel-target="faces"'),
            'Document toolbar or next/previous annotation page failed'
        );
        if ($fixture_dir && is_dir($fixture_dir)) {
            file_put_contents($fixture_dir . '/pdf-view.html', $pdf_view['body']);
            file_put_contents($fixture_dir . '/annotations-pdf.html', $sheet['body']);
            file_put_contents($fixture_dir . '/annotations-pdf-standalone.html', $request($sheet_url)['body']);
            file_put_contents($fixture_dir . '/annotations-output.pdf', $document['body']);
            file_put_contents($fixture_dir . '/pdf-canvas.html', $pdf_canvas['body']);
            file_put_contents($fixture_dir . '/pdf-page2.html', $pdf_second['body']);
            copy(get_resource_path($pdf_ref, true, 'scr', false, 'jpg'), $fixture_dir . '/document.jpg');
            copy(get_resource_path($pdf_ref, true, 'lpr', false, 'jpg'), $fixture_dir . '/document-lpr.jpg');
            copy(get_resource_path($pdf_ref, true, 'scr', false, 'jpg', page: 2), $fixture_dir . '/document-page2.jpg');
        }
        $doc_url = '/pages/embeddocument/embed.php?ref=' . $pdf_ref . '&resource_image_panel=embed-document';
        $doc_view = '/view-resource?ref=' . $pdf_ref;
        $doc_launcher = 'data-resource-image-panel-target="embed-document"';
        $check(
            $request($doc_url)['status'] === 403 && !str_contains($pdf_view['body'], $doc_launcher),
            'Disabled Embed Document exposed its form or toolbar action'
        );
        $features->systemSwitch('embeddocument');
        $doc_config = [
            'embeddocument' => $GLOBALS['embeddocument'],
            'embeddocument_resourcetype' => 1,
            'hide_real_filepath' => true,
            'allow_share' => true,
            'download_usage' => false,
        ] + $selected;
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($doc_config, true) . ';');
        ps_query('UPDATE resource SET thumb_width = ?, thumb_height = ? WHERE ref = ?', ['i', 240, 'i', 320, 'i', $pdf_ref]);
        $pdf_path = get_resource_path($pdf_ref, true, '', true, 'pdf');
        $count_doc_keys = static fn() => (int) ps_value(
            'SELECT COUNT(*) AS value FROM external_access_keys WHERE resource = ?',
            ['i', $pdf_ref],
            0
        );
        $before = $count_doc_keys();
        $without_pdf = $request($doc_url);
        $check($without_pdf['status'] === 200 && !str_contains($without_pdf['body'], 'name="download"')
            && $request($doc_url, ['generate' => 'true', 'download' => 'true', $identifier => $token])['status'] === 403
            && $count_doc_keys() === $before, 'Document without a PDF exposed its download control');
        file_put_contents($pdf_path, $document['body']);
        $doc_host = $request($doc_view);
        $form = $request($doc_url);
        $check(
            str_contains($doc_host['body'], $doc_launcher) && $form['status'] === 200
            && str_contains($form['body'], 'name="download"') && $count_doc_keys() === $before,
            'Opening the document embed panel should show the PDF option without creating a share'
        );
        $check(
            $request($doc_url . '&k=external')['status'] === 403
            && $request(str_replace('ref=' . $pdf_ref, 'ref=' . $video_ref, $doc_url))['status'] === 403
            && $request($doc_url . '&generate=true')['status'] === 405
            && $request($doc_url, ['generate' => 'true'])['status'] === 400 && $count_doc_keys() === $before,
            'Document embed generation did not enforce resource, share, method or CSRF checks'
        );
        foreach ([false, true] as $include_pdf) {
            $payload = ['generate' => 'true', $identifier => $token];
            if ($include_pdf) {
                $payload['download'] = 'true';
            }
            $result = $request($doc_url, $payload);
            $dom = new DOMDocument();
            @$dom->loadHTML($result['body']);
            $html = $dom->getElementsByTagName('textarea')->item(0)?->textContent ?? '';
            $check($result['status'] === 200 && $html !== '', 'Missing generated document iframe');
            @$dom->loadHTML($html);
            $url = $dom->getElementsByTagName('iframe')->item(0)->getAttribute('src');
            $viewer = $request('/pages/embeddocument/viewer.php?' . parse_url($url, PHP_URL_QUERY), null, '');
            $check(
                $viewer['status'] === 200 && str_contains($viewer['body'], 'embeddocument_pages[2]')
                && str_contains($viewer['body'], 'class="embeddocument_download"') === $include_pdf,
                'Signed-out document viewer lost pages or the PDF download choice'
            );
            preg_match('/embeddocument_pages\[2\] = (".*?");/', $viewer['body'], $match);
            $page_url = json_decode($match[1] ?? 'null', true);
            $check(
                is_string($page_url) && $request('/pages/download.php?' . parse_url($page_url, PHP_URL_QUERY), null, '')['body']
                === file_get_contents(get_resource_path($pdf_ref, true, 'scr', false, 'jpg', true, 2)),
                'Signed-out document viewer could not load its second page'
            );
            if ($include_pdf) {
                @$dom->loadHTML($viewer['body']);
                $download = (new DOMXPath($dom))->query('//li[@class="embeddocument_download"]/a')->item(0);
                $pdf = $request('/pages/download.php?' . parse_url($download->getAttribute('href'), PHP_URL_QUERY), null, '');
                $check($pdf['body'] === $document['body'], 'Embedded PDF link did not return the signed-out PDF');
            }
        }
        save_usergroup($group, ['permissions' => $edit_permissions . ',noex']);
        $check(
            !str_contains($request($doc_view)['body'], $doc_launcher)
            && $request($doc_url, $payload)['status'] === 403 && $count_doc_keys() === $before + 2,
            'Document embed action bypassed external share permission'
        );
        save_usergroup($group, ['permissions' => $edit_permissions . ',F-' . $name_field]);
        if ($fixture_dir && is_dir($fixture_dir)) {
            foreach (['doc-host' => $doc_host, 'doc-form' => $form, 'doc-result' => $result, 'doc-viewer' => $viewer] as $name => $response) {
                file_put_contents($fixture_dir . '/' . $name . '.html', $response['body']);
            }
        }
        $selected['annotate_enabled'] = false;
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($selected, true) . ';');
        $check(
            $request($faces_url)['status'] === 403 && $request($annotation_url)['status'] === 403,
            'Disabled annotations exposed dependent editors'
        );
        $check(
            $request($sheet_url)['status'] === 403
            && !str_contains($request('/view-resource?ref=' . $pdf_ref)['body'], 'data-resource-image-panel="annotations-pdf"'),
            'Disabled annotations exposed PDF export'
        );
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($toolbar_config, true) . ';');
        $export_data = [
            'imageData' => 'data:image/png;base64,' . base64_encode($request($ai_source)['body']),
            'imageType' => 'image/png',
            $identifier => $token,
        ];
        $new_export = $request('/plugins/openai_image_edit/pages/save_new.php' . $toolbar_query, $export_data);
        $new_id = (int) (json_decode($new_export['body'], true)['data']['resource'] ?? 0);
        $check(
            $new_export['status'] === 200 && $new_id > 0 && get_resource_data($new_id)['file_extension'] === 'png',
            'Authorised Save New did not create an image'
        );
        delete_resource($new_id);
        $alternative_export = $request('/toolbar-ai' . $toolbar_query, $export_data);
        $alternatives = get_alternative_files($transform_resource);
        $check($alternative_export['status'] === 200 && count($alternatives) === 1
            && $alternatives[0]['file_extension'] === 'png', 'Authorised AI alternative export failed');
        delete_alternative_file($transform_resource, $alternatives[0]['ref']);
        $disabled_config = $toolbar_config;
        $disabled_config['plugins'] = array_values(array_diff($disabled_config['plugins'], ['openai_gpt']));
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($disabled_config, true) . ';');
        $tools = $request('/transform-panel' . $toolbar_query);
        $check(
            $tools['status'] === 200 && !str_contains($tools['body'], 'data-resource-image-tool-page')
            && $request($ai_page)['status'] === 403 && $request($ai_source)['status'] === 403
            && $request($heic_tools_url)['status'] === 403,
            'Editor or tool remained available without the OpenAI GPT dependency'
        );
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($toolbar_config, true) . ';');
        foreach (['/toolbar-pdf', '/toolbar-bookend'] as $endpoint) {
            $check($request($endpoint . $toolbar_query)['status'] === 404, 'Wrong source format opened ' . $endpoint);
        }
    } finally {
        ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $transform_resource]);
        save_usergroup($group, ['permissions' => $edit_permissions]);
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    }
    $replace_url = '/view/replace?ref=' . $resource;
    $alternative_upload_url = '/view/alternative_upload?alternative=' . $resource . '&search=upload+context';
    $configuration['uploader_plugins'] = ['Onedrive', 'Webcam', 'Unsupported'];
    $configuration['uppy_companion_url'] = 'https://companion.example.invalid';
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $alternative_upload = $request($alternative_upload_url);
    $document = new DOMDocument();
    $document->loadHTML($alternative_upload['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $uploader = $xpath->query('//*[@data-resource-content-uploader]')->item(0);
    $upload_config = $uploader ? json_decode($uploader->getAttribute('data-resource-content-uploader'), true) : [];
    $upload_headers = implode("\n", $alternative_upload['headers']);
    $check(
        $alternative_upload['status'] === 200 && ($upload_config['resource'] ?? 0) == $resource
        && ($upload_config['resourceType'] ?? 0) == 1
        && ($upload_config['plugins'] ?? []) === ['OneDrive', 'Webcam']
        && strlen($upload_config['session'] ?? '') === 64
        && str_contains($upload_config['backUrl'] ?? '', 'search=upload+context')
        && !empty($upload_config['meta']) && !empty($upload_config['csrf'])
        && str_contains($upload_headers, 'upload_session=' . $upload_config['session']),
        'Alternative uploader lost resource, source, CSRF, session-cookie or navigation configuration'
    );
    unset($configuration['uploader_plugins'], $configuration['uppy_companion_url']);
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $finalise_alternative = static function (
        array $overrides = [],
        string $method = 'POST',
        ?string $cookie = null,
        ?callable $submit = null
    ) use (
        $configuration,
        $resource,
        $identifier,
        $token,
        $request
    ): array {
        $session = generateSecureKey(64);
        $staging = $configuration['tempdir'] . '/tus/upload_'
            . hash('SHA256', $session . $configuration['scramble_key']);
        mkdir($staging, 0700, true);
        $file_name = $overrides['file_name'] ?? 'r4.txt';
        $encoded_file_name = str_replace(
            '/',
            'RS_FORWARD_SLASH',
            base64_encode(pathinfo($file_name, PATHINFO_FILENAME))
        ) . '.' . pathinfo($file_name, PATHINFO_EXTENSION);
        $staged_file = $staging . '/1-' . substr($encoded_file_name, -30);
        $staged_bytes = 'Upload finalisation fixture ' . generateRandomTestID(32);
        file_put_contents($staged_file, $staged_bytes);
        $payload = array_replace([
            'processupload' => 'true', 'alternative' => $resource, 'resource_type' => 1,
            'collection_add' => 'false', 'upload_session' => $session, 'file_name' => 'r4.txt',
            'key' => 1, 'ajax' => 'true', $identifier => $token,
        ], $overrides);
        $response = $submit !== null ? $submit($payload) : ($method === 'POST'
            ? $request('/upload-batch', $payload, $cookie)
            : $request('/upload-batch?' . http_build_query($payload), null, $cookie));
        return [$response, $staged_file, $staged_bytes];
    };
    // With query caching enabled, an admitted upload can fill the quota
    // between this request and the next finalisation.
    $quota_configuration = $configuration;
    $quota_configuration['query_cache_enabled'] = true;
    $used = ps_value('SELECT COALESCE(SUM(disk_usage), 0) value FROM resource WHERE ref > ?', [
        'i', $configuration['fstemplate_alt_threshold'] ?? 0,
    ], 0);
    $quota_configuration['disksize'] = ((int) $used + 16) / 1_000_000_000;
    $before_quota = array_column(get_alternative_files($resource), 'ref');
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($quota_configuration, true) . ';');
    try {
        [$admitted] = $finalise_alternative(['file_name' => 'quota-fill.txt']);
        $check((json_decode($admitted['body'], true)['status'] ?? false) === true,
            'Alternative below quota was not admitted: ' . $admitted['body']);
        [$after_fill, $retained_stage, $retained_bytes] = $finalise_alternative(['file_name' => 'quota-next.txt']);
        $result = json_decode($after_fill['body'], true);
        $check(
            ($result['status'] ?? true) === false && ($result['error'] ?? 0) === 507
                && is_file($retained_stage) && file_get_contents($retained_stage) === $retained_bytes
                && count(get_alternative_files($resource)) === count($before_quota) + 1,
            'Alternative finalisation used stale disk usage after the first upload filled quota'
        );
    } finally {
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
        foreach (array_diff(array_column(get_alternative_files($resource), 'ref'), $before_quota) as $ref) {
            delete_alternative_file($resource, $ref);
        }
    }
    if (getenv('RS_UPLOAD_QUOTA_OVERLAP') === '1') {
        // The review probe synchronizes two isolated HTTP workers at an existing upload hook.
        require testFixture('resource_upload_quota_overlap.php', 'ResourceView');
        return;
    }
    $tus_headers = [
        'Origin: ' . $GLOBALS['baseurl'], 'Tus-Resumable: 1.0.0',
        'Uppy-Auth-Token: ' . $upload_config['headers']['uppy-auth-token'],
    ];
    $tus_bytes = 'Resumable upload fixture ' . generateRandomTestID(32);
    $tus_encoded_name = '1-' . substr(base64_encode('tus-fixture') . '.txt', -30);
    $tus_create_headers = array_merge($tus_headers, [
        'Upload-Length: ' . strlen($tus_bytes),
        'Upload-Metadata: filename ' . base64_encode($tus_encoded_name),
    ]);
    $created_tus = $request('/pages/upload_batch.php', null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => '', CURLOPT_HTTPHEADER => $tus_create_headers,
    ]);
    $check($created_tus['status'] === 201, 'TUS upload creation failed: ' . $created_tus['body']);
    $tus_location = '';
    foreach ($created_tus['headers'] as $header) {
        if (stripos($header, 'Location: ') === 0) {
            $tus_location = substr($header, 10);
        }
    }
    $check(
        str_starts_with($tus_location, 'http://' . $address . '/pages/upload_batch.php/'),
        'TUS upload location lost its application origin/script path'
    );
    $tus_path = parse_url($tus_location, PHP_URL_PATH);
    $other_upload_page = $request($alternative_upload_url);
    $document->loadHTML($other_upload_page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $other_upload = json_decode(
        $xpath->query('//*[@data-resource-content-uploader]')->item(0)
            ->getAttribute('data-resource-content-uploader'),
        true
    );
    $other_tus_headers = [
        'Origin: ' . $GLOBALS['baseurl'], 'Tus-Resumable: 1.0.0',
        'Uppy-Auth-Token: ' . $other_upload['headers']['uppy-auth-token'],
    ];
    $foreign_tus_head = $request($tus_path, null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'HEAD', CURLOPT_NOBODY => true, CURLOPT_HTTPHEADER => $other_tus_headers,
    ]);
    $check($foreign_tus_head['status'] === 404, 'TUS upload metadata was readable with another upload session');
    $spoofed_tus_path = $tus_path . '?' . http_build_query(['upload_session' => $upload_config['session']]);
    $foreign_tus_head = $request($spoofed_tus_path, null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'HEAD', CURLOPT_NOBODY => true, CURLOPT_HTTPHEADER => $other_tus_headers,
    ]);
    $check($foreign_tus_head['status'] === 404, 'TUS query session overrode the validated bearer session');
    $tus_head = $request($tus_path, null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'HEAD', CURLOPT_NOBODY => true, CURLOPT_HTTPHEADER => $tus_headers,
    ]);
    $check(
        $tus_head['status'] === 200 && in_array('Upload-Offset: 0', $tus_head['headers'], true),
        'TUS cache did not retain a newly created upload'
    );
    $stale_cookie_head = $request($tus_path, null, 'upload_session=' . $other_upload['session'], [], [
        CURLOPT_CUSTOMREQUEST => 'HEAD', CURLOPT_NOBODY => true, CURLOPT_HTTPHEADER => $tus_headers,
    ]);
    $check($stale_cookie_head['status'] === 200, 'A stale upload cookie prevented authorised TUS resumption');
    $first_chunk = substr($tus_bytes, 0, 10);
    $patch_headers = array_merge($tus_headers, [
        'Content-Type: application/offset+octet-stream', 'Upload-Offset: 0',
    ]);
    $first_patch = $request($tus_path, null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'PATCH', CURLOPT_POSTFIELDS => $first_chunk, CURLOPT_HTTPHEADER => $patch_headers,
    ]);
    $check($first_patch['status'] === 204, 'First TUS chunk was rejected');
    $tus_staged = $configuration['tempdir'] . '/tus/upload_'
        . hash('SHA256', $upload_config['session'] . $configuration['scramble_key']) . '/' . $tus_encoded_name;
    foreach (['PATCH', 'DELETE'] as $foreign_method) {
        $foreign_request = $request($spoofed_tus_path, null, '', [], [
            CURLOPT_CUSTOMREQUEST => $foreign_method, CURLOPT_POSTFIELDS => 'foreign bytes',
            CURLOPT_HTTPHEADER => array_merge($other_tus_headers, [
                'Content-Type: application/offset+octet-stream', 'Upload-Offset: 10',
            ]),
        ]);
        $check(
            $foreign_request['status'] === 404 && is_file($tus_staged)
            && file_get_contents($tus_staged) === $first_chunk,
            'Another TUS session could mutate staged bytes through ' . $foreign_method
        );
    }
    $wrong_offset = $request($tus_path, null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'PATCH', CURLOPT_POSTFIELDS => 'wrong offset',
        CURLOPT_HTTPHEADER => $patch_headers,
    ]);
    $check(
        $wrong_offset['status'] === 409 && file_get_contents($tus_staged) === $first_chunk,
        'TUS offset mismatch: HTTP ' . $wrong_offset['status']
            . ', bytes preserved=' . (file_get_contents($tus_staged) === $first_chunk ? 'yes' : 'no')
    );
    $tus_head = $request($tus_path, null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'HEAD', CURLOPT_NOBODY => true, CURLOPT_HTTPHEADER => $tus_headers,
    ]);
    $check(
        $tus_head['status'] === 200 && in_array('Upload-Offset: 10', $tus_head['headers'], true),
        'TUS HEAD did not expose the resumable offset'
    );
    $final_patch = $request($tus_path, null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'PATCH', CURLOPT_POSTFIELDS => substr($tus_bytes, 10),
        CURLOPT_HTTPHEADER => array_merge($tus_headers, [
            'Content-Type: application/offset+octet-stream', 'Upload-Offset: 10',
        ]),
    ]);
    $check(
        $final_patch['status'] === 204 && is_file($tus_staged) && file_get_contents($tus_staged) === $tus_bytes,
        'Resumed TUS upload did not produce the expected staged bytes'
    );
    $foreign_concat = $request('/pages/upload_batch.php', null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => '',
        CURLOPT_HTTPHEADER => array_merge($other_tus_headers, [
            'Upload-Length: 0', 'Upload-Concat: final;' . basename($tus_path),
            'Upload-Metadata: filename ' . base64_encode('foreign-concat.txt'),
        ]),
    ]);
    $check(
        $foreign_concat['status'] === 404 && file_get_contents($tus_staged) === $tus_bytes,
        'TUS concatenation could consume another session\'s upload'
    );
    $before_tus_finalise = array_column(get_alternative_files($resource), 'ref');
    $tus_finalised = $request('/upload-batch', [
        'processupload' => 'true', 'alternative' => $resource, 'resource_type' => 1,
        'collection_add' => 'false', 'upload_session' => $upload_config['session'],
        'file_name' => 'tus-fixture.txt', 'key' => 1, 'ajax' => 'true', $identifier => $token,
    ]);
    $tus_alternatives = array_values(
        array_diff(array_column(get_alternative_files($resource), 'ref'), $before_tus_finalise)
    );
    $check(
        (json_decode($tus_finalised['body'], true)['status'] ?? false) === true && count($tus_alternatives) === 1,
        'TUS upload could not be finalised as an alternative'
    );
    $tus_destination = get_resource_path($resource, true, '', false, 'txt', true, 1, false, '', $tus_alternatives[0]);
    $check(file_get_contents($tus_destination) === $tus_bytes, 'Finalised TUS bytes differ');
    delete_alternative_file($resource, $tus_alternatives[0]);

    $same_name = 'same-tus-name.txt';
    $same_uploads = [];
    foreach (['First upload', 'Other upload', 'Missing size', 'Array size', 'Wrong size'] as $payload) {
        $index = count($same_uploads) + 1;
        $id = sprintf('12345678-1234-4123-8123-%012d', $index);
        $filename = $id . '-' . base64_encode('same-tus-name') . '.txt';
        $created = $request('/pages/upload_batch.php', null, '', [], [
            CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => '',
            CURLOPT_HTTPHEADER => array_merge($tus_headers, [
                'Upload-Length: ' . strlen($payload),
                'Upload-Metadata: filename ' . base64_encode($filename),
            ]),
        ]);
        $locations = array_values(array_filter(
            $created['headers'],
            static fn(string $header): bool => str_starts_with(strtolower($header), 'location: ')
        ));
        $check($created['status'] === 201 && count($locations) === 1, 'Same-name TUS upload creation failed');
        $location = parse_url(substr($locations[0], 10), PHP_URL_PATH);
        $completed = $request($location, null, '', [], [
            CURLOPT_CUSTOMREQUEST => 'PATCH', CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => array_merge($tus_headers, [
                'Content-Type: application/offset+octet-stream', 'Upload-Offset: 0',
            ]),
        ]);
        $check($completed['status'] === 204, 'Same-name TUS upload failed');
        $same_uploads[] = [$id, dirname($tus_staged) . '/' . $filename, $payload];
    }
    $same_post = [
        'processupload' => 'true', 'alternative' => $resource, 'resource_type' => 1,
        'collection_add' => 'false', 'upload_session' => $upload_config['session'],
        'file_name' => $same_name, 'ajax' => 'true', $identifier => $token,
    ];
    $before_same = array_column(get_alternative_files($resource), 'ref');
    [$first_id, $first_staged, $first_payload] = $same_uploads[0];
    foreach (['../wrong', [$first_id]] as $invalid_id) {
        $invalid = $request('/upload-batch', $same_post + ['upload_temp_id' => $invalid_id]);
        $check((json_decode($invalid['body'], true)['error'] ?? null) === 127
            && file_get_contents($first_staged) === $first_payload
            && array_column(get_alternative_files($resource), 'ref') === $before_same,
            'Invalid TUS finalisation altered staged bytes or saved an alternative');
    }
    // Error 126 removes the rejected file. Other uploads of the same name must survive.
    foreach (array_splice($same_uploads, 2) as $index => [$id, $file, $payload]) {
        $fields = match ($index) {
            0 => [],
            1 => ['file_size' => [strlen($payload)]],
            2 => ['file_size' => strlen($payload) + 1],
        };
        $invalid = $request('/upload-batch', $same_post + ['upload_temp_id' => $id] + $fields);
        clearstatcache(true, $file);
        $check((json_decode($invalid['body'], true)['error'] ?? null) === 126
            && !file_exists($file) && file_get_contents($first_staged) === $first_payload
            && array_column(get_alternative_files($resource), 'ref') === $before_same,
            'Invalid TUS size did not remove only the rejected upload');
    }
    foreach ($same_uploads as [$id, $file, $payload]) {
        $check(file_get_contents($file) === $payload, 'Same-name uploads shared a staging path');
        $before = array_column(get_alternative_files($resource), 'ref');
        $saved = $request('/upload-batch', $same_post + [
            'upload_temp_id' => $id, 'file_size' => strlen($payload),
        ]);
        $new = array_values(array_diff(array_column(get_alternative_files($resource), 'ref'), $before));
        $check((json_decode($saved['body'], true)['status'] ?? false) === true && count($new) === 1,
            'Same-name TUS finalisation failed: ' . $saved['body']);
        $destination = get_resource_path($resource, true, '', false, 'txt', true, 1, false, '', $new[0]);
        $check(file_get_contents($destination) === $payload, 'TUS finalised bytes from the wrong upload');
        delete_alternative_file($resource, $new[0]);
    }

    $partial_keys = [];
    $partial_bytes = ['first partial', 'second partial'];
    foreach ($partial_bytes as $index => $part_bytes) {
        $partial = $request('/pages/upload_batch.php', null, '', [], [
            CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => '',
            CURLOPT_HTTPHEADER => array_merge($tus_headers, [
                'Upload-Concat: partial', 'Upload-Length: ' . strlen($part_bytes),
                'Upload-Metadata: filename ' . base64_encode('partial-' . $index . '.txt'),
            ]),
        ]);
        $check($partial['status'] === 201, 'Authorised partial upload creation failed');
        $partial_path = '';
        foreach ($partial['headers'] as $header) {
            if (stripos($header, 'Location: ') === 0) {
                $partial_path = parse_url(substr($header, 10), PHP_URL_PATH);
            }
        }
        $partial_keys[] = basename($partial_path);
        $partial_patch = $request($partial_path, null, '', [], [
            CURLOPT_CUSTOMREQUEST => 'PATCH', CURLOPT_POSTFIELDS => $part_bytes,
            CURLOPT_HTTPHEADER => $patch_headers,
        ]);
        $check($partial_patch['status'] === 204, 'Authorised partial upload failed');
    }
    $merged_bytes = implode('', $partial_bytes);
    $concatenated = $request('/pages/upload_batch.php', null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => '',
        CURLOPT_HTTPHEADER => array_merge($tus_headers, [
            'Upload-Concat: final;' . implode(' ', $partial_keys), 'Upload-Length: 0',
            'Upload-Metadata: filename ' . base64_encode('merged.txt'),
            'Upload-Checksum: sha256 ' . base64_encode(hash('sha256', $merged_bytes)),
        ]),
    ]);
    $merged_path = dirname($tus_staged) . '/merged.txt';
    $check(
        $concatenated['status'] === 201 && is_file($merged_path)
        && file_get_contents($merged_path) === $merged_bytes,
        'Authorised TUS concatenation failed'
    );
    $cancel_path = '';
    foreach ($concatenated['headers'] as $header) {
        if (stripos($header, 'Location: ') === 0) {
            $cancel_path = parse_url(substr($header, 10), PHP_URL_PATH);
        }
    }
    $cancelled = $request($cancel_path, null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'DELETE', CURLOPT_HTTPHEADER => $tus_headers,
    ]);
    $cancelled_head = $request($cancel_path, null, '', [], [
        CURLOPT_CUSTOMREQUEST => 'HEAD', CURLOPT_NOBODY => true, CURLOPT_HTTPHEADER => $tus_headers,
    ]);
    $check(
        $cancelled['status'] === 204 && $cancelled_head['status'] === 404 && !is_file($merged_path),
        'Authorised TUS cancellation did not remove file and cached metadata'
    );

    $before_finalise = array_column(get_alternative_files($resource), 'ref');
    [$finalised, $staged_file, $staged_bytes] = $finalise_alternative();
    $uploaded_ids = array_values(
        array_diff(array_column(get_alternative_files($resource), 'ref'), $before_finalise)
    );
    $check(
        $finalised['status'] === 200 && (json_decode($finalised['body'], true)['status'] ?? false) === true
        && count($uploaded_ids) === 1 && !is_file($staged_file),
        'Valid alternative finalisation fixture failed: ' . $finalised['body']
    );
    $uploaded_path = get_resource_path($resource, true, '', false, 'txt', true, 1, false, '', $uploaded_ids[0]);
    $check(file_get_contents($uploaded_path) === $staged_bytes, 'Finalised alternative bytes differ');
    delete_alternative_file($resource, $uploaded_ids[0]);
    save_usergroup($group, ['permissions' => 's,g,c,f*']);
    [$denied_finalise, $denied_staged_file] = $finalise_alternative();
    $check(
        (json_decode($denied_finalise['body'], true)['status'] ?? true) === false
        && array_column(get_alternative_files($resource), 'ref') === $before_finalise
        && is_file($denied_staged_file),
        'Alternative finalisation accepted upload permission without resource edit access'
    );
    $permission_type = create_resource_type('Upload permission fixture');
    $check(is_int($permission_type) && $permission_type > 0, 'Resource-type permission fixture failed');
    $permission_code = '$userpermissions[] = "e0";';
    $signed_permission_code = '//SIG' . sign_code($permission_code) . "\n" . $permission_code;
    try {
        $check(
            save_resource_type($permission_type, ['config_options' => $signed_permission_code]),
            'Resource-type permission configuration could not be saved'
        );
        [$forged_type, $forged_staged] = $finalise_alternative(['resource_type' => $permission_type]);
        $check(
            (json_decode($forged_type['body'], true)['status'] ?? true) === false
            && array_column(get_alternative_files($resource), 'ref') === $before_finalise
            && is_file($forged_staged),
            'Alternative finalisation applied another resource type\'s permission configuration'
        );
        [$forged_replace, $forged_replace_staged] = $finalise_alternative([
            'alternative' => '', 'replace_alternatives' => 1, 'batch_replace_col' => $collection,
            'file_name' => 'fixture.txt', 'resource_type' => $permission_type,
        ]);
        $check(
            (json_decode($forged_replace['body'], true)['status'] ?? true) === false
            && file_get_contents($alternative_path) === $bytes && is_file($forged_replace_staged),
            'Filename-resolved alternative replacement bypassed target permissions'
        );
    } finally {
        ps_query('DELETE FROM resource_type WHERE ref = ?', ['i', $permission_type]);
        clear_query_cache('schema');
        clear_restype_cache();
    }
    save_usergroup($group, ['permissions' => $edit_permissions]);
    [$replaced_alternative, $replacement_staged, $replacement_bytes] = $finalise_alternative([
        'alternative' => '', 'replace_alternatives' => 1,
        'batch_replace_col' => $collection, 'file_name' => 'fixture.txt',
    ]);
    $check(
        (json_decode($replaced_alternative['body'], true)['status'] ?? false) === true
        && file_get_contents($alternative_path) === $replacement_bytes && !is_file($replacement_staged)
        && array_column(get_alternative_files($resource), 'ref') === $before_finalise
        && file_get_contents($path) === $bytes,
        'Permitted alternative replacement failed or changed the resource original'
    );
    file_put_contents($alternative_path, $bytes);
    save_alternative_file($resource, $alternative, ['file_size' => strlen($bytes)]);
    $upload_share_key = generateRandomTestID(10);
    ps_query(
        'INSERT INTO external_access_keys (collection, access_key, user, usergroup, upload, access)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['i', $collection, 's', $upload_share_key, 'i', $user, 'i', $group, 'i', 1, 'i', RESOURCE_ACCESS_FULL]
    );
    $share_view_mode = $configuration['external_share_view_as_internal'] ?? false;
    $configuration['external_share_view_as_internal'] = false;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $share_payload = ['collection_add' => $collection, 'k' => $upload_share_key, $identifier => null];
    [$shared_upload] = $finalise_alternative($share_payload, 'POST', 'upload_share_active=' . $collection);
    $shared_ids = array_values(
        array_diff(array_column(get_alternative_files($resource), 'ref'), $before_finalise)
    );
    $check(
        (json_decode($shared_upload['body'], true)['status'] ?? false) === true && count($shared_ids) === 1,
        'Valid upload-share alternative flow failed: ' . $shared_upload['body']
    );
    delete_alternative_file($resource, $shared_ids[0]);
    $outside_before = get_alternative_files($transform_resource);
    [$outside_share, $outside_staged] = $finalise_alternative(
        array_replace($share_payload, ['alternative' => $transform_resource]),
        'POST',
        'upload_share_active=' . $collection
    );
    $check(
        (json_decode($outside_share['body'], true)['status'] ?? true) === false
        && get_alternative_files($transform_resource) === $outside_before && is_file($outside_staged),
        'Upload share wrote an alternative outside its collection'
    );
    $configuration['external_share_view_as_internal'] = $share_view_mode;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $upload_denials = [
        'GET', 'missing-token', 'bad-token', 'readonly', 'confidential', 'locked',
        'invalid-id', 'array-id', 'missing-target',
    ];
    foreach ($upload_denials as $denial) {
        $overrides = [];
        $method = 'POST';
        if ($denial === 'GET') {
            $method = 'GET';
        } elseif ($denial === 'missing-token') {
            $overrides[$identifier] = null;
        } elseif ($denial === 'bad-token') {
            $overrides[$identifier] = 'invalid';
        } elseif ($denial === 'readonly') {
            $configuration['fstemplate_alt_threshold'] = $resource + 1;
        } elseif ($denial === 'confidential') {
            ps_query('UPDATE resource SET access = 2 WHERE ref = ?', ['i', $resource]);
        } elseif ($denial === 'locked') {
            ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $user + 1000, 'i', $resource]);
        } elseif ($denial === 'array-id') {
            $overrides['alternative'] = [$resource];
        } elseif ($denial === 'missing-target') {
            $overrides['alternative'] = 2147483647;
        } else {
            $overrides['alternative'] = $resource . '.5';
        }
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
        [$rejected, $rejected_file] = $finalise_alternative($overrides, $method);
        $expected_status = match ($denial) {
            'GET' => 405,
            'missing-token', 'bad-token', 'invalid-id', 'array-id' => 400,
            default => 200,
        };
        $check(
            $rejected['status'] === $expected_status
            && ($expected_status !== 200 || (json_decode($rejected['body'], true)['status'] ?? true) === false)
            && array_column(get_alternative_files($resource), 'ref') === $before_finalise
            && is_file($rejected_file) && file_get_contents($path) === $bytes,
            'Alternative finalisation changed files or records for ' . $denial
        );
        $configuration['fstemplate_alt_threshold'] = $GLOBALS['fstemplate_alt_threshold'];
        ps_query('UPDATE resource SET access = 0, lock_user = 0 WHERE ref = ?', ['i', $resource]);
    }
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    save_usergroup($group, ['permissions' => 's,g,c,f*']);
    $template_before = array_column(get_alternative_files(-$user), 'ref');
    [$template_upload] = $finalise_alternative(['alternative' => -$user]);
    $template_ids = array_values(array_diff(array_column(get_alternative_files(-$user), 'ref'), $template_before));
    $check(
        (json_decode($template_upload['body'], true)['status'] ?? false) === true && count($template_ids) === 1,
        'Own upload-template alternative flow was not preserved: ' . $template_upload['body']
    );
    delete_alternative_file(-$user, $template_ids[0]);
    [$foreign_template, $foreign_staged] = $finalise_alternative(['alternative' => -($user + 1000)]);
    $check(
        (json_decode($foreign_template['body'], true)['status'] ?? true) === false
        && is_file($foreign_staged)
        && ps_value('SELECT COUNT(*) value FROM resource WHERE ref = ?', ['i', -($user + 1000)], 0) == 0,
        'Alternative finalisation accepted another user\'s upload template'
    );
    save_usergroup($group, ['permissions' => $edit_permissions]);
    foreach ([$resource . '.5', '-1', '2147483647'] as $invalid_upload_ref) {
        $check(
            $request('/view/alternative_upload?alternative=' . $invalid_upload_ref)['status'] === 404,
            'Alternative uploader accepted an invalid resource reference'
        );
    }
    $upload_url = '/view/upload_preview?ref=' . $resource;
    foreach ([$resource . '.5', '-1', '0', '2147483647'] as $invalid_replace_ref) {
        $check(
            $request('/view/replace?ref=' . $invalid_replace_ref)['status'] === 404,
            'Replacement panel accepted an invalid resource reference: ' . $invalid_replace_ref
        );
    }
    $replacement = $request($replace_url);
    $check(
        $replacement['status'] === 200 && str_contains($replacement['body'], 'data-resource-content-uploader'),
        'Dedicated replacement panel did not render'
    );
    $document->loadHTML($replacement['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $no_exif = (new DOMXPath($document))->query('//input[@name="no_exif"]')->item(0);
    $check($no_exif && !$no_exif->hasAttribute('checked'), 'Replace File did not default to importing metadata');
    file_put_contents($directory . '/config.php', '<?php return ' . var_export(['metadata_read' => false] + $configuration, true) . ';');
    try {
        $check(!str_contains($request($replace_url)['body'], 'name="no_exif"'), 'Disabled metadata option was shown');
    } finally {
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    }
    $check($request($upload_url)['status'] === 403, 'Preview upload ignored the F* permission');
    save_usergroup($group, ['permissions' => 's,g,e0,f*']);
    foreach (['/pages/upload_preview.php?ref=' . $resource, $upload_url] as $preview_page) {
        $direct = $request($preview_page);
        $document->loadHTML($direct['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $form = '//form[@method="post" and @enctype="multipart/form-data"]';
        $preview_token = $xpath->evaluate('string(' . $form . '//input[@name="' . $identifier . '"]/@value)');
        $check(
            $direct['status'] === 200 && $preview_token !== ''
            && !str_contains($direct['body'], 'data-resource-content-uploader')
            && $xpath->query($form . '//input[@type="file" and @name="userfile"]')->length === 1,
            'Editor without batch upload access needs the direct preview form'
        );
    }
    $direct_upload = $request($upload_url, curl_options: [CURLOPT_POSTFIELDS => [
        $identifier => $preview_token, 'userfile' => new CURLFile(testFixture('Images/image_1.jpg'), 'image/jpeg'),
    ]]);
    $check(
        (json_decode($direct_upload['body'], true)['resourceImagePanelComplete'] ?? false)
        && $request($replace_url)['status'] === 403 && $request($alternative_upload_url)['status'] === 403,
        'Preview editors must be able to submit a JPEG without gaining batch upload access'
    );
    save_usergroup($group, ['permissions' => 's,g,c,e0,f*']);
    $upload_panel = $request($upload_url);
    $document->loadHTML($upload_panel['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $preview_dashboard = (new DOMXPath($document))->query('//*[@data-resource-content-uploader]')->item(0);
    $preview_config = $preview_dashboard ? json_decode($preview_dashboard->getAttribute('data-resource-content-uploader'), true) : [];
    $check(
        $upload_panel['status'] === 200 && isset($preview_config['previewUrl'], $preview_config['session'])
        && str_contains($preview_config['previewUrl'], 'upload_preview.php')
        && $preview_config['plugins'] === ['Webcam'] && !str_contains($upload_panel['body'], '<html'),
        'Dedicated preview upload did not render the configured dashboard'
    );
    $configuration['uploader_plugins'] = ['Onedrive', 'OneDrive', 'Webcam', 'Url'];
    $configuration['uppy_companion_url'] = 'https://companion.example.invalid';
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    foreach ([$upload_url, $replace_url] as $dashboard_url) {
        $document->loadHTML($request($dashboard_url)['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $node = (new DOMXPath($document))->query('//*[@data-resource-content-uploader]')->item(0);
        $sources = json_decode($node->getAttribute('data-resource-content-uploader'), true);
        $check(
            $sources['plugins'] === ['OneDrive', 'Webcam', 'Url']
            && $sources['companionUrl'] === $configuration['uppy_companion_url'],
            'Preview and replacement did not expose the same configured sources'
        );
    }
    unset($configuration['uploader_plugins'], $configuration['uppy_companion_url']);
    $quota_configuration = ['disksize' => (get_total_disk_usage(false) + 1_000_000) / 1e9] + $configuration;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($quota_configuration, true) . ';');
    $stage = $configuration['tempdir'] . '/tus/upload_' . hash('sha256', $preview_config['session'] . $configuration['scramble_key']);
    mkdir($stage, 0700, true);
    $id = 'd840f8ab-052e-45c4-a032-019ea9fb1000';
    $name = 'selected-preview.jpeg';
    $staged = $stage . '/' . get_tus_upload_filename($name, $id);
    $image = imagecreatetruecolor(80, 60);
    imagejpeg($image, $staged);
    // Account for the fixture as a completed TUS transfer before submitting it.
    $tus_root = dirname($stage);
    tus_quota_reconcile($tus_root);
    $recorded_bytes = static fn(): int => tus_quota_update($tus_root, static fn(array $state): int => $state['staged']);
    $staged_total = tus_staging_bytes($tus_root);
    $preview_post = $preview_config['csrf'] + [
        'processupload' => 'true', 'file_name' => $name, 'file_size' => (string) filesize($staged), 'upload_temp_id' => $id,
    ];
    $before_previews = array_column(get_alternative_files($resource), 'ref');
    $original_hash = hash_file('sha256', $path);
    $check(!(json_decode($request($upload_url, ['file_size' => '2'] + $preview_post)['body'], true)['status'] ?? true)
        && is_file($staged), 'Incomplete preview was accepted');
    ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $user + 1000, 'i', $resource]);
    try {
        $check(
            $request($upload_url, $preview_post)['status'] === 403 && is_file($staged),
            'Lock acquired during the upload failed to block preview finalisation'
        );
    } finally {
        ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $resource]);
    }
    $jpeg = file_get_contents($staged);
    file_put_contents($staged, 'This file is not a JPEG');
    $check(
        !(json_decode($request($upload_url, ['file_size' => '23'] + $preview_post)['body'], true)['status'] ?? true),
        'Preview accepted non-JPEG content'
    );
    file_put_contents($staged, $jpeg);
    $check($recorded_bytes() === $staged_total, 'Rejected preview released staged bytes');
    $preview_result = $request($upload_url, $preview_post);
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    clearstatcache(true, $staged);
    $check($recorded_bytes() === $staged_total - strlen($jpeg), 'Finalised preview still counts against TUS quota');
    $check(
        (json_decode($preview_result['body'], true)['status'] ?? false) && !is_file($staged)
        && $original_hash === hash_file('sha256', $path) && $before_previews === array_column(get_alternative_files($resource), 'ref'),
        'Valid JPEG preview failed or changed the original or alternatives: ' . $preview_result['body']
    );
    foreach ([[], [$identifier => 'invalid']] as $invalid) {
        $check($request($upload_url, $invalid)['status'] === 400, 'Preview upload accepted invalid CSRF');
    }
    $missing_file = $request($upload_url, [$identifier => $token]);
    $check(
        $missing_file['status'] === 200 && str_contains($missing_file['body'], 'role="alert"'),
        'Valid preview upload request did not report a missing file'
    );
    save_usergroup($group, ['permissions' => 's,g,f*']);
    $check($request($replace_url)['status'] === 403, 'Replacement panel ignored edit permissions');
    $check($request($upload_url)['status'] === 403, 'Preview upload ignored edit permissions');
    save_usergroup($group, ['permissions' => $edit_permissions]);
    $edit_url = '/view/edit?ref=' . $resource . '&search=edit%20context';
    $edit = $request($edit_url);
    $check(
        $edit['status'] === 200 && str_contains($edit['body'], 'data-resource-content-form')
        && substr_count($edit['body'], 'role="tab"') === 4
        && substr_count($edit['body'], 'role="tablist"') === 2,
        'Editor did not render independent global and specific tabs'
    );
    $check(
        str_contains($edit['body'], 'name="field_' . $first_field . '"')
        && !str_contains($edit['body'], 'name="field_' . $forbidden_field . '"'),
        'Editor did not enforce field write permissions'
    );
    $configuration['tabs_on_edit'] = false;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $untabbed_edit = $request($edit_url);
    $document = new DOMDocument();
    $libxml_errors = libxml_use_internal_errors(true);
    try {
        $document->loadHTML($untabbed_edit['body']);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($libxml_errors);
    }
    $xpath = new DOMXPath($document);
    $panels = $xpath->query('//*[@data-segmented-panel]');
    $check(
        $untabbed_edit['status'] === 200 && !str_contains($untabbed_edit['body'], 'role="tablist"')
        && $panels->length === 2 && $xpath->query('//*[@data-segmented-panel][@hidden]')->length === 0
        && $xpath->query('.//*[@name="field_' . $first_field . '"]', $panels->item(0))->length === 1
        && $xpath->query('.//*[@name="nodes[' . $second_field . '][]"]', $panels->item(0))->length > 0
        && $xpath->query('.//*[@name="field_' . $specific_first . '"]', $panels->item(1))->length === 1
        && $xpath->query('.//*[@name="field_' . $specific_second . '"]', $panels->item(1))->length === 1,
        'Disabling tabs did not display every global and specific field: '
            . json_encode([
                'status' => $untabbed_edit['status'],
                'tablist' => substr_count($untabbed_edit['body'], 'role="tablist"'),
                'panels' => $panels->length,
                'hidden' => $xpath->query('//*[@data-segmented-panel][@hidden]')->length,
            ])
    );
    $ordered_questions = $xpath->query('//*[@data-segmented-panel]//*[contains(@class, "field-input")]/@id');
    $loaded_fields = get_resource_field_data($resource, false, false, null, '', true);
    $indexes = array_flip(array_column($loaded_fields, 'ref'));
    $actual_order = [];
    foreach ($ordered_questions as $question) {
        $actual_order[] = $question->nodeValue;
    }
    $expected_order = [];
    foreach ([$second_field, $first_field, $specific_first, $specific_second] as $field_ref) {
        $expected_order[] = 'question_' . $indexes[$field_ref] . '_' . $resource;
    }
    $check($actual_order === $expected_order, 'Untabbed fields did not respect configured order within each section');
    $specific_heading = escape(str_replace(
        '%resourcetype',
        get_resource_type_name(1),
        $GLOBALS['lang']['resource_type_specific_fields']
    ));
    $check(str_contains($untabbed_edit['body'], $specific_heading), 'Specific field section heading is missing');
    $configuration['tabs_on_edit'] = true;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $full_edit = $request($edit_url . '&fullpage=true');
    $check(
        $full_edit['status'] === 302
        && str_contains(implode("\n", $full_edit['headers']), 'open_content_page=edit')
        && str_contains(implode("\n", $full_edit['headers']), 'open_tab=info'),
        'Direct editor request did not open the view overlay'
    );
    $post = ['submitted' => 'true', 'field_' . $first_field => 'Saved HTTP value',
        'field_' . $first_field . '_displayed' => 'block', 'field_' . $second_field => '',
        'field_' . $forbidden_field => 'Forbidden overwrite', 'nodes' => [$second_field => [$edit_node]]];
    foreach (['/view/edit?ref=' . $resource . '.5', '/view/edit?ref[]=1', '/view/edit?ref=-1'] as $invalid_editor) {
        $check(
            $request($invalid_editor)['status'] === 404
            && $request($invalid_editor, $post + [$identifier => $token])['status'] === 404,
            'Editor accepted a malformed resource reference'
        );
    }
    $check(
        $request($edit_url . '&' . http_build_query($post))['status'] === 405,
        'Metadata editor accepted a state-changing GET'
    );
    foreach ([[], [$identifier => 'invalid']] as $invalid) {
        $check(
            $request($edit_url, $post + $invalid)['status'] === 400,
            'Metadata editor accepted invalid CSRF'
        );
    }
    $check(
        get_data_by_field($resource, $first_field, true) === 'Initial HTTP value',
        'Rejected edit requests mutated metadata'
    );
    $saved_edit = $request($edit_url, $post + [$identifier => $token]);
    $saved_edit_data = json_decode($saved_edit['body'], true);
    $check(
        $saved_edit['status'] === 200 && isset($saved_edit_data['redirecturl'])
        && str_contains($saved_edit_data['redirecturl'], 'view/info.php')
        && str_contains($saved_edit_data['redirecturl'], 'search=edit+context'),
        'Successful editor save did not return to resource information: ' . $saved_edit['body']
    );
    $check(
        get_data_by_field($resource, $first_field, true) === 'Saved HTTP value'
        && get_data_by_field($resource, $forbidden_field, true) === 'Read only HTTP value',
        'Editor save lost metadata or overwrote a forbidden field'
    );
    $check(in_array($edit_node, get_resource_nodes($resource, $second_field)), 'Editor did not save a fixed-list node');
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_CUSTOM_GROUP, 'i', $resource]);
    ps_query(
        'INSERT INTO resource_custom_access (resource, usergroup, access) VALUES (?, ?, ?)',
        ['i', $resource, 'i', $group, 'i', RESOURCE_ACCESS_FULL]
    );
    $custom_before = get_resource_custom_access($resource);
    $tampered_edit = $request($edit_url, $post + [$identifier => $token, 'access' => 3, 'status' => -1]);
    $check(
        isset(json_decode($tampered_edit['body'], true)['redirecturl'])
        && get_resource_data($resource, false)['access'] == RESOURCE_ACCESS_CUSTOM_GROUP
        && get_resource_data($resource, false)['archive'] == 0
        && get_resource_custom_access($resource) === $custom_before,
        'Metadata editor changed access, workflow, or custom grants'
    );
    $configuration['edit_contributed_by'] = true;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    save_usergroup($group, ['permissions' => $edit_permissions . ',v,e1']);
    $creator_before = get_resource_data($resource, false)['created_by'];
    $cookie_grants_before = get_resource_custom_access($resource);
    $cookie_edit = $request(
        $edit_url,
        $post + [$identifier => $token, 'custom_' . $group => RESOURCE_ACCESS_CONFIDENTIAL],
        null,
        ['access' => RESOURCE_ACCESS_CUSTOM_GROUP, 'created_by' => $user, 'status' => 1]
    );
    $check(
        isset(json_decode($cookie_edit['body'], true)['redirecturl'])
        && get_resource_data($resource, false)['created_by'] == $creator_before
        && get_resource_data($resource, false)['archive'] == 0
        && get_resource_custom_access($resource) === $cookie_grants_before,
        'Metadata-only save accepted legacy controls from cookies'
    );
    $configuration['edit_contributed_by'] = false;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    save_usergroup($group, ['permissions' => $edit_permissions]);
    ps_query('UPDATE resource SET access = 0 WHERE ref = ?', ['i', $resource]);
    ps_query('DELETE FROM resource_custom_access WHERE resource = ?', ['i', $resource]);
    $related_target = create_resource(1, 0);
    $resources[] = $related_target;
    $inaccessible_target = create_resource(1, 2);
    $resources[] = $inaccessible_target;
    $access_group = save_usergroup(0, ['name' => 'Overlay custom access', 'permissions' => 's']);
    save_usergroup($group, ['permissions' => $edit_permissions . ',e1,ea2']);
    $edit_settings = [
        'status' => '1',
        'status_checksum' => '0',
        'access' => '1',
        'access_checksum' => '0',
        'related' => (string) $related_target,
        'related_checksum' => md5(''),
    ];
    $send_settings = static fn(array $settings, array $extra = []): array => $request(
        $edit_url,
        $extra + $post + [$identifier => $token, 'resource_settings' => $settings]
    );
    $settings_form = $request($edit_url);
    foreach (['status', 'access', 'related'] as $control) {
        $check(str_contains($settings_form['body'], 'name="resource_settings[' . $control . ']"'),
            'Overlay did not render ' . $control . ' as a form control');
    }
    $custom_access_fields = '//*[@id="resource-edit-access"]/following-sibling::fieldset[@data-resource-custom-access]';
    $document->loadHTML($settings_form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $check(
        (new DOMXPath($document))->query($custom_access_fields . '[@hidden and @disabled]')->length === 1,
        'Custom access fields were available with ordinary access selected'
    );
    save_usergroup($group, ['permissions' => $edit_permissions . ',e1,ea2,ea3']);
    $document->loadHTML($request($edit_url)['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $check(
        (new DOMXPath($document))->query($custom_access_fields)->length === 0,
        'Custom access fields were rendered without permission to set Custom access'
    );
    save_usergroup($group, ['permissions' => $edit_permissions . ',e1,ea2']);
    if (getenv('RS_EDIT_SETTINGS_BROWSER_FIXTURE') === '1') {
        $body = $settings_form['body'];
        $status_control = strpos($body, 'id="resource-edit-status"');
        $start = strrpos(substr($body, 0, $status_control), '<section>');
        $end = strpos($body, '</section>', $status_control) + strlen('</section>');
        file_put_contents(sys_get_temp_dir() . '/rs-037-edit-settings-form.html', substr($body, $start, $end - $start));
    }
    foreach ([
        ['status' => '2'],
        ['status_checksum' => '1'],
        ['access' => '2'],
        ['access_checksum' => '1'],
        ['related' => (string) $resource],
        ['related' => (string) $inaccessible_target],
        ['related' => $related_target . ',invalid'],
    ] as $invalid_settings) {
        $response = $send_settings($invalid_settings + $edit_settings);
        $check(str_contains($response['body'], 'role="alert"'), 'Overlay accepted invalid resource settings');
    }
    $response = $request($edit_url, $post + ['resource_settings' => $edit_settings]);
    $check($response['status'] === 400, 'Overlay accepted settings without CSRF');
    ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $user + 1000, 'i', $resource]);
    $check($send_settings($edit_settings)['status'] === 403, 'Overlay accepted settings on a locked resource');
    ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $resource]);
    file_put_contents($directory . '/config.php', '<?php return ' . var_export(
        ['fstemplate_alt_threshold' => $resource + 1] + $configuration,
        true
    ) . ';');
    $check(str_contains($send_settings($edit_settings)['body'], 'role="alert"'),
        'Overlay accepted settings on a read-only resource');
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $autosaved_settings = $send_settings($edit_settings, [
        'autosave' => 'true', 'autosave_field' => (string) $first_field,
    ]);
    $check((json_decode($autosaved_settings['body'], true)['result'] ?? '') === 'SAVED',
        'Metadata autosave failed with resource controls present');
    $unchanged = get_resource_data($resource, false);
    $check((int) $unchanged['archive'] === 0 && (int) $unchanged['access'] === 0
        && get_related_resources($resource) === [], 'A rejected request or metadata autosave changed settings');
    $required = $send_settings($edit_settings);
    $check(str_contains($required['body'], 'role="alert"')
        && (int) get_resource_data($resource, false)['archive'] === 0
        && (int) get_resource_data($resource, false)['access'] === 0
        && get_related_resources($resource) === [], 'A failed required-field check changed resource settings');
    update_field($resource, $GLOBALS['view_title_field'], 'Title required for the workflow transition');
    $response = $send_settings($edit_settings);
    $changed = get_resource_data($resource, false);
    $check(isset(json_decode($response['body'], true)['redirecturl'])
        && (int) $changed['archive'] === 1 && (int) $changed['access'] === 1
        && in_array($related_target, get_related_resources($resource)),
        'Overlay did not save authorised settings: ' . strip_tags($response['body']));
    $reopened = $request($edit_url);
    $redirect = json_decode($response['body'], true)['redirecturl'];
    $saved_info = $request(parse_url($redirect, PHP_URL_PATH) . '?' . parse_url($redirect, PHP_URL_QUERY));
    foreach ([[$required, 0], [$saved_info, 1], [$reopened, 1]] as [$fragment, $expected_state]) {
        $document->loadHTML($fragment['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $badge = (new DOMXPath($document))->query('//template[@data-resource-header-status]/div')->item(0);
        $check(
            $fragment['status'] === 200 && $badge?->getAttribute('data-archive-state') === (string) $expected_state,
            'Resource header did not receive the persisted workflow state'
        );
    }
    $status_fixture = getenv('RS_HEADER_STATUS_FIXTURE');
    if ($status_fixture && is_dir($status_fixture)) {
        foreach (
            ['edit' => $settings_form, 'rejected' => $required, 'info' => $saved_info,
            'reopened' => $reopened] as $name => $fragment
        ) {
            file_put_contents($status_fixture . '/' . $name . '.html', $fragment['body']);
        }
    }
    $check(
        str_contains($reopened['body'], 'name="resource_settings[related]"')
        && str_contains($reopened['body'], '>' . $related_target . '</textarea>'),
        'The saved related resource was missing when reopening the editor');
    $response = $send_settings([
        'status' => '0',
        'status_checksum' => '1',
        'access' => '3',
        'access_checksum' => '1',
        'custom_access' => [$access_group => '1'],
        'related' => '',
        'related_checksum' => md5((string) $related_target),
    ]);
    $changed = get_resource_data($resource, false);
    $check(isset(json_decode($response['body'], true)['redirecturl']) && (int) $changed['archive'] === 0
        && (int) $changed['access'] === 3 && (int) get_custom_access($resource, $access_group, false) === 1
        && get_related_resources($resource) === [], 'Removing a relationship or saving custom access failed');
    $custom_form = $request($edit_url);
    $document->loadHTML($custom_form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $check(
        (new DOMXPath($document))->query($custom_access_fields . '[not(@hidden) and not(@disabled)]')->length === 1,
        'Custom access fields were hidden for a resource with Custom access'
    );
    if (getenv('RS_EDIT_SETTINGS_BROWSER_FIXTURE') === '1') {
        $body = $custom_form['body'];
        $status_control = strpos($body, 'id="resource-edit-status"');
        $start = strrpos(substr($body, 0, $status_control), '<section>');
        $end = strpos($body, '</section>', $status_control) + strlen('</section>');
        file_put_contents(sys_get_temp_dir() . '/rs-043-custom-settings-form.html', substr($body, $start, $end - $start));
    }
    $access_audit_count = static fn(int $ref) => ps_value(
        'SELECT COUNT(*) AS value FROM resource_log WHERE resource = ? AND type = ?',
        ['i', $ref, 's', LOG_CODE_ACCESS_CHANGED],
        0
    );
    $editor_grant = get_custom_access($resource, $group, false);
    $check((int) $editor_grant === RESOURCE_ACCESS_FULL, 'Editor group grant was not set when entering custom access');
    $grant_user = (int) $GLOBALS['userref'];
    open_access_to_user($grant_user, $resource, '');
    $count = (int) $access_audit_count($resource);
    $group_update = $send_settings([
        'access' => '3', 'access_checksum' => '3', 'custom_access' => [$access_group => '2', $group => '1'],
    ]);
    $check(isset(json_decode($group_update['body'], true)['redirecturl'])
        && (int) get_custom_access($resource, $access_group, false) === RESOURCE_ACCESS_CONFIDENTIAL
        && get_custom_access($resource, $group, false) === $editor_grant
        && get_custom_access_user($resource, $grant_user) !== false
        && (int) $access_audit_count($resource) === $count,
        'A group-only save overwrote protected grants or logged a resource access transition');
    $ordinary_access = $send_settings(['access' => '0', 'access_checksum' => '3']);
    $check(isset(json_decode($ordinary_access['body'], true)['redirecturl'])
        && (int) get_resource_data($resource, false)['access'] === RESOURCE_ACCESS_FULL
        && get_custom_access($resource, $access_group, false) === false
        && get_custom_access($resource, $group, false) === false
        && get_custom_access_user($resource, $grant_user) !== false
        && (int) $access_audit_count($resource) === $count + 1,
        'Leaving custom access did not clear group grants and log exactly one transition');
    delete_resource_custom_user_access($resource, $grant_user);

    $legacy_access_ref = create_resource(1, 0);

    $resources[] = $legacy_access_ref;
    $original_post = $_POST;
    try {
        $_POST = ['access' => '3', 'access_checksum' => '0', 'custom_' . $access_group => '1'];
        $check(save_resource_data($legacy_access_ref, false, 'Access') === true
            && (int) get_resource_data($legacy_access_ref, false)['access'] === RESOURCE_ACCESS_CUSTOM_GROUP
            && (int) get_custom_access($legacy_access_ref, $access_group, false) === RESOURCE_ACCESS_RESTRICTED
            && (int) $access_audit_count($legacy_access_ref) === 1,
            'Legacy access save lost its resource level, custom grant or audit entry');
        $_POST = ['access' => '0', 'access_checksum' => '3'];
        $check(save_resource_data($legacy_access_ref, false, 'Access') === true
            && (int) get_resource_data($legacy_access_ref, false)['access'] === RESOURCE_ACCESS_FULL
            && get_custom_access($legacy_access_ref, $access_group, false) === false
            && (int) $access_audit_count($legacy_access_ref) === 2,
            'Legacy save did not clear group grants and audit the transition out of custom access');
    } finally {
        $_POST = $original_post;
    }
    save_usergroup($group, ['permissions' => $edit_permissions]);
    $invalid_edit = $post;
    $invalid_edit['field_' . $first_field] = '';
    $validation = $request($edit_url, $invalid_edit + [$identifier => $token]);
    $check(
        str_contains($validation['body'], 'role="alert"')
        && get_data_by_field($resource, $first_field, true) === 'Saved HTTP value',
        'Required metadata field was cleared'
    );
    $stale = $post + ['field_' . $first_field . '_checksum' => md5('stale')];
    $stale['field_' . $first_field] = 'Stale overwrite';
    $conflict = $request($edit_url, $stale + [$identifier => $token]);
    $check(
        str_contains($conflict['body'], 'role="alert"')
        && get_data_by_field($resource, $first_field, true) === 'Saved HTTP value',
        'Stale metadata edit overwrote a newer value'
    );
    $autosave_post = $post + [
        $identifier => $token, 'autosave' => 'true', 'autosave_field' => $first_field,
        'field_' . $first_field . '_checksum' => md5('Saved HTTP value'),
        'resource_type' => 2, 'resource_type_checksum' => 1,
    ];
    $autosave_post['field_' . $first_field] = 'Autosaved HTTP value';
    $autosave_post['nodes'] = [$second_field => []];
    $autosaved = $request($edit_url, $autosave_post);
    $autosaved_data = json_decode($autosaved['body'], true);
    $check(
        $autosaved['status'] === 200 && ($autosaved_data['result'] ?? '') === 'SAVED'
        && ($autosaved_data['checksums'][$first_field] ?? '') === md5('Autosaved HTTP value')
        && get_data_by_field($resource, $first_field, true) === 'Autosaved HTTP value'
        && in_array($edit_node, get_resource_nodes($resource, $second_field))
        && get_resource_data($resource, false)['resource_type'] == 1
        && get_data_by_field($resource, $forbidden_field, true) === 'Read only HTTP value',
        'Autosave did not save only the selected permitted field and return its checksum'
    );
    $autosave_stale = json_decode($request($edit_url, $autosave_post)['body'], true);
    $check(
        ($autosave_stale['result'] ?? '') === 'ERROR'
        && !empty($autosave_stale['errors'][$first_field])
        && $autosave_stale['checksums'] === [],
        'Autosave accepted a stale checksum or returned a successful checksum on error'
    );
    $autosave_post['field_' . $first_field . '_checksum'] = $autosaved_data['checksums'][$first_field];
    $post_save_error = json_decode($request($edit_url, array_replace($autosave_post, [
        'field_' . $first_field => 'Saved before plugin error',
    ]))['body'], true);
    $check(
        ($post_save_error['result'] ?? '') === 'ERROR'
        && $post_save_error['errors'] === ['Plugin follow-up failed']
        && ($post_save_error['checksums'][$first_field] ?? '') === md5('Saved before plugin error')
        && get_data_by_field($resource, $first_field, true) === 'Saved before plugin error',
        'A post-save plugin error did not return the checksum of the completed write'
    );
    $retry = json_decode($request($edit_url, array_replace($autosave_post, [
        'field_' . $first_field . '_checksum' => $post_save_error['checksums'][$first_field],
    ]))['body'], true);
    $check(
        ($retry['result'] ?? '') === 'SAVED'
        && get_data_by_field($resource, $first_field, true) === $autosave_post['field_' . $first_field],
        'The editor could not correct the field after a post-save plugin error'
    );
    $rewritten = json_decode($request($edit_url, array_replace($autosave_post, [
        'field_' . $first_field => 'Value rewritten by plugin',
    ]))['body'], true);
    $check(
        ($rewritten['result'] ?? '') === 'ERROR'
        && $rewritten['checksums'] === []
        && get_data_by_field($resource, $first_field, true) === 'Later plugin value',
        'An error returned a checksum for a value changed by a post-save plugin'
    );
    update_field($resource, $first_field, $autosave_post['field_' . $first_field]);
    $autosave_post['field_' . $first_field] = '';
    $autosave_required = json_decode($request($edit_url, $autosave_post)['body'], true);
    $check(
        ($autosave_required['result'] ?? '') === 'ERROR'
        && $autosave_required['checksums'] === []
        && get_data_by_field($resource, $first_field, true) === 'Autosaved HTTP value',
        'Autosave cleared a required field'
    );
    foreach (['', 'Access', [$first_field], $forbidden_field] as $invalid_target) {
        $invalid_autosave = $autosave_post;
        $invalid_autosave['autosave_field'] = $invalid_target;
        $check(
            $request($edit_url, $invalid_autosave)['status'] === 400,
            'Autosave accepted an invalid or forbidden target'
        );
    }
    $autosave_post['field_' . $first_field] = 'Saved HTTP value';
    $autosave_no_token = $autosave_post;
    unset($autosave_no_token[$identifier]);
    $check($request($edit_url, $autosave_no_token)['status'] === 400, 'Autosave accepted missing CSRF');
    $configuration['edit_autosave'] = false;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $check($request($edit_url, $autosave_post)['status'] === 400, 'Disabled autosave accepted a request');
    $configuration['edit_autosave'] = true;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    // The returned autosave checksum must work when the user next saves the whole form.
    $manual_after_autosave = $post + [
        $identifier => $token,
        'field_' . $first_field . '_checksum' => $autosaved_data['checksums'][$first_field],
    ];
    $check(
        isset(json_decode($request($edit_url, $manual_after_autosave)['body'], true)['redirecturl'])
        && get_data_by_field($resource, $first_field, true) === 'Saved HTTP value',
        'Manual save did not accept the checksum returned by autosave'
    );
    $document->loadHTML($edit['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $editor_form_id = 'resource-edit-form-' . $resource;
    $check(
        $xpath->query('//select[@name="resource_type"]')->length === 1
        && $xpath->query(
            '//*[@id="' . $editor_form_id . '"]/../following-sibling::div'
            . '[contains(concat(" ", normalize-space(@class), " "), " resource-edit-save ")]'
            . '/input[@type="submit" and @form="' . $editor_form_id . '"]'
        )->length === 1,
        'Editor controls are missing'
    );
    $change_type = $post + ['resource_type' => 2, 'resource_type_checksum' => 1, $identifier => $token];
    $stale_type = $change_type;
    $stale_type['resource_type_checksum'] = 999;
    $check(str_contains($request($edit_url, $stale_type)['body'], 'role="alert"')
        && get_resource_data($resource, false)['resource_type'] == 1, 'Stale resource type edit accepted');
    save_usergroup($group, ['permissions' => $edit_permissions . ',XE2']);
    $check($request($edit_url, $change_type)['status'] === 403
        && get_resource_data($resource, false)['resource_type'] == 1, 'Forbidden resource type accepted');
    save_usergroup($group, ['permissions' => $edit_permissions . ',XU2']);
    $upload_restricted_form = $request($edit_url);
    $document->loadHTML($upload_restricted_form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check(
        $xpath->query('//select[@name="resource_type"]/option[@value="2"]')->length === 1,
        'Upload restriction hid an existing resource type option'
    );
    $check(
        str_contains($request($edit_url, $change_type)['body'], 'role="alert"')
        && get_resource_data($resource, false)['resource_type'] == 1,
        'Editor bypassed the shared resource type update restriction'
    );
    save_usergroup($group, ['permissions' => $edit_permissions]);
    $changed_type = $request($edit_url, $change_type);
    $check(
        $changed_type['status'] === 200
        && str_contains(json_decode($changed_type['body'], true)['redirecturl'] ?? '', 'view/edit.php')
        && get_resource_data($resource, false)['resource_type'] == 2,
        'Resource type was not changed in the editor'
    );
    update_resource_type($resource, 1);
    $preview_path = get_resource_path($resource, true, 'scr', true, 'jpg');
    $image = imagecreatetruecolor(2, 3);
    imagejpeg($image, $preview_path);
    imagedestroy($image);
    ps_query(
        'UPDATE resource SET preview_extension = ?, has_image = ? WHERE ref = ?',
        ['s', 'jpg', 'i', RESOURCE_PREVIEWS_ALL, 'i', $resource]
    );
    $preview_post = $post + ['tweak' => 'rotateclock', $identifier => $token];
    $check($request($edit_url, $preview_post)['status'] === 403, 'Read-only field user adjusted previews');
    save_usergroup($group, ['permissions' => 's,g,c,e0,f*,F' . $forbidden_field]);
    $preview_form = $request($edit_url);
    $check(str_contains($preview_form['body'], 'name="tweak"')
        && str_contains($preview_form['body'], 'value="gammaplus"'), 'Preview adjustment options missing');
    $preview_result = $request($edit_url, $preview_post);
    $dimensions = getimagesize($preview_path);
    $check($preview_result['status'] === 200 && str_contains($preview_result['body'], 'data-resource-preview-refresh')
        && $dimensions[0] === 3 && $dimensions[1] === 2, 'Preview rotation failed');
    $check(file_get_contents($path) === $bytes, 'Preview adjustment changed the original asset');
    $bad_tweak = $preview_post;
    $bad_tweak['tweak'] = 'unknown';
    $check($request($edit_url, $bad_tweak)['status'] === 400, 'Unknown preview adjustment accepted');
    unlink($preview_path);
    save_usergroup($group, ['permissions' => $edit_permissions . ',F' . $second_field . ',F' . $specific_second]);
    $single_tab = $request($edit_url);
    $check(
        $single_tab['status'] === 200 && !str_contains($single_tab['body'], 'role="tablist"'),
        'Editor displayed tab controls for a single permitted tab'
    );
    save_usergroup($group, ['permissions' => 's,g,c,f*']);
    $check(
        $request($edit_url)['status'] === 403
        && $request($edit_url, $post + [$identifier => $token])['status'] === 403,
        'User without edit access could open or save the editor'
    );
    save_usergroup($group, ['permissions' => $edit_permissions]);
    ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $GLOBALS['userref'], 'i', $resource]);
    $check($request($replace_url)['status'] === 403, 'Replacement panel ignored another user\'s resource lock');
    $check(
        $request($edit_url)['status'] === 403
        && $request($edit_url, $post + [$identifier => $token])['status'] === 403,
        'Editor ignored another user\'s resource lock'
    );
    ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $resource]);
    $check($request('/view/edit?ref=2147483647')['status'] === 404, 'Missing edit resource did not return 404');

    $files_url = '/view/files?ref=' . $resource . '&search=file+context';
    $files_page = $request($files_url);
    $check(
        $files_page['status'] === 200
        && str_contains($files_page['body'], 'view/alternative_files.php')
        && str_contains($files_page['body'], 'search=file+context'),
        'Files overview lost permitted management controls or navigation context'
    );
    foreach (['', '?ref=-1', '?ref=' . $resource . '.5', '?ref[]=1', '?ref=2147483647'] as $invalid_ref) {
        $check($request('/view/files' . $invalid_ref)['status'] === 404, 'Files overview accepted an invalid ID');
    }
    save_usergroup($group, ['permissions' => 's,g,c,f*']);
    $readonly_files = $request($files_url);
    $check(
        $readonly_files['status'] === 200
        && !str_contains($readonly_files['body'], 'view/alternative_files.php'),
        'Read-only files overview exposed management controls'
    );
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_CONFIDENTIAL, 'i', $resource]);
    $check($request($files_url)['status'] === 403, 'Files overview disclosed a confidential resource');
    $check(
        $request('/pages/view.php?ref=' . $resource . '&preview_only=true')['status'] === 403,
        'Preview refresh disclosed a confidential resource'
    );
    ps_query('UPDATE resource SET access = 0 WHERE ref = ?', ['i', $resource]);
    save_usergroup($group, ['permissions' => $edit_permissions]);

    $features->systemSwitch('conditional_terms');
    $configuration['plugins'] = [];
    $configuration['conditional_terms_field'] = $second_field;
    $configuration['conditional_terms_value'] = 'HTTP fixed-list option';
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $conditional_files = $request($files_url);
    $document->loadHTML($conditional_files['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $terms_links = '//a[contains(@href,"terms.php") and contains(@href,"noredir=true")]';
    $check(
        $conditional_files['status'] === 200
        && $xpath->query($terms_links . '[@id="resource-download-original"]')->length === 1
        && $xpath->query($terms_links . '[contains(@class,"icon-download")]')->length === 1,
        'Files overview bypassed Conditional Terms for original or alternative downloads'
    );
    $features->systemSwitch('conditional_terms', false);
    $check(
        !str_contains($request($files_url)['body'], 'noredir=true'),
        'Disabled Conditional Terms still changed files overview downloads'
    );
    foreach (['terms_download', 'save_as', 'download_usage'] as $download_setting) {
        foreach (['terms_download', 'save_as', 'download_usage'] as $setting) {
            $configuration[$setting] = $setting === $download_setting;
        }
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
        $gated_files = $request($files_url);
        $document->loadHTML($gated_files['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $links = $xpath->query('//a[contains(@class,"icon-download")]/@href');
        $expected_page = $download_setting === 'download_usage' ? 'download_usage.php' : 'terms.php';
        $check($links->length === 1, 'Alternative download link missing with ' . $download_setting);
        $link = $links->item(0)->nodeValue;
        parse_str(parse_url($link, PHP_URL_QUERY) ?? '', $gate_params);
        parse_str(parse_url($gate_params['url'] ?? '', PHP_URL_QUERY) ?? '', $target_params);
        $check(
            str_contains($link, $expected_page)
            && ($target_params['ref'] ?? '') == $resource
            && ($target_params['alternative'] ?? '') == $alternative
            && ($target_params['ext'] ?? '') === 'txt'
            && ($target_params['search'] ?? '') === 'file context',
            'Alternative download gate lost its target or context with ' . $download_setting
        );
    }
    foreach (['terms_download', 'save_as', 'download_usage'] as $setting) {
        $configuration[$setting] = false;
    }
    $configuration['alt_files_visible_when_restricted'] = true;
    $configuration['restricted_full_download'] = false;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $resource]);
    save_usergroup($group, ['permissions' => 's,g,f*']);
    $restricted_files = $request($files_url);
    $check(
        $restricted_files['status'] === 200 && str_contains($restricted_files['body'], 'HTTP alternative')
        && !str_contains($restricted_files['body'], 'icon-download'),
        'Restricted files overview hid permitted alternative labels or exposed a download'
    );
    $configuration['alt_files_visible_when_restricted'] = false;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $check(
        !str_contains($request($files_url)['body'], 'HTTP alternative'),
        'Files overview ignored restricted alternative visibility configuration'
    );
    ps_query('UPDATE resource SET access = 0, lock_user = ? WHERE ref = ?', ['i', $user + 1000, 'i', $resource]);
    save_usergroup($group, ['permissions' => $edit_permissions]);
    $check(
        !str_contains($request($files_url)['body'], 'view/alternative_files.php'),
        'Files overview exposed management while another user held the lock'
    );
    ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $resource]);

    $info_url = '/view/info?ref=' . $resource;

    // Load an actual view hook through the AJAX info entrypoint, not a preloaded callback.
    mkdir($metadata_fixture_directory . '/hooks', 0700, true);
    copy(testFixture('metadata_hooks/hooks/view.php', 'ResourceView'), $metadata_fixture_directory . '/hooks/view.php');
    $configuration['plugins'] = ['metadata_hooks_fixture'];
    $configuration['metadata_hooks_fixture'] = ['replace' => $first_field, 'rendered' => [], 'processed' => []];
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $info = $request($info_url);
    $document->loadHTML($info['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check(
        $info['status'] === 200
        && $xpath->query('//*[@data-metadata-field="' . $first_field . '"]'
            . '//*[@id="metadata-hook-replacement"]')->length === 1,
        'AJAX info did not load its view plugin or retain replacement metadata in its row'
    );
    foreach (['/view/info', '/view/info?ref=-1', '/view/info?ref=1.5', '/view/info?ref[]=1'] as $invalid_info) {
        $check(
            $request($invalid_info)['status'] === 404,
            'Info accepted a malformed or missing resource reference'
        );
    }
    save_usergroup($group, ['permissions' => 's,g,f*']);
    $readonly_info = $request($info_url);
    $check(
        $readonly_info['status'] === 200
        && str_contains($readonly_info['body'], 'metadata-hook-replacement')
        && !str_contains($readonly_info['body'], 'resource-metadata-edit'),
        'Read-only Info lost permitted metadata or exposed the edit control'
    );
    save_usergroup($group, ['permissions' => $edit_permissions . ',f-' . $first_field]);
    $hidden_info = $request($info_url);
    $check(
        $hidden_info['status'] === 200 && !str_contains($hidden_info['body'], 'metadata-hook-replacement'),
        'Field read restrictions were bypassed by an AJAX metadata hook'
    );
    save_usergroup($group, ['permissions' => $edit_permissions]);
    $metadata_share_key = generateRandomTestID(10);
    ps_query(
        'INSERT INTO external_access_keys (resource, access_key, user, usergroup, access) VALUES (?, ?, ?, ?, ?)',
        ['i', $resource, 's', $metadata_share_key, 'i', $user, 'i', $group, 'i', RESOURCE_ACCESS_FULL]
    );
    ps_query('UPDATE resource_type_field SET external_user_access = 0 WHERE ref = ?', ['i', $first_field]);
    clear_query_cache('schema');
    $shared_info = $request($info_url . '&k=' . $metadata_share_key);
    $check(!str_contains($shared_info['body'], 'data-resource-header-status'), 'External Info included a status chip');
    $check(
        $shared_info['status'] === 200 && !str_contains($shared_info['body'], 'metadata-hook-replacement'),
        'External-share field restrictions were bypassed by an AJAX metadata hook'
    );
    ps_query('UPDATE resource_type_field SET external_user_access = 1 WHERE ref = ?', ['i', $first_field]);
    clear_query_cache('schema');
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_CONFIDENTIAL, 'i', $resource]);
    $denied_info = $request($info_url);
    $check(
        $denied_info['status'] === 403 && !str_contains($denied_info['body'], 'metadata-hook-replacement'),
        'Denied AJAX info invoked a metadata hook'
    );
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_FULL, 'i', $resource]);
    $configuration['plugins'] = [];
    unset($configuration['metadata_hooks_fixture']);
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $plain_info = $request($info_url);
    $check(
        $plain_info['status'] === 200 && !str_contains($plain_info['body'], 'metadata-hook-replacement'),
        'Disabled plugin still replaced AJAX metadata'
    );
    $restricted_value = 'Metadata fixture hidden on restricted resources';
    $public_value = 'Metadata fixture visible on restricted resources';
    update_field($resource, $public_field, $public_value);
    update_field($resource, $dependent_field, $restricted_value);
    $check(get_data_by_field($resource, $public_field, true) === $public_value
        && get_data_by_field($resource, $dependent_field, true) === $restricted_value,
        'Metadata fixture values did not persist');
    add_resource_nodes($resource, [$edit_node], false);
    CheckDBStruct($root . '/plugins/grant_edit/dbstruct');
    $configuration['plugins'] = ['grant_edit'];
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $limited_permissions = 's,g,f*,f-' . $second_field . ',F*' . ',F-' . $first_field;
    $grant_post = array_replace($post, ['field_' . $first_field => 'Saved using Grant Edit', $identifier => $token]);
    try {
        save_usergroup($group, ['permissions' => $limited_permissions]);
        $full_info = $request($info_url);
        $info_visibility = [
            'status' => $full_info['status'],
            'public' => str_contains($full_info['body'], $public_value),
            'dependent' => str_contains($full_info['body'], $restricted_value),
            'controller' => str_contains($full_info['body'], 'HTTP fixed-list option'),
        ];
        preg_match_all('/data-metadata-field="(\d+)"/', $full_info['body'], $rendered_fields);
        $check($info_visibility === ['status' => 200, 'public' => true, 'dependent' => true, 'controller' => false],
            'Info conditional metadata visibility differed: ' . json_encode([
                'visibility' => $info_visibility, 'rows' => $rendered_fields[1],
                'expected' => [$public_field, $dependent_field],
            ]));

        ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $resource]);
        $restricted_info = $request($info_url);
        $check($restricted_info['status'] === 200 && str_contains($restricted_info['body'], $public_value)
            && !str_contains($restricted_info['body'], $restricted_value)
            && !str_contains($restricted_info['body'], 'resource-metadata-edit'),
            'Restricted Info showed a hidden value or edit control');
        $check($request($edit_url)['status'] === 403 && $request($edit_url, $grant_post)['status'] === 403,
            'Metadata editor allowed an account without edit access');

        ps_query('INSERT INTO grant_edit (resource, usergroup) VALUES (?, ?)', ['i', $resource, 'i', $group]);
        $granted_info = $request($info_url);
        $granted_editor = $request($edit_url);
        $check($granted_info['status'] === 200 && str_contains($granted_info['body'], 'resource-metadata-edit')
            && str_contains($granted_info['body'], $restricted_value) && $granted_editor['status'] === 200
            && str_contains($granted_editor['body'], 'name="field_' . $first_field . '"')
            && !str_contains($granted_editor['body'], 'name="field_' . $forbidden_field . '"'),
            'Grant Edit did not apply resource access with field restrictions intact: '
            . json_encode([$granted_info['status'], $granted_editor['status']]));
        $granted_save = $request($edit_url, $grant_post);
        $check(isset(json_decode($granted_save['body'], true)['redirecturl'])
            && get_data_by_field($resource, $first_field, true) === 'Saved using Grant Edit'
            && get_data_by_field($resource, $forbidden_field, true) === 'Read only HTTP value',
            'Grant Edit metadata save ignored allowed or denied field writes');
        $external_info = $request($info_url . '&k=' . $metadata_share_key);
        $check($external_info['status'] === 200 && !str_contains($external_info['body'], $restricted_value)
            && !str_contains($external_info['body'], 'resource-metadata-edit')
            && $request($edit_url . '&k=' . $metadata_share_key, $grant_post)['status'] === 403,
            'An external share did not apply its field and edit restrictions');

        ps_query('UPDATE grant_edit SET expiry = NOW() - INTERVAL 1 DAY WHERE resource = ?', ['i', $resource]);
        $check($request($edit_url, $grant_post)['status'] === 403, 'Expired Grant Edit allowed a save');
    } finally {
        ps_query('DELETE FROM grant_edit WHERE resource = ?', ['i', $resource]);
        ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_FULL, 'i', $resource]);
        save_usergroup($group, ['permissions' => $edit_permissions]);
        $configuration['plugins'] = [];
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    }
    // Rights uses the real plugin registration and content-page authentication.
    foreach (['consent', 'resource_consent', 'license', 'resource_license'] as $table) {
        if (
            ps_query(
                'SELECT TABLE_NAME FROM information_schema.TABLES'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                ['s', $table]
            ) === []
        ) {
            $rights_tables[] = $table;
        }
    }
    foreach (['consentmanager', 'licensemanager'] as $plugin) {
        CheckDBStruct($root . '/plugins/' . $plugin . '/dbstruct');
    }
    $rights_plugin_names = ['consentmanager', 'licensemanager'];
    $active_rights_plugins = array_intersect($rights_plugin_names, array_column(get_active_plugins(), 'name'));
    // The test bootstrap enables default plugins before the request router applies its fixture settings.
    setTestConfiguration(<<<'PHP'
        $plugins = array_values(array_diff($plugins, ['consentmanager', 'licensemanager']));
        PHP);
    foreach ($rights_plugin_names as $plugin) {
        deactivate_plugin($plugin);
    }
    $configuration['query_cache_enabled'] = false;
    $rights_url = '/view/rights?ref=' . $resource;
    save_usergroup($group, ['permissions' => $edit_permissions . ',cm,lm']);
    $combinations = [
        [], ['consentmanager'], ['licensemanager'], ['resource_usage'],
        ['resource_usage', 'consentmanager', 'licensemanager'], ['consentmanager', 'licensemanager'],
    ];
    foreach ($combinations as $plugins) {
        $configuration['plugins'] = $plugins;
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
        $rights = $request($rights_url);
        $check(
            $rights['status'] === ($plugins === [] ? 404 : 200)
            && substr_count($rights['body'], 'data-segmented-panel') === count($plugins)
            && substr_count($rights['body'], 'role="tablist"') === (int) (count($plugins) > 1),
            'AJAX Rights plugin configuration failed: ' . implode(',', $plugins) . ' status=' . $rights['status']
            . ' panels=' . substr_count($rights['body'], 'data-segmented-panel')
            . ' login=' . (int) str_contains($rights['body'], 'name="password"')
            . ' error=' . (int) str_contains($rights['body'], 'Sorry, an error has occurred')
        );
    }
    $check(
        $request($rights_url . '&k=' . $metadata_share_key)['status'] === 403,
        'External share could read Rights plugin content'
    );
    $check(
        $request('/view/rights?ref=2147483647')['status'] === 404,
        'Missing Rights resource did not return 404'
    );
    save_usergroup($group, ['permissions' => 's,g,f*']);
    $readonly_rights = $request($rights_url);
    $check(
        $readonly_rights['status'] === 403
        && !str_contains($readonly_rights['body'], 'plugins/consentmanager/pages/edit.php')
        && !str_contains($readonly_rights['body'], 'plugins/licensemanager/pages/edit.php'),
        'Empty read-only Rights page was displayed or exposed editing controls'
    );
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $resource]);
    $check($request($rights_url)['status'] === 403, 'Restricted reader bypassed Rights plugin permissions');
    save_usergroup($group, ['permissions' => $edit_permissions]);
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_CONFIDENTIAL, 'i', $resource]);
    $check($request($rights_url)['status'] === 403, 'Confidential Rights resource was exposed');
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_FULL, 'i', $resource]);
    $rights_redirect = $request($rights_url . '&fullpage=true&search=rights%20context');
    $check(
        $rights_redirect['status'] === 302
        && str_contains(implode("\n", $rights_redirect['headers']), 'open_tab=rights'),
        'Full-page Rights request did not preserve its selected tab'
    );
    foreach (['consentmanager' => 'consents', 'licensemanager' => 'licenses'] as $plugin => $panel) {
        include_once $root . '/plugins/' . $plugin . '/include/file_functions.php';
        $table = $plugin === 'consentmanager' ? 'consent' : 'license';
        $field = $table === 'consent' ? 'name' : 'holder';
        $write_permissions = $table === 'consent' ? $edit_permissions . ',cm' : $edit_permissions;
        save_usergroup($group, ['permissions' => $write_permissions]);
        $edit_endpoint = '/plugins/' . $plugin . '/pages/edit.php';
        $unlink_endpoint = '/plugins/' . $plugin . '/pages/unlink.php';
        $return_context = ['search' => 'Rights & return', 'offset' => '12'];
        $new_url = $edit_endpoint . '?' . http_build_query(
            ['resource' => $resource, 'ref' => 'new'] + $return_context
        );
        $form = $request($new_url);
        $check($form['status'] === 200, 'Rights New form failed for ' . $plugin);
        $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $check(
            $xpath->query('//a[contains(@href, "tab=rights") and contains(@href, "rights_panel=' . $panel . '")]')
                ->length === 1,
            'Rights cancellation link lost its tab/segment'
        );
        $submission = [];
        foreach ($xpath->query('//form//input[@type="hidden"]') as $input) {
            $submission[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        $submission += [
            $field => 'Rights initial ' . $plugin . ' ' . generateRandomTestID(12),
            'resources' => (string) $resource,
            'outbound' => '1',
        ];
        $count = (int) ps_value('SELECT COUNT(*) AS value FROM ' . $table, [], 0);
        // Resource editors can create licences. Creating consents still needs separate permission.
        $denied_permissions = $table === 'consent' ? $edit_permissions : 's,g,f*';
        save_usergroup($group, ['permissions' => $denied_permissions]);
        $check(
            $request($new_url)['status'] === 403 && $request($edit_endpoint, $submission)['status'] === 403
            && (int) ps_value('SELECT COUNT(*) AS value FROM ' . $table, [], 0) === $count,
            'Unauthorised user could open or submit the creation form for ' . $plugin
        );
        save_usergroup($group, ['permissions' => $write_permissions]);
        if ($table === 'license') {
            $standalone = $submission;
            unset($standalone['resource']);
            $check(
                $request($edit_endpoint . '?ref=new')['status'] === 403
                && $request($edit_endpoint, $standalone)['status'] === 403
                && (int) ps_value('SELECT COUNT(*) AS value FROM license', [], 0) === $count,
                'Resource editor gained standalone licence management'
            );
        }
        $get_save = $request($edit_endpoint . '?' . http_build_query($submission));
        $check(
            $get_save['status'] === 405 && (int) ps_value('SELECT COUNT(*) value FROM ' . $table, [], 0) === $count,
            'Rights create accepted a mutating GET for ' . $plugin
        );
        foreach ([null, 'invalid'] as $invalid) {
            $bad = $submission;
            unset($bad[$identifier]);
            if ($invalid !== null) {
                $bad[$identifier] = $invalid;
            }
            $check(
                $request($edit_endpoint, $bad)['status'] === 400
                && (int) ps_value('SELECT COUNT(*) value FROM ' . $table, [], 0) === $count,
                'Rights create accepted invalid CSRF for ' . $plugin
            );
        }
        $saved_record = $request($edit_endpoint, $submission);
        $record = (int) ps_value(
            'SELECT ref AS value FROM ' . $table . ' WHERE ' . $field . ' = ?',
            ['s', $submission[$field]],
            0
        );
        $check($record > 0, 'Rights create did not save the test record for ' . $plugin);
        $rights_records[$table] = $record;
        $check(
            $saved_record['status'] === 302
            && (int) ps_value('SELECT COUNT(*) value FROM ' . $table, [], 0) === $count + 1
            && str_contains(implode("\n", $saved_record['headers']), 'rights_panel=' . $panel)
            && str_contains(implode("\n", $saved_record['headers']), 'search=Rights+%26+return'),
            'Rights save lost its record, selected segment or search context for ' . $plugin
        );
        $submission['ref'] = (string) $record;
        $submission[$field] = 'Rights updated ' . $plugin;
        $rights_file = $table === 'consent' ? get_consent_file_path($record) : get_license_file_path($record);
        $rights_files[] = $rights_file;
        file_put_contents($rights_file, 'Rights attachment fixture');
        ps_query('UPDATE ' . $table . ' SET file = ? WHERE ref = ?', ['s', 'fixture.txt', 'i', $record]);
        $submission['clear_file'] = 'true';
        $before = ps_query('SELECT * FROM ' . $table . ' WHERE ref = ?', ['i', $record]);
        $check(
            $request($edit_endpoint . '?' . http_build_query($submission))['status'] === 405
            && ps_query('SELECT * FROM ' . $table . ' WHERE ref = ?', ['i', $record]) === $before
            && file_get_contents($rights_file) === 'Rights attachment fixture',
            'Rights update accepted a mutating GET for ' . $plugin
        );
        $bad = $submission;
        $bad[$identifier] = 'invalid';
        $check(
            $request($edit_endpoint, $bad)['status'] === 400
            && ps_query('SELECT * FROM ' . $table . ' WHERE ref = ?', ['i', $record]) === $before
            && file_get_contents($rights_file) === 'Rights attachment fixture',
            'Rights update/clear-file accepted invalid CSRF for ' . $plugin
        );
        $check(
            $request($edit_endpoint, $submission)['status'] === 302,
            'Rights valid update failed for ' . $plugin
        );
        $check(
            ps_value('SELECT ' . $field . ' value FROM ' . $table . ' WHERE ref = ?', ['i', $record], '')
                === $submission[$field] && !is_file($rights_file),
            'Rights valid update did not persist for ' . $plugin
        );
        save_usergroup($group, ['permissions' => $edit_permissions]);
        $unlink_url = $unlink_endpoint . '?' . http_build_query(
            ['resource' => $resource, 'ref' => $record] + $return_context
        );
        $unlink_form = $request($unlink_url);
        $document->loadHTML($unlink_form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $unlink = [];
        foreach ($xpath->query('//form//input[@type="hidden"]') as $input) {
            $unlink[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        $mapping = 'resource_' . $table;
        $links_before = ps_query('SELECT * FROM ' . $mapping . ' WHERE ' . $table . ' = ?', ['i', $record]);
        $check(
            $unlink_form['status'] === 200 && count($links_before) === 1
            && (int) $links_before[0]['resource'] === $resource,
            'Resource editor could not open Unlink for the expected resource in ' . $plugin
        );
        $check(
            $request($unlink_endpoint . '?' . http_build_query($unlink))['status'] === 405
            && ps_query(
                'SELECT * FROM ' . $mapping . ' WHERE ' . $table . ' = ?',
                ['i', $record]
            ) === $links_before,
            'Rights unlink accepted a mutating GET'
        );
        $bad = $unlink;
        unset($bad[$identifier]);
        $check($request($unlink_endpoint, $bad)['status'] === 400, 'Rights unlink accepted missing CSRF');
        $bad[$identifier] = 'invalid';
        $check(
            $request($unlink_endpoint, $bad)['status'] === 400
            && ps_query(
                'SELECT * FROM ' . $mapping . ' WHERE ' . $table . ' = ?',
                ['i', $record]
            ) === $links_before,
            'Rights unlink accepted invalid CSRF'
        );
        $unlinked = $request($unlink_endpoint, $unlink);
        $check(
            $unlinked['status'] === 302
            && str_contains(implode("\n", $unlinked['headers']), 'rights_panel=' . $panel)
            && ps_query('SELECT * FROM ' . $mapping . ' WHERE ' . $table . ' = ?', ['i', $record]) === [],
            'Rights valid unlink failed or lost its selected segment'
        );
    }
    $configuration['plugins'] = [];
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $comment_resources = [$resource, $transform_resource];
    $comments_url = '/view/comments?ref=' . $resource;
    $comments_handler = '/comments?ref=' . $resource;
    $comments_page = $request($comments_url);
    $check(
        $comments_page['status'] === 200 && str_contains($comments_page['body'], 'id="comments_container"')
        && str_contains($comments_page['body'], 'data-comments-url='),
        'Comments overlay did not render the existing comment UI'
    );
    $document->loadHTML($comments_page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $comment_post = ['resource_ref' => (string) $resource, 'body' => 'HTTP comment <script>fixture</script>'];
    foreach ($xpath->query('//form[1]//input[@type="hidden"]') as $input) {
        $comment_post[$input->getAttribute('name')] = $input->getAttribute('value');
    }
    $snapshot_comments = static fn() => ps_query(
        'SELECT * FROM comment WHERE resource_ref IN (?, ?) ORDER BY ref',
        ['i', $resource, 'i', $transform_resource]
    );
    $before_comments = $snapshot_comments();
    $check(
        $request($comments_handler . '&' . http_build_query($comment_post))['status'] === 405
        && $snapshot_comments() === $before_comments,
        'Comment mutation accepted GET'
    );
    foreach ([null, 'invalid'] as $invalid) {
        $bad = $comment_post;
        unset($bad[$identifier]);
        if ($invalid !== null) {
            $bad[$identifier] = $invalid;
        }
        $check(
            $request($comments_handler, $bad)['status'] === 400 && $snapshot_comments() === $before_comments,
            'Comment mutation accepted missing/invalid CSRF'
        );
    }
    $created_comment = $request($comments_handler, $comment_post);
    $parent = (int) ps_value('SELECT MAX(ref) value FROM comment WHERE resource_ref = ?', ['i', $resource], 0);
    $check(
        $created_comment['status'] === 200 && $parent > 0
        && str_contains($created_comment['body'], '&lt;script&gt;fixture&lt;/script&gt;')
        && !str_contains($created_comment['body'], '<script>fixture</script>'),
        'Valid comment did not persist or was rendered as executable HTML'
    );
    $reply = $comment_post;
    $reply['body'] = 'HTTP comment reply';
    $reply['ref_parent'] = (string) $parent;
    $check($request($comments_handler, $reply)['status'] === 200, 'Valid comment reply failed');
    $child = (int) ps_value('SELECT ref value FROM comment WHERE ref_parent = ?', ['i', $parent], 0);
    ps_query(
        'INSERT INTO comment (resource_ref, user_ref, body) VALUES (?, ?, ?)',
        ['i', $transform_resource, 'i', $user, 's', 'Foreign comment fixture']
    );
    $foreign = (int) sql_insert_id();
    $before_comments = $snapshot_comments();
    $invalid_comments = [
        ['resource_ref' => (string) $transform_resource],
        ['ref_parent' => (string) $foreign],
        ['comment_to_hide' => (string) $foreign],
        ['comment_flag_ref' => (string) $foreign],
        ['collection_ref' => (string) $collection],
        ['ref_parent' => '1.5'],
        ['ref_parent' => ['invalid']],
        ['collection_ref' => ['invalid']],
        ['body' => '   '],
    ];
    foreach ($invalid_comments as $invalid) {
        $check(
            $request($comments_handler, array_replace($comment_post, $invalid))['status'] === 403
            && $snapshot_comments() === $before_comments,
            'Comment mutation accepted an invalid or foreign target'
        );
    }
    // RS_TEST_MODE makes send_mail() return before external delivery.
    $flag = ['resource_ref' => (string) $resource, 'comment_flag_ref' => (string) $parent,
        'comment_flag_reason' => 'HTTP flag fixture', $identifier => $token,
        'comment_flag_url' => $configuration['baseurl'] . '/pages/view.php?ref=' . $resource];
    $flagged = $request($comments_handler, $flag);
    $check(
        $flagged['status'] === 200
        && str_contains(implode("\n", $flagged['headers']), 'comment' . $parent . 'flagged')
        && $snapshot_comments() === $before_comments,
        'Valid flagging failed or changed comment records'
    );
    $moderation = [
        'resource_ref' => (string) $resource, 'comment_to_hide' => (string) $parent, $identifier => $token,
    ];
    $check(
        $request($comments_handler, $moderation)['status'] === 403 && $snapshot_comments() === $before_comments,
        'Comment moderation bypassed permission o'
    );
    save_usergroup($group, ['permissions' => $edit_permissions . ',o']);
    $check(
        $request($comments_handler, $moderation)['status'] === 200
        && (int) ps_value('SELECT hide value FROM comment WHERE ref = ?', ['i', $parent], 0) === 1,
        'Moderator could not hide a parent with a reply'
    );
    $moderation['comment_to_hide'] = (string) $child;
    $check(
        $request($comments_handler, $moderation)['status'] === 200
        && (int) ps_value('SELECT COUNT(*) value FROM comment WHERE resource_ref = ?', ['i', $resource], -1) === 0,
        'Moderator could not remove a reply and clean its hidden thread'
    );
    save_usergroup($group, ['permissions' => $edit_permissions]);
    foreach ([false, true] as $enabled) {
        $configuration['comments_resource_enable'] = $enabled;
        $configuration['external_share_view_as_internal'] = false;
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
        foreach ([$comments_url, $comments_handler] as $endpoint) {
            $check($request($endpoint)['status'] === ($enabled ? 200 : 403), 'Comment enablement was ignored');
            $check(
                $request($endpoint . '&k=' . $metadata_share_key)['status'] === 403,
                'External share exposed resource comments'
            );
        }
    }
    $configuration['external_share_view_as_internal'] = true;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $check(
        $request($comments_url . '&k=' . $metadata_share_key)['status'] === 200
        && $request($comments_handler . '&k=' . $metadata_share_key, $comment_post)['status'] === 200,
        'Authenticated internal-share access lost resource commenting'
    );
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_CONFIDENTIAL, 'i', $resource]);
    $check(
        $request($comments_url)['status'] === 403 && $request($comments_handler, $comment_post)['status'] === 403,
        'Confidential resource comments were exposed or changed'
    );
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_FULL, 'i', $resource]);
    $check(
        $request('/view/comments?ref=2147483647')['status'] === 404,
        'Missing comment resource did not return 404'
    );
    $check(
        $request('/view/comments?ref=1.5')['status'] === 404
        && $request('/comments?ref=1.5', $comment_post)['status'] === 404,
        'Comment resource identifiers were silently truncated'
    );
    $full_comments = $request($comments_url . '&fullpage=true');
    $check(
        $full_comments['status'] === 302
        && str_contains(implode("\n", $full_comments['headers']), 'open_comments=1'),
        'Full-page Comments link did not preserve its open state'
    );
    $log_url = '/view/log?' . http_build_query([
        'ref' => $resource,
        'filter_by_type' => LOG_CODE_DOWNLOADED,
        'filter_by_usageoption' => 1,
        'search' => 'navigation fixture',
        'restypes' => 1,
        'offset' => 99999,
    ]);
    $filtered = $request($log_url);
    $check(
        $filtered['status'] === 200 && str_contains($filtered['body'], 'Visible download'),
        'Download-only log permission exception failed'
    );
    $check(!str_contains($filtered['body'], 'Private log fixture')
        && !str_contains($filtered['body'], 'Other usage download'), 'Log filters disclosed other entries');
    $check(str_contains($filtered['body'], 'name="search" value="navigation fixture"')
        && str_contains($filtered['body'], 'name="filter_by_usageoption" value="1"')
        && str_contains($filtered['body'], '</h5>'), 'Log form lost context or heading is invalid');
    $fullpage = $request($log_url . '&fullpage=true');
    $location = implode("\n", $fullpage['headers']);
    $check(
        $fullpage['status'] === 302
            && str_contains($location, 'open_resource_filter_by_type=' . LOG_CODE_DOWNLOADED)
            && str_contains($location, 'open_resource_filter_by_usageoption=1'),
        'Full-page log redirect lost filters'
    );
    for ($entry = 0; $entry < 3; $entry++) {
        resource_log($resource, LOG_CODE_DOWNLOADED, '', 'Paging fixture ' . $entry, '', '', 1);
    }
    foreach ([['date', 'user'], ['action']] as $selected_columns) {
        $selected = $request($log_url . '&offset=0&' . http_build_query(['log_columns' => $selected_columns]));
        $check($selected['status'] === 200, 'Selected-column log request failed');
        $document = new DOMDocument();
        $document->loadHTML($selected['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $next = $xpath->query('//a[@class="nextPageLink"]')->item(0);
        $check($next !== null, 'Selected-column log has no next-page link');
        $query = parse_url($next->getAttribute('href'), PHP_URL_QUERY);
        parse_str($query, $next_params);
        $check(
            ($next_params['log_columns'] ?? []) === $selected_columns,
            'Log pager lost selected columns'
        );
        $check(
            ($next_params['filter_by_type'] ?? '') === LOG_CODE_DOWNLOADED
                && ($next_params['search'] ?? '') === 'navigation fixture',
            'Selected-column pager lost filters or navigation context'
        );
        $next_page = $request('/view/log?' . $query);
        $check($next_page['status'] === 200, 'Selected-column next-page request failed');
        $document->loadHTML($next_page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $headers = $xpath->query('//table[contains(@class,"ListviewStyle")]//th');
        $check($headers->length === count($selected_columns), 'Next page changed the number of columns');
        foreach ($selected_columns as $index => $column) {
            $check(
                trim($headers->item($index)->textContent) === $GLOBALS['lang'][$column],
                'Next page changed a selected column'
            );
        }
    }
    $check(
        $request('/view/log?ref=' . $resource)['status'] === 403,
        'User without log permission accessed unfiltered logs'
    );
    $log_tab_url = '/view-resource?ref=' . $resource . '&tab=log';
    $hidden_log = $request($log_tab_url);
    $check(
        $hidden_log['status'] === 200
        && !str_contains($hidden_log['body'], 'id="log"')
        && str_contains($hidden_log['body'], 'data-resource-tab="info"'),
        'The unfiltered Log tab was shown to a user whose log request is denied'
    );
    $download_tab_url = $log_tab_url . '&filter_by_type=' . LOG_CODE_DOWNLOADED;
    $download_log = $request($download_tab_url);
    $check(
        $download_log['status'] === 200
        && str_contains($download_log['body'], 'id="log"')
        && str_contains($download_log['body'], 'data-resource-tab="log"'),
        'The authenticated download-only Log tab was hidden'
    );
    save_usergroup($group, ['permissions' => $edit_permissions . ',v']);
    $privileged_log = $request($log_tab_url);
    $shared_log = $request($download_tab_url . '&k=' . $metadata_share_key, null, '');
    save_usergroup($group, ['permissions' => $edit_permissions]);
    $check(
        $privileged_log['status'] === 200
        && str_contains($privileged_log['body'], 'id="log"')
        && str_contains($privileged_log['body'], 'data-resource-tab="log"'),
        'The Log tab was hidden from a user with log permission'
    );
    $check(
        $shared_log['status'] === 200
        && !str_contains($shared_log['body'], 'id="log"')
        && str_contains($shared_log['body'], 'data-resource-tab="info"'),
        'An unauthenticated external share was offered the Log tab'
    );
    file_put_contents($metadata_fixture_directory . '/hooks/all.php', <<<'PHP'
        <?php
        function HookMetadata_hooks_fixtureAllResource_view_tab_access_checks(array &$checks): void
        {
            foreach ($GLOBALS['test_restricted_tabs'] as $tab) {
                $checks[$tab][] = static fn(array $resource): bool =>
                    (int) $resource['ref'] !== $GLOBALS['test_tab_resource'] || checkperm('v');
                $checks[$tab][] = static fn(array $resource): bool => true;
            }
        }
        PHP);
    $write_tab_rules = static function (array $tabs) use ($directory, $configuration, $resource): void {
        $config = $configuration + ['test_restricted_tabs' => $tabs, 'test_tab_resource' => (int) $resource];
        if ($tabs !== []) {
            $config['plugins'][] = 'metadata_hooks_fixture';
        }
        file_put_contents($directory . '/config.php', '<?php return ' . var_export($config, true) . ';');
    };
    $files_tab_url = '/view-resource?ref=' . $resource . '&tab=files';
    $write_tab_rules(['files']);
    $restricted_files = $request($files_tab_url);
    $check(
        $request('/view/files?ref=' . $resource . '&k=' . $metadata_share_key, null, '')['status'] === 403,
        'An external share bypassed the registered Files access check'
    );
    $check(
        $request('/view/files?ref=' . $resource)['status'] === 403
        && $restricted_files['status'] === 200 && !str_contains($restricted_files['body'], 'id="files"')
        && str_contains($restricted_files['body'], 'data-resource-tab="info"'),
        'The registered Files access check must protect the tab and direct page'
    );
    save_usergroup($group, ['permissions' => $edit_permissions . ',v']);
    $allowed_files = $request($files_tab_url);
    $check(
        $request('/view/files?ref=' . $resource)['status'] === 200
        && str_contains($allowed_files['body'], 'id="files"')
        && str_contains($allowed_files['body'], 'data-resource-tab="files"'),
        'The same Files tab and page must remain available to an authorised viewer'
    );
    save_usergroup($group, ['permissions' => $edit_permissions]);
    $write_tab_rules(['files', 'info']);
    $fallback = $request($files_tab_url . '&content_page=alternative_files');
    $check(
        str_contains($fallback['body'], 'data-resource-tab="workflow"')
        && !str_contains($fallback['body'], 'data-resource-initial-content-url'),
        'Workflow should be the first visible tab when Info and Files are hidden'
    );
    $write_tab_rules(['files', 'info', 'workflow']);
    $fallback = $request($files_tab_url . '&content_page=alternative_files');
    $check(
        !str_contains($fallback['body'], 'id="info"') && str_contains($fallback['body'], 'data-resource-tab="relations"')
        && !str_contains($fallback['body'], 'data-resource-initial-content-url'),
        'The fallback must open the first visible tab without loading the hidden tab subpage'
    );
    $check(!str_contains($fallback['body'], 'data-resource-workflow-open'), 'Hidden Workflow shortcut was shown');
    $write_tab_rules(['info', 'files', 'workflow', 'relations', 'log', 'rights']);
    $check(str_contains($request($files_tab_url)['body'], 'data-resource-tab=""'), 'Selected an inaccessible tab');
    $write_tab_rules([]);
    $check($request('/view/files?ref=' . $resource)['status'] === 200, 'Disabled access plugin still blocked Files');
    $missing = $request('/view/info?ref=2147483647');
    $check(
        $missing['status'] === 404
            && str_contains($missing['body'], escape($GLOBALS['lang']['resourcenotfound'])),
        'Missing info resource did not return the translated 404'
    );
    $copy_url = '/view/alternative_files?ref=' . $resource . '&copyalternative=' . $alternative;
    $copy_count = count(get_alternative_files($resource));
    $manager_url = '/view/alternative_files?ref=' . $resource;
    $alternative_edit_url = '/view/alternative_file?resource=' . $resource . '&ref=' . $alternative;
    $alternative_before = get_alternative_file($resource, $alternative);
    foreach ([$resource . '.5', '-1', '2147483647'] as $invalid_resource) {
        $check(
            $request('/view/alternative_file?resource=' . $invalid_resource
                . '&ref=' . $alternative)['status'] === 404,
            'Alternative editor accepted an invalid resource reference'
        );
    }
    foreach ([$alternative . '.5', '-1', '2147483647'] as $invalid_alternative) {
        $check(
            $request('/view/alternative_file?resource=' . $resource
                . '&ref=' . $invalid_alternative)['status'] === 404,
            'Alternative editor accepted an invalid alternative reference'
        );
    }
    $check(
        $request('/view/alternative_file?resource=' . $transform_resource
            . '&ref=' . $alternative)['status'] === 404,
        'Alternative editor accepted another resource\'s alternative'
    );
    $check(
        $request($alternative_edit_url, ['tweak' => 'unknown', $identifier => $token])['status'] === 400
        && get_alternative_file($resource, $alternative) === $alternative_before
        && file_get_contents($alternative_path) === $bytes,
        'Alternative editor accepted an unknown preview action or changed the original'
    );
    $alternative_post = ['name' => 'Updated alternative <name>', 'description' => 'Updated description'];
    $check(
        $request($alternative_edit_url . '&' . http_build_query($alternative_post))['status'] === 405,
        'Alternative editor accepted a state-changing GET'
    );
    foreach ([[], [$identifier => 'invalid']] as $invalid) {
        $check(
            $request($alternative_edit_url, $alternative_post + $invalid)['status'] === 400
            && get_alternative_file($resource, $alternative) === $alternative_before,
            'Alternative editor accepted invalid CSRF or changed metadata on rejection'
        );
    }
    $alternative_saved = $request(
        $alternative_edit_url . '&search=alternative+context',
        $alternative_post + [$identifier => $token]
    );
    $alternative_redirect = json_decode($alternative_saved['body'], true)['redirecturl'] ?? '';
    $check(
        $alternative_saved['status'] === 200
        && get_alternative_file($resource, $alternative)['name'] === $alternative_post['name']
        && str_contains($alternative_redirect, 'view/alternative_files.php')
        && str_contains($alternative_redirect, 'search=alternative+context')
        && file_get_contents($alternative_path) === $bytes,
        'Alternative edit lost metadata/navigation context or changed original bytes'
    );
    $check(
        str_contains($request($alternative_edit_url)['body'], 'Updated alternative &lt;name&gt;'),
        'Alternative editor did not escape its saved name'
    );
    save_alternative_file($resource, $alternative, $alternative_before);
    $preview_post = ['tweak' => 'rotateclock', $identifier => $token];
    $check(
        $request($alternative_edit_url, $preview_post)['status'] === 500,
        'Missing alternative preview was reported as successfully adjusted'
    );
    $alternative_job = job_queue_add(
        'create_previews',
        ['resource' => $resource, 'alternative' => $alternative],
        $user + 1000
    );
    $check(is_int($alternative_job) && $alternative_job > 0, 'Alternative preview job fixture failed');
    try {
        $check(
            $request($alternative_edit_url, $preview_post)['status'] === 409,
            'Alternative editor ignored another user\'s pending preview job'
        );
    } finally {
        ps_query('DELETE FROM job_queue WHERE ref = ?', ['i', $alternative_job]);
    }
    $alternative_preview = get_resource_path($resource, true, 'scr', true, 'jpg', true, 1, false, '', $alternative);
    $image = imagecreatetruecolor(2, 3);
    imagejpeg($image, $alternative_preview);
    imagedestroy($image);
    $adjusted = $request($alternative_edit_url, $preview_post);
    $dimensions = getimagesize($alternative_preview);
    $check(
        $adjusted['status'] === 200 && $dimensions[0] === 3 && $dimensions[1] === 2
        && file_get_contents($alternative_path) === $bytes,
        'Alternative rotation did not adjust its preview or changed original bytes'
    );
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_CONFIDENTIAL, 'i', $resource]);
    $check($request($alternative_edit_url)['status'] === 403, 'Alternative editor exposed a confidential resource');
    $check(
        $request($alternative_upload_url)['status'] === 403,
        'Alternative uploader exposed a confidential resource'
    );
    ps_query('UPDATE resource SET access = 0 WHERE ref = ?', ['i', $resource]);
    foreach (['-1', $resource . '.5', '2147483647'] as $invalid_ref) {
        $check(
            $request('/view/alternative_files?ref=' . $invalid_ref)['status'] === 404,
            'Alternative manager accepted an invalid resource reference'
        );
    }
    foreach ([$alternative . '.5', [$alternative], -1] as $invalid_source) {
        $check(
            $request($manager_url, ['copyalternative' => $invalid_source, $identifier => $token])['status'] === 404
            && count(get_alternative_files($resource)) === $copy_count,
            'Alternative manager did not reject an invalid source reference'
        );
    }
    $check(
        $request(
            '/view/alternative_files?ref=' . $transform_resource,
            ['copyalternative' => $alternative, $identifier => $token]
        )['status'] === 404,
        'Alternative manager copied another resource\'s alternative'
    );
    ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $user + 1000, 'i', $resource]);
    $check(
        $request($manager_url)['status'] === 403
        && $request($copy_url, [$identifier => $token])['status'] === 403
        && $request($alternative_edit_url)['status'] === 403
        && $request($alternative_upload_url)['status'] === 403,
        'Alternative manager ignored another user\'s lock'
    );
    ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $resource]);
    $manager_threshold = $configuration['fstemplate_alt_threshold'] ?? 0;
    $configuration['fstemplate_alt_threshold'] = $resource + 1;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $readonly_manager = $request($manager_url);
    $check(
        $readonly_manager['status'] === 200
        && !str_contains($readonly_manager['body'], 'data-alternative-copy=')
        && $request($copy_url, [$identifier => $token])['status'] === 403
        && $request($alternative_edit_url)['status'] === 403
        && $request($alternative_upload_url)['status'] === 403
        && count(get_alternative_files($resource)) === $copy_count,
        'Read-only alternative manager allowed file mutation'
    );
    $configuration['fstemplate_alt_threshold'] = $manager_threshold;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    save_usergroup($group, ['permissions' => 's,g,f*']);
    $check($request($manager_url)['status'] === 403, 'Alternative manager admitted a denied user');
    foreach (['s,g,A', $edit_permissions . ',A'] as $permissions) {
        save_usergroup($group, ['permissions' => $permissions]);
        $check(
            $request($manager_url)['status'] === 403
            && $request($copy_url, [$identifier => $token])['status'] === 403
            && $request($alternative_edit_url)['status'] === 403
            && $request($alternative_upload_url)['status'] === 403
            && count(get_alternative_files($resource)) === $copy_count,
            'Permission A must prevent alternative management, including for editors'
        );
    }
    save_usergroup($group, ['permissions' => $edit_permissions]);
    $manager = $request($manager_url);
    $check(
        $manager['status'] === 200
        && str_contains($manager['body'], 'pages/view/alternative_file.php')
        && str_contains($manager['body'], 'pages/view/alternative_upload.php')
        && str_contains($manager['body'], 'data-alternative-copy=')
        && str_contains($manager['body'], 'data-alternative-delete=')
        && $request($alternative_edit_url)['status'] === 200,
        'Permitted editor lost alternative management controls or edit access'
    );
    save_usergroup($group, ['permissions' => 's,g,e0,f*']);
    $without_upload = $request($manager_url);
    $check(
        $without_upload['status'] === 200
        && !str_contains($without_upload['body'], 'pages/view/alternative_upload.php')
        && $request($alternative_upload_url)['status'] === 403,
        'Manager or uploader ignored missing upload permission'
    );
    save_usergroup($group, ['permissions' => 's,g,c,f*']);
    $check($request($alternative_upload_url)['status'] === 403, 'Alternative uploader ignored edit permission');
    save_usergroup($group, ['permissions' => $edit_permissions]);
    $external_view_as_internal = $configuration['external_share_view_as_internal'] ?? true;
    $configuration['external_share_view_as_internal'] = false;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $check(
        $request($manager_url . '&k=' . $metadata_share_key)['status'] === 403
        && $request($alternative_upload_url . '&k=' . $metadata_share_key)['status'] === 403,
        'External share exposed alternative management'
    );
    $configuration['external_share_view_as_internal'] = true;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $check(
        $request($manager_url . '&k=' . $metadata_share_key)['status'] === 200
        && $request($alternative_upload_url . '&k=' . $metadata_share_key)['status'] === 200,
        'Alternative manager denied an authenticated internal share'
    );
    $configuration['external_share_view_as_internal'] = $external_view_as_internal;
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    $check(
        $request($copy_url)['status'] === 405 && count(get_alternative_files($resource)) === $copy_count,
        'Alternative copy accepted GET'
    );
    foreach ([[], [$identifier => 'invalid']] as $invalid) {
        $copy_response = $request($copy_url, $invalid + ['ajax' => 'true']);
        $check(
            $copy_response['status'] === 400 && count(get_alternative_files($resource)) === $copy_count,
            'Alternative copy accepted an invalid CSRF token'
        );
    }
    $copy_response = $request($copy_url, [$identifier => $token]);
    $check(
        $copy_response['status'] === 200 && count(get_alternative_files($resource)) === $copy_count + 1,
        'Valid alternative copy failed'
    );
    if (getenv('RS_ALTERNATIVE_MANAGER_BROWSER_FIXTURE') === '1') {
        $fixture = file_get_contents(testFixture('resource_alternative_manager.html', 'ResourceView'));
        $fixture = str_replace('__RS_ROOT__', 'file://' . $root, $fixture);
        $fixture = str_replace('__MANAGER_HTML__', encode_js_value($copy_response['body']), $fixture);
        file_put_contents(sys_get_temp_dir() . '/rs-alternative-manager-browser.html', $fixture);
    }
    $snapshot = static fn () => ps_query('SELECT * FROM collection_resource WHERE collection = ?', ['i', $collection]);
    $before = $snapshot();
    $query = '/clear?action=clear_selection_collection_resources&collection=' . $collection;
    $get_response = $request($query);
    $check($get_response['status'] === 405 && $snapshot() === $before && file_get_contents($path) === $bytes, 'State-changing GET was not rejected without side effects: ' . json_encode($get_response));
    foreach ([[], [$identifier => 'tampered'], [$identifier => generateCSRFToken('wrong_session', 'clear')]] as $invalid) {
        $response = $request($query, $invalid + ['ajax' => 'true']);
        $check($response['status'] === 400 && $snapshot() === $before && file_get_contents($path) === $bytes, 'Invalid CSRF POST was not rejected without side effects');
    }
    $response = $request($query, [$identifier => $token]);
    $check($response['status'] === 200 && $snapshot() === [], 'Valid CSRF mutation did not persist: ' . $response['body']);
    $download = $request('/download?ref=' . $resource . '&ext=txt');
    $check($download['status'] === 200 && $download['body'] === $bytes, 'Download bytes incorrect: ' . $download['body']);
    $headers = implode("\n", $download['headers']);
    $check(stripos($headers, 'Content-Disposition: attachment;') !== false && str_contains($headers, 'filename="' . $resource . '.txt"')
        && stripos($headers, 'Content-Type: text/plain') !== false, 'Download filename/type headers incorrect: ' . $headers);
    ps_query('UPDATE resource SET access = 2 WHERE ref = ?', ['i', $resource]);
    $denied = $request('/download?ref=' . $resource . '&ext=txt');
    $check($denied['body'] !== $bytes && !str_contains((string) $denied['body'], $bytes), 'Denied download disclosed file bytes');
    $tampered = $request('/identity', null, 'user=invalid_session');
    $check(($data = json_decode($tampered['body'], true)) === null || ($data['ref'] ?? 0) != $user, 'Tampered session authenticated');
    ps_query('UPDATE user SET last_active = NOW() - INTERVAL 1 DAY WHERE ref = ?', ['i', $user]);
    $expired = $request('/identity');
    $check(ps_value(
        'SELECT COUNT(*) AS value FROM user WHERE ref = ? AND session IS NULL AND csrf_token IS NULL AND logged_in = 0',
        ['i', $user],
        0
    ) === 1, 'Expired session not revoked');
    $check((json_decode($expired['body'], true)['ref'] ?? 0) != $user, 'Expired session returned identity');
});

it('explains disabled maps and keeps ordinary searches usable', function () use (&$cleanup): void {
    $fixtures = new IntegrationFixtures();
    $cleanup = $fixtures->cleanUp(...);
    $ref = $fixtures->resource(1, 0);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'disable_geocoding' => true,
        'default_display' => 'thumbs',
        'language' => 'fr',
    ]);
    $headers = $server->signInFixtureUser($fixtures->user('nomap' . generateRandomTestID(12), 3));
    $search = "/pages/search.php?search=%21resource$ref";
    $editor = $server->request("/pages/geo_edit.php?ref=$ref", headers: $headers);
    $overlay = $server->request("/pages/view/geo_edit.php?ref=$ref", headers: [...$headers, 'X-Modal-Request: 1']);
    $map = $server->request($search . '&display=map', headers: $headers);
    foreach ([$editor, $overlay, $map] as $response) {
        expect($response['status'])->toBe(403)
            ->and(trim($response['body']))->toBe('Cartes désactivées.');
    }

    $display = $map['cookies']['display'];
    expect($display)->toBe('thumbs');
    $results = $server->request($search, headers: array_map(
        static fn (string $header): string => str_starts_with($header, 'Cookie:')
            ? "$header; display=$display"
            : $header,
        $headers
    ));
    expect($results['status'])->toBe(200)
        ->and($results['body'])->toContain('id="ResourceShell' . $ref . '"');
});
