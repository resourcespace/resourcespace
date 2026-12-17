<?php

declare(strict_types=1);

namespace Montala\ResourceSpace;

use ParsedSearch;
use SearchContext;

/**
 * The resolved meaning of a search, shared by MySQL and external search adapters.
 *
 * Adapters translate terms and order. Finished results also require all filters and relations; candidate
 * sources can leave base restrictions to Core. Decline unsupported matching or ordering.
 * Text matching must use searchable_fields; explicit date/range and node filters retain their resolved field
 * or node references, whose field view access was checked by core. Apply all constraints before counting or
 * paging. Standard keyword leaves include indexed_terms (indexed spellings, stems and alternatives) and
 * related_terms (additional matches in the same field scope). Both are lists of strings. The keyword form
 * retains unindexed text, literal patterns, omissions and wildcard rules even when these lists are empty.
 * Raw search text and requested order names are retained in parsed/ctx for diagnostics and compatibility.
 * A non-empty sql_only_reasons list prevents provider execution: legacy SQL changes are still enforced by MySQL.
 */
final class SearchPlan
{
    /**
     * @param ParsedSearch  $parsed            Parsed input
     * @param SearchContext $ctx               Resolved caller options and configuration
     * @param array         $terms             all/any groups of keyword leaves and node membership conditions
     * @param array         $filter            Resolved resource conditions, including saved filters and exceptions
     * @param int[]         $searchable_fields Effective metadata matching scope
     * @param array         $relations         Contextual custom-access lookups used by filter fields
     * @param array         $order             Resolved order criteria, including comparison and tie-breakers
     * @param bool $provider_relevance Whether the leading score criterion may use provider text relevance.
     *        Honour its direction and every remaining criterion, including tie-breakers.
     * @param string[]      $sql_only_reasons  Legacy SQL changes which cannot be translated from this plan
     */
    public function __construct(
        public readonly ParsedSearch $parsed,
        public readonly SearchContext $ctx,
        public readonly array $terms,
        public readonly array $filter,
        public readonly array $searchable_fields,
        public readonly array $relations,
        public readonly array $order,
        public readonly array $sql_only_reasons = [],
        public readonly bool $provider_relevance = false,
    ) {
    }
}
