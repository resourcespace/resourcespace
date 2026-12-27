<?php

use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\editable_source;

/**
 * Return total successful image edits for the past 30 days.
 *
 * @return  array   Array of data for processing in get_system_status().
 */
function HookOpenai_image_editAllExtra_checks() : array
    {
    $message['openai_image_edit'] = [
        'status' => 'OK',
        'info' => daily_stat_past_month_by_activity('OpenAI Image Edit')
        ];
    return $message;
    }

/**
 * Register Edit with AI in the Edit Image toolbar when the current user can use the source image.
 *
 * @param array $tools Toolbar definitions to append to, passed by reference.
 * @param array $resource Current resource record used to check file type and access.
 * @param array $params Resource and navigation parameters for the editor link, including any share key.
 * @param string|null $mime Detected MIME type of the original file, or null to check it in editable_source().
 * @return void
 */
function HookOpenai_image_editAllImage_edit_tools(
    array &$tools,
    array $resource,
    array $params,
    ?string $mime = null
): void {
    require_once __DIR__ . '/../include/openai_image_edit_functions.php';
    if (editable_source($resource, (string) ($params['k'] ?? ''), $mime) !== null) {
        $tools[] = [
            'name' => $GLOBALS['lang']['openai_image_edit__edit_with_ai'],
            'icon' => 'icon-wand-sparkles',
            'page' => generateURL($GLOBALS['baseurl_short'] . 'plugins/openai_image_edit/pages/edit.php', $params),
        ];
    }
}

/** @return array ResourceBot guides resolved against controls available to the current user. */
function HookOpenai_image_editAllResourcebot_sequences(): array
{
    if (!in_array('openai_gpt', $GLOBALS['plugins'], true) || $GLOBALS['system_read_only']) {
        return [];
    }
    return [
        'edit_with_ai' => [
            'start' => 'image_tools',
            'label' => 'openai_image_edit__edit_with_ai',
            'finish' => 'openai_image_edit__introtext',
        ],
    ];
}
