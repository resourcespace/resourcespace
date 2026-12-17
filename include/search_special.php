<?php

/**
 * Special searches for do_search().
 *
 * A special search answers instead of the standard keyword query: the "!" searches ("!collection123", "!last50",
 * "!properties..."), a resource ID when $config_search_for_number is set, and any search a plugin claims through
 * the addspecialsearch hook.
 *
 * A special search is read first and built second. search_special_term() reads the search string once into a
 * SpecialSearchTerm: which core special search it is and the values it names, with no SQL. Each core search then
 * has a builder function that takes the SpecialSearch, holding that term and the query fragments do_search()
 * prepared, and fills in its SQL template. search_special_builder() picks the builder, search_special_build() runs
 * it and the plugin hook, and search_special_finish() turns the template into the query to run. search_special()
 * in search_functions.php keeps the previous signature and wraps the three.
 */

define('SEARCH_SPECIAL_REPORT_PATTERN', '/^!report(\d+)(p[-1\d]+)?(d\d+)?(fy\d{4})?(fm\d{2})?(fd\d{2})?(ty\d{4})?(tm\d{2})?(td\d{2})?/i');

/**
 * A core special search as read from the search string: its name and the values the string gives it.
 */
final class SpecialSearchTerm
{
    /** Membership restriction shared by the native builder and candidate validation. */
    public readonly ?array $condition;

    /**
     * @param string $name   The identifier without the "!", for example "collection" or "last". The builder
     *                       function is search_special_<name>()
     * @param array  $values What the search string names, keyed as search_special_term_values() lists for each
     *                       search. The values are as typed; a builder checks them where it needs to
     */
    public function __construct(
        public readonly string $name,
        public readonly array $values = [],
    ) {
        $this->condition = $name === 'list'
            ? ($values['resources'] === []
                ? search_condition('ref', 'is_null')
                : search_condition('ref', 'in', $values['resources']))
            : null;
    }
}

/**
 * The inputs a special search builder works from and the query template it produces.
 *
 * The template keeps the [SELECT_SQL], [GROUP_BY_SQL] and [ORDER_BY_SQL] placeholders that search_special_finish()
 * fills in, so that one template serves the full query, the reduced refs-only query and the count query. A builder
 * may also rewrite the select list and the ORDER BY, and the four output properties carry what the finish step
 * needs beyond the template.
 */
final class SpecialSearch
{
    /** @var PreparedStatementQuery The query template; empty until a builder or a plugin fills it */
    public PreparedStatementQuery $sql;

    /** @var array Parameters bound inside the ORDER BY clause, appended after the template's own */
    public array $order_by_params = [];

    /** @var int|null Hard limit on the number of rows the search may return */
    public ?int $hard_limit = null;

    /** Unmodified collection template eligible for a count of resource IDs alone. */
    public ?string $collection_count_sql = null;

    /** @var bool Whether the count query may be cached */
    public bool $cache_count = false;

    /**
     * @param string                 $search             Search string, starting with the special search identifier
     * @param PreparedStatementQuery $select             Select list; builders prepend their score column to it
     * @param PreparedStatementQuery $join               JOIN fragment of the standard query
     * @param PreparedStatementQuery $filter             WHERE fragment built by search_query_filter()
     * @param string                 $prefix             SQL wrapped around the query, e.g. for disk usage
     * @param string                 $suffix             SQL appended after the query
     * @param string                 $order_by           Resolved ORDER BY clause
     * @param string                 $requested_order_by Ordering as the caller requested it, e.g. "relevance"
     * @param array                  $archive            Archive states being searched
     * @param bool                   $return_disk_usage  Whether the caller wants disk usage rather than rows
     * @param SpecialSearchTerm|null $term               The search as search_special_term() reads it; null when it
     *                                                   is not a core special search
     * @param PreparedStatementQuery|null $plugin_filter Conditions to keep when replacing the core filter.
     * @param PreparedStatementQuery[] $plugin_joins     Dependencies to keep when replacing the core joins.
     */
    public function __construct(
        public string $search,
        public PreparedStatementQuery $select,
        public PreparedStatementQuery $join,
        public PreparedStatementQuery $filter,
        public string $prefix,
        public string $suffix,
        public string $order_by,
        public string $requested_order_by,
        public array $archive,
        public bool $return_disk_usage,
        public readonly ?SpecialSearchTerm $term,
        public readonly ?PreparedStatementQuery $plugin_filter = null,
        public readonly array $plugin_joins = [],
    ) {
        $this->sql = new PreparedStatementQuery();
    }

    /**
     * Retain plugin conditions when a special search supplies its own visibility rules.
     *
     * @param PreparedStatementQuery $filter Replacement core predicate.
     *
     * @return PreparedStatementQuery Combined predicate with parameters in SQL order.
     */
    public function replacementFilter(PreparedStatementQuery $filter): PreparedStatementQuery
    {
        return $this->plugin_filter === null
            ? $filter
            : $filter->withStatement(new PreparedStatementQuery(' AND '), $this->plugin_filter);
    }
}

/**
 * Answer a special search: build its query and run it.
 *
 * @param SpecialSearch $s                The search and the query fragments do_search() prepared
 * @param int|array     $fetchrows        Rows to fetch, or a [offset, count] chunk; see setup_search_chunks()
 * @param bool          $return_refs_only Run the reduced query that returns resource references only
 * @param bool          $returnsql        Return the query instead of running it
 *
 * @return array|PreparedStatementQuery|false The result rows (or the total/data structure for a chunked search),
 *                                            the query with $returnsql, or false when this is not a special search
 */
function search_special_execute(SpecialSearch $s, int|array $fetchrows, bool $return_refs_only, bool $returnsql): array|PreparedStatementQuery|false
{
    $built = search_special_build($s);
    if ($built === null) {
        return false;
    }
    if ($built instanceof SearchStop) {
        return $built->result;
    }
    return search_special_finish($built, $fetchrows, $return_refs_only, $returnsql);
}

/**
 * Say which archive states a search covers, for the base filter (search_query_filter_archive()).
 *
 * This sits beside search_special_builder() so that a special search's dispatch and its archive handling are
 * read, and changed, together. It tests the search string rather than the chosen builder because the rule also
 * holds when keywords follow the identifier, and because "integrityfail" is matched anywhere in the search, as
 * it always has been.
 *
 * @param string $search Search string
 *
 * @return SearchArchiveStates Requested for every search not listed here, including standard searches
 */
function search_special_archive_states(string $search): SearchArchiveStates
{
    return match (true) {
        // Members of a collection or list, and pending resources, are found whatever their state
        str_starts_with($search, "!collection"),
        str_starts_with($search, "!list"),
        str_starts_with($search, "!archivepending"),
        str_starts_with($search, "!userpending") => SearchArchiveStates::Any,
        // Related resources (which covers "!relatedpushed"), field data and integrity failures in any workflow state
        str_starts_with($search, "!related"),
        str_starts_with($search, "!hasdata"),
        str_contains($search, "integrityfail") => SearchArchiveStates::AllWorkflow,
        default => SearchArchiveStates::Requested,
    };
}

/**
 * Read a search string as a core special search.
 *
 * The order of the checks matters where identifiers share a prefix: "!listall" is read as "list", "!relatedpushed"
 * must come before "!related" and "!colourkey" before "!colour". Searches that only match the whole string
 * ("!images", "!locked") fall through to the standard query when keywords follow them.
 *
 * @param string $search Search string
 *
 * @return SpecialSearchTerm|null Null when this is not a core special search
 */
function search_special_term(string $search): ?SpecialSearchTerm
{
    global $config_search_for_number;

    $name = match (true) {
        str_starts_with($search, "!last") => "last",
        str_starts_with($search, "!nodownloads") => "nodownloads",
        str_starts_with($search, "!duplicates") => "duplicates",
        str_starts_with($search, "!collection") => "collection",
        str_starts_with($search, "!relatedpushed") => "relatedpushed",
        str_starts_with($search, "!related") => "related",
        str_starts_with($search, "!geo") => "geo",
        str_starts_with($search, "!colourkey") => "colourkey",
        str_starts_with($search, "!colour") => "colour",
        str_starts_with($search, "!rgb") => "rgb",
        str_starts_with($search, "!nopreview") => "nopreview",
        ($config_search_for_number && is_numeric($search)) || str_starts_with($search, "!resource") => "resource",
        str_starts_with($search, "!archivepending") => "archivepending",
        str_starts_with($search, "!userpending") => "userpending",
        str_starts_with($search, "!contributions") => "contributions",
        $search == "!images" => "images",
        str_starts_with($search, "!unused") => "unused",
        str_starts_with($search, "!list") => "list",
        str_starts_with($search, "!hasdata") => "hasdata",
        str_starts_with($search, "!properties") => "properties",
        $search == "!integrityfail" => "integrityfail",
        $search == "!locked" => "locked",
        $search == "!noningested" => "noningested",
        preg_match(SEARCH_SPECIAL_REPORT_PATTERN, $search) === 1 => "report",
        default => null,
    };
    return $name === null ? null : new SpecialSearchTerm($name, search_special_term_values($name, $search));
}

/**
 * The values a special search string names. Only the first word of the string is read, apart from "geo", "hasdata"
 * and "report"; any further words are keywords.
 *
 * - last: count (int; null when the string gives no whole number)
 * - duplicates: resource ("" for the duplicates of every resource)
 * - collection: collection (int, 0 when the string gives no number)
 * - related, relatedpushed: resource
 * - geo: bottom_left and top_right, each [latitude, longitude]; both null when the string gives no box
 * - colourkey: key
 * - colour: colour
 * - rgb: rgb, as [red, green, blue]
 * - resource: resource (the digits of the string)
 * - contributions: user
 * - list: resources (the refs that are whole numbers), all (true for "!listall")
 * - hasdata: field (int)
 * - properties: properties, a list of [name, value] pairs; a part that is not one "name:value" is left out
 * - report: report, and period with the keys period, period_days, from-y, from-m, from-d, to-y, to-m and to-d
 *   for the parts given
 *
 * The other searches (nodownloads, nopreview, archivepending, userpending, images, unused, integrityfail, locked,
 * noningested) name nothing.
 *
 * @param string $name   Name from search_special_term()
 * @param string $search Search string
 *
 * @return array
 */
function search_special_term_values(string $name, string $search): array
{
    $first_word = explode(" ", $search)[0];

    switch ($name) {
        case "last":
            // The number runs to the first comma. Anything else there, a second word included, is not a number
            $last = str_replace("!last", "", explode(",", $search)[0]);
            return ["count" => is_int_loose($last) ? (int) $last : null];

        case "duplicates":
            return ["resource" => explode(",", str_replace("!duplicates", "", $first_word))[0]]; // just get the number

        case "collection":
            return ["collection" => search_special_collection_ref($search)];

        case "relatedpushed":
        case "related":
            return ["resource" => str_replace("!" . $name, "", $first_word)];

        case "geo":
            # Specially encoded string to avoid keyword splitting
            $geo = explode("t", str_replace(array("m","p"), array("-","."), substr($search, 4)));
            if (empty($geo[0]) || empty($geo[1])) {
                return ["bottom_left" => null, "top_right" => null];
            }
            return ["bottom_left" => explode("b", $geo[0]), "top_right" => explode("b", $geo[1])];

        case "colourkey":
            return ["key" => str_replace("!colourkey", "", $first_word)];

        case "colour":
            return ["colour" => str_replace("!colour", "", $first_word)];

        case "rgb":
            return ["rgb" => explode(",", explode(":", $search)[1] ?? "")];

        case "resource":
            return ["resource" => preg_replace("/[^0-9]/", "", $search)];

        case "contributions":
            return ["user" => str_replace("!contributions", "", $first_word)];

        case "list":
            $all = str_starts_with($search, "!listall");
            $resources = str_replace($all ? "!listall" : "!list", "", $first_word);
            $resources = explode(",", $resources); // Separate out any additional keywords
            return ["resources" => array_filter(explode(":", $resources[0]), "is_int_loose"), "all" => $all];

        case "hasdata":
            return ["field" => intval(trim(substr($search, 8)))];

        case "properties":
            // Note: in order to combine special searches with normal searches, these are separated by space (" ")
            $properties = [];
            foreach (explode(';', substr($first_word, 11)) as $property) {
                $propertycheck = explode(":", $property);
                if (count($propertycheck) == 2) {
                    $properties[] = $propertycheck;
                }
            }
            return ["properties" => $properties];

        case "report":
            preg_match(SEARCH_SPECIAL_REPORT_PATTERN, $search, $report_search_data);
            $period = [];
            $names = ['period', 'period_days', 'from-y', 'from-m', 'from-d', 'to-y', 'to-m', 'to-d'];
            $lookups = ['p', 'd', 'fy', 'fm', 'fd', 'ty', 'tm', 'td'];
            foreach ($names as $n => $info_name) {
                // The parts follow the report ID in the match, from its third entry
                if (isset($report_search_data[$n + 2])) {
                    $period[$info_name] = str_replace($lookups[$n], '', $report_search_data[$n + 2]);
                }
            }
            return ["report" => $report_search_data[1], "period" => $period];
    }
    return [];
}

/**
 * Name the builder function for a special search.
 *
 * @param SpecialSearchTerm|null $term The search as read by search_special_term()
 *
 * @return string|null The builder function name; null when this is not a core special search, or it is one the
 *                     user may not run ("!noningested" without the 'a' permission)
 */
function search_special_builder(?SpecialSearchTerm $term): ?string
{
    if ($term === null || ($term->name === "noningested" && !checkperm('a'))) {
        return null;
    }
    return "search_special_" . $term->name;
}

/**
 * Fill the query template for a special search, from its core builder and then the addspecialsearch hook.
 *
 * The hook always runs, with whatever the core builder produced, so a plugin can add its own special searches or
 * replace a core one. A plugin's query is given the same prefix and suffix as a core query.
 *
 * @param SpecialSearch $s The search and the query fragments do_search() prepared
 *
 * @return SpecialSearch|SearchStop|null The search with its template filled; a SearchStop when the search is
 *                                       answered without a query (no access, an invalid identifier); null when
 *                                       neither core nor a plugin recognised the search
 */
function search_special_build(SpecialSearch $s): SpecialSearch|SearchStop|null
{
    $builder = search_special_builder($s->term);
    if ($builder !== null) {
        $built = $builder($s);
        if ($built instanceof SearchStop) {
            return $built;
        }
    }

    # Within this hook implementation, set the value of the global $sql variable:
    # Since there will only be one special search executed at a time, only one of the
    # hook implementations will set the value. So, you know that the value set
    # will always be the correct one (unless two plugins use the same !<type> value).
    $hooksql = hook("addspecialsearch", "", [$s->search, $s->select, $s->join, $s->filter, $s->sql]);
    if ($hooksql instanceof PreparedStatementQuery) {
        debug("Addspecialsearch hook returned useful results.");
        $hooksql->sql = $s->prefix . $hooksql->sql . $s->suffix;
        $s->sql = $hooksql;
    }

    return $s->sql->sql != "" ? $s : null;
}

/**
 * Compile a filled special search template and run it, shaping the result for do_search()'s callers.
 *
 * The counterpart of search_execute() for special searches; both run their query through search_fetch() and pad
 * a row limited result with search_pad_rows(). A special search differs in two ways that callers and plugins may
 * rely on: a refs-only search returns the rows of the reduced query (and pads them) rather than bare references,
 * and the beforereturnresults hook is given the total/data structure and is called even when nothing matched.
 *
 * @param SpecialSearch $s                A search whose template search_special_build() filled
 * @param int|array     $fetchrows        Rows to fetch, or a [offset, count] chunk; see setup_search_chunks()
 * @param bool          $return_refs_only Run the reduced query that returns resource references only
 * @param bool          $returnsql        Return the query instead of running it
 *
 * @return array|PreparedStatementQuery The rows padded to the total, the total/data structure when $fetchrows is a
 *                                      chunk, or the query with $returnsql
 */
function search_special_finish(SpecialSearch $s, int|array $fetchrows, bool $return_refs_only, bool $returnsql): array|PreparedStatementQuery
{
    $count_only = !$returnsql && ($fetchrows === 0 || ($fetchrows[1] ?? null) === 0);
    [$sql, $count_sql] = search_special_compile($s, $return_refs_only, $count_only);
    if ($returnsql) {
        return $sql;
    }

    // A search with a fixed limit (!rgb) keeps a full query's chunk within that limit
    $row_cap = $return_refs_only ? null : $s->hard_limit;
    $result = search_fetch($sql, $count_sql, $fetchrows, $s->cache_count, $row_cap);
    return search_special_shape_result($result, $fetchrows, $s->archive);
}

/**
 * Format special results and notify plugins using the special-search hook contract.
 *
 * @param array $result Total and page data
 * @param int|array $fetchrows Caller window
 * @param array $archive Requested archive states
 * @return array Structured page or padded rows
 */
function search_special_shape_result(array $result, int|array $fetchrows, array $archive): array
{
    if (is_array($fetchrows)) {
        return $result;
    }

    hook('beforereturnresults', '', [$result, $archive]);
    return search_pad_rows($result, $fetchrows);
}

/**
 * Fill the placeholders of a special search template to get the statement to run and the statement to count.
 *
 * The [SELECT_SQL], [GROUP_BY_SQL] and [ORDER_BY_SQL] placeholders are filled twice: once for the full query and
 * once for a reduced query that selects only the columns needed to count rows or list references and has no
 * ORDER BY. The reduced select strips the per-row columns by pattern, which only happens when no prefix wraps the
 * query, since a wrapper such as the disk usage query expects the full column list.
 *
 * @param SpecialSearch $s                A search whose template search_special_build() filled
 * @param bool          $return_refs_only Run the reduced query instead of the full query
 * @param bool          $count_only       No result rows were requested
 *
 * @return array{0: PreparedStatementQuery, 1: PreparedStatementQuery} The statement to run, then the reduced
 *                                                                     statement that counts the matches
 */
function search_special_compile(SpecialSearch $s, bool $return_refs_only, bool $count_only = false): array
{
    // Construct a reduced query for refs only searches, disk usage or count only searches
    $removecolumns = ["c.date_added",
        "c.comment",
        "length\\(c\\.comment\\) commentset",
        "r.has_image",
        "r.is_transcoding",
        "r.creation_date",
        "r.user_rating_count",
        "r.user_rating_total",
        "r.user_rating",
        "r.rating",
        "r.file_extension",
        "r.preview_extension",
        "r.image_red",
        "r.image_green",
        "r.image_blue",
        "r.blurhash",
        "r.thumb_width",
        "r.thumb_height",
        "r.colour_key",
        "r.created_by",
        "r.file_modified",
        "r.file_checksum",
        "r.request_count",
        "r.new_hit_count",
        "r.expiry_notification_sent",
        "r.preview_tweaks",
        "r.file_path",
        "r.modified",
        "r.file_size",
        "rty.order_by",
        "c.date_added",
        "c.comment",
    ];

    $collection_count = $count_only && $s->collection_count_sql === $s->sql->sql;
    $reducedselect = $s->select->sql;

    // Only reduce columns if an sql prefix is not set, this is to ensure compatibility with any encapsulating query that might be present. I.e. disk usage
    if ($collection_count) {
        $reducedselect = 'r.ref';
    } elseif (trim($s->prefix) == "") {
        foreach ($removecolumns as $removecolumn) {
            $reducedselect = preg_replace("/(,\s?" . $removecolumn . ")/", "", $reducedselect);
        }
        $reducedselect = preg_replace("/(,\s?r\\.field\\d+)/", "", $reducedselect); // remove any fieldXX columns from select
    }

    $placeholders = ["[SELECT_SQL]", "[GROUP_BY_SQL]", "[ORDER_BY_SQL]"];

    $reduced_sql = new PreparedStatementQuery(
        str_replace($placeholders, [$reducedselect, "GROUP BY r.ref", ""], $s->sql->sql),
        $s->sql->parameters
    );
    if ($s->hard_limit !== null) {
        $reduced_sql->sql .= " LIMIT {$s->hard_limit}";
    }
    if ($return_refs_only || $collection_count) {
        return [$reduced_sql, $reduced_sql];
    }

    // The ORDER BY parameters follow every other parameter; only the !rgb search has them
    $full_sql = new PreparedStatementQuery(
        str_replace($placeholders, [$s->select->sql, "GROUP BY r.ref", "ORDER BY {$s->order_by}"], $s->sql->sql),
        array_merge($s->sql->parameters, $s->order_by_params)
    );
    return [$full_sql, $reduced_sql];
}

/**
 * Build the common template for a special search that only adds a condition on the resource table.
 *
 * @param SpecialSearch $s     Special search
 * @param string        $where Condition on the resource row, with no parameters
 *
 * @return SpecialSearch
 */
function search_special_where(SpecialSearch $s, string $where): SpecialSearch
{
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql . " WHERE " . $where . " AND "
        . $s->filter->sql . " [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    return $s;
}

/**
 * "!lastN": the N most recently created resources.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_last(SpecialSearch $s): SpecialSearch
{
    global $date_field;

    # Replace r2.ref with r.ref for the alternative query used here.
    $s->order_by = str_replace("r.ref", "r2.ref", $s->order_by);
    if ($s->requested_order_by == "relevance") {
        # Special case for ordering by relevance for this query.
        $direction = ((strpos($s->order_by, "DESC") === false) ? "ASC" : "DESC");
        $s->order_by = "r2.ref " . $direction;
    }

    # add date field, if access allowed, for use in $order_by
    if (metadata_field_view_access($date_field) && strpos($s->select->sql, "field" . $date_field) === false) {
        $s->select->sql .= ", field{$date_field} ";
    }

    # The number of records to produce. !Last must be followed by an integer. SQL injection filter.
    $last = $s->term->values["count"];
    if ($last === null) {
        $last = 1000;
        $s->search = "!last1000";
    }

    # Fix the ORDER BY for this query (special case due to inner query)
    $s->order_by = str_replace("r.rating", "rating", $s->order_by);

    $s->sql->sql = $s->prefix . "SELECT DISTINCT *,r2.total_hit_count score FROM ("
        . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql . " WHERE " . $s->filter->sql
        . " ORDER BY ref DESC LIMIT $last ) r2 [ORDER_BY_SQL] " . $s->suffix;
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    return $s;
}

/**
 * "!nodownloads": resources that have never been downloaded.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_nodownloads(SpecialSearch $s): SpecialSearch
{
    if ($s->requested_order_by == "relevance") {
        $s->order_by = "ref DESC";
    }
    $s->select->sql = "r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql . "  WHERE " . $s->filter->sql
        . " AND r.ref NOT IN (SELECT DISTINCT object_ref FROM daily_stat WHERE activity_type='Resource download')"
        . " [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    return $s;
}

/**
 * "!duplicates" or "!duplicatesN": resources sharing a file checksum, with every other resource or with resource N.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch|SearchStop An empty result when N is not a resource ID
 */
function search_special_duplicates(SpecialSearch $s): SpecialSearch|SearchStop
{
    $ref = $s->term->values["resource"];
    if ($ref != "") {
        # Find duplicates of a given resource
        if (!is_int_loose($ref)) {
            // Given resource is not a valid identifier
            return new SearchStop([], "duplicates_invalid_ref");
        }
        $s->sql->sql = $s->prefix . sprintf(
            "SELECT [SELECT_SQL]
                        FROM resource r %s
                        WHERE %s
                            AND file_checksum <> ''
                            AND file_checksum IS NOT NULL
                            AND file_checksum = (
                                SELECT file_checksum
                                    FROM resource
                                    WHERE ref= ?
                                        AND (file_checksum <> '' AND file_checksum IS NOT NULL)
                                )
                        [GROUP_BY_SQL]
                        [ORDER_BY_SQL]",
            $s->join->sql,
            $s->filter->sql
        ) . $s->suffix;
        $s->order_by = "file_checksum, ref";
        $s->sql->parameters = array_merge(
            $s->select->parameters,
            $s->join->parameters,
            $s->filter->parameters,
            ["i", $ref]
        );
    } else {
        // Find all duplicate resources
        $s->order_by = "file_checksum, ref";
        $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
            . " WHERE " . $s->filter->sql
            . " AND file_checksum IN (SELECT file_checksum FROM ("
            . "SELECT file_checksum FROM resource WHERE file_checksum <> '' AND file_checksum IS NOT null"
            . " GROUP BY file_checksum having count(file_checksum)>1)r2)"
            . " [ORDER_BY_SQL] {$s->suffix}";
        $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    }
    $s->select->sql = "r.hit_count score, {$s->select->sql}";
    return $s;
}

/**
 * "!collectionN": the resources in collection N, with their collection row.
 *
 * A user who is not an administrator may only search collections they own, can see or share, or that an external
 * share key opens, see search_special_collection_denied(). A smart collection is refreshed before it is listed. The
 * modifycollectionsearchsql hook may replace the query.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch|SearchStop An empty result when the user may not see the collection
 */
function search_special_collection(SpecialSearch $s): SpecialSearch|SearchStop
{
    $collection = $s->term->values["collection"];

    $denied = search_special_collection_denied($collection);
    if ($denied !== null) {
        return new SearchStop([], $denied);
    }

    // Asking only for the disk usage does not bring a smart collection up to date
    if (!$s->return_disk_usage) {
        refresh_smart_collection($collection);
    }

    $s->select->sql = "DISTINCT c.date_added,c.comment,r.hit_count score,length(c.comment) commentset, "
        . $s->select->sql;
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r JOIN collection_resource c ON r.ref=c.resource "
        . $s->join->sql . " WHERE c.collection = ? AND (" . $s->filter->sql . ")"
        . " [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}";

    $s->sql->parameters = array_merge(
        $s->select->parameters,
        $s->join->parameters,
        ["i", $collection],
        $s->filter->parameters
    );

    // Bound SELECT expressions, wrappers and hook replacements need the normal projection.
    if ($s->prefix === '' && $s->select->parameters === []) {
        $s->collection_count_sql = $s->sql->sql;
    }
    $collectionsearchsql = hook('modifycollectionsearchsql', '', array($s->sql));

    if ($collectionsearchsql) {
        $s->sql = $collectionsearchsql;
    }
    return $s;
}

/**
 * The collection a "!collectionN" search names.
 *
 * @param string $search Search string starting with "!collection"
 *
 * @return int Collection ID, 0 when the search gives no number
 */
function search_special_collection_ref(string $search): int
{
    $collection = explode(' ', $search);
    $collection = str_replace('!collection', '', $collection[0]);
    $collection = explode(',', $collection); // just get the number
    return (int)$collection[0];
}

/**
 * Why the current user may not search a collection, or null when they may.
 *
 * A user with the 'a' permission may search any collection. Anyone else may search a collection on their list, see
 * search_special_collection_listed(), or any collection when $ignore_collection_access is set, provided that
 * collection_readable() agrees. A collection that is not on the list opens only with an external share key that was
 * issued for it, and never during an upload share.
 *
 * @param int $collection Collection ID
 *
 * @return string|null The reason to give SearchStop, or null when the search may run
 */
function search_special_collection_denied(int $collection): ?string
{
    global $ignore_collection_access, $k;

    if (checkperm('a')) {
        return null;
    }

    if (search_special_collection_listed($collection) || $ignore_collection_access) {
        return collection_readable($collection) ? null : "collection_not_readable";
    }

    // Not one of the user's collections, so only an external share key for this collection opens it. The key is
    // checked here as well as by the page: a signed in user can put any value in the URL.
    if (upload_share_active() !== false || !collection_access_key_valid($collection, (string) $k)) {
        return "collection_no_access";
    }
    return null;
}

/**
 * Whether a collection is on the list of collections the current user may search without an external share key.
 *
 * The list holds the collections get_user_collections() returns for the user (their own and those shared with them
 * or their group), their selection collection, public collections, requested collections with the 'R' permission
 * and research collections with the 'r' permission. During an upload share it holds the collections of that
 * session instead. The user's upload review collection is always on it, and a featured collection counts when the
 * user's 'j' permissions open it.
 *
 * The list is not built: the one collection is tested against each rule, so the cost does not grow with the number
 * of collections. tests/Integration/SearchCollectionListedTest.php checks that the answer is the one the
 * list functions give.
 *
 * @param int $collection Collection ID
 *
 * @return bool
 */
function search_special_collection_listed(int $collection): bool
{
    global $userref, $USER_SELECTION_COLLECTION;

    // The upload review collection of a user has the negated user reference
    if ($collection === 0 - (int) $userref) {
        return true;
    }
    $upload_share = upload_share_active() !== false;
    if ($upload_share && in_array($collection, get_session_collections(get_rs_session_id(), $userref))) {
        return true;
    }
    if (!$upload_share && $collection === (int) $USER_SELECTION_COLLECTION) {
        return true;
    }

    $details = search_special_collection_details($collection);
    if ($details === null) {
        return false;
    }
    if (
        !$upload_share
        && (
            search_special_collection_in_user_collections($details)
            || search_special_collection_public($details)
            || search_special_collection_requested($collection, $details)
            || search_special_collection_researched($collection)
        )
    ) {
        return true;
    }
    return (int) $details["type"] === COLLECTION_TYPE_FEATURED && featured_collection_check_access_control($collection);
}

/**
 * What search_special_collection_listed() needs to know about a collection, read in one query.
 *
 * @param int $collection Collection ID
 *
 * @return array|null Null when there is no such collection, otherwise:
 *                    - user, type, session_id: columns of the collection
 *                    - owner_group: user group of the owner, null when the owner is not a user
 *                    - shared_with_user, shared_with_group: 1 when the collection is attached to the current user or
 *                      to their user group
 *                    - has_resources: 1 when the collection holds a resource
 */
function search_special_collection_details(int $collection): ?array
{
    global $userref, $usergroup;

    $details = ps_query(
        "SELECT c.`user`,
                c.`type`,
                c.session_id,
                u.usergroup AS owner_group,
                EXISTS (SELECT 1 FROM user_collection uc WHERE uc.collection = c.ref AND uc.`user` = ?)
                    AS shared_with_user,
                EXISTS (SELECT 1 FROM usergroup_collection gc WHERE gc.collection = c.ref AND gc.usergroup = ?)
                    AS shared_with_group,
                EXISTS (SELECT 1 FROM collection_resource cr WHERE cr.collection = c.ref AND cr.resource IS NOT NULL)
                    AS has_resources
           FROM collection c
      LEFT JOIN user u ON u.ref = c.`user`
          WHERE c.ref = ?",
        ["i", $userref, "i", $usergroup, "i", $collection]
    );
    return $details[0] ?? null;
}

/**
 * Whether get_user_collections() would return the collection for the current user: a standard, public or request
 * collection that the user owns, or that another user owns and has shared with the user or their user group.
 *
 * With $themes_in_my_collections a featured collection counts as well, unless it is empty (a category). With
 * $anonymous_user_session_collection the anonymous user owns only the collections of the current session.
 *
 * @param array $details Collection details from search_special_collection_details()
 *
 * @return bool
 */
function search_special_collection_in_user_collections(array $details): bool
{
    global $userref, $username, $themes_in_my_collections, $anonymous_login, $anonymous_user_session_collection,
        $rs_session;

    $type = (int) $details["type"];
    if ($type === COLLECTION_TYPE_FEATURED) {
        if (!$themes_in_my_collections || !$details["has_resources"]) {
            return false;
        }
    } elseif (!in_array($type, [COLLECTION_TYPE_STANDARD, COLLECTION_TYPE_PUBLIC, COLLECTION_TYPE_REQUEST], true)) {
        return false;
    }

    if ($details["user"] === null) {
        return false;
    }
    if ((int) $details["user"] !== (int) $userref) {
        return $details["shared_with_user"] || $details["shared_with_group"];
    }
    if (isset($anonymous_login) && $username == $anonymous_login && $anonymous_user_session_collection) {
        return $details["session_id"] !== null && (int) $details["session_id"] === (int) $rs_session;
    }
    return true;
}

/**
 * Whether search_public_collections() would return the collection for the current user: a public collection and,
 * with $public_collections_confine_group, one whose owner is in a user group close to the user's own, see
 * public_collections_confined_groups().
 *
 * @param array $details Collection details from search_special_collection_details()
 *
 * @return bool
 */
function search_special_collection_public(array $details): bool
{
    global $public_collections_confine_group;

    if ((int) $details["type"] !== COLLECTION_TYPE_PUBLIC) {
        return false;
    }
    if (!$public_collections_confine_group) {
        return true;
    }
    if ($details["owner_group"] === null) {
        return false;
    }
    foreach (public_collections_confined_groups() as $group) {
        // A top level group has no parent to compare with
        if ($group !== null && (int) $group === (int) $details["owner_group"]) {
            return true;
        }
    }
    return false;
}

/**
 * Whether the 'R' permission puts the collection on the list: a collection requested by an external user (owned
 * by user -2), or the collection of a resource request that get_requests() would return. That is every request,
 * unless the user may accept requests ('Rb') but not assign them ('Ra'), and then those assigned to the user.
 *
 * @param int   $collection Collection ID
 * @param array $details    Collection details from search_special_collection_details()
 *
 * @return bool
 */
function search_special_collection_requested(int $collection, array $details): bool
{
    global $userref;

    if (!checkperm("R")) {
        return false;
    }
    if ($details["user"] !== null && (int) $details["user"] === -2) {
        return true;
    }

    $sql = "SELECT r.ref AS value FROM request r WHERE r.collection = ?";
    $parameters = ["i", $collection];
    if (checkperm("Rb") && !checkperm("Ra")) {
        require_once __DIR__ . '/request_functions.php';
        $assignment = request_assignment_sql((int) $userref);
        $sql .= " AND ({$assignment->sql})";
        $parameters = array_merge($parameters, $assignment->parameters);
    }
    return ps_value($sql . " LIMIT 1", $parameters, 0) > 0;
}

/**
 * Whether the 'r' permission puts the collection on the list: the collection of a research request.
 *
 * @param int $collection Collection ID
 *
 * @return bool
 */
function search_special_collection_researched(int $collection): bool
{
    return checkperm("r")
        && ps_value("SELECT ref value FROM research_request WHERE collection = ? LIMIT 1", ["i", $collection], 0) > 0;
}

/**
 * "!relatedpushedN": resources related to resource N whose resource type pushes its metadata (for the view page).
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_relatedpushed(SpecialSearch $s): SpecialSearch
{
    $resource = $s->term->values["resource"];

    if (isset($GLOBALS["related_pushed_order_by"])) {
        if (is_int_loose($GLOBALS["related_pushed_order_by"])) {
            if (metadata_field_view_access($GLOBALS["related_pushed_order_by"])) {
                $s->order_by = resolve_search_order_by($s->search, "field" . $GLOBALS["related_pushed_order_by"], "ASC")["order_by"];
            }
        } else {
            $s->order_by = resolve_search_order_by($s->search, $GLOBALS["related_pushed_order_by"], "ASC")["order_by"];
        }
    }

    $s->order_by = str_replace("r.", "", $s->order_by); # UNION below doesn't like table aliases in the ORDER BY.
    $s->select->sql = "DISTINCT r.hit_count score, rt.name resource_type_name, {$s->select->sql}";
    // The same query in both directions of the relationship. The halves are concatenated rather than formatted,
    // so a "%" in the join or filter SQL cannot be mistaken for a format specifier.
    $related_select = "
                    SELECT [SELECT_SQL]
                      FROM resource r
                      JOIN resource_type rt ON r.resource_type=rt.ref AND rt.push_metadata=1
                      JOIN resource_related t ON (";
    $related_where = ") " . $s->join->sql . " WHERE 1=1 AND " . $s->filter->sql . " [GROUP_BY_SQL]";

    $s->sql->sql = $s->prefix
        . $related_select . "t.related=r.ref AND t.resource = ?" . $related_where
        . " UNION "
        . $related_select . "t.resource=r.ref AND t.related= ?" . $related_where
        . " [ORDER_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge(
        $s->select->parameters,
        ["i",$resource],
        $s->join->parameters,
        $s->filter->parameters,
        $s->select->parameters,
        ["i",$resource],
        $s->join->parameters,
        $s->filter->parameters
    );
    return $s;
}

/**
 * "!relatedN": resources related to resource N in either direction, optionally with resource N itself.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_related(SpecialSearch $s): SpecialSearch
{
    global $pagename, $related_search_show_self;

    $resource = $s->term->values["resource"];
    $s->order_by = str_replace("r.", "", $s->order_by); # UNION below doesn't like table aliases in the ORDER BY.

    $sql_self = new PreparedStatementQuery();
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    if ($related_search_show_self && ($pagename == 'search' || $pagename == 'collections')) {
        $sql_self->sql = " SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
            . " WHERE r.ref = ? AND " . $s->filter->sql . " GROUP BY r.ref UNION ";
        $sql_self->parameters = array_merge(
            $s->select->parameters,
            $s->join->parameters,
            ["i", $resource],
            $s->filter->parameters
        );
    }

    // The same query in both directions of the relationship: resources related to N, then resources N is related to
    $related_select = "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql . " JOIN resource_related t ON (";
    $related_where = ") WHERE " . $s->filter->sql . " [GROUP_BY_SQL]";
    $related_params = array_merge($s->select->parameters, $s->join->parameters, ["i", $resource], $s->filter->parameters);
    $s->sql->sql = $s->prefix . $sql_self->sql
        . $related_select . "t.related = r.ref AND t.resource = ?" . $related_where
        . " UNION "
        . $related_select . "t.resource = r.ref AND t.related = ?" . $related_where
        . " [ORDER_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge($sql_self->parameters, $related_params, $related_params);
    return $s;
}

/**
 * "!geo...": resources geotagged inside a bounding box, encoded as bottom-left "t" top-right with "b" between
 * latitude and longitude, "m" for a minus sign and "p" for a decimal point.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_geo(SpecialSearch $s): SpecialSearch
{
    global $lang;

    $bl = $s->term->values["bottom_left"];
    $tr = $s->term->values["top_right"];
    if ($bl === null || $tr === null) {
        exit($lang["geographicsearchmissing"]);
    }
    $s->select->sql = "r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
        . " WHERE geo_lat > ? AND geo_lat < ? AND geo_long > ? AND geo_long < ? AND " . $s->filter->sql
        . " [GROUP_BY_SQL] [ORDER_BY_SQL]" . $s->suffix;
    $s->sql->parameters = array_merge(
        $s->select->parameters,
        $s->join->parameters,
        ["d", $bl[0], "d", $tr[0], "d", $bl[1], "d", $tr[1]],
        $s->filter->parameters
    );
    return $s;
}

/**
 * "!colourkeyK": resources whose colour key starts with K.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_colourkey(SpecialSearch $s): SpecialSearch
{
    $colourkey = $s->term->values["key"];
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
        . " WHERE has_image > 0 AND LEFT(colour_key,4) = ? AND " . $s->filter->sql . " [GROUP_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge(
        $s->select->parameters,
        $s->join->parameters,
        ["s", $colourkey],
        $s->filter->parameters
    );
    return $s;
}

/**
 * "!colourC": resources whose colour key has colour C as its first or second character.
 *
 * The two patterns are bracketed so that the base filter applies to both. Without the brackets AND binds first,
 * and a resource matching the first pattern is returned whatever its archive state or access.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_colour(SpecialSearch $s): SpecialSearch
{
    $colour = $s->term->values["colour"];
    $s->select->sql = "r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
        . " WHERE (colour_key LIKE ? OR colour_key LIKE ?) AND " . $s->filter->sql
        . " [GROUP_BY_SQL] [ORDER_BY_SQL]" . $s->suffix;
    $s->sql->parameters = array_merge(
        $s->select->parameters,
        $s->join->parameters,
        ["s", $colour . "%", "s", "_" . $colour . "%"],
        $s->filter->parameters
    );
    return $s;
}

/**
 * "!rgb:R,G,B": the 500 resources whose average colour is closest to the given one.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_rgb(SpecialSearch $s): SpecialSearch
{
    $rgb = $s->term->values["rgb"];
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
        . " WHERE has_image > 0 AND " . $s->filter->sql . " [GROUP_BY_SQL] [ORDER_BY_SQL]" . $s->suffix;
    $s->order_by = "(abs(image_red - ?)+abs(image_green - ?)+abs(image_blue - ?)) ASC";
    $s->order_by_params = ["i",$rgb[0],"i",$rgb[1],"i",$rgb[2]];
    $s->hard_limit = 500;
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    return $s;
}

/**
 * "!nopreview": resources without a preview image.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_nopreview(SpecialSearch $s): SpecialSearch
{
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix .
        "SELECT [SELECT_SQL]
                FROM resource r
                {$s->join->sql}
                WHERE has_image=0
                  AND {$s->filter->sql}
                [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    return $s;
}

/**
 * "!resourceN", or a plain number when $config_search_for_number is set: resource N.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_resource(SpecialSearch $s): SpecialSearch
{
    $searchref = $s->term->values["resource"];
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
        . " WHERE r.ref = ? AND " . $s->filter->sql . " [GROUP_BY_SQL] [ORDER_BY_SQL]" . $s->suffix;
    $s->sql->parameters = array_merge(
        $s->select->parameters,
        $s->join->parameters,
        ["i", $searchref],
        $s->filter->parameters
    );
    return $s;
}

/**
 * "!archivepending": resources awaiting archive review.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_archivepending(SpecialSearch $s): SpecialSearch
{
    return search_special_where($s, "r.archive=1");
}

/**
 * "!userpending": contributed resources awaiting review, most requested first when ordered by rating.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_userpending(SpecialSearch $s): SpecialSearch
{
    if ($s->requested_order_by == "rating") {
        $s->order_by = "request_count DESC," . $s->order_by;
    }
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql . " WHERE r.archive=-1
        AND {$s->filter->sql} [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    return $s;
}

/**
 * "!contributionsU": resources contributed by user U. With $open_access_for_contributor, a user searching their own
 * contributions bypasses the core access filter but retains plugin conditions.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_contributions(SpecialSearch $s): SpecialSearch
{
    global $userref, $open_access_for_contributor;

    $cuser = $s->term->values["user"];

    if ($open_access_for_contributor && $userref == $cuser) {
        $s->filter = $s->replacementFilter(search_condition_sql(search_condition('archive', 'in', $s->archive)));
        $s->join = (new PreparedStatementQuery(SearchQuery::TYPE_JOIN))->withStatement(...$s->plugin_joins);
        // Remove reference to custom access
        $s->select->sql = str_replace(["rca.access", "rca2.access"], "0", $s->select->sql);
    }

    $s->select->sql = "DISTINCT r.hit_count score, " . str_replace(
        ",rca.access group_access,rca2.access user_access ",
        ",null group_access, null user_access ",
        $s->select->sql
    );
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
        . " WHERE created_by = ? AND r.ref > 0 AND " . $s->filter->sql . " [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge(
        $s->select->parameters,
        $s->join->parameters,
        ["i", $cuser],
        $s->filter->parameters
    );
    return $s;
}

/**
 * "!images": resources with a preview image.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_images(SpecialSearch $s): SpecialSearch
{
    return search_special_where($s, "has_image>0");
}

/**
 * "!unused": resources that are in no collection.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_unused(SpecialSearch $s): SpecialSearch
{
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix;
    $s->sql->sql .= sprintf(
        "SELECT [SELECT_SQL]
                FROM resource r %s
                WHERE r.ref>0
                    AND r.ref NOT IN (SELECT c.resource FROM collection_resource c)
                    AND %s
                [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}",
        $s->join->sql,
        $s->filter->sql
    );
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    return $s;
}

/**
 * "!listA:B:C" or "!listallA:B:C": the listed resources. The archive filter is not applied to "!listall"; that is
 * decided in search_special_archive_states().
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_list(SpecialSearch $s): SpecialSearch
{
    $listsql = search_condition_sql($s->term->condition);
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix;
    $s->sql->sql .= sprintf(
        "SELECT [SELECT_SQL]
                FROM resource r %s WHERE %s
                    AND %s
                [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}",
        $s->join->sql,
        $listsql->sql,
        $s->filter->sql,
    );
    $s->sql->parameters = array_merge(
        $s->select->parameters,
        $s->join->parameters,
        $listsql->parameters,
        $s->filter->parameters
    );
    return $s;
}

/**
 * "!hasdataF": resources with a value in metadata field F, useful before deleting an unused field.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_hasdata(SpecialSearch $s): SpecialSearch
{
    $fieldref = $s->term->values["field"];
    $s->join->sql .= " RIGHT JOIN resource_node rn ON r.ref=rn.resource JOIN node n ON n.ref=rn.node"
        . " WHERE n.resource_type_field = ?";
    array_push($s->join->parameters, "i", $fieldref);

    // Cache this as it is a very slow query
    $s->cache_count = true;

    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
        . " AND " . $s->filter->sql . " [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    return $s;
}

/**
 * "!propertiesname:value;name:value": resources by file and image properties: hmin, hmax, wmin, wmax (pixels),
 * fmin, fmax (MB), fext (extension, "-" to exclude, "*" as a wildcard), pi (has preview), cu (contributor) and
 * orientation (portrait, landscape, square), created_start/end and modified_start/end (inclusive dates).
 * Unknown properties are ignored.
 *
 * The condition of each property comes from search_special_property_condition(); the conditions are joined with AND.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_properties(SpecialSearch $s): SpecialSearch
{
    // Collect the conditions first so that nothing changes the filter unless this is a valid property search
    $conditions = [];
    $parameters = [];
    foreach ($s->term->values["properties"] as [$name, $value]) {
        $condition = search_special_property_condition($name, $value);
        if ($condition === null) {
            continue;
        }
        $conditions[] = $condition->sql;
        $parameters = array_merge($parameters, $condition->parameters);
    }
    if (count($conditions) > 0) {
        if (strpos($s->join->sql, "LEFT JOIN resource_dimensions rdim on r.ref=rdim.resource") === false) {
            $s->join->sql .= " LEFT JOIN resource_dimensions rdim on r.ref=rdim.resource AND rdim.preview_size IS NULL";
        }
        $s->filter->sql .= ($s->filter->sql == "" ? " WHERE " : " AND ") . implode(" AND ", $conditions);
        $s->filter->parameters = array_merge($s->filter->parameters, $parameters);
    }

    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
        . " WHERE r.ref > 0 AND " . $s->filter->sql . " [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    return $s;
}

/**
 * The condition of one "!properties" property.
 *
 * @param string $name  Property name, e.g. "hmin"
 * @param string $value Value searched for
 *
 * @return PreparedStatementQuery|null Condition on the resource (r) or its original dimensions (rdim), or null when
 *                                     the property is unknown or its value is not one it accepts
 */
function search_special_property_condition(string $name, string $value): ?PreparedStatementQuery
{
    // Properties compared with a whole number as given
    $comparisons = [
        "hmin" => " rdim.height >= ?",
        "hmax" => " rdim.height <= ?",
        "wmin" => " rdim.width >= ?",
        "wmax" => " rdim.width <= ?",
        "pi"   => " r.has_image = ?",
        "cu"   => " r.created_by = ?",
    ];
    if (isset($comparisons[$name])) {
        return new PreparedStatementQuery($comparisons[$name], ["i", $value]);
    }

    switch ($name) {
        case 'created_start':
        case 'created_end':
        case 'modified_start':
        case 'modified_end':
            if (!validateDatetime($value, 'Y-m-d')) {
                return null;
            }
            $column = str_starts_with($name, 'created') ? 'r.creation_date' : 'r.modified';
            $boundary = str_ends_with($name, '_start') ? ' >= ?' : ' < DATE_ADD(?, INTERVAL 1 DAY)';
            return new PreparedStatementQuery($column . $boundary, ['s', $value]);
        case "fmin":
            // Need to convert MB value to bytes
            return new PreparedStatementQuery(" r.file_size >= ?", ["i", floatval($value) * 1024 * 1024]);
        case "fmax":
            // Need to convert MB value to bytes
            return new PreparedStatementQuery(
                " COALESCE(r.file_size, 0) <= ?",
                ["i", floatval($value) * 1024 * 1024]
            );
        case "fext":
            return search_special_property_extension($value);
        case "orientation":
            return search_special_property_orientation($value);
    }
    return null;
}

/**
 * The condition of the "fext" property of "!properties": the file extension.
 *
 * @param string $value Extension, with or without a leading dot; "*" is a wildcard and a leading "-" excludes
 *                      the extension
 *
 * @return PreparedStatementQuery
 */
function search_special_property_extension(string $value): PreparedStatementQuery
{
    $value = str_replace("*", "%", $value);
    $sql = " r.file_extension ";
    if (substr($value, 0, 1) == "-") {
        $value = substr($value, 1);
        $sql .= " NOT ";
    }
    if (substr($value, 0, 1) == ".") {
        $value = substr($value, 1);
    }
    return new PreparedStatementQuery($sql . " LIKE ?", ["s", $value]);
}

/**
 * The condition of the "orientation" property of "!properties", from the original dimensions of the resource.
 *
 * @param string $value "portrait", "landscape" or "square"
 *
 * @return PreparedStatementQuery|null Null for any other value
 */
function search_special_property_orientation(string $value): ?PreparedStatementQuery
{
    $orientation_filters = [
        "portrait"  => "COALESCE(rdim.height, 0) > COALESCE(rdim.width, 0)",
        "landscape" => "COALESCE(rdim.height, 0) < COALESCE(rdim.width, 0)",
        "square"    => "COALESCE(rdim.height, 0) = COALESCE(rdim.width, 0)",
    ];
    if (!isset($orientation_filters[$value])) {
        return null;
    }
    return new PreparedStatementQuery($orientation_filters[$value]);
}

/**
 * "!integrityfail": resources whose file failed its integrity check but is still present.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_integrityfail(SpecialSearch $s): SpecialSearch
{
    return search_special_where($s, "integrity_fail=1 AND no_file=0");
}

/**
 * "!locked": resources locked for editing.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_locked(SpecialSearch $s): SpecialSearch
{
    return search_special_where($s, "lock_user<>0");
}

/**
 * "!noningested" (system administrators only): files outside the filestore, subject to plugin conditions.
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_noningested(SpecialSearch $s): SpecialSearch
{
    $filter = $s->replacementFilter(new PreparedStatementQuery("r.file_path IS NOT NULL AND r.file_path <> ''"));
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource r " . $s->join->sql
        . " WHERE {$filter->sql} [GROUP_BY_SQL] [ORDER_BY_SQL] {$s->suffix}";
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $filter->parameters);
    return $s;
}

/**
 * "!reportID...": the resources a report's query returns as thumbnails, for users who may run reports.
 *
 * Special search "!report" can contain extra info for the reports' query period.
 *
 * Syntax: !reportID[p?][d??][fy????][fm??][fd??][ty????][tm??][td??]
 * Where:
 * - ID  is the actual report ref (mandatory)
 * - p   is the selected period (see $reporting_periods_default config option)
 * - d   is the period in specific number of days (p=0 in this case)
 * - fy,fm,fd (and their counter parts: ty,tm,td) represent a full date range (p=-1 in this case)
 *
 * Examples for viewing as search results report #18:
 *  - Last 7 days: !report18p7
 *  - Last 23 days: !report18p0d23
 *  - Between 2000-01-06 & 2023-03-16: !report18p-1fy2000fm01fd06ty2023tm03td16
 *
 * @param SpecialSearch $s Special search
 *
 * @return SpecialSearch
 */
function search_special_report(SpecialSearch $s): SpecialSearch
{
    global $userref;

    debug('[search_special] Running a "!report" search...');
    $s->select->sql = "DISTINCT r.hit_count score, {$s->select->sql}";
    $no_results_sql = new PreparedStatementQuery(
        $s->prefix . "SELECT [SELECT_SQL] FROM resource AS r "
        . $s->join->sql
        . ' WHERE 1 = 2 AND ' . $s->filter->sql
        . ' [GROUP_BY_SQL] [ORDER_BY_SQL] ' . $s->suffix,
        array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters)
    );

    // Users with no access control to reports get no results back (ie []).
    if (!checkperm('t')) {
        debug(sprintf(
            '[WARNING][search_special][access control] User #%s attempted to run "%s" search without the right permissions',
            (int) $userref,
            $s->search
        ));
        $s->sql = $no_results_sql;
        return $s;
    }

    include_once 'reporting_functions.php';
    $report_id = $s->term->values["report"];
    $all_reports = get_reports();
    $reports_w_thumbnail = array_filter(array_column($all_reports, 'query', 'ref'), 'report_has_thumbnail');
    $reports_w_support_non_correlated_sql = array_filter(array_column($all_reports, 'support_non_correlated_sql', 'ref'));
    $reports = array_diff_key($reports_w_thumbnail, $reports_w_support_non_correlated_sql);
    if (!isset($reports[$report_id])) {
        debug("[search_special] Report #{$report_id} not found");
        $s->sql = $no_results_sql;
        return $s;
    }
    $report = $reports[$report_id];

    $period = report_process_period($s->term->values["period"]);

    $report_sql = report_process_query_placeholders($report, [
        '[from-y]' => $period['from_year'],
        '[from-m]' => $period['from_month'],
        '[from-d]' => $period['from_day'],
        '[to-y]' => $period['to_year'],
        '[to-m]' => $period['to_month'],
        '[to-d]' => $period['to_day'],
    ]);
    $report_sql = preg_replace('/;\s?/m', '', $report_sql, 1);

    $s->sql->sql = $s->prefix . "SELECT [SELECT_SQL] FROM resource AS r"
        . " INNER JOIN ($report_sql) AS rsr ON rsr.thumbnail = r.ref "
        . $s->join->sql
        . ' WHERE ' . $s->filter->sql . ' [GROUP_BY_SQL] [ORDER_BY_SQL] ' . $s->suffix;
    $s->sql->parameters = array_merge($s->select->parameters, $s->join->parameters, $s->filter->parameters);
    debug("[search_special] SQL = " . json_encode($s->sql));
    return $s;
}
