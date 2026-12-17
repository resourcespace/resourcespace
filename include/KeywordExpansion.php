<?php

declare(strict_types=1);

namespace Montala\ResourceSpace;

/**
 * Indexed matches for one standard term. The original form remains available even for unindexed terms.
 */
final class KeywordExpansion
{
    /**
     * @param int[] $refs Indexed spellings, stems and alternatives for the term
     * @param int[] $related_refs Related matches, subject to the same field scope
     * @param int[] $usage_refs One primary ref per indexed alternative for native keyword statistics
     */
    public function __construct(
        public readonly array $refs = [],
        public readonly array $related_refs = [],
        public readonly array $usage_refs = [],
    ) {
    }
}
