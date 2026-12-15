<?php

include '../../../include/boot.php';
include_once __DIR__ . "/../include/utility.php";

$k=getval("k","");
$ref = getval('ref', 0, true);
$size = getval('size', '');
$page = getval('page', 1, true);
$alternative = getval('alt', -1, true);
$usage = getval('usage', "-1");
$usagecomment=getval('usagecomment',"");
$email=getval('email',"");

$width = getval('width', 0, true);
$height = getval('height', 0, true);

if('' == $k || !check_access_key($ref, $k)) //Check if available through external share
    {
    include __DIR__ . '/../../../include/authenticate.php';
    }

$resource = get_resource_data($ref);
if (
    !in_array('format_chooser', $plugins, true)
    || $ref <= 0
    || !$resource
    || ($alternative !== -1 && $alternative !== '-1' && !is_positive_int_loose($alternative))
    || !resource_download_allowed($ref, $size, $resource['resource_type'], $alternative)
) {
    http_response_code(403);
    exit;
}

$ext = getval('ext', getDefaultOutputFormat());
if(is_banned_extension($ext))
    {
    $error_extension = str_replace('[filetype]',$ext,$lang['error_upload_invalid_file']);
    error_alert($error_extension, true);
    exit();
    }
$profile = getProfileFileName(getval('profile', null));

$target = sprintf('%s/%s_%s.%s',
    get_temp_dir(false, 'format_chooser' . $scramble_key),
    $ref,
    generateSecureKey(32),
    $ext
);

set_time_limit(0);

if (convertImage($resource, $page, $alternative, $target, $width, $height, $profile, $size) === false) {
    http_response_code(403);
    exit;
}

daily_stat('Resource download', $ref);
resource_log($ref, LOG_CODE_DOWNLOADED, 0, $lang['format_chooser'] . ' ' . $usagecomment, '', $size, $usage);

if(file_exists($target))
    {
    sendFile($target, get_download_filename($ref, $size, $alternative, $ext), $usage, $usagecomment, $email);
    unlink($target);
    }
