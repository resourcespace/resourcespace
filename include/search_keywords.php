<?php

/**
 * Keyword matching for do_search().
 *
 * A keyword is read first and matched second. search_keyword_classify() reads a keyword into a Keyword value
 * object: its kind, the field it names and, in Keyword::$form, everything its text says (the "-", "*", ";" and
 * !empty forms of a standard keyword, the dates of a date keyword, the bounds of a numeric range, the words of a
 * phrase). Standard terms also carry their resolved index matches in Keyword::$expansion.
 * search_query_keywords() then walks the keywords and hands each to the
 * function for its kind, which writes a KeywordUnion, a join or a filter condition from that description. Keywords
 * that cannot be matched are recorded in SearchQuery::$unresolved so that search_query_unresolved() can offer an
 * alternative search.
 */

use Montala\ResourceSpace\KeywordExpansion;

/**
 * The ref of no keyword, for a searched word that is not indexed. Keyword refs start at 1, so a condition on this
 * ref matches nothing, as a newly created keyword would, without adding the word to the keyword table.
 */
define('SEARCH_KEYWORD_NONE', 0);

/**
 * What a keyword turned out to be once inspected.
 */
enum KeywordKind
{
    /** "[[fulltext]]..." quoted string: InnoDB full text match over node names */
    case Fulltext;
    /** field:value where the field is a date type, or basicyear/basicmonth/basicday from simple search */
    case Date;
    /** field:numrangeMIN|MAX on a text field */
    case NumRange;
    /** field:value resolved to one or more nodes of a fixed list field */
    case FixedList;
    /** "quoted string", optionally field specific: keywords must be adjacent in one node */
    case Phrase;
    /** A keyword, including the -omit, !empty and wildcard forms, optionally field specific */
    case Standard;
    /** Not a keyword itself: the tokens in Keyword::$requeue are processed instead */
    case Requeue;
    /** Nothing to match, for example a "!" prefixed term inside a special search, or a common word */
    case Ignored;
    /** A term no resource can match (a group of alternatives made only of common words): the search finds nothing */
    case NoMatch;
}

/**
 * A classified keyword.
 */
final class Keyword
{
    /**
     * @param KeywordKind $kind
     * @param int         $index      Position in the keyword list, used for suggestions and aliases
     * @param string      $text       The keyword as typed, without the field prefix for a field specific keyword;
     *                                the full text string for Fulltext; the quoted string, including quotes and any
     *                                "-" prefix, for Phrase
     * @param array|null  $field      ['ref' => int, 'type' => int] when field specific
     * @param string      $field_name Field short name when field specific
     * @param array       $nodes      Node refs for FixedList
     * @param array       $requeue    Tokens to process instead of this keyword (Requeue only)
     * @param StandardKeyword|PhraseKeyword|DateKeyword|NumRangeKeyword|null $form What the text asks for, by kind:
     *                                a StandardKeyword for Standard, a PhraseKeyword for Phrase, a DateKeyword for
     *                                Date and a NumRangeKeyword for NumRange; null for the other kinds
     * @param KeywordExpansion|null $expansion Indexed matches for a standard term, resolved before provider selection
     */
    public function __construct(
        public readonly KeywordKind $kind,
        public readonly int $index,
        public readonly string $text,
        public readonly ?array $field = null,
        public readonly string $field_name = '',
        public readonly array $nodes = [],
        public readonly array $requeue = [],
        public readonly StandardKeyword|PhraseKeyword|DateKeyword|NumRangeKeyword|null $form = null,
        public readonly ?KeywordExpansion $expansion = null,
    ) {
    }
}

/**
 * The form of a standard keyword once its text has been read, see search_keyword_standard_form().
 */
final class StandardKeyword
{
    /**
     * @param string        $text                 Text to match: without the "-" prefix, with alternatives that are
     *                                            common words removed, and with "*" added when wildcards always apply
     * @param bool          $omit                 "-keyword": exclude the resources that match
     * @param int|null      $empty_field          Field ref of an "!empty" keyword, otherwise null
     * @param array|null    $empty_types          For an "!empty" keyword that is not omitted, the resource types
     *                                            whose resources are looked at: null for every type, an empty list
     *                                            when no searched type can hold the field
     * @param bool          $or                   The keyword is a group of alternatives ("red;blue"), even if only
     *                                            one of them is left
     * @param array         $alternatives         The alternatives left to match; empty unless $or
     * @param bool          $wildcards            The text has a "*", or the alternatives are literal: the keyword
     *                                            is matched in node names and not through one indexed keyword
     * @param bool          $literal_alternatives The alternatives contain punctuation, so they are matched in node
     *                                            names as well as through the keyword index
     * @param array|null    $separator_parts      The keywords to read in place of this one when it is not indexed
     *                                            whole: its text split at the configured separators. Null when the
     *                                            text has no separator or the form does not allow a split
     * @param NonFieldMatch $non_field            What the keyword matches apart from metadata
     */
    public function __construct(
        public readonly string $text,
        public readonly bool $omit,
        public readonly ?int $empty_field,
        public readonly ?array $empty_types,
        public readonly bool $or,
        public readonly array $alternatives,
        public readonly bool $wildcards,
        public readonly bool $literal_alternatives,
        public readonly ?array $separator_parts,
        public readonly NonFieldMatch $non_field,
    ) {
    }
}

/**
 * What a standard keyword matches apart from metadata: data that is not indexed as keywords. A keyword with such a
 * match is a valid search even when it is not an indexed keyword.
 */
final class NonFieldMatch
{
    /**
     * @param int|null                    $resource_id       The resource with this ref, when the whole search is
     *                                                       one integer that is the ref of a resource
     * @param string|null                 $resource_type     Resources of the type with this name
     * @param int[]                       $contributors      Refs of the users the keyword finds, whose contributions
     *                                                       match (with $index_contributed_by)
     * @param PreparedStatementQuery|null $contributor_query The statement that found $contributors. The query uses
     *                                                       it as a sub query, so that a long list of users is not
     *                                                       bound one by one
     */
    public function __construct(
        public readonly ?int $resource_id = null,
        public readonly ?string $resource_type = null,
        public readonly array $contributors = [],
        public readonly ?PreparedStatementQuery $contributor_query = null,
    ) {
    }

    /**
     * Whether there is any such match.
     */
    public function matches(): bool
    {
        return $this->resource_id !== null || $this->resource_type !== null || $this->contributors !== [];
    }
}

/**
 * The words of a phrase keyword, see search_keyword_phrase_form().
 */
final class PhraseKeyword
{
    /**
     * @param string[] $words The words to find in sequence within one node; common words that are not indexed are
     *                        left out
     * @param int[]    $steps For each word, how many positions it follows the word before it: 1, plus one for each
     *                        common word left out between them. The entry of the first word is not used
     * @param bool     $omit  "-" prefix: exclude the resources containing the phrase
     */
    public function __construct(
        public readonly array $words,
        public readonly array $steps,
        public readonly bool $omit,
    ) {
    }
}

/**
 * The three forms of a date keyword.
 */
enum DateForm
{
    /** field:YYYY-MM-DD, or only the year or the year and month */
    case Value;
    /** field:rangestartYYYY-MM-DDendYYYY-MM-DD */
    case Range;
    /** basicyear, basicmonth or basicday from simple search, on the configured date field */
    case Part;
}

/**
 * The dates of a date keyword, see search_keyword_date_form(). Dates are held as the text of a node name, which
 * starts YYYY-MM-DD, so they compare as text.
 */
final class DateKeyword
{
    /**
     * @param DateForm    $form
     * @param string      $value Value: the date as far as it was given (YYYY, YYYY-MM or YYYY-MM-DD), with "_" for
     *                           each digit of a month or day given as "nn"; a date field must start with it.
     *                           Part: the year, month or day. Range: not used
     * @param string|null $from  The field must hold a date on or after this. Value: the earliest date of the period,
     *                           for a date range field. Range: the start, null when none was given
     * @param string|null $to    The field must hold a date on or before this. Value: the latest date of the period,
     *                           for a date range field. Range: the end, null when none was given
     * @param string      $part  Part: "year", "month" or "day"
     */
    public function __construct(
        public readonly DateForm $form,
        public readonly string $value = '',
        public readonly ?string $from = null,
        public readonly ?string $to = null,
        public readonly string $part = '',
    ) {
    }
}

/**
 * The bounds of a numeric range keyword, see search_keyword_numrange_form().
 */
final class NumRangeKeyword
{
    /**
     * @param string $min Lowest value, "" when not given
     * @param string $max Highest value, "" when not given. With only one bound given the field must equal it
     */
    public function __construct(
        public readonly string $min,
        public readonly string $max,
    ) {
    }
}

/**
 * Pipeline step: classify the keywords that are not classified yet, see search_keyword_classify().
 *
 * Splits unknown field prefixes and unindexed separator terms in the same pass. Fixed-list options join the
 * explicit node buckets before their grouping is resolved for both the native query and the provider plan.
 *
 * @param ParsedSearch  $parsed Parsed search
 * @param SearchContext $ctx    Search context
 * @param SearchQuery   $query  Query under construction; classified is filled and keywords may be added to
 *
 * @return SearchStop|null A stop (do_search() returns false) when the user may not search a field named in the
 *                         search, or an !empty term names no field
 */
function search_query_classify(ParsedSearch $parsed, SearchContext $ctx, SearchQuery $query): ?SearchStop
{
    $field_cache = [];
    for ($n = count($query->classified); $query->match_keywords && $n < count($query->keywords); $n++) {
        $keyword = search_keyword_classify($query->keywords[$n], $n, $parsed, $ctx, $field_cache);
        if ($keyword instanceof SearchStop) {
            return $keyword;
        }
        $query->classified[$n] = $keyword;
        if ($keyword->kind === KeywordKind::Requeue) {
            $query->addKeywords($keyword->requeue);
        } elseif ($keyword->kind === KeywordKind::FixedList) {
            $query->node_bucket[] = $keyword->nodes;
        }
    }
    $query->node_conditions = search_node_conditions(
        $query->node_bucket,
        $parsed->node_bucket_not,
        $ctx->category_tree_and_logic
    );
    return null;
}

/**
 * Pipeline step: add keyword matching to the query.
 *
 * @param SearchContext $ctx Search context
 * @param SearchQuery $query Classified query receiving keyword unions, joins and restrictions
 * @return void
 */
function search_query_keywords(SearchContext $ctx, SearchQuery $query): void
{
    foreach ($query->classified as $keyword) {
        switch ($keyword->kind) {
            case KeywordKind::Fulltext:
                search_keyword_fulltext($keyword, $ctx, $query);
                break;
            case KeywordKind::Date:
                search_keyword_date($keyword, $ctx, $query);
                break;
            case KeywordKind::NumRange:
                search_keyword_numrange($keyword, $query);
                break;
            case KeywordKind::Phrase:
                search_keyword_phrase($keyword, $ctx, $query);
                break;
            case KeywordKind::Standard:
                search_keyword_standard($keyword, $ctx, $query);
                break;
            case KeywordKind::NoMatch:
                // The search must not become an unrestricted one
                $query->restrictFilter('1 = 0');
                break;
            case KeywordKind::FixedList:
            case KeywordKind::Requeue:
            case KeywordKind::Ignored:
                break;
        }
    }

    // basicyear/basicmonth/basicday keywords share one join to the configured date field and one filter
    if ($query->basic_date_join !== null) {
        $date_string = sprintf(
            "%s-%s-%s",
            $query->basic_date_parts['year']  ?? '____',
            $query->basic_date_parts['month'] ?? '__',
            $query->basic_date_parts['day']   ?? '__'
        ) . '%';
        $query->andFilter("rdn" . $query->basic_date_join . ".name like ? ", ["s", $date_string]);
    }
}

/**
 * Inspect a keyword and decide how it is matched.
 *
 * Handles the fulltext prefix, quoted phrases and "!" prefixed terms itself. A term that names a field goes to
 * search_keyword_classify_field(). Any other term is a standard keyword, read by search_keyword_classify_standard(),
 * unless the characters in it make it a phrase.
 *
 * @param string        $raw         Keyword as parsed
 * @param int           $index       Position in the keyword list
 * @param ParsedSearch  $parsed      Parsed search
 * @param SearchContext $ctx         Search context
 * @param array         $field_cache Field definitions and misses shared by the keywords of this search
 *
 * @return Keyword|SearchStop A stop (do_search() returns false) when the user may not search the named field, or
 *                            an !empty term names no field
 */
function search_keyword_classify(
    string $raw,
    int $index,
    ParsedSearch $parsed,
    SearchContext $ctx,
    array &$field_cache = []
): Keyword|SearchStop {
    $keyword = preg_replace('/\*+/', '*', $raw);
    debug("do_search(): \$keyword = {$keyword}");
    $quoted_string = (substr($keyword, 0, 1) == "\""  || substr($keyword, 0, 2) == "-\"" ) && substr($keyword, -1, 1) == "\"";

    if ($quoted_string && substr($keyword, 1, strlen(FULLTEXT_SEARCH_PREFIX)) == FULLTEXT_SEARCH_PREFIX) {
        $fulltext_string = str_replace(FULLTEXT_SEARCH_QUOTES_PLACEHOLDER, "\"", substr($keyword, strlen(FULLTEXT_SEARCH_PREFIX) + 2, -1));
        return new Keyword(KeywordKind::Fulltext, $index, $fulltext_string);
    }

    $names_field = strpos($keyword, ":") !== false;
    if ($quoted_string && !$names_field) {
        $form = search_keyword_phrase_form($keyword, false, $ctx);
        return new Keyword(KeywordKind::Phrase, $index, $keyword, form: $form);
    }
    if (substr($keyword, 0, 1) == "!" && substr($keyword, 0, 6) != "!empty") {
        return new Keyword(KeywordKind::Ignored, $index, $keyword);
    }

    // If quoted string with a field specified we first need to try and resolve it to a node instead of working out keyword positions etc.
    if ($names_field) {
        return search_keyword_classify_field($keyword, $quoted_string, $index, $parsed, $ctx, $field_cache);
    }

    if (search_keyword_needs_quoting($keyword)) {
        $phrase = "\"$keyword\"";
        return new Keyword(KeywordKind::Phrase, $index, $phrase, form: search_keyword_phrase_form($phrase, false, $ctx));
    }
    return search_keyword_classify_standard($keyword, $keyword, $index, null, '', $parsed, $ctx);
}

/**
 * Classify a standard keyword: read its form, and find out whether there is anything to match.
 *
 * @param string        $typed      Keyword as typed, including any field prefix
 * @param string        $text       Text to match: the keyword without its field prefix
 * @param int           $index      Position in the keyword list
 * @param array|null    $field      ['ref' => int, 'type' => int] when field specific
 * @param string        $field_name Field short name when field specific
 * @param ParsedSearch  $parsed     Parsed search
 * @param SearchContext $ctx        Search context
 *
 * @return Keyword|SearchStop A Standard keyword with its form; an Ignored one for a common word that is not
 *                            indexed; a NoMatch one for a group of alternatives with nothing left in it; a stop
 *                            (do_search() returns false) for an !empty term that names no usable field
 */
function search_keyword_classify_standard(
    string $typed,
    string $text,
    int $index,
    ?array $field,
    string $field_name,
    ParsedSearch $parsed,
    SearchContext $ctx
): Keyword|SearchStop {
    $form = search_keyword_standard_form($typed, $text, $field !== null ? $field_name : null, $parsed, $ctx);
    if ($form instanceof SearchStop) {
        return $form;
    }
    if ($form instanceof KeywordKind) {
        return new Keyword($form, $index, $text, $field, $field_name);
    }
    $expansion = search_keyword_expand($form, $ctx);
    if ($form->separator_parts !== null && $expansion->refs === []) {
        return new Keyword(
            KeywordKind::Requeue,
            $index,
            $text,
            $field,
            $field_name,
            requeue: $form->separator_parts,
            form: $form
        );
    }
    return new Keyword(
        KeywordKind::Standard,
        $index,
        $text,
        $field,
        $field_name,
        form: $form,
        expansion: $expansion
    );
}

/**
 * Classify a keyword that contains a colon, as "field:value" does.
 *
 * Resolves the field, with field view access, then picks the date, numeric range or fixed list form, a phrase, or
 * a standard keyword restricted to the field. The customsearchkeywordfilter hook may claim what would otherwise be
 * a standard keyword.
 *
 * @param string        $keyword       Keyword, including the field prefix and any surrounding quotes
 * @param bool          $quoted_string Whether the keyword is a quoted string
 * @param int           $index         Position in the keyword list
 * @param ParsedSearch  $parsed        Parsed search
 * @param SearchContext $ctx           Search context
 * @param array         $field_cache   Field definitions and misses stored by name and reference for this search
 *
 * @return Keyword|SearchStop A Requeue keyword when the text before the colon is not a field; a stop (do_search()
 *                            returns false) when the user may not search the named field
 */
function search_keyword_classify_field(
    string $keyword,
    bool $quoted_string,
    int $index,
    ParsedSearch $parsed,
    SearchContext $ctx,
    array &$field_cache = []
): Keyword|SearchStop {
    [$field_name, $keystring] = explode(":", ($quoted_string ? substr($keyword, 1, -1) : $keyword), 2);
    debug("do_search(): \$fieldname = {$field_name}");
    debug("do_search(): \$keystring = {$keystring}");
    // Cache missing names too. A real field named after a date part takes precedence over the alias.
    if (!array_key_exists($field_name, $field_cache['by_name'] ?? [])) {
        $field_cache['by_name'][$field_name] = search_keyword_field_info($field_name);
    }
    $field = $field_cache['by_name'][$field_name];
    $basic_date = false;
    if ($field === null && in_array($field_name, ['basicyear', 'basicmonth', 'basicday'])) {
        if (!array_key_exists($ctx->date_field, $field_cache['by_ref'] ?? [])) {
            $field_cache['by_ref'][$ctx->date_field] = search_keyword_field_info_by_ref($ctx->date_field);
        }
        $field = $field_cache['by_ref'][$ctx->date_field];
        $basic_date = $field !== null;
    }
    if ($field === null) {
        // Search may just happen to include a colon - treat the colon as a space and process the parts separately
        return new Keyword(KeywordKind::Requeue, $index, $keyword, requeue: explode(":", $keyword));
    }
    if (!metadata_field_view_access($field['ref'])) {
        // User can't search against a metadata field they don't have access to
        return new SearchStop(false, 'no_field_access');
    }

    $kind = null;
    $nodes = [];
    $form = null;
    if (!$quoted_string && !$ctx->ignore_filters && in_array($field['type'], $ctx->date_field_types)) {
        $kind = KeywordKind::Date;
        $form = search_keyword_date_form($keystring, $basic_date ? substr($field_name, 5) : null);
    } elseif (substr($keystring, 0, 8) == "numrange" && !$quoted_string && !$ctx->ignore_filters && $field['type'] == 0) {
        // Text field numrange search ie mynumberfield:numrange1|1234 indicates that mynumberfield needs a numrange search for 1 to 1234.
        $kind = KeywordKind::NumRange;
        $form = search_keyword_numrange_form($keystring);
    } elseif (!$ctx->ignore_filters && in_array($field['type'], $ctx->fixed_list_field_types)) {
        // Legacy fixed list field search (fieldShortName:keyword): resolve to nodes, as if @@NodeID had been given
        $nodes = search_keyword_fixed_list_nodes($field['ref'], $keystring, $field_cache);
        if ($nodes !== []) {
            $kind = KeywordKind::FixedList;
        }
    } elseif (!$quoted_string && search_keyword_needs_quoting($keyword)) {
        $quoted_string = true;
    }

    if ($kind === null && strpos($keystring, ';') !== false) {
        // Semicolons separate alternatives, including in quoted field searches.
        $quoted_string = false;
    }

    // Returning true skips normal matching for this keyword. The $sql_filter and $sql_join globals
    // no longer affect the query. Add any replacement restriction earlier via search_conditions
    // or use search_pipeline_setup for custom SQL.
    if ($kind === null && !$quoted_string && !hook('customsearchkeywordfilter', null, array([$field_name, $keystring]))) {
        // The value is matched within the named field
        return search_keyword_classify_standard($keyword, $keystring, $index, $field, $field_name, $parsed, $ctx);
    }
    if ($kind === null) {
        $kind = $quoted_string ? KeywordKind::Phrase : KeywordKind::Ignored;
        $form = $quoted_string ? search_keyword_phrase_form($keystring, true, $ctx) : null;
    }

    return new Keyword($kind, $index, $keystring, $field, $field_name, $nodes, form: $form);
}

/**
 * Whether an unquoted keyword is matched as a phrase because of the characters in it.
 *
 * Keywords that contain special characters and no spaces are quoted unless a wildcard is present. An !empty search
 * names a field, whose short name may contain such characters, and is never a phrase.
 *
 * @param string $keyword Unquoted keyword, including any field prefix
 *
 * @return bool
 */
function search_keyword_needs_quoting(string $keyword): bool
{
    return substr($keyword, 0, 6) != "!empty"
        && preg_match(
            '/^                   # Start of the string
                [^-]                  # Not a negative keyword search
                (?!.*[\*;])           # Negative lookahead: Ensure no asterisk (*) or semi colon exists in the string
                (?=                   # Positive lookahead: Ensure at least one special character exists
                    [^ \t\n]*         # Any number of characters that are not space, tab, or newline
                    [!@#$%^&()_+\-=\[\]{}\'"\\,.<>\/?] # One special character from this set
                )
                [^ \t\n]*             # Match any number of characters that are not space, tab, or newline
                $                     # End of the string
                /x',
            $keyword
        ) === 1;
}

/**
 * Find what a keyword matches in data that is not indexed as metadata: the resource ID when the whole search is
 * one integer that is a resource ref, a resource type name, and (with $index_contributed_by) the users it finds,
 * whose contributions match.
 *
 * @param string        $keyword Keyword as typed, including any field prefix
 * @param ParsedSearch  $parsed  Parsed search
 * @param SearchContext $ctx     Search context
 *
 * @return NonFieldMatch
 */
function search_keyword_non_field(string $keyword, ParsedSearch $parsed, SearchContext $ctx): NonFieldMatch
{
    $resource_id = null;
    $resource_type = null;
    if ($keyword == $parsed->search && is_int_loose($keyword) && $parsed->matches_resource_id) {
        // Resource ID is no longer indexed, if search is just for a single integer then include this
        $resource_id = (int) $keyword;
    } elseif (in_array(mb_strtolower($keyword), array_map("mb_strtolower", array_column($ctx->resource_types, "name")))) {
        // Resource type is no longer actually indexed but this will still honour the config by including in search
        $resource_type = $keyword;
    }

    $contributors = [];
    $contributor_query = null;
    if ($ctx->index_contributed_by) {
        // Contributor is no longer actually indexed but this will still honour the config by including in search
        $user_sql = get_users(0, $keyword, "u.username", true, -1, "", true);
        $contributors = array_map("intval", array_column(ps_query($user_sql->sql, $user_sql->parameters), "ref"));
        if ($contributors !== []) {
            $contributor_query = $user_sql;
        }
    }
    return new NonFieldMatch($resource_id, $resource_type, $contributors, $contributor_query);
}

/**
 * The UNION members for the non-field matches of a keyword, appended to the keyword's own union member.
 *
 * @param NonFieldMatch $match Non-field matches from search_keyword_non_field()
 *
 * @return PreparedStatementQuery UNION clauses starting with " UNION ", or empty when there is no such match
 */
function search_keyword_non_field_union(NonFieldMatch $match): PreparedStatementQuery
{
    $union = new PreparedStatementQuery();
    if ($match->resource_id !== null) {
        $union->sql .= " UNION (SELECT " . $match->resource_id . " AS resource, [bit_or_condition] 1 AS score)";
    } elseif ($match->resource_type !== null) {
        $union->sql .= " UNION (SELECT r.ref AS resource, [bit_or_condition] 1 AS score FROM resource r"
            . " LEFT JOIN resource_type rt ON r.resource_type=rt.ref WHERE r.ref > 0 AND rt.name LIKE ?)";
        array_push($union->parameters, "s", $match->resource_type);
    }
    if ($match->contributor_query !== null) {
        $union->sql .= " UNION ( SELECT r.ref AS resource, [bit_or_condition] 1 AS score FROM resource r"
            . " WHERE r.created_by IN (SELECT u.ref FROM (" . $match->contributor_query->sql . " ) as u) AND r.ref >0 )";
        $union->parameters = array_merge($union->parameters, $match->contributor_query->parameters);
    }
    return $union;
}

/**
 * Look up a field by short name for a "field:value" keyword. The schema query cache is cleared when fields change.
 *
 * @param string $field_name Field short name
 *
 * @return array|null ['ref' => int, 'type' => int], or null when no such field exists
 */
function search_keyword_field_info(string $field_name): ?array
{
    $fieldinfo = ps_query("SELECT ref, `type` FROM resource_type_field WHERE name = ?", ["s", $field_name], "schema");
    return count($fieldinfo) > 0 ? $fieldinfo[0] : null;
}

/**
 * Look up a field by ref, in the same shape as search_keyword_field_info().
 *
 * @param int $field_ref Field ref
 *
 * @return array|null ['ref' => int, 'type' => int], or null when no such field exists
 */
function search_keyword_field_info_by_ref(int $field_ref): ?array
{
    $fieldinfo = ps_query("SELECT ref, `type` FROM resource_type_field WHERE ref = ?", ["i", $field_ref], "schema");
    return count($fieldinfo) > 0 ? $fieldinfo[0] : null;
}

/**
 * Resolve the value(s) of a legacy "fixedlistfield:value;value" keyword to node refs by name.
 *
 * @param int    $field_ref Fixed list field
 * @param string $keystring Value, or ";" separated values to OR
 * @param array  $field_cache Field definitions and translated label indexes for this search
 *
 * @return array Node refs; empty when no value names a node
 */
function search_keyword_fixed_list_nodes(int $field_ref, string $keystring, array &$field_cache = []): array
{
    $index = $field_cache['fixed_list'][$field_ref] ??= index_fixed_list_keywords(get_nodes($field_ref));
    $nodes = [];
    foreach (explode(';', $keystring) as $keyword_expanded) {
        debug("keyword_expanded:  " . $keyword_expanded);
        $label = mb_strtolower(i18n_get_translated($keyword_expanded));
        // Preserve loose numeric comparisons, e.g. '01' matches '1' in field order.
        $ref = is_numeric($label) ? array_search($label, $index['numeric']) : ($index['labels'][$label] ?? false);
        if ($ref !== false) {
            $nodes[] = $ref;
        }
    }
    return $nodes;
}

/**
 * Fulltext keyword: match node names with an InnoDB full text search.
 *
 * @param Keyword       $keyword Keyword; text is the full text search string
 * @param SearchContext $ctx     Search context
 * @param SearchQuery   $query   Query under construction
 */
function search_keyword_fulltext(Keyword $keyword, SearchContext $ctx, SearchQuery $query): void
{
    // InnoDB's quoting requirement belongs to SQL execution, not to the provider-independent term.
    $text = strpos($keyword->text, '@') !== false ? "'\"" . $keyword->text . "\"'" : $keyword->text;
    $union = new PreparedStatementQuery();
    $union->sql = " SELECT resource, [bit_or_condition] 1 AS score FROM resource_node rn"
        . " LEFT JOIN node n ON n.ref=rn.node WHERE MATCH(name) AGAINST (? IN BOOLEAN MODE)";
    $union->parameters = ["s", $text];
    $excluded = array_values(array_unique(array_merge($ctx->hidden_indexed_fields, $ctx->excluded_indexed_fields)));
    if ($excluded !== []) {
        $union->sql .= ' AND n.resource_type_field NOT IN (' . ps_param_insert(count($excluded)) . ')';
        $union->parameters = array_merge($union->parameters, ps_param_fill($excluded, 'i'));
    }
    $query->addUnion(new KeywordUnion($union, false));
}

/**
 * Read the value of a date keyword, in one of three forms:
 *
 * - basicyear/basicmonth/basicday, the simple search parts
 * - field:rangestartYYYY-MM-DDendYYYY-MM-DD, where either part may be left out
 * - field:YYYY-MM-DD, or only the year or the year and month, with "|" between its parts and "nn" for any month
 *   or day
 *
 * @param string      $text Value of the keyword
 * @param string|null $part "year", "month" or "day" for a simple search part, otherwise null
 *
 * @return DateKeyword
 */
function search_keyword_date_form(string $text, ?string $part): DateKeyword
{
    if ($part !== null) {
        return new DateKeyword(DateForm::Part, $text, part: $part);
    }

    if (substr($text, 0, 5) == "range") {
        $rangestring = substr($text, 5);
        $from = null;
        $to = null;
        if (strpos($rangestring, "start") !== false) {
            $rangestartpos = strpos($rangestring, "start") + 5;
            $rangeendpos = strpos($rangestring, "end");
            $rangestartlen = $rangeendpos ? $rangeendpos - $rangestartpos : 10;
            $from = str_replace(" ", "-", substr($rangestring, $rangestartpos, $rangestartlen));
        }
        if (strpos($text, "end") !== false) {
            $rangeend = str_replace(" ", "-", $rangestring);
            $to = substr($rangeend, strpos($rangeend, "end") + 3, 10) . " 23:59:59";
        }
        return new DateKeyword(DateForm::Range, from: $from, to: $to);
    }

    // The value may be a year or a year and month. Dates are node names starting YYYY-MM-DD, so they compare as
    // text: the value is the earliest name in its period and, padded, the latest.
    $value = str_replace("|", "-", str_replace("n", "_", $text));
    return new DateKeyword(DateForm::Value, $value, $value, str_pad($value, 10, "-99"));
}

/**
 * Date field keyword: writes the joins and conditions for the dates read by search_keyword_date_form().
 *
 * - Part: the parts of one search share one join to the configured date field, and search_query_keywords()
 *   combines them into one filter once every keyword is read.
 * - Range: the field must have a date on or after the start and a date on or before the end.
 * - Value: a date field must start with the value; a date range field must have a range overlapping its period.
 *
 * @param Keyword       $keyword Keyword; form is a DateKeyword
 * @param SearchContext $ctx     Search context
 * @param SearchQuery   $query   Query under construction; basic_date_join and basic_date_parts are shared between
 *                               the basicyear/basicmonth/basicday keywords of one search
 */
function search_keyword_date(Keyword $keyword, SearchContext $ctx, SearchQuery $query): void
{
    $date = $keyword->form;
    $c = ++$query->join_count;
    $datefield = $keyword->field['ref'];

    if ($date->form === DateForm::Part) {
        if ($query->basic_date_join === null) {
            // We only want to join once to the date_field
            $query->addJoin(
                " JOIN resource_node rdnf{$c} ON rdnf{$c}.resource=r.ref"
                . " JOIN node rdn{$c} ON rdnf{$c}.node=rdn{$c}.ref AND rdn{$c}.resource_type_field = ?",
                ["i", $ctx->date_field]
            );
            $query->basic_date_join = $c;
        }
        $query->basic_date_parts[$date->part] = $date->value;
        return;
    }

    if ($date->form === DateForm::Range || $keyword->field['type'] == FIELD_TYPE_DATE_RANGE) {
        if ($date->from !== null) {
            search_keyword_date_bound($query, $c, $datefield, ">=", $date->from);
        }
        if ($date->to !== null) {
            search_keyword_date_bound($query, $c, $datefield, "<=", $date->to);
        }
        return;
    }

    $query->addJoin(
        " JOIN resource_node rnd{$c} ON rnd{$c}.resource=r.ref"
        . " JOIN node dn{$c} ON dn{$c}.ref=rnd{$c}.node AND dn{$c}.resource_type_field = ?",
        ["i", $datefield]
    );
    $query->andFilter("dn" . $c . ".name like ?", ["s", $date->value . "%"]);
}

/**
 * Require a date field to hold a date on or after, or on or before, a given date. Dates are node names starting
 * YYYY-MM-DD, so they compare as text.
 *
 * @param SearchQuery $query    Query under construction
 * @param int         $c        Join number of the keyword, for the table aliases
 * @param int         $field    Metadata field ref
 * @param string      $operator ">=" for on or after the date, "<=" for on or before it
 * @param string      $date     Date to compare with
 */
function search_keyword_date_bound(SearchQuery $query, int $c, int $field, string $operator, string $date): void
{
    // The two bounds of one keyword need aliases of their own: "s" for the start and "e" for the end
    $operator = $operator === ">=" ? ">=" : "<=";
    $side = $operator === ">=" ? "s" : "e";
    $query->addJoin(
        " JOIN resource_node drrn{$c}{$side} ON drrn{$c}{$side}.resource=r.ref"
        . " JOIN node drn{$c}{$side} ON drn{$c}{$side}.ref=drrn{$c}{$side}.node"
        . " AND drn{$c}{$side}.resource_type_field = ? AND drn{$c}{$side}.name {$operator} ?",
        ["i", $field, "s", $date]
    );
}

/**
 * Read the bounds of a numeric range keyword: numrangeMIN|MAX, with a "neg" prefix for a negative number.
 *
 * @param string $text Value of the keyword, starting with "numrange"
 *
 * @return NumRangeKeyword
 */
function search_keyword_numrange_form(string $text): NumRangeKeyword
{
    $minmax = explode("|", substr($text, 8));
    return new NumRangeKeyword(
        str_replace("neg", "-", $minmax[0]),
        isset($minmax[1]) ? str_replace("neg", "-", $minmax[1]) : ''
    );
}

/**
 * Numeric range keyword on a text field. With only one bound given the field must equal it.
 *
 * @param Keyword     $keyword Keyword; form is a NumRangeKeyword
 * @param SearchQuery $query   Query under construction
 */
function search_keyword_numrange(Keyword $keyword, SearchQuery $query): void
{
    $c = ++$query->join_count;
    $rangefield = $keyword->field['ref'];
    $min = $keyword->form->min;
    $max = $keyword->form->max;
    if ($max != '' || $min != '') {
        // At least the min or max should be set
        if ($max == '' || $min == '') {
            // if only one number is entered, do a direct search
            $query->andFilter("rnn" . $c . ".name = ? ", ["d", max($min, $max)]);
        } else {
            // else use min and max values as a range search
            $query->andFilter("rnn" . $c . ".name >= ? ", ["d", $min]);
            $query->andFilter("rnn" . $c . ".name <= ? ", ["d", $max]);
        }
    }

    $query->addJoin(
        " JOIN resource_node rrn{$c} ON rrn{$c}.resource=r.ref"
        . " LEFT JOIN node rnn{$c} ON rnn{$c}.ref=rrn{$c}.node AND rnn{$c}.resource_type_field = ?",
        ["i", $rangefield]
    );
}

/**
 * Standard keyword: writes the union or filter for the form read by search_keyword_standard_form().
 *
 * The classified expansion supplies the indexed matches. Only the native matcher generates suggestions
 * and records usage. Missing keyword refs are represented by SEARCH_KEYWORD_NONE in SQL.
 *
 * @param Keyword       $keyword Keyword; form is a StandardKeyword
 * @param SearchContext $ctx     Search context
 * @param SearchQuery   $query   Query under construction
 */
function search_keyword_standard(Keyword $keyword, SearchContext $ctx, SearchQuery $query): void
{
    $form = $keyword->form;
    $text = $form->text;

    $expansion = $keyword->expansion;
    if (
        $expansion->refs === [] && !$form->omit && $form->empty_field === null && !$form->wildcards
        && $keyword->field === null && !$form->non_field->matches() && !$form->or
    ) {
        // No match: suggest dropping the word, or a word that sounds like it
        $soundex = resolve_soundex($text);
        $query->unresolved[$keyword->index] = ($soundex === false) ? "" : "<i>" . $soundex . "</i>";
        return;
    }

    $keyrefs = $expansion->refs ?: [SEARCH_KEYWORD_NONE];
    $query->join_count++;
    $exclude_fields = $ctx->excluded_indexed_fields;

    if ($form->omit) {
        search_keyword_omit($keyrefs, $query, $ctx, $keyword->field['ref'] ?? null);
        return;
    }
    if ($form->empty_field !== null) {
        search_keyword_empty($form, $query);
        return;
    }

    $restriction = search_keyword_restriction($exclude_fields, $ctx, $keyword->field['ref'] ?? null, $form->wildcards);
    $non_field_union = search_keyword_non_field_union($form->non_field);
    if ($form->wildcards) {
        search_keyword_wildcard(
            $text,
            $restriction,
            $non_field_union,
            $query,
            $form->literal_alternatives ? $expansion->refs : null
        );
        return;
    }

    // Alternatives ("red;blue") are OR'd with neighbouring alternative keywords
    $relatedsql = search_keyword_related_sql($expansion->related_refs, $keyword->field);
    $union = search_keyword_union($keyrefs, $relatedsql, $restriction, $non_field_union);
    $query->addUnion(new KeywordUnion($union, search_keyword_or_group($keyword)));

    if ($ctx->stats_logging && !$ctx->go) {
        array_push($query->keywords_used, ...$expansion->usage_refs);
    }
}

/**
 * Read the form of a standard keyword from its text: the "-" prefix, alternatives, !empty and wildcards, with the
 * parts it may be split into and what it matches apart from metadata.
 *
 * @param string        $typed      Keyword as typed, including any field prefix
 * @param string        $text       Text to match: the keyword without its field prefix
 * @param string|null   $field_name Short name of the field the keyword names, if any
 * @param ParsedSearch  $parsed     Parsed search
 * @param SearchContext $ctx        Search context
 *
 * @return StandardKeyword|KeywordKind|SearchStop The form. KeywordKind::Ignored when there is nothing to match: a
 *                                                common word that is not indexed, or an omitted group of
 *                                                alternatives with nothing left in it. KeywordKind::NoMatch for
 *                                                such a group that is not omitted. A stop (do_search() returns
 *                                                false) for an !empty term that names no field, or a field the
 *                                                user cannot see
 */
function search_keyword_standard_form(
    string $typed,
    string $text,
    ?string $field_name,
    ParsedSearch $parsed,
    SearchContext $ctx
): StandardKeyword|KeywordKind|SearchStop {
    $or = count(explode(';', $text)) > 1;
    $alternatives = [];

    # Omit resources containing this keyword?
    $omit = substr($text, 0, 1) == "-";
    if ($omit) {
        $text = substr($text, 1);
    }

    if ($or) {
        // Filter complete alternatives once, for both indexed and literal matching.
        // Keep identifiers containing ignored words (e.g. the.123) intact.
        $alternatives = array_values(array_filter(
            array_map('trim', explode(';', $text)),
            static fn($alternative) => $alternative !== ''
                && !in_array(mb_strtolower($alternative), $ctx->noadd, true)
        ));
        if ($alternatives === []) {
            // An empty positive OR group must not become an unrestricted search.
            return $omit ? KeywordKind::Ignored : KeywordKind::NoMatch;
        }
        $text = implode(';', $alternatives);
    }

    # Search for resources with an empty field, ex: !empty18  or  !emptycaption
    $empty_field = null;
    if (substr($text, 0, 6) == "!empty") {
        $empty_field = search_keyword_empty_field($text);
        if ($empty_field === null) {
            debug("do_search(): !empty search names no field: {$text}");
            return new SearchStop(false, 'invalid_empty_search');
        }
    }

    if (in_array($text, $ctx->noadd)) { # skip common words that are excluded from indexing
        debug("do_search(): skipped common word: {$text}");
        return KeywordKind::Ignored;
    }

    // Punctuated alternatives may not exist as intact indexed keywords.
    // Use the existing RLIKE path to match each value in the field text.
    $literal_alternatives = $or && preg_match('/[^\p{L}\p{N};]/u', $text) === 1;
    if ($ctx->wildcard_always_applied && strpos($text, "*") === false) {
        # Suffix asterisk if none supplied and using $wildcard_always_applied mode.
        $text = $text . "*";
    }
    if (strpos($text, "*") !== false) {
        $literal_alternatives = false;
    }
    $wildcards = $literal_alternatives || strpos($text, "*") !== false;

    // The resource types of an !empty search. An omitted one is matched as an omitted keyword and needs none
    $empty_types = null;
    if ($empty_field !== null && !$omit) {
        $empty_types = search_keyword_empty_types($empty_field, $ctx);
        if ($empty_types instanceof SearchStop) {
            return $empty_types;
        }
    }

    // A keyword holding a configured separator is read as its parts when it is not indexed whole. Not for
    // wildcards with no spaces, nor for an !empty search whose field name may contain a separator
    $separator_parts = null;
    if ($empty_field === null && !$or && !$wildcards && preg_match('/\\s/', $parsed->search) !== 1) {
        $separator_parts = search_keyword_separator_parts($text, $field_name, $ctx->separators);
    }

    return new StandardKeyword(
        $text,
        $omit,
        $empty_field,
        $empty_types,
        $or,
        $alternatives,
        $wildcards,
        $literal_alternatives,
        $separator_parts,
        // The non-field matches are made against the term as typed
        search_keyword_non_field($typed, $parsed, $ctx)
    );
}

/**
 * The field an "!empty18" or "!emptycaption" keyword names.
 *
 * @param string $text Keyword text starting with "!empty"
 *
 * @return int|null Field ref, or null when the keyword names no field or a short name that does not exist
 */
function search_keyword_empty_field(string $text): ?int
{
    $nodatafield = str_replace("!empty", "", $text);
    if (!is_numeric($nodatafield)) {
        $nodatafield = ps_value("SELECT ref value FROM resource_type_field WHERE name = ?", ["s", $nodatafield], "", "schema");
    }
    if ($nodatafield == "" || !is_numeric($nodatafield)) {
        return null;
    }
    return (int) $nodatafield;
}

/**
 * The resource types an !empty search looks at: those that can hold the field, within the types asked for.
 *
 * @param int           $nodatafield Field ref
 * @param SearchContext $ctx         Search context
 *
 * @return array|SearchStop|null Resource type refs; null for every type (a global field with no types asked for);
 *                               an empty list when no searched type can hold the field. A stop (do_search()
 *                               returns false) when the user cannot see the field or it does not exist
 */
function search_keyword_empty_types(int $nodatafield, SearchContext $ctx): array|SearchStop|null
{
    // First check user can see this field
    $exclude_fields = $ctx->excluded_indexed_fields;
    $skipfields = array_merge(is_array($exclude_fields) ? $exclude_fields : [], $ctx->hidden_indexed_fields);
    if (in_array($nodatafield, $skipfields)) {
        return new SearchStop(false, 'no_field_access');
    }

    $selectedrestypes = [];
    $restypes_requested = trim($ctx->restypes);
    if ($restypes_requested !== '' && substr($restypes_requested, 0, 6) !== 'Global') {
        $selectedrestypes = explode(",", $restypes_requested);
    }

    $nodatafieldinfo = get_resource_type_field($nodatafield);
    if (!$nodatafieldinfo) {
        debug("do_search(): !empty search for unknown field {$nodatafield}");
        return new SearchStop(false, 'empty_field_not_found');
    }

    if ((int) $nodatafieldinfo["global"] === 1) {
        // Global field: the candidate resources are those of the selected resource types
        return count($selectedrestypes) > 0 ? $selectedrestypes : null;
    }

    // Non-global field: the candidates are those whose resource type is linked to the field and is selected
    $nodatarestypes = trim((string)$nodatafieldinfo["resource_types"]);
    $nodatarestypes = ($nodatarestypes != "") ? explode(",", $nodatarestypes) : [];
    if (count($selectedrestypes) > 0) {
        return array_values(array_intersect($nodatarestypes, $selectedrestypes));
    }
    return $nodatarestypes;
}

/**
 * Resolve the indexed stem and original spelling without creating keywords. The first ref is the one
 * used for statistics and related keyword lookups, including when only the original spelling exists.
 *
 * @param string $text A term or one alternative
 * @param bool $stemming Whether to include the original spelling alongside a stem
 * @return int[] Distinct refs in lookup order
 */
function search_keyword_variants(string $text, bool $stemming): array
{
    $primary = resolve_keyword($text, false, true, true);
    $refs = $primary === false ? [] : [$primary];
    if ($stemming) {
        $original = resolve_keyword(str_replace('*', '', $text), false, true, false);
        if ($original !== false && $original !== $primary) {
            $refs[] = $original;
        }
    }
    return $refs;
}

/**
 * Resolve a standard term once for native matching and external adapters. Literal alternatives also use
 * indexed matches alongside their pattern. Only positive index searches include related keywords.
 *
 * @param StandardKeyword $form Parsed text, alternatives and matching mode
 * @param SearchContext $ctx Search settings
 * @return KeywordExpansion Indexed matches and usage references
 */
function search_keyword_expand(StandardKeyword $form, SearchContext $ctx): KeywordExpansion
{
    if (!$form->omit && ($form->empty_field !== null || ($form->wildcards && !$form->literal_alternatives))) {
        return new KeywordExpansion();
    }

    $refs = [];
    $usage = [];
    foreach ($form->alternatives as $alternative) {
        $variants = search_keyword_variants($alternative, $ctx->stemming);
        if ($variants !== []) {
            $usage[] = $variants[0];
            array_push($refs, ...$variants);
        }
    }
    if ($form->literal_alternatives && !$form->omit) {
        return new KeywordExpansion($refs);
    }

    $variants = search_keyword_variants(str_replace('*', '', $form->text), $ctx->stemming);
    $related = [];
    if ($variants !== []) {
        // A group can itself be indexed. Its alternatives do not individually expand to related words.
        if (!$form->omit) {
            $related = search_keyword_related_refs($variants[0], $variants[1] ?? null);
        }
        if (!$form->or) {
            $usage = [$variants[0]];
        }
    }
    return new KeywordExpansion(array_values(array_unique([...$variants, ...$refs])), $related, $usage);
}

/**
 * Split a keyword that contains a configured separator into the keywords to process in its place.
 *
 * @param string      $text       Keyword text without any "-" prefix
 * @param string|null $field_name Short name of the field the keyword names, put back on each part; null for none
 * @param array       $separators Configured separator characters
 *
 * @return array|null The parts, or null when the text contains no separator
 */
function search_keyword_separator_parts(string $text, ?string $field_name, array $separators): ?array
{
    foreach ($separators as $separator) {
        if (strpos($text, $separator) !== false) {
            $keyword_split = split_keywords($text);
            if ($field_name !== null) {
                $keyword_split = array_map(prefix_value($field_name . ":"), $keyword_split);
            }
            return $keyword_split;
        }
    }
    return null;
}

/**
 * Exclude the resources matching a keyword (the "-keyword" form).
 *
 * @param array              $keyrefs   Keyword refs, alternatives and the term as typed with stemming
 * @param SearchQuery        $query     Query under construction
 * @param SearchContext|null $ctx       Matching scope; null retains the legacy unscoped helper behaviour
 * @param int|null           $field_ref Explicit field restriction, when supplied
 *
 * @return void
 */
function search_keyword_omit(array $keyrefs, SearchQuery $query, ?SearchContext $ctx = null, ?int $field_ref = null): void
{
    # Exclude matching resources from query (omit feature): check that keyword does not exist via
    # resource_node->node_keyword relationship
    $restriction = $ctx === null ? new PreparedStatementQuery() : search_keyword_restriction(
        $ctx->excluded_indexed_fields,
        $ctx,
        $field_ref,
        false,
        'node_keyword'
    );
    $query->andFilter(
        "`r`.`ref` NOT IN (SELECT `resource` FROM `resource_node`"
        . " JOIN `node_keyword` ON `resource_node`.`node`=`node_keyword`.`node`"
        . " WHERE `resource_node`.`resource`=`r`.`ref` AND `node_keyword`.`keyword` IN ("
        . ps_param_insert(count($keyrefs)) . ")" . $restriction->sql . ")",
        array_merge(ps_param_fill($keyrefs, 'i'), $restriction->parameters)
    );
}

/**
 * Build the union member for a plain keyword: the resources holding a node indexed under the keyword, one of its
 * alternatives or a related keyword.
 *
 * @param array                  $keyrefs         Keyword refs: the keyword, its alternatives and, with stemming,
 *                                                the term as typed
 * @param PreparedStatementQuery $related         Related keyword clause from search_keyword_related_sql()
 * @param PreparedStatementQuery $restriction     Field restriction from search_keyword_restriction()
 * @param PreparedStatementQuery $non_field_union UNION members from search_keyword_non_field_union()
 *
 * @return PreparedStatementQuery
 */
function search_keyword_union(
    array $keyrefs,
    PreparedStatementQuery $related,
    PreparedStatementQuery $restriction,
    PreparedStatementQuery $non_field_union
): PreparedStatementQuery {
    // ----- resource_node -> node_keyword sub query -----
    $union = new PreparedStatementQuery();
    $union->sql = " SELECT resource, [bit_or_condition] hit_count AS score"
        . " FROM resource_node rn[union_index]"
        . " WHERE rn[union_index].node IN (SELECT node FROM `node_keyword` nk[union_index]"
        . " WHERE ((nk[union_index].keyword IN (" . ps_param_insert(count($keyrefs)) . ") "
        . $related->sql . ") " . $restriction->sql . ")"
        . ") GROUP BY resource "
        . $non_field_union->sql;

    $union->parameters = array_merge(
        ps_param_fill($keyrefs, "i"),
        $related->parameters,
        $restriction->parameters
    );
    if ($non_field_union->sql != "") {
        $union->parameters = array_merge($union->parameters, $non_field_union->parameters);
    }
    return $union;
}

/**
 * Resolve related keywords, including indexed stems of words related to the original spelling.
 *
 * @param int $keyref Primary keyword ref
 * @param int|null $original_keyref Original spelling when distinct from the stem
 * @return int[] Related keyword refs
 */
function search_keyword_related_refs(int $keyref, ?int $original_keyref): array
{
    $related = get_related_keywords($keyref);
    if ($original_keyref === null) {
        return $related;
    }

    $original_related = get_related_keywords($original_keyref);
    if ($original_related === []) {
        return $related;
    }

    $words = ps_array(
        'SELECT keyword AS `value` FROM keyword WHERE ref IN (' . ps_param_insert(count($original_related)) . ')',
        ps_param_fill($original_related, 'i')
    );
    foreach ($words as $word) {
        // Only include stems that are already indexed.
        $stem = GetStem(mb_strtolower(trim($word), 'UTF-8'));
        $ref = resolve_keyword($stem, false, false, false);
        if ($ref !== false) {
            $related[] = $ref;
        }
    }
    return array_values(array_unique($related));
}

/**
 * Render related keyword membership within the term's field scope.
 *
 * @param int[] $related Related keyword refs
 * @param array|null $field Named field restriction, if present
 * @return PreparedStatementQuery Empty when there are no related words
 */
function search_keyword_related_sql(array $related, ?array $field): PreparedStatementQuery
{
    $relatedsql = new PreparedStatementQuery();
    if (count($related) > 0) {
        $relatedsql->sql .= " OR (nk[union_index].keyword IN (" . ps_param_insert(count($related)) . ")";
        $relatedsql->parameters = array_merge($relatedsql->parameters, ps_param_fill($related, "i"));
        if ($field !== null) {
            $relatedsql->sql .= " AND nk[union_index].node IN (SELECT ref FROM node WHERE resource_type_field = ? )";
            $relatedsql->parameters[] = "i";
            $relatedsql->parameters[] = $field['ref'];
        }
        $relatedsql->sql .= ")";
    }
    return $relatedsql;
}

/**
 * Build the clause restricting a keyword union to fields the user may search: fields excluded by the
 * excludefieldsfromkeywordsearch hook, hidden indexed fields, and the field named in a field specific keyword.
 *
 * Wildcard unions select from node, so the clause refers to resource_type_field directly; other unions select
 * from a node_keyword alias (nk[union_index] for a standard keyword, nk_[union_index]_N for the Nth word of a
 * phrase) and restrict its node with a sub query.
 *
 * @param mixed         $exclude_fields Field refs returned by the excludefieldsfromkeywordsearch hook (false when none)
 * @param SearchContext $ctx            Search context
 * @param int|null      $field_ref      Field named in the keyword, if any
 * @param bool          $wildcards      True for a wildcard union
 * @param string        $node_alias     node_keyword alias whose node is restricted; ignored for a wildcard union
 *
 * @return PreparedStatementQuery Clause starting with " AND ", or empty
 */
function search_keyword_restriction(
    $exclude_fields,
    SearchContext $ctx,
    ?int $field_ref,
    bool $wildcards,
    string $node_alias = "nk[union_index]"
): PreparedStatementQuery {
    $clause = new PreparedStatementQuery();
    if (!empty($exclude_fields)) {
        if ($wildcards) {
            $clause->sql .= " AND resource_type_field NOT IN (" . ps_param_insert(count($exclude_fields)) . ")";
        } else {
            $clause->sql .= " AND " . $node_alias . ".node NOT IN (SELECT ref FROM node WHERE resource_type_field IN ("
                . ps_param_insert(count($exclude_fields)) . "))";
        }
        $clause->parameters = array_merge($clause->parameters, ps_param_fill($exclude_fields, "i"));
    }
    if (count($ctx->hidden_indexed_fields) > 0) {
        if ($wildcards) {
            $clause->sql .= " AND resource_type_field NOT IN ("
                . ps_param_insert(count($ctx->hidden_indexed_fields)) . ")";
        } else {
            $clause->sql .= " AND " . $node_alias
                . ".node NOT IN (SELECT ref FROM node WHERE node.resource_type_field IN ("
                . ps_param_insert(count($ctx->hidden_indexed_fields)) . "))";
        }
        $clause->parameters = array_merge($clause->parameters, ps_param_fill($ctx->hidden_indexed_fields, "i"));
    }
    if ($field_ref !== null) {
        // Search is looking for a keyword in a specified field
        if ($wildcards) {
            $clause->sql .= " AND resource_type_field = ?";
        } else {
            $clause->sql .= " AND " . $node_alias
                . ".node IN (SELECT ref FROM node WHERE node.resource_type_field = ?)";
        }
        $clause->parameters = array_merge($clause->parameters, ["i", $field_ref]);
    }
    return $clause;
}

/**
 * !empty keyword: resources with no value in the field, within the resource types read by
 * search_keyword_empty_types().
 *
 * @param StandardKeyword $form  Form of the keyword; empty_field and empty_types are read
 * @param SearchQuery     $query Query under construction
 */
function search_keyword_empty(StandardKeyword $form, SearchQuery $query): void
{
    $restypesql = new PreparedStatementQuery();
    if ($form->empty_types === []) {
        // No searched resource type can hold the field, so there is no candidate resource
        $restypesql->sql = " AND 1=0";
    } elseif ($form->empty_types !== null) {
        $restypesql->sql = " AND r[union_index].resource_type IN ("
            . ps_param_insert(count($form->empty_types)) . ")";
        $restypesql->parameters = ps_param_fill($form->empty_types, "i");
    }

    // Check that nodes are empty. The resource type condition limits the candidates, so it belongs to the outer
    // query: inside the subquery it would let through every resource of another type.
    $union = new PreparedStatementQuery();
    $union->sql = "SELECT ref AS resource, [bit_or_condition] 1 AS score FROM resource r[union_index]"
        . " WHERE r[union_index].ref NOT IN ("
        . " SELECT rn.resource FROM node n RIGHT JOIN resource_node rn ON rn.node=n.ref"
        . " WHERE n.resource_type_field = ?"
        . " GROUP BY rn.resource )"
        . $restypesql->sql;
    $union->parameters = array_merge(["i", $form->empty_field], $restypesql->parameters);
    $query->addUnion(new KeywordUnion($union, false));
}

/**
 * Wildcard keyword: matched against node names with a full text search where possible, otherwise a LIKE on the
 * keyword table or a word-boundary RLIKE on node names. Each of the three builds its union in its own function.
 *
 * Alternatives that contain punctuation ("123.456;234.567") also come here, without a wildcard. Such values may
 * not exist as intact indexed keywords, so each one is matched in the node names by the RLIKE path, together with
 * any of the alternatives that are indexed.
 *
 * @param string                 $text                 Keyword with "*" wildcards, or literal alternatives
 * @param PreparedStatementQuery $restriction          Field restriction clause from search_keyword_restriction()
 * @param PreparedStatementQuery $non_field_union      Non-field UNION members from the Keyword
 * @param SearchQuery            $query                Query under construction
 * @param array|null             $literal_alternatives Keyword refs of the indexed alternatives when $text is a
 *                                                     list of literal alternatives, otherwise null
 */
function search_keyword_wildcard(
    string $text,
    PreparedStatementQuery $restriction,
    PreparedStatementQuery $non_field_union,
    SearchQuery $query,
    ?array $literal_alternatives = null
): void {
    preg_match_all('/
                                (?=             # Positive lookahead
                                    [a-zA-Z0-9] # Match a single character that is a letter or digit
                                )
                                [a-zA-Z0-9*]{3,}   # Match a group of 3 or more characters that are letters, digits, or asterisks
                                /x', $text, $matches);
    $stop_words = search_keyword_stop_words($matches[0]);

    // Literal alternatives are always matched in the node names by the RLIKE path
    $literal = $literal_alternatives !== null;
    if (
        !$literal
        && substr($text, 0, 1) != "*"
        && strlen(trim($text, '*')) >= 3
        && preg_match('/[-+@<>().;\/]/', $text) !== 1
        && empty($stop_words)
    ) {
        // Use fulltext search as a preference, but not if
        // there is a leading wildcard
        // or the search is too short
        // or the search contains any of +,-,@,<,>,(,),.,;,/
        // or contains any words InnoDB considers a stop word
        $union = search_keyword_wildcard_fulltext($text, $restriction, $non_field_union);
    } elseif (!$literal && preg_match('/\W/', str_replace("*", "", $text)) !== 1) {
        // Use a LIKE search, unless there is any whitespace
        $union = search_keyword_wildcard_like($text, $restriction, $non_field_union);
    } else {
        // Use RLIKE to search between word boundaries in the node names
        $union = search_keyword_wildcard_regex($text, $restriction, $non_field_union, $stop_words, $literal_alternatives);
    }
    $query->addUnion(new KeywordUnion($union, false));
}

/**
 * Wildcard union using a full text search of node names.
 *
 * @param string                 $keyword         Keyword with "*" wildcards
 * @param PreparedStatementQuery $restriction     Field restriction clause
 * @param PreparedStatementQuery $non_field_union Non-field UNION members
 *
 * @return PreparedStatementQuery
 */
function search_keyword_wildcard_fulltext(
    string $keyword,
    PreparedStatementQuery $restriction,
    PreparedStatementQuery $non_field_union
): PreparedStatementQuery {
    return new PreparedStatementQuery(
        " SELECT resource, [bit_or_condition] hit_count AS score"
            . " FROM resource_node rn[union_index]"
            . " WHERE rn[union_index].node IN (SELECT ref FROM `node` WHERE MATCH(name) AGAINST (? IN BOOLEAN MODE) "
            . $restriction->sql . ") GROUP BY resource "
            . $non_field_union->sql,
        search_keyword_wildcard_parameters(["s", "+" . $keyword], $restriction, $non_field_union)
    );
}

/**
 * Wildcard union using LIKE on the keyword table, for a keyword made of word characters only.
 *
 * @param string                 $keyword         Keyword with "*" wildcards
 * @param PreparedStatementQuery $restriction     Field restriction clause
 * @param PreparedStatementQuery $non_field_union Non-field UNION members
 *
 * @return PreparedStatementQuery
 */
function search_keyword_wildcard_like(
    string $keyword,
    PreparedStatementQuery $restriction,
    PreparedStatementQuery $non_field_union
): PreparedStatementQuery {
    return new PreparedStatementQuery(
        " SELECT resource, [bit_or_condition] hit_count AS score"
            . " FROM resource_node rn[union_index]"
            . " WHERE rn[union_index].node IN (SELECT n.ref FROM keyword k"
            . " JOIN node_keyword nk ON nk.keyword=k.ref JOIN `node` n ON n.ref=nk.node"
            . " WHERE k.keyword LIKE ? " . $restriction->sql . ") GROUP BY resource "
            . $non_field_union->sql,
        search_keyword_wildcard_parameters(["s", str_replace("*", "%", $keyword)], $restriction, $non_field_union)
    );
}

/**
 * Wildcard union using RLIKE between word boundaries in node names, with a full text prefilter where that is safe.
 * Literal alternatives are matched here too, alongside those that are indexed.
 *
 * @param string                 $keyword              Keyword with "*" wildcards, or literal alternatives
 * @param PreparedStatementQuery $restriction          Field restriction clause
 * @param PreparedStatementQuery $non_field_union      Non-field UNION members
 * @param array                  $stop_words           InnoDB stop words found in the keyword
 * @param array|null             $literal_alternatives Keyword refs of the indexed alternatives, or null when the
 *                                                     keyword is not a list of literal alternatives
 *
 * @return PreparedStatementQuery
 */
function search_keyword_wildcard_regex(
    string $keyword,
    PreparedStatementQuery $restriction,
    PreparedStatementQuery $non_field_union,
    array $stop_words,
    ?array $literal_alternatives
): PreparedStatementQuery {
    $sql = "SELECT resource, [bit_or_condition] SUM(hit_count) AS score"
        . " FROM resource_node rn[union_index]"
        . " WHERE rn[union_index].node IN (SELECT ref FROM `node` WHERE ";
    $parameters = [];

    // Full text matching is used to reduce the rows checked by regex where possible.
    // Literal OR matches must not depend on database full-text tokenisation.
    // ASCII fragments of Unicode words are also unsafe prefilter terms.
    $prefilter = '';
    if ($literal_alternatives === null && preg_match('/[^\x00-\x7F]/', $keyword) === 0) {
        $prefilter = search_keyword_wildcard_prefilter($keyword, $stop_words);
    }
    if ($prefilter !== '') {
        $sql .= "MATCH(name) AGAINST (? IN BOOLEAN MODE) AND ";
        $parameters = ['s', $prefilter];
    }

    $sql .= "(name RLIKE ?";
    $literal_alternative_parameters = [];
    if ($literal_alternatives !== null && count($literal_alternatives) > 0) {
        // Keep stemmed, normalised and verbatim index matches alongside literals.
        $sql .= ' OR ref IN (SELECT node FROM node_keyword WHERE keyword IN ('
            . ps_param_insert(count($literal_alternatives)) . '))';
        $literal_alternative_parameters = ps_param_fill($literal_alternatives, 'i');
    }
    $sql .= ') ' . $restriction->sql . ") GROUP BY resource " . $non_field_union->sql;

    return new PreparedStatementQuery(
        $sql,
        search_keyword_wildcard_parameters(
            array_merge($parameters, ["s", prepare_regex_search_string($keyword)], $literal_alternative_parameters),
            $restriction,
            $non_field_union
        )
    );
}

/**
 * The boolean full text query that narrows the rows an RLIKE has to check: every alternative must contain each of
 * its words of three or more characters.
 *
 * @param string $keyword    Keyword, with alternatives separated by ";"
 * @param array  $stop_words InnoDB stop words found in the keyword
 *
 * @return string The query, or an empty string when any alternative has no word the prefilter can use
 */
function search_keyword_wildcard_prefilter(string $keyword, array $stop_words): string
{
    $pattern = '/
                                        (
                                        (?<![a-zA-Z0-9_*]) # Exclude word fragments following a wildcard
                                        [a-zA-Z0-9_] # First character cannot be a wildcard
                                        [a-zA-Z0-9_*]{2,} # Must be three characters long for full text min length
                                        )
                                        /x';
    $boolean_terms = [];
    foreach (explode(";", $keyword) as $or_part) {
        $or_part = trim($or_part);
        if (empty($or_part)) {
            // At least one part of the OR terms lacks enough words to prefilter
            return '';
        }
        $and_matches = [];
        if (preg_match_all($pattern, $or_part, $matches)) {
            foreach (array_unique($matches[1]) as $match) {
                if (preg_match('/[a-zA-Z0-9_]{3,}/', $match) && !in_array($match, $stop_words)) {
                    $and_matches[] = '+' . $match; // + means required
                }
            }
        }
        if (empty($and_matches)) {
            // Every alternative must be represented in the prefilter.
            return '';
        }
        $boolean_terms[] = '(' . implode(" ", $and_matches) . ')';
    }
    return implode(' ', $boolean_terms);
}

/**
 * The parameters of a wildcard union in placeholder order: those of the match itself, the field restriction, then
 * the non-field UNION members when there are any.
 *
 * @param array                  $match           Parameters of the match (type/value pairs)
 * @param PreparedStatementQuery $restriction     Field restriction clause
 * @param PreparedStatementQuery $non_field_union Non-field UNION members
 *
 * @return array
 */
function search_keyword_wildcard_parameters(
    array $match,
    PreparedStatementQuery $restriction,
    PreparedStatementQuery $non_field_union
): array {
    $parameters = array_merge($match, $restriction->parameters);
    if ($non_field_union->sql != "") {
        $parameters = array_merge($parameters, $non_field_union->parameters);
    }
    return $parameters;
}

/**
 * InnoDB full text stop words matching any of the given wildcard patterns. A full text search for a stop word
 * returns nothing, so wildcard keywords containing one use a LIKE or RLIKE search instead.
 *
 * The stop word list is fixed for the server, so it is read once per process.
 *
 * @param array $patterns Letters, digits and "*" wildcards, as matched in the keyword
 *
 * @return array Matching stop words; empty when $patterns is empty
 */
function search_keyword_stop_words(array $patterns): array
{
    static $stop_words = null;
    if ($patterns === []) {
        return [];
    }
    if ($stop_words === null) {
        $stop_words = ps_array("SELECT value FROM INFORMATION_SCHEMA.INNODB_FT_DEFAULT_STOPWORD", []);
    }
    $regexes = array_map(fn($pattern) => '/^' . str_replace('\*', '.*', preg_quote($pattern, '/')) . '$/i', $patterns);
    return array_values(array_filter($stop_words, function ($word) use ($regexes) {
        foreach ($regexes as $regex) {
            if (preg_match($regex, $word)) {
                return true;
            }
        }
        return false;
    }));
}

/**
 * Read a phrase keyword: its words, and whether it is omitted.
 *
 * @param string        $text           The quoted string, including its quotes and any "-" prefix, or the unquoted
 *                                      value of a field specific phrase
 * @param bool          $field_specific Whether $text is the value of a field specific phrase
 * @param SearchContext $ctx            Search context
 *
 * @return PhraseKeyword
 */
function search_keyword_phrase_form(string $text, bool $field_specific, SearchContext $ctx): PhraseKeyword
{
    $words = [];
    $steps = [];
    $step = 1;
    foreach (split_keywords($field_specific ? $text : substr($text, 1, -1)) as $word) {
        if (in_array($word, $ctx->noadd)) {
            // A common word that is not indexed is skipped, and the next word is allowed one position further on.
            // Useful for quoted searches such as "black and white", where "and" is a skipped keyword.
            ++$step;
            continue;
        }
        $words[] = $word;
        $steps[] = $step;
        $step = 1;
    }
    return new PhraseKeyword($words, $steps, substr($text, 0, 1) == "-");
}

/**
 * Phrase keyword: a quoted string whose words must appear in sequence within one node (skipping words that are
 * excluded from indexing). With a "-" prefix, resources containing the phrase are excluded instead.
 *
 * @param Keyword       $keyword Keyword; form is a PhraseKeyword
 * @param SearchContext $ctx     Search context
 * @param SearchQuery   $query   Query under construction
 */
function search_keyword_phrase(Keyword $keyword, SearchContext $ctx, SearchQuery $query): void
{
    $phrase = $keyword->form;
    $quotedfieldid = $keyword->field !== null ? (int)$keyword->field['ref'] : null;
    $exclude_fields = $ctx->excluded_indexed_fields;

    $fixedunion = new PreparedStatementQuery();
    $fixedunioncondition = new PreparedStatementQuery();
    foreach ($phrase->words as $position => $quotedkeyword) {
        $qk = $position + 1;
        $keyref = resolve_keyword($quotedkeyword, false, true, false); # Resolve keyword.
        if ($keyref === false) {
            // A word that is not indexed matches nothing. Use the ref of no keyword: a search must not add
            // rows to the keyword table.
            $keyref = SEARCH_KEYWORD_NONE;
        }

        // Table aliases for this keyword's resource_node and node_keyword rows; [union_index] is filled in below
        $rn = "rn_[union_index]_" . $qk;
        $nk = "nk_[union_index]_" . $qk;
        $restriction = search_keyword_restriction($exclude_fields, $ctx, $quotedfieldid, false, $nk);

        if ($qk == 1) {
            // Add code to find matching nodes in resource_node
            $fixedunion->sql = " SELECT {$rn}.resource, [bit_or_condition] {$rn}.hit_count AS score FROM resource_node {$rn}"
                . " LEFT OUTER JOIN `node_keyword` {$nk} ON {$rn}.node={$nk}.node AND ({$nk}.keyword = ? )";
            $fixedunion->parameters = array_merge($fixedunion->parameters, ["i", $keyref]);

            $fixedunioncondition->sql = "{$nk}.keyword = ? " . $restriction->sql;
            $fixedunioncondition->parameters = array_merge(["i", $keyref], $restriction->parameters);
        } else {
            # For keywords other than the first one, check the position is next to the previous keyword.
            # Also check these occurances are within the same field.
            $nk_previous = "nk_[union_index]_" . ($qk - 1);
            $fixedunion->sql .= " JOIN `node_keyword` {$nk} ON {$nk}.node = {$nk_previous}.node AND {$nk}.keyword = ?"
                . " AND  {$nk}.position={$nk_previous}.position+" . $phrase->steps[$position];
            array_push($fixedunion->parameters, "i", $keyref);
        }
    }

    if (trim($fixedunioncondition->sql) != "") {
        if ($phrase->omit) {
            # Instead of adding to the union, filter out resources that do contain the quoted string.
            $filter = str_replace(
                "[bit_or_condition]",
                "",
                " r.ref NOT IN (SELECT resource FROM (" . $fixedunion->sql . " WHERE " . $fixedunioncondition->sql
                    . ") qfilter[union_index]) "
            );
            $query->andFilter(
                str_replace("[union_index]", $keyword->index + 1, $filter),
                array_merge($fixedunion->parameters, $fixedunioncondition->parameters)
            );
        } else {
            $union = new PreparedStatementQuery();
            $union->sql = $fixedunion->sql . " WHERE " . $fixedunioncondition->sql . " GROUP BY resource ";
            $union->parameters = array_merge($fixedunion->parameters, $fixedunioncondition->parameters);
            $query->addUnion(new KeywordUnion($union, false));
        }
    }
    $query->join_count++;
}
