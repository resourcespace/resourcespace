<?php

declare(strict_types=1);

namespace Pest\Browser\Playwright;

/**
 * Pest Browser 4.3.1 calls json_encode() unqualified in Client::execute().
 * Playwright 1.62 moved the operation timeout from params to metadata. Mirror
 * the effective value, including per-call overrides, until Pest sends it there.
 * This namespace fallback only affects Pest's Playwright client.
 *
 * @param mixed $value Message or other value to encode.
 * @param int $flags JSON encoding options.
 * @param int $depth Maximum nesting depth.
 * @return string|false Encoded JSON or false on failure.
 */
function json_encode(mixed $value, int $flags = 0, int $depth = 512): string|false
{
    if (is_array($value) && isset($value['id'], $value['method'], $value['params']['timeout'], $value['metadata'])) {
        $value['metadata']['timeout'] ??= $value['params']['timeout'];
    }

    return \json_encode($value, $flags, $depth);
}
