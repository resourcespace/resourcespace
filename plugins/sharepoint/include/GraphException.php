<?php

declare(strict_types=1);

namespace Montala\ResourceSpace\Plugins\SharePoint;

use RuntimeException;

/** A sanitised error suitable for a rule activity record. Never include the response body or request URI. */
class GraphException extends RuntimeException
{
    /** @param int $retryAfter Minimum delay Microsoft requests before the next attempt, in seconds. */
    public function __construct(string $message, int $status = 0, public readonly int $retryAfter = 0)
    {
        parent::__construct($message, $status);
    }
}
