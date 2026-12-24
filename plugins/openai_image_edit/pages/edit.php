<?php

use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\can_save_alternative;
use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\can_save_new;
use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\editable_source;
use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\prepare_edit_images;

include __DIR__ . '/../../../include/boot.php';
include __DIR__ . '/../../../include/authenticate.php';
require_once __DIR__ . '/../include/openai_image_edit_functions.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = get_resource_view_resource($ref);
if (editable_source($resource, $k) === null) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$curlprogress = static function ($resource, $download_size, $downloaded, $upload_size, $uploaded) {
    // Estimate progress from the PNG upload while allowing time for image generation.
    global $lang;
    if ($uploaded > 0) {
        $percent = floor(($uploaded / $upload_size) * 100);
        // It lags behind a lot, after experimentation, this gives a more reasonable estimate of completion time.
        $percent *= 7;
        $percent += 10;
        if ($percent >= 100) {
            set_processing_message($lang["openai_image_edit__completing"]);
        } else {
            set_processing_message($lang["openai_image_edit__sending"] . " (" . $percent . "%)");
        }
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    enforcePostRequest(true);
    $prompt = trim(getval('prompt', ''));
    $images = $prompt !== '' ? prepare_edit_images(getval('mask', '')) : false;
    if ($images === false) {
        http_response_code(400);
        header('Content-Type: application/json');
        exit(json_encode(['error' => ['message' => $lang['openai_image_edit_error_invalid_image_data']]]));
    }

    set_processing_message($lang['openai_image_edit__preparing_images']);
    // Prepare the OpenAI API request using multipart/form-data
    $url = 'https://api.openai.com/v1/images/edits';
    $model = "gpt-image-2";
    $content_type = "multipart/form-data";

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 20);
    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
    curl_setopt($ch, CURLOPT_HEADER, false);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, $curlprogress);
    curl_setopt($ch, CURLOPT_NOPROGRESS, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $openai_gpt_api_key"
    ]);

    $data = $images + ['model' => $model, 'n' => 1, 'size' => 'auto', 'prompt' => $prompt];

    // Attach the form data
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);

    // Execute the request and get the response
    $response = curl_exec($ch);

    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($response === false) {
        error_log("OpenAI curl error: " . curl_error($ch));
        echo "OpenAI curl error: " . curl_error($ch);
        exit;
    }

    if ($httpcode < 200 || $httpcode >= 300) {
        error_log("OpenAI HTTP $httpcode response: " . $response);
        echo $response;
        exit;
    }

    // Check for errors in the cURL request
    if (curl_errno($ch)) {
        echo 'Error:' . curl_error($ch);
    } else {
        $json = json_decode($response, true);

        if (isset($json["data"][0]["b64_json"])) {
            daily_stat("OpenAI Image Edit", $userref, 1);
            header('Content-Type: application/json');
            echo json_encode(["image_base64" => $json["data"][0]["b64_json"]]);
        } elseif (isset($json["data"][0]["url"])) {
            daily_stat("OpenAI Image Edit", $userref, 1);
            header('Content-Type: application/json');
            echo json_encode(["image_base64" => base64_encode(file_get_contents($json["data"][0]["url"]))]);
        } else {
            header('Content-Type: application/json');
            echo $response;
        }
    }

    unset($ch);
    exit();
}

// Check Save New with the destination settings used by save_new.php.
$target_type = 1;
try {
    resource_type_config_override($target_type);
    $show_save_new = can_save_new($ref, $target_type, get_default_archive_state());
} finally {
    resource_type_config_override($resource['resource_type']);
}

$panel = getval('resource_image_panel', '') === 'edit';
$params = resource_view_context();
unset($params['go']);
$params['ref'] = $ref;
$plugin_url = $baseurl_short . 'plugins/openai_image_edit/';
$config = [
    'submit' => generateURL($plugin_url . 'pages/edit.php', $params),
    'alternative' => generateURL($plugin_url . 'pages/save_alternative.php', $params),
    'new' => generateURL($plugin_url . 'pages/save_new.php', $params),
    'view' => generateURL($baseurl_short . 'pages/view.php', $params),
    'csrf' => json_decode(generate_csrf_js_object('openai_image_edit'), true),
    'loading' => $lang['openai_image_edit__preparing_image_for_editing'],
    'generating' => $lang['openai_image_edit__completing'],
    'error' => $lang['openai_image_edit_error_invalid_image'],
];
if (!$panel) {
    include __DIR__ . '/../../../include/header.php';
}
?>
<div class="<?php echo $panel ? 'resource-ai-editor' : 'BasicsBox standalone-ai-editor'; ?>"
    data-openai-editor="<?php echo escape(json_encode($config)); ?>">
    <?php if (!$panel) {
        renderBreadcrumbs([
            ['title' => $lang['backtoview'], 'href' => $config['view']],
            ['title' => $lang['openai_image_edit__edit_with_ai'], 'help' => 'plugins/openai_image_edit'],
        ]);
    } ?>
    <div class="ai-editor-preview"<?php echo $panel ? ' data-resource-image-preview' : ''; ?>>
        <div class="ai-editor-canvases">
            <canvas data-mask></canvas>
            <canvas data-brush aria-hidden="true"></canvas>
        </div>
    </div>
    <div class="ai-editor-controls">
        <div>
            <label for="ai-editor-mode"><?php echo escape($lang['openai_image_edit__mode']); ?></label>
            <select id="ai-editor-mode">
                <option><?php echo escape($lang['openai_image_edit__mode_edit']); ?></option>
            </select>
        </div>
        <div>
            <label for="ai-editor-brush"><?php echo escape($lang['openai_image_edit__pensize']); ?></label>
            <input id="ai-editor-brush" data-pen type="range" min="10" max="200" value="75">
        </div>
        <div>
            <label for="ai-editor-prompt"><?php echo escape($lang['openai_image_edit__prompt']); ?></label>
            <textarea id="ai-editor-prompt" data-prompt required rows="5"><?php
                echo escape($lang['openai_image_edit__default_prompt']);
            ?></textarea>
        </div>
        <div class="ai-editor-buttons">
            <button type="button" class="resource-content-button" data-generate disabled><?php
                echo escape($lang['openai_image_edit__generate']);
            ?></button>
            <button type="button" data-reset hidden><?php echo escape($lang['openai_image_edit__reset']); ?></button>
        </div>
        <div data-export-options hidden>
            <label for="ai-editor-format"><?php echo escape($lang['openai_image_edit__exportoptions']); ?></label>
            <select data-format id="ai-editor-format">
                <option value="image/jpeg">JPEG</option>
                <option value="image/png">PNG</option>
                <option value="image/webp">WebP</option>
            </select>
            <select data-action aria-label="<?php echo escape($lang['action']); ?>">
                <option value="download"><?php echo escape($lang['openai_image_edit__download']); ?></option>
                <?php if (can_save_alternative($ref)) { ?>
                    <option value="alternative"><?php echo escape($lang['openai_image_edit__alternative']); ?></option>
                <?php } ?>
                <?php if ($show_save_new) { ?>
                    <option value="new"><?php echo escape($lang['openai_image_edit__new']); ?></option>
                <?php } ?>
            </select>
            <button type="button" data-export><?php echo escape($lang['openai_image_edit__export']); ?></button>
        </div>
        <div role="status" aria-live="polite"></div>
        <img hidden data-source alt="" src="<?php
            echo escape(generateURL($plugin_url . 'pages/get_png.php', $params));
        ?>">
    </div>
</div>
<script src="<?php echo escape(generateURL($plugin_url . 'js/edit.js', ['v' => $css_reload_key])); ?>"></script>
<?php
if (!$panel) {
    include __DIR__ . '/../../../include/footer.php';
}
