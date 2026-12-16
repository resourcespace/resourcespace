<?php

/**
 * Build a document replacement URL with a capability restricted to uploads.
 *
 * @param int $user Adobe Link user reference.
 * @param int $resource Resource being replaced.
 * @param array $download_parameters Parameters from the download link.
 * @return string Authenticated upload URL.
 */
function adobe_link_document_upload_url(int $user, int $resource, array $download_parameters): string
{
    global $baseurl, $urlparams, $CSRF_token_identifier, $usersession;

    $download_parameters['adb_key'] = $user . ':' . adobe_link_genkey($user, $resource, 'upload');
    $download_parameters['replace_resource'] = $resource;
    $download_parameters['processupload'] = 'true';
    $download_parameters['no_exif'] = 'yes';
    $download_parameters[$CSRF_token_identifier] = generateCSRFToken($usersession, 'adobe_upload');
    return generateURL($baseurl . '/pages/upload_batch.php', $urlparams, $download_parameters);
}

/**
 * Generate a daily Adobe Link capability for one resource and purpose.
 *
 * @param int $user Issuing user.
 * @param int $resource Resource reference.
 * @param string $purpose Either download or upload.
 * @return string Capability digest.
 */
function adobe_link_genkey($user, $resource, string $purpose = 'download')
{
    global $scramble_key;
    $input = $user . date('Ymd') . $scramble_key . $resource;
    return hash('sha256', $purpose === 'download' ? $input : $input . ':upload');
}

/**
 * Authenticate an Adobe Link capability for its intended endpoint.
 *
 * @param string $purpose Either download or upload.
 * @return bool Whether the capability is valid for this request.
 */
function adobe_link_check_credentials(string $purpose = 'download'): bool
{
    global $user_select_sql, $scramble_key, $ref, $session_hash, $usercredentialsprovided;
    $adb_link_key = getval("adb_key", "");
    $adb_link_parts = explode(":", $adb_link_key);

    if (count($adb_link_parts) != 2) {
        return false;
    }

    $ref = getval('ref', '', true);
    $adb_link_user = $adb_link_parts[0];
    $adb_link_hash = $adb_link_parts[1];
    if (
        !is_positive_int_loose($adb_link_user)
        || !is_positive_int_loose($ref)
        || ($purpose === 'upload' && (int) getval('replace_resource', 0, true) !== (int) $ref)
        || !hash_equals(adobe_link_genkey($adb_link_user, $ref, $purpose), $adb_link_hash)
    ) {
        debug('adobe_link: Invalid ' . $purpose . ' capability');
        return false;
    }

    $user_select_sql = new PreparedStatementQuery();
    $user_select_sql->sql = "and u.ref = ?";
    $user_select_sql->parameters = array("i", $adb_link_user);

    $session_hash = "";
    $usercredentialsprovided = true;
    return true;
}
