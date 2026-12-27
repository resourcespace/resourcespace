<?php

/**
 * Add PDF splitting when the user can create an alternative or a new resource.
 *
 * @param array $tools Toolbar definitions, updated in place.
 * @param array $data Resource data for type and access checks.
 * @param array $params Resource and navigation context.
 * @param string $mime Detected original-file MIME type, if available.
 * @return void
 */
function HookPdf_splitAllImage_edit_tools(array &$tools, array $data, array $params, string $mime): void
{
    global $lang;

    require_once __DIR__ . '/../include/pdf_split_functions.php';
    $url = pdf_split_tool_url($data, $params, $mime);
    if ($url === null) {
        return;
    }

    $tools[] = [
        'icon' => 'icon-file-text',
        'name' => $lang['splitpdf'],
        'mode' => 'frame',
        'page' => $url,
    ];
}

/** @return array ResourceBot guides resolved against controls available to the current user. */
function HookPdf_splitAllResourcebot_sequences(): array
{
    return [
        'split_pdf' => [
            'start' => 'image_tools',
            'label' => 'splitpdf',
            'finish' => 'splitpdf_pleaseselectrange',
        ],
    ];
}
