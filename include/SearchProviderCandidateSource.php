<?php

declare(strict_types=1);

namespace Montala\ResourceSpace;

/**
 * An ordered stream of possible matches for the complete term expression in its permitted field scope.
 * The adapter must honour plan ordering including tie-breakers and provide a stable traversal. Any filter
 * pushed into the index must preserve every eligible match. Core applies the base query to all candidates.
 */
interface SearchProviderCandidateSource
{
    /**
     * Advance the provider's cursor. Return null or throw an exception on retrieval failure.
     *
     * @param int $limit Maximum refs to return
     * @return SearchProviderCandidateBatch|null Next batch, or null to abandon the search
     */
    public function nextBatch(int $limit): ?SearchProviderCandidateBatch;
}
