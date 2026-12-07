<?php

use Montala\ResourceSpace\CommandPlaceholderArg;

/**
 * Get the loopback address and port shared by the Pest browser server and its clients.
 *
 * @return string Server address suitable for PHP's -S option.
 * @throws InvalidArgumentException If RS_BROWSER_PORT is outside the TCP port range.
 */
function get_test_browser_address(): string
{
    $port = getenv('RS_BROWSER_PORT');
    if ($port === false || $port === '') {
        $port = 8081;
    } elseif (filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) === false) {
        throw new InvalidArgumentException('RS_BROWSER_PORT must be an integer between 1 and 65535.');
    }

    return '127.0.0.1:' . (int) $port;
}

const RS_TEST_CONFIG_OVERRIDE_FILE = __DIR__ . '/../tests/.runtime/config-overrides.php';
const RS_TEST_CONFIG_OVERRIDE_HEADER = "<?php\nif (!defined('RS_TEST_MODE') || RS_TEST_MODE !== 1) {\n    return;\n}\n";

/**
 * Read the PHP settings that subsequent test requests will load.
 *
 * @return string Override statements, or an empty string when no overrides are active.
 * @throws RuntimeException If the file cannot be read or has an unexpected format.
 */
function getTestConfiguration(): string
{
    if (!is_file(RS_TEST_CONFIG_OVERRIDE_FILE)) {
        return '';
    }

    $contents = file_get_contents(RS_TEST_CONFIG_OVERRIDE_FILE);
    if ($contents === false || !str_starts_with($contents, RS_TEST_CONFIG_OVERRIDE_HEADER)) {
        throw new RuntimeException('Unable to read the test configuration overrides.');
    }

    return trim(substr($contents, strlen(RS_TEST_CONFIG_OVERRIDE_HEADER)));
}

/**
 * Update the local PHP overrides loaded on subsequent test boots.
 *
 * @param string $config PHP statements to apply. An empty string clears all overrides.
 * @param bool $append Append to existing settings, or replace them when false.
 * @return void
 * @throws RuntimeException If the override file cannot be updated.
 */
function setTestConfiguration(string $config, bool $append = true): void
{
    $directory = dirname(RS_TEST_CONFIG_OVERRIDE_FILE);
    $config = trim($config);
    if (!is_dir($directory) && !mkdir($directory, 0700) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the test runtime directory.');
    }

    $lock = fopen($directory . '/config-overrides.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('Unable to open the test configuration lock.');
    }

    $temporary = null;
    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Unable to lock the test configuration.');
        }
        $previous = getTestConfiguration();
        if ($append && $previous !== '' && $config !== '') {
            $config = $previous . "\n" . $config;
        }
        if ($config === $previous) {
            return;
        }

        // A PHP request can continue reading the previous complete file until the rename.
        $temporary = $directory . '/.' . bin2hex(random_bytes(16)) . '.php';
        $contents = RS_TEST_CONFIG_OVERRIDE_HEADER . $config . "\n";
        if (
            !touch($temporary)
            || !chmod($temporary, 0600)
            || file_put_contents($temporary, $contents) !== strlen($contents)
            || !rename($temporary, RS_TEST_CONFIG_OVERRIDE_FILE)
        ) {
            throw new RuntimeException('Unable to save the test configuration overrides.');
        }
        $temporary = null;
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate(RS_TEST_CONFIG_OVERRIDE_FILE, true);
        }
    } finally {
        fclose($lock);
        if ($temporary !== null && is_file($temporary)) {
            unlink($temporary);
        }
    }
}

/**
 * Generates a random JPEG image for a given resource with random background color and text.
 *
 * This function creates an image of specified dimensions with a random background color
 * and text indicating the resource reference. The image is then saved to the resource's
 * designated path and also triggers the creation of previews for the resource.
 *
 * @param int $resource The reference ID of the resource for which the image is being created.
 * @param int $width The width of the generated image in pixels.
 * @param int $height The height of the generated image in pixels.
 * @return bool Returns true on success, indicating that the image was created and saved successfully.
 */
function resource_random_jpg($resource, $width, $height)
{
    // Set random colours
    $bg_r =  mt_rand(0, 255);
    $bg_g = mt_rand(0, 255);
    $bg_b = mt_rand(0, 255);

    // Create image
    $test_image = imagecreate($width, $height);
    $text_r = $bg_r < 128 ? $bg_r + 100 : $bg_r - 100;
    $text_g = $bg_g < 128 ? $bg_g + 100 : $bg_g - 100;
    $text_b = $bg_b < 128 ? $bg_b + 100 : $bg_b - 100;
    $text_col = imagecolorallocate($test_image, $text_r, $text_g, $text_b);
    imagestring($test_image, 5, 20, 15, 'Image ' . $resource, $text_col);

    $path = get_resource_path($resource, true, '', true, 'jpg');
    imagejpeg($test_image, $path, 50);
    create_previews($resource, false, 'jpg');

    return true;
}

/**
 * Generate a random image which can be used during testing (e.g to upload, or create previews for)
 *
 * @param array $info Set image parameters:
 * - text -> Image content text
 * - filename (default: random)
 * - width (default: 150)
 * - height (default: 50)
 * - bg[red|green|blue] -> Background colour (RGB), e.g $info['bg']['red'] = 234;
 *
 * @return array Returns an "error" key if something went wrong, otherwise provides some useful info (e.g path)
 */
function create_random_image(array $info): array
{
    $width = $info['width'] ?? 150;
    $height = $info['height'] ?? 50;
    $filename = $info['filename'] ?? generateSecureKey(32);

    // Background colour
    $bg_r =  $info['bg']['red'] ?? mt_rand(0, 255);
    $bg_g = $info['bg']['green'] ?? mt_rand(0, 255);
    $bg_b = $info['bg']['blue'] ?? mt_rand(0, 255);

    // Text colour
    $text_r = $bg_r < 128 ? $bg_r + 100 : $bg_r - 100;
    $text_g = $bg_g < 128 ? $bg_g + 100 : $bg_g - 100;
    $text_b = $bg_b < 128 ? $bg_b + 100 : $bg_b - 100;

    // Generate image
    $img = imagecreate($width, $height);
    imagecolorallocate($img, $bg_r, $bg_g, $bg_b);
    imagestring($img, 5, 20, 15, $info['text'], imagecolorallocate($img, $text_r, $text_g, $text_b));
    $path = get_temp_dir() . DIRECTORY_SEPARATOR . "{$filename}.jpg";
    if (imagejpeg($img, $path, 70)) {
        return [
            'path' => $path,
        ];
    }

    return [
        'error' => 'Failed to create image',
    ];
}

/**
 * Generate a random video which can be used during testing (e.g to upload, or create previews for)
 *
 * @param array $info Set video parameters:
 * - duration (default: 5 seconds)
 * - width (default: 300)
 * - height (default: 300)
 * - filename (default: random)
 * - extension (default: mp4)
 * - text -> Video content text (optional)
 *
 * @return array Returns an "error" key if something went wrong, otherwise provides some useful info (e.g path)
 */
function create_random_video(array $info): array
{
    $duration = $info['duration'] ?? 5;
    $width = $info['width'] ?? 300;
    $height = $info['height'] ?? 300;
    $filename = $info['filename'] ?? generateSecureKey(32);
    $extension = $info['extension'] ?? 'mp4';
    if (is_banned_extension($extension)) {
        $extension = 'mp4';
    }

    $ffmpeg = get_utility_path('ffmpeg');
    if ($ffmpeg !== false && in_array($extension, $GLOBALS['ffmpeg_supported_extensions'])) {
        // Add text to video only if supported
        if (isset($info['text']) && mb_strpos(run_command($ffmpeg, true), '--enable-libfontconfig') !== false) {
            $cmd_vf = '-vf drawtext=text=%info_text'
                    . ":font='Times New Roman':fontsize=10:fontcolor=black:box=1:boxcolor=white:boxborderw=5";
            $cmd_vf_params = [
                '%info_text' => new CommandPlaceholderArg(
                    $info['text'],
                    fn($val): bool => preg_match('/^[a-zA-Z0-9\#\s]*$/', $val) === 1
                ),
            ];
        } else {
            $cmd_vf = '';
            $cmd_vf_params = [];
        }

        // Create video file
        $path = get_temp_dir() . DIRECTORY_SEPARATOR . safe_file_name($filename) . ".{$extension}";
        $cmd_output = run_command(
            "$ffmpeg -f lavfi -i testsrc=duration=%duration:size=%wx%h:rate=30 $cmd_vf %outfile",
            true,
            array_merge(
                [
                    '%duration' => (int) $duration,
                    '%w' => (int) $width,
                    '%h' => (int) $height,
                    '%outfile' => new CommandPlaceholderArg($path, fn(): bool => true),
                ],
                $cmd_vf_params
            )
        );

        if (mb_strpos($cmd_output, ' Error ') !== false) {
            return [
                'error' => $cmd_output,
            ];
        }

        return [
            'path' => $path,
        ];
    }

    return [
        'error' => 'FFMpeg missing',
    ];
}
