<?php

/**
 * Resolve an attachment path, creating the consent directory when needed.
 * @param int|string $ref Consent reference.
 * @return string Scrambled attachment path.
 * @throws RuntimeException If attachment storage cannot be created.
 */
function get_consent_file_path($ref)
{
    global $storagedir,$scramble_key;

    if (!is_dir($storagedir . '/consent_files/')) {
        $previous = $GLOBALS['use_error_exception'] ?? false;
        $GLOBALS['use_error_exception'] = true;
        try {
            if (!mkdir($storagedir . '/consent_files/', 0700) && !is_dir($storagedir . '/consent_files/')) {
                throw new RuntimeException('cm_external_storage_failed');
            }
        } catch (Throwable $e) {
            debug('Consent Manager: attachment directory unavailable');
            throw new RuntimeException('cm_external_storage_failed');
        } finally {
            $GLOBALS['use_error_exception'] = $previous;
        }
    }

    return $storagedir . "/consent_files/" . $ref . "_" . md5($scramble_key . $ref) . ".bin";
}

/**
 * Return the attachment filename for an authorised download.
 *
 * @param int $consent Consent record reference.
 * @param int|null $resource Linked resource when downloading from a resource page.
 * @return string|null Filename, or null for an inaccessible or missing attachment.
 */
function consentmanager_download_filename(int $consent, ?int $resource): ?string
{
    $sql = 'SELECT c.file AS value FROM consent c';
    $params = ['i', $consent];
    if ($resource !== null) {
        if ($resource <= 0 || !consentmanager_check_write($resource)) {
            return null;
        }
        $sql .= ' JOIN resource_consent rc ON rc.consent = c.ref AND rc.resource = ?';
        $params = ['i', $resource, 'i', $consent];
    } elseif (consentmanager_external_immutable($consent)) {
        if (!consentmanager_check_read()) {
            return null;
        }
    } elseif (!checkperm('a') && !checkperm('cm')) {
        return null;
    }

    return ps_value($sql . ' WHERE c.ref = ?', $params, null);
}
