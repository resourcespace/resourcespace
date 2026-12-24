<?php

/**
 * Replace, suppress or prefix selected fixture fields using the legacy view hook.
 *
 * @param array $field Metadata field being rendered.
 * @param array $resource Resource owning the field.
 * @return bool Whether this hook replaces the default field output.
 */
function HookMetadata_hooks_fixtureViewRenderfield(array $field, array $resource): bool
{
    global $metadata_hooks_fixture;

    $metadata_hooks_fixture['rendered'][] = (int) $field['ref'];
    if ($GLOBALS['pagename'] !== 'view' || (int) $GLOBALS['resource']['ref'] !== (int) $resource['ref']) {
        throw new RuntimeException('Incorrect metadata hook context');
    }
    if (!empty($metadata_hooks_fixture['throw'])) {
        $GLOBALS['resource'] = false;
        echo 'Partial metadata hook output';
        throw new RuntimeException('Metadata hook fixture failure');
    }
    if ($field['ref'] == ($metadata_hooks_fixture['replace'] ?? 0)) {
        echo '<span id="metadata-hook-replacement">View hook replacement</span>';
        return true;
    }
    if ($field['ref'] == ($metadata_hooks_fixture['suppress'] ?? 0)) {
        return true;
    }
    if ($field['ref'] == ($metadata_hooks_fixture['prefix'] ?? 0)) {
        echo '<span id="metadata-hook-prefix">View hook prefix</span>';
    }
    return false;
}

/**
 * Modify a field's display template through the shared renderer's implicit hook.
 *
 * @param array $field Field configuration and value.
 * @return array Modified field configuration.
 */
function HookMetadata_hooks_fixtureViewBeforeviewdisplayfielddata_processing(array $field): array
{
    global $metadata_hooks_fixture;

    $metadata_hooks_fixture['processed'][] = (int) $field['ref'];
    if ($GLOBALS['pagename'] !== 'view') {
        throw new RuntimeException('Incorrect shared metadata renderer context');
    }
    if ($field['ref'] == ($metadata_hooks_fixture['process'] ?? 0)) {
        $field['display_template'] = '[value] View hook processing';
    }
    return $field;
}
