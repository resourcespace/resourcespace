<?php

$suppress_headers = true;
include dirname(__DIR__, 2) . '/include/boot.php';
include_once dirname(__DIR__, 2) . '/include/embed_functions.php';

$ref = (int) getval('ref', 0, true);
$k = getval('k', '');
$resource = get_shared_embed_resource('embedvideo', $ref, $k);
$source = $resource ? get_embed_media_source($resource) : null;
if ($source === null) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
$element = $source['element'];
$url = generateURL($baseurl . '/pages/download.php', [
    'ref' => $ref, 'k' => $k, 'size' => $source['size'], 'ext' => $source['ext'],
    'noattach' => 'true', 'embed_media' => 1,
]);
?>
<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
        <title><?php echo escape($lang['resource_embed_code']); ?></title>
        <link rel="stylesheet" href="../../css/embedvideo/player.css">
    </head>
    <body>
        <<?php echo $element; ?> controls preload="metadata">
            <source src="<?php echo escape($url); ?>">
            <?php
            if ($element === 'video') {
                foreach (get_alternative_files($ref) as $alternative) {
                    if (
                        strtolower($alternative['file_extension']) !== 'vtt'
                        || !resource_download_allowed($ref, '', $resource['resource_type'], $alternative['ref'])
                    ) {
                        continue;
                    }
                    $track = generateURL($baseurl . '/pages/download.php', [
                        'ref' => $ref, 'k' => $k, 'alternative' => $alternative['ref'], 'ext' => 'vtt',
                    ]);
                    ?>
                    <track kind="subtitles" src="<?php echo escape($track); ?>"
                        label="<?php echo escape($alternative['description']); ?>">
                    <?php
                }
            }
            ?>
        </<?php echo $element; ?>>
    </body>
</html>
