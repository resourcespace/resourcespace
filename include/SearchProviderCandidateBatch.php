<?php

declare(strict_types=1);

namespace Montala\ResourceSpace;

final class SearchProviderCandidateBatch
{
    /**
     * @param (int|string)[] $refs Positive resource refs as integers or decimal digit strings in plan order
     * @param bool $exhausted Whether the stream ends with this batch
     */
    public function __construct(public readonly array $refs, public readonly bool $exhausted)
    {
    }
}
