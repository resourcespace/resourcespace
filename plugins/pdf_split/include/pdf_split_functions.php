<?php

/**
 * Check which outputs the current user may create from the original file.
 *
 * @param array $resource Source resource with its type configuration applied.
 * @param string $key Share key from the resource view, or an empty string.
 * @return array{bool, bool} Permission to add an alternative and to create a resource, respectively.
 */
function pdf_split_permissions(array $resource, string $key): array
{
    global $plugins, $userref;

    $ref = (int) $resource['ref'];
    if (
        !in_array('pdf_split', $plugins, true)
        || ($key !== '' && !internal_share_access())
        || (!empty($resource['lock_user']) && (int) $resource['lock_user'] !== (int) $userref)
        || resource_file_readonly($ref)
        || !resource_original_processing_allowed($ref)
    ) {
        return [false, false];
    }

    return [resource_alternative_write_allowed($ref), can_copy_resource($ref)];
}

/**
 * Build the Split PDF link when the original and at least one output are available.
 *
 * @param array $resource Source resource with its type configuration applied.
 * @param array $params Resource view navigation parameters.
 * @param string|null $mime Original MIME type from the toolbar, or null to detect it.
 * @return string|null Link to the split form, or null to omit the action.
 */
function pdf_split_tool_url(array $resource, array $params = [], ?string $mime = null): ?string
{
    global $baseurl_short, $k;

    if (strtolower((string) $resource['file_extension']) !== 'pdf') {
        return null;
    }

    $key = (string) ($params['k'] ?? $k ?? '');
    [$can_add, $can_copy] = pdf_split_permissions($resource, $key);
    if (!$can_add && !$can_copy) {
        return null;
    }

    $mime ??= resource_image_toolbar_mime($resource);
    if (!image_toolbar_matches_file_type($resource, $mime, ['pdf'], ['application/pdf'])) {
        return null;
    }
    // An empty MIME type can mean either an unknown type or a missing original.
    if ($mime === '') {
        $file = get_resource_path($resource['ref'], true, '', false, $resource['file_extension']);
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }
    }

    if ($key !== '') {
        $params['k'] = $key;
    }
    return generateURL($baseurl_short . 'plugins/pdf_split/pages/pdf_split.php', $params, ['ref' => $resource['ref']]);
}
