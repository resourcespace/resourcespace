# The do_search() pipeline

`do_search()` turns a search string into a result set. It used to be one 500-line function plus five include
files that shared its local scope. It is now a short facade over a pipeline of plain functions with three value
objects passed between them:

| Object | Built by | Holds |
| --- | --- | --- |
| `SearchContext` | `search_context_create()` | Who is searching, with which options, under which permissions and configuration. Read-only. |
| `ParsedSearch` | `search_parse()` | The search string split into keywords and node restrictions; a special search keeps its identifier in the string. |
| `SearchQuery` | `search_query_base()`, then narrowed by `search_query_match()` | The SELECT, JOIN and WHERE fragments, keyword unions and ORDER BY being assembled. |

A step that must end the search early (no access to a field, or a suggested search instead of results) returns a
`SearchStop` carrying the value `do_search()` gives back to its caller.

Every step that reads something describes it as data first and writes SQL from that description second. There are
three such descriptions, and none of them holds SQL:

| Description | Read by | Says | SQL written by |
| --- | --- | --- | --- |
| `Keyword`, with its form | `search_keyword_classify()` | What kind of term a keyword is, the field it names and what its text asks for: omitted, wildcard, alternatives, an empty field, dates, numeric bounds, the words of a phrase | `search_query_keywords()` and the function for the kind |
| `SearchRestriction` | The `search_restriction_...()` functions | One rule about what the caller asked for or the user may see (`SearchRule`), with its values | `search_query_restrict()` |
| `SpecialSearchTerm` | `search_special_term()` | Which core special search the string names, and the values it gives | The builder `search_special_<name>()` |

That is what lets a [search provider](#search-providers) be told what a search asks for without reading the
search syntax or the permission rules itself.

## Files

| File | Contents |
| --- | --- |
| `include/do_search.php` | `do_search()` facade, `search_run_special()`, `search_run_external()`, `search_execute()`, `search_shape_result()`, the result helpers shared with special searches (`search_fetch()`, `search_pad_rows()`), `search_suggest_zero_results()` |
| `include/search_context.php` | `SearchContext`, `search_context_create()`, legacy filter migration (`resolve_user_search_filter()`, `resolve_user_edit_filter()`) |
| `include/search_parse.php` | `ParsedSearch`, `search_parse()`, `resolve_given_nodes()` |
| `include/search_query.php` | `SearchQuery`, `KeywordUnion`, `SearchStop`, `search_query_base()`, `search_query_match()` and the non-keyword pipeline steps, `search_query_compile()`, `search_query_compile_count()` |
| `include/search_order.php` | The ORDER BY step `search_query_order()`, `resolve_search_order_by()` with the named orderings, `search_order_by_field()` |
| `include/search_keywords.php` | `KeywordKind`, `Keyword` and its forms (`StandardKeyword` with `NonFieldMatch`, `PhraseKeyword`, `DateKeyword`, `NumRangeKeyword`), `search_query_classify()`, `search_query_keywords()`, `search_keyword_classify()` with one `search_keyword_<kind>_form()` reader per form, and one function per keyword kind that writes its SQL |
| `include/search_provider.php` | `SearchProviderRequest`, `SearchProviderResult`, `search_run_provider()`, `search_provider_statement()` |
| `include/search_filter.php` | `SearchRule`, `SearchRestriction`, `search_query_filter()`, `search_restrictions()` with one `search_restriction_<concern>()` function per rule of the base filter, and `search_query_restrict()` with `search_restriction_sql()`, which write a restriction into the query |
| `include/search_special.php` | `SpecialSearchTerm`, `search_special_term()`, `SpecialSearch`, `search_special_execute()`, `search_special_builder()`, `search_special_build()`, `search_special_finish()`, `search_special_compile()` and one builder function per special search |
| `include/search_functions.php` | Helpers kept from the previous implementation: `search_filter()` (which now wraps `search_query_filter()`), `search_special()` (which now wraps `search_special_execute()`), `resolve_keyword()`, `get_filter_sql()`, `setup_search_chunks()`, `log_keyword_usage()` |

`include/boot.php` loads them all.

Each diagram below is Mermaid source, rendered to a PNG in `documentation/images/` for viewers that do not
render Mermaid. Regenerate the images when the source changes.

## Call flow

```mermaid
flowchart TD
    A([do_search]) --> B[search_context_create]
    B --> C{Editable-only search<br>from an external share?}
    C -- yes --> R0([return empty array])
    C -- no --> D[hook alternativeresults]
    D -- handled --> R1([return hook result])
    D --> E[search_parse]
    E --> F[search_query_base<br>everything the user may see]
    F --> CL[search_query_classify<br>what kind of term each keyword is]
    CL -- SearchStop --> R2([return stop result])
    CL --> P[search_run_provider<br>hook search_provider]
    P -- a provider answered --> R8([return the provider's resources,<br>loaded through the base query])
    P --> M[search_query_match<br>keywords, nodes, unions, score]
    M -- SearchStop --> R2
    M -- SearchQuery --> G[search_run_special]
    G -- special search --> R3([return special results])
    G --> H[search_run_external<br>hook external_search]
    H -- handled --> R4([return hook result])
    H --> I[search_execute]
    I -- returnsql --> R5([PreparedStatementQuery])
    I -- rows, refs or structured result --> R6([return results])
    I -- no rows --> J[search_suggest_zero_results]
    J --> R7([suggested search, empty string or empty array])
```

![Call flow](images/search_pipeline_call_flow.png)

`search_run_special()` wraps the query fragments and the context in a `SpecialSearch` and hands it to
`search_special_execute()`, described under [Special searches](#special-searches). `search_run_external()` unpacks
the `SearchQuery` and the context for the `external_search` hook, which keeps its original signature and is
handed the options as the caller passed them. Either way `do_search()` itself reads as the sequence above.
`search_run_provider()` is described under [Search providers](#search-providers).

## Parsing the search string

`search_parse()` splits the string before any SQL is built. Node tokens come out first, from anywhere in the
string. A special search keeps the whole string, identifier included, and only the text after the first space
becomes keywords. `search_special_term()` reads a core special search into `ParsedSearch::$special`: its name and
the values the string gives it. That is what makes a combination such as
`!collection5 title:dog, @@12` work: the collection builder gets the keyword and node restrictions as join and
filter fragments, built by the same steps a standard search uses. The four searches that match only the whole
string (`!images`, `!integrityfail`, `!locked`, `!noningested`) cannot be combined; `!images dog` becomes a
plain search for `dog`.

```mermaid
flowchart TD
    IN([search string<br>e.g. !collection5 title:dog, @@12]) --> W{Only wildcards?}
    W -- yes --> EMPTY[search = empty string]
    W -- no --> NT[resolve_given_nodes<br>remove every @@N and @@!N token]
    EMPTY --> NT
    NT -- "@@N" --> NB[(node_bucket<br>one AND group per word,<br>tokens inside a word are ORed)]
    NT -- "@@!N" --> NBN[(node_bucket_not)]
    NT -- field not viewable --> DROP[token dropped]
    NT --> ID{Whole string<br>an integer?}
    ID -- yes, and a resource has that ref --> MR[(matches_resource_id = true)]
    ID -- otherwise --> SP
    MR --> SP{Starts with !<br>other than !empty?}
    SP -- yes --> KEEP[search keeps the whole string<br>including the identifier]
    KEEP --> AFTER{Text after<br>the first space?}
    AFTER -- no --> NOKW[keywords = none]
    AFTER -- yes --> SPLIT
    SP -- no --> WS{Any whitespace<br>in the search?}
    WS -- no --> ONE[one keyword, unsplit]
    WS -- yes --> SPLIT[split_keywords<br>spaces, commas and configured separators]
    ONE --> DEDUP[unique, drop wildcard-only terms]
    SPLIT --> DEDUP
    DEDUP --> HOOK[dosearchmodifykeywords hook]
    HOOK --> OUT[(ParsedSearch<br>search = !collection5 title:dog<br>keywords = title:dog<br>node_bucket = 12<br>special = collection, 5)]
    NOKW --> OUT
    OUT -- special --> B1[search_special_builder<br>picks the !collection builder]
    OUT -- keywords --> B2[search_keyword_classify<br>field terms, phrases, wildcards, dates, !empty;<br>a second ! word is ignored]
    OUT -- node buckets --> B3[search_query_nodes]
    B2 -- join and filter fragments --> B1
    B3 -- join and filter fragments --> B1
```

![Parsing the search string](images/search_pipeline_parse.png)

## Building the query

The query is built in two halves, with the keywords classified in between. Each step is a plain function taking
the context, the query and, where needed, the parsed search.

`search_query_base()` builds everything that does not depend on the search terms: what was asked for, what the
user may see and which columns come back. Its result is a complete query for every resource the user may be shown.
`search_query_classify()` then reads what kind of term each keyword is, without adding any SQL. That is the point
where a search provider may answer. `search_query_match()` narrows the base query to the search terms; its steps
depend on one another (keywords add nodes, nodes and unions feed the score), and it notes each dependency where it
calls the step.

```mermaid
flowchart LR
    subgraph base [search_query_base]
        direction TB
        O[search_query_order<br>ORDER BY via resolve_search_order_by] --> F[search_query_filter<br>requested types, permissions, archive, editable]
        F --> CM[search_query_collection_members<br>the resource_collection parameter]
        CM --> DU[search_query_disk_usage<br>outer query that sums disk usage]
        DU --> A[search_query_access<br>custom access joins rca / rca2]
        A --> S[search_query_select<br>columns, modifyselect hooks, resultant_access, field columns]
        S --> TO[search_query_type_order<br>resource type join]
        TO --> P[hook search_pipeline_setup<br>then search_query_media_join]
        P --> UF[search_query_user_filters<br>search filter, edit filter]
        UF --> FO[search_query_featured_only<br>permission J]
    end
    subgraph match [search_query_match]
        direction TB
        K[search_query_keywords<br>one union, join or filter per keyword] --> N[search_query_nodes<br>resource_node joins, NOT EXISTS]
        N --> SU[search_query_unresolved<br>stop when a keyword is unmatched]
        SU --> AU[search_query_assemble_unions<br>derived table h, keyword_N_found conditions]
        AU --> SC[search_query_score<br>relevance score, total_hit_count]
        SC --> NF[search_query_number_first<br>a resource number search lists that resource first]
    end
    base --> CL[search_query_classify<br>Keyword objects, no SQL]
    CL -- no provider answered --> match
    CL -- a provider answered --> PS[search_provider_statement<br>base query for the provider's refs]
    match --> C[search_query_compile<br>results statement / count statement]
```

![Building the query](images/search_pipeline_query_build.png)

What each step touches on the `SearchQuery`:

| Step | select | join | filter | unions | score / order |
| --- | --- | --- | --- | --- | --- |
| `search_query_order` | | | | | order_by, order_needs_fields |
| `search_query_filter` | | | adds (the base filter) | | |
| `search_query_collection_members` | | | restricts | | |
| `search_query_disk_usage` | | | | | prefix, suffix |
| `search_query_access` | | adds | adds | | |
| `search_query_select` | sets | | | | |
| `search_query_type_order` | adds | adds | | | |
| `search_query_media_join` | | adds | | | |
| `search_query_user_filters` | | | adds | | |
| `search_query_featured_only` | | prepends | | | |
| `search_query_classify` | | | | | classified, keywords |
| `search_query_keywords` | | adds (dates, ranges) | adds (omit, dates, ranges) | adds | |
| `search_query_nodes` | | adds | prepends NOT EXISTS | | hitcount_select |
| `search_query_assemble_unions` | | adds derived table | adds union condition | consumes | |
| `search_query_score` | adds total_hit_count | | | | score |
| `search_query_number_first` | | | | | order_by |

### Restrictions

What limits the results whatever the search terms is decided as data and written as SQL in a second step. A
`SearchRestriction` is one rule, a case of the `SearchRule` enum, with the values it applies to: for example
`HiddenTypes` with `types`, or `Pending` with `user` and `types`. The enum documents each rule and the keys of its
values. A function named `search_restriction_...()` looks at the context and the permissions and returns the
restriction, or null when the rule does not apply to this user. It writes no SQL.

`search_query_restrict()` is the one place a restriction becomes SQL. It writes the restriction into the query and
keeps it in `SearchQuery::$restrictions`, in the order applied. Most rules are one WHERE condition, which
`search_restriction_sql()` returns. The others are written by `search_query_restrict()` itself: the two custom
access joins, the featured collections join, a condition that brackets the filter so far, a saved filter, and the
`search_all_workflow_states_filter` hook, which is handed the filter.

`search_query_filter()` in `search_filter.php` applies the base filter: the restrictions that `search_restrictions()`
lists, in the order the clauses appear in the SQL.

| Rule | Decided by | Applies when |
| --- | --- | --- |
| `ResourceTypes` | `search_restriction_types()` | resource types were asked for, and the search is not a collection |
| `RecentDays` | `search_restriction_recent()` | a recent-days limit was asked for |
| `Contributors` | `search_restriction_contributors()` | `$resource_created_by_filter` is set |
| `HiddenTypes` | `search_restriction_hidden_types()` | the user has 'T' permissions |
| `Confidential` | `search_restriction_confidential()` | the user has no 'v' permission |
| `ArchiveStates`, `AllWorkflowStates`, `OmitArchived` | `search_restriction_archive()` | see below |
| `Pending` | `search_restriction_pending()` | the user has no 'v' permission |
| `BlockedStates` | `search_restriction_blocked_states()` | the user has 'z' permissions |
| `MinHeight` | `search_restriction_media()` | `$heightmin` is set; `search_query_media_join()` adds its join after the `search_pipeline_setup` hook |
| `NotTemplate` | (always) | the batch upload templates are never returned |
| `AccessLevel` | `search_restriction_access_level()` | a user with 'v' asked for one access level |
| `Editable` | `search_restriction_editable()` | the search is editable-only |

The steps of `search_query_base()` outside the base filter apply the other rules through the same function:
`CollectionMembers` (`search_query_collection_members()`), `CustomAccess` (`search_query_access()`),
`SearchFilter` and `EditFilter` (`search_query_user_filters()`) and `FeaturedOnly`
(`search_query_featured_only()`).

Configuration comes from the context; permissions are read live because the `modifyuserpermissions` hook runs
first and may replace them.

The archive step does not know the special searches by name. `search_special_archive_states()`, which sits beside
the dispatch table in `search_special.php`, returns a `SearchArchiveStates` value for the search: `Any` for
collections, lists and the pending searches, `AllWorkflow` for related resources, `!hasdata` and integrity
failures, and `Requested` for everything else. The only special search the filter still names is `!collection`,
which has three rules of its own that configuration controls: resource types are ignored, archived members can be
omitted, and a collection shared with a key issued for it can show pending resources.

The `Editable` restriction is made of parts, each a restriction of its own with an `Editable...` rule. One
function decides each part, and a part that does not apply is left out: `search_editable_restricted()`,
`search_editable_pending()`, `search_editable_states()`, `search_editable_allowed_types()`,
`search_editable_blocked_types()` and `search_editable_own_contributions()`. Their conditions are joined with AND
in that order, and the `modifysearcheditable` hook is given the result and may replace it.
`search_filter_ert_types()` lists the
resource types the user's 'ert' permissions name, which are exceptions in both pending rules and in the state rule.

`search_query_compile()` produces:

```sql
{prefix} SELECT DISTINCT {score} score, {select} FROM resource r {join}
WHERE {filter} GROUP BY r.ref, user_access, group_access ORDER BY {order_by} {suffix}
```

`search_query_compile_count()` gives the count statement used for paging: the same FROM, WHERE and GROUP BY with only `r.ref` and the two access
columns selected, which measured 1.1x to 4.0x faster than counting the full row. Disk-usage searches (which wrap
the statement in `{prefix}` and `{suffix}`) keep the full form because the wrapper reads the columns.

## Keywords

`search_query_keywords()` walks `SearchQuery::$keywords` by index. A handler may append tokens to that list (a
term containing a colon that is not a field name, or a term containing configured separators), so the loop
re-reads the count each time. The index identifies a keyword in `SearchQuery::$unresolved` and in SQL aliases.

`search_keyword_classify()` does all the string inspection once and returns a `Keyword` with a kind. It settles
the fulltext prefix, quoted phrases and `!` prefixed terms itself and hands a term containing a colon to
`search_keyword_classify_field()`, which resolves the field and picks the date, numeric range, fixed list, phrase
or standard form. `search_keyword_needs_quoting()` holds the rule that turns an unquoted term with special
characters into a phrase.

Classification also reads everything the text of the keyword says, into `Keyword::$form`. Nothing is left for the
matching functions to parse: they resolve words against the keyword table and write SQL.

| Kind | Form | Read by | Holds |
| --- | --- | --- | --- |
| Standard | `StandardKeyword` | `search_keyword_standard_form()` | the text to match, `omit` for `-word`, `wildcards` for `word*`, `or` and `alternatives` for `red;blue`, `empty_field` and `empty_types` for `!empty`, `separator_parts`, and `non_field` |
| Phrase | `PhraseKeyword` | `search_keyword_phrase_form()` | the words that are indexed, how far each follows the one before, and `omit` for `-"..."` |
| Date | `DateKeyword` | `search_keyword_date_form()` | a `DateForm` (`Value`, `Range` or `Part`) with the value, the earliest and latest date, or the year, month or day of a simple search part |
| NumRange | `NumRangeKeyword` | `search_keyword_numrange_form()` | `min` and `max` |

Three points about the standard form:

- A common word that is not indexed is classified `Ignored`. A group of alternatives made only of such words is
  `NoMatch`: the search must find nothing, and must not become an unrestricted one.
- `non_field` is a `NonFieldMatch`: what the keyword matches apart from metadata. It holds the resource ID when
  the whole search is the ref of a resource, a resource type name, and the users the keyword finds when
  `$index_contributed_by` is on. For the users it also keeps the statement that found them, which the query uses
  as a sub query so that a long list is not bound one by one.
- `separator_parts` are the keywords to read in place of this one when it is not indexed whole. Whether the split
  happens depends on the index, so the matcher decides: MySQL splits when the keyword table does not hold the
  whole term.

For an `!empty` term classification also checks that the field exists and that the user may see it, and works
out the resource types to look at (`search_keyword_empty_types()`).

```mermaid
flowchart TD
    S([raw keyword]) --> Q{Quoted and starts<br>with the fulltext prefix?}
    Q -- yes --> FT[Fulltext]
    Q -- no --> SP{Starts with ! other<br>than !empty?}
    SP -- yes, not quoted --> IG[Ignored]
    SP -- no --> COL{Contains a colon?}
    COL -- yes --> FLD{Field short name exists?}
    FLD -- no --> RQ[Requeue: split on the colon]
    FLD -- yes --> VA{User may view the field?}
    VA -- no --> STOP([SearchStop false])
    VA -- yes --> KIND{Field type and value}
    KIND -- date type, not quoted --> DT[Date<br>form: DateKeyword]
    KIND -- text type, value numrange... --> NR[NumRange<br>form: NumRangeKeyword]
    KIND -- fixed list, value names nodes --> FL[FixedList<br>nodes]
    KIND -- otherwise --> AQ
    COL -- no --> AQ{Special characters,<br>no space, no wildcard?}
    AQ -- yes --> PH[Phrase: auto-quoted<br>form: PhraseKeyword]
    AQ -- no, quoted --> PH
    AQ -- no, not quoted --> HK{customsearchkeywordfilter<br>hook claims it?}
    HK -- yes --> IG
    HK -- no --> SF{search_keyword_standard_form<br>anything to match?}
    SF -- a common word --> IG
    SF -- alternatives that are<br>all common words --> NM[NoMatch]
    SF -- !empty with no field<br>the user can see --> STOP
    SF -- yes --> ST[Standard<br>form: StandardKeyword]
```

![Keyword classification](images/search_pipeline_keywords.png)

Each kind has one handler, which writes SQL from the form:

| Kind | Handler | Adds |
| --- | --- | --- |
| Fulltext | `search_keyword_fulltext()` | union: `MATCH(name) AGAINST` over node names |
| Date | `search_keyword_date()` | joins and filters on the date field. The simple search parts share one join. A range, and a value on a date range field, use `search_keyword_date_bound()`, the join that requires a date on or after, or on or before, another. A value on a date field must start the date |
| NumRange | `search_keyword_numrange()` | join and range filter on a text field |
| FixedList | (inline) | the resolved nodes go to `SearchQuery::$node_bucket` |
| Phrase | `search_keyword_phrase()` | union requiring adjacent keyword positions in one node, or a NOT IN filter for `-"..."` |
| Standard | `search_keyword_standard()` | see below |
| NoMatch | (inline) | the filter `1 = 0` |
| Requeue | (loop) | the split tokens are appended to the keyword list |
| Ignored | (none) | |

`search_keyword_standard()` resolves the keyword (stemmed, then unstemmed, in `search_keyword_resolve()`). When
it is not indexed, it queues the separator parts of the form if there are any, or records a plain keyword for the
suggestion. Otherwise it gathers the keywords to match into one list: the keyword, its alternatives and, with
stemming, the term as typed (`search_keyword_resolve_unstemmed()`). Then it adds one of:

```mermaid
flowchart LR
    R[resolved keyword] --> O{Starts with a minus?}
    O -- yes --> OM[search_keyword_omit<br>filter: r.ref NOT IN resources with the keyword]
    O -- no --> E{Starts with !empty?}
    E -- yes --> EM[search_keyword_empty<br>union: resources with no value in the field]
    E -- no --> W{wildcard?}
    W -- yes --> WC[search_keyword_wildcard<br>union: fulltext, LIKE or RLIKE on node names]
    W -- no --> SD[search_keyword_union<br>union: node_keyword match<br>with related and alternative keywords]
```

![Union assembly](images/search_pipeline_union_assembly.png)

Three helpers are shared by the handlers: `search_keyword_restriction()` builds the clause excluding hidden
fields, fields excluded by the `excludefieldsfromkeywordsearch` hook and, for field-specific terms, every other
field (the phrase handler passes the alias of each word's `node_keyword` join); `search_keyword_alternative_refs()`
resolves the alternatives of `red;blue`; `search_keyword_related()` adds related keywords, including stems when
stemming is on.

`search_keyword_wildcard()` only chooses how to match and leaves the union to one of three functions:
`search_keyword_wildcard_fulltext()`, `search_keyword_wildcard_like()` and `search_keyword_wildcard_regex()`. The
last takes its full text prefilter from `search_keyword_wildcard_prefilter()`.

## Union assembly

Each keyword contributes a `KeywordUnion`: a SELECT returning `resource`, a `[bit_or_condition]` placeholder and
a score, plus a flag saying whether it is an alternative to its neighbours. `search_query_assemble_unions()`
numbers them, fills the placeholders, and joins one derived table:

```sql
JOIN (
    SELECT resource, sum(score) AS score,
           BIT_OR(keyword_1_found) AS keyword_1_found, BIT_OR(keyword_2_found) AS keyword_2_found
    FROM (
        SELECT resource, TRUE AS keyword_1_found, FALSE AS keyword_2_found, hit_count AS score FROM ... -- keyword 1
        UNION
        SELECT resource, FALSE AS keyword_1_found, TRUE AS keyword_2_found, hit_count AS score FROM ... -- keyword 2
    ) AS hits GROUP BY resource
) AS h ON h.resource = r.ref
```

and the WHERE condition `(h.keyword_1_found) AND (h.keyword_2_found)`. Consecutive unions flagged as
alternatives are OR'd within one bracket; the summed score becomes the relevance score.

## Objects

```mermaid
classDiagram
    class SearchContext {
        +string restypes
        +array archive
        +int or array fetchrows
        +string sort
        +string requested_order_by
        +bool access_override
        +bool returnsql
        +bool return_refs_only
        +int userref
        +int usergroup
        +bool sees_all_access
        +bool sees_restricted
        +bool featured_only
        +array x_restricted_types
        +int or null search_filter_id
        +int or null edit_filter_id
        +array hidden_indexed_fields
        +array resource_types
        +bool stemming
        +array noadd
        +int date_field
        +int view_title_field
    }
    class ParsedSearch {
        +string search
        +array keywords
        +array node_bucket
        +array node_bucket_not
        +bool matches_resource_id
        +SpecialSearchTerm or null special
    }
    class SpecialSearchTerm {
        +string name
        +array values
    }
    class SearchQuery {
        +PreparedStatementQuery select
        +PreparedStatementQuery join
        +PreparedStatementQuery filter
        +string access_columns
        +string score
        +string order_by
        +bool order_needs_fields
        +string prefix
        +string suffix
        +array unions
        +array keywords_used
        +array keywords
        +array unresolved
        +int join_count
        +array node_bucket
        +int or null basic_date_join
        +array basic_date_parts
        +array classified
        +bool match_keywords
        +array restrictions
        +addSelect(sql, params)

        +andFilter(sql, params)

        +restrictFilter(sql, params)

        +prependFilter(sql, params)

        +addJoin(sql, params)

        +prependJoin(sql, params)
        +addUnion(union)
        +addKeywords(keywords)
    }
    class KeywordUnion {
        +PreparedStatementQuery sql
        +bool or_group
    }
    class Keyword {
        +KeywordKind kind
        +int index
        +string text
        +array or null field
        +string field_name
        +array nodes
        +array requeue
        +form
    }
    class StandardKeyword {
        +string text
        +bool omit
        +int or null empty_field
        +array or null empty_types
        +bool or
        +array alternatives
        +bool wildcards
        +bool literal_alternatives
        +array or null separator_parts
        +NonFieldMatch non_field
    }
    class PhraseKeyword {
        +array words
        +array steps
        +bool omit
    }
    class DateKeyword {
        +DateForm form
        +string value
        +string or null from
        +string or null to
        +string part
    }
    class NumRangeKeyword {
        +string min
        +string max
    }
    class SearchRestriction {
        +SearchRule rule
        +array values
    }
    class SearchStop {
        +string or array or false result
        +string reason
    }
    class SearchProviderRequest {
        +ParsedSearch parsed
        +array keywords
        +array restrictions
        +SearchContext ctx
        +string order_by
    }
    class SearchProviderResult {
        +array refs
        +int total
    }
    SearchQuery "1" o-- "*" KeywordUnion
    SearchQuery "1" o-- "*" Keyword : classified
    SearchQuery "1" o-- "*" SearchRestriction : restrictions
    SearchQuery ..> SearchStop : steps may return
    Keyword ..> KeywordKind
    Keyword "1" o-- "0..1" StandardKeyword : form
    Keyword "1" o-- "0..1" PhraseKeyword : form
    Keyword "1" o-- "0..1" DateKeyword : form
    Keyword "1" o-- "0..1" NumRangeKeyword : form
    ParsedSearch "1" o-- "0..1" SpecialSearchTerm
    SearchProviderRequest "1" o-- "*" Keyword
    SearchProviderRequest "1" o-- "*" SearchRestriction
    SearchProviderRequest ..> SearchProviderResult : a provider returns
```

![Objects](images/search_pipeline_objects.png)

Only `SearchQuery` is mutable; the context, the parsed search, each `Keyword` with its form, each
`SearchRestriction`, the `SpecialSearchTerm` and the request and result of a search provider are readonly.
Keyword matching
copies the parsed keywords and node bucket onto the query and adds to them there. Steps change the query only
through its methods, so a reader can find every place a fragment is built by searching for the method name.
A clone of a `SearchQuery` has its own fragments; `search_provider_statement()` relies on that to leave the base
query as it was.

## Special searches

A special search answers instead of the standard query: the `!` searches, a resource ID when
`$config_search_for_number` is set, and anything a plugin claims through the `addspecialsearch` hook. They live in
`include/search_special.php`.

A core special search is read once, by `search_special_term()`, when the search string is parsed. The result is a
`SpecialSearchTerm`: the name of the search without the `!`, and the values the string gives it. The names are
picked by a single ordered `match`, so the precedence between identifiers that share a prefix (`!relatedpushed`
before `!related`, `!colourkey` before `!colour`, `!listall` read as `list`) is visible in one place. Searches
that match only the whole string (`!images`, `!integrityfail`, `!locked`, `!noningested`) are not special
searches when keywords follow them. `search_special_term_values()` reads the values, and lists them for each
search:

| Search | Values |
| --- | --- |
| `!last10` | `count` |
| `!duplicates7` | `resource` |
| `!collection5` | `collection` |
| `!related5`, `!relatedpushed5` | `resource` |
| `!geo51bm1t52b0` | `bottom_left`, `top_right` |
| `!colourkeyRGBW`, `!colourR` | `key`, `colour` |
| `!rgb:250,10,5` | `rgb` |
| `!resource9`, or a number with `$config_search_for_number` | `resource` |
| `!contributions4` | `user` |
| `!list3:4`, `!listall3:4` | `resources`, `all` |
| `!hasdata8` | `field` |
| `!propertieshmin:100;fext:jpg` | `properties`, a list of name and value pairs |
| `!report18p0d23` | `report`, `period` |

The values are as typed. A builder checks them where it has to: `!duplicates` returns nothing for a value that is
not a resource ID, `!last` falls back to 1000, and `!geo` ends the request when the string gives no box.

The search then runs in three steps:

1. `search_special_builder()` names the builder for the term: `search_special_<name>()`. It returns none for
   `!noningested` without the 'a' permission. The permission is checked here and not when the string is parsed,
   because the `modifyuserpermissions` hook runs in between.
2. `search_special_build()` runs the builder, then the `addspecialsearch` hook with whatever the builder produced,
   so a plugin can add a search or replace a core one. It returns the filled `SpecialSearch`, a `SearchStop` when
   the search is answered without a query (a collection the user may not see, an invalid `!duplicates` ID), or
   null when nothing recognised the search and the standard query should run.
3. `search_special_finish()` is the counterpart of `search_execute()`. It calls `search_special_compile()`, which
   fills the `[SELECT_SQL]`, `[GROUP_BY_SQL]` and `[ORDER_BY_SQL]` placeholders twice, for the full query and for
   the reduced query that counts rows or lists references. It then runs them through `search_fetch()`, fires
   `beforereturnresults` and pads a row limited result with `search_pad_rows()`.

The `!collection` builder is the only one with rules of its own before the query, so it is in four parts:

- `search_special_collection()` takes the collection number from the term, asks the two functions below and
  writes the query.
- `search_special_collection_denied()` returns the reason a user may not search the collection, or null. A user
  with the 'a' permission always may. Anyone else needs the collection to be on their list and readable, or to
  hold an external share key issued for it.
- `search_special_collection_listed()` answers whether the collection is on that list. It does not build the
  list: it reads the collection once with `search_special_collection_details()` and tests it against each rule
  with `search_special_collection_in_user_collections()`, `search_special_collection_public()`,
  `search_special_collection_requested()` and `search_special_collection_researched()`. The rules are those of
  `get_user_collections()`, `search_public_collections()`, `get_requests()` and `get_research_requests()`, so a
  change to one of those functions needs the same change here, and `SearchCollectionListedTest` fails when they disagree. The
  group list of `$public_collections_confine_group` is shared: both read `public_collections_confined_groups()`.
  Building the list loaded every public collection for each collection search. With 3,000 public collections
  the single test took the database time of a collection search from 16 ms to 1 ms.
- `refresh_smart_collection()` in `include/collections_functions.php` brings a smart collection up to date with
  its saved search, in the background when `$smart_collections_async` is on. It is skipped when only the disk
  usage is asked for.

### The shared result tail

The standard query and a special search end the same way, through two functions in `do_search.php`:

- `search_fetch()` resolves `$fetchrows` into an offset and a row count (`setup_search_chunks()`) and runs the
  statement with a total (`sql_limit_with_total_count()`). The `!rgb` search, which is limited to 500 rows, passes
  that limit so a chunk cannot start past it.
- `search_pad_rows()` turns that into the list returned for an integer `$fetchrows`: the rows, followed by `0`
  entries up to the total when a row limit applies, or `[]` when nothing matched. Nothing is padded when every
  row was requested.

The standard query shapes its rows with `search_shape_result()`, and so do the results of a search provider, so
those two cannot drift apart.

An array `$fetchrows` returns the total/data structure from `search_fetch()` as it is, on both paths. Three
differences between the paths are part of what callers and plugins see, so each path keeps them in its own
function, where they are a few lines side by side rather than two copies of the whole tail:

| | `search_execute()` with `search_shape_result()` | `search_special_finish()` |
| --- | --- | --- |
| Refs only | A list of `['ref' => N]`, never padded | The rows of the reduced query, padded like any other result |
| `beforereturnresults` | Given the padded rows; not called for refs only or when nothing matched | Given the total/data structure; always called for an integer `$fetchrows` |
| Keyword usage | Logged here, for keywords that exist; not logged when an integer `$fetchrows` search matched nothing | Logged by `search_run_special()` for every answered search |

A builder is a function `search_special_<name>(SpecialSearch $s): SpecialSearch` that reads the values of
`$s->term`, fills `$s->sql` with the SQL
template and may rewrite `$s->select`, `$s->order_by`, `$s->join` and `$s->filter`. The template includes the
prefix and suffix itself, because some searches wrap the query differently. Four output properties carry what the
finish step needs beyond the template: `order_by_params` and `hard_limit` for `!rgb`, and `cache_count` for
`!hasdata`. The four searches that only add a condition on the resource row (`!archivepending`, `!images`,
`!integrityfail`, `!locked`) share `search_special_where()`.

The `!properties` builder takes the name and value pairs from the term and asks
`search_special_property_condition()` for the
condition of each one. That function holds the table of plain comparisons (`hmin`, `hmax`, `wmin`, `wmax`, `pi`,
`cu`), converts megabytes for `fmin` and `fmax`, and hands `fext` and `orientation` to
`search_special_property_extension()` and `search_special_property_orientation()`. It returns null for a part
that is not a known property, and the builder skips it. A new property is one more entry in the table or one more
case.

`search_special()` in `search_functions.php` keeps its thirteen-argument signature for plugins and for test 1210;
it reads the term, builds the `SpecialSearch` and calls `search_special_execute()`, the same entry
`search_run_special()` uses.

The SQL each builder produces is unchanged from the previous implementation, including its whitespace, which the
snapshot test checks.

### Ordering

`search_query_order()` in `search_order.php` resolves the ORDER BY once, early in `search_query_base()`, because
the select step needs to know whether the ordering reads metadata field columns. `resolve_search_order_by()` holds
the table of named orderings; `search_order_by_field()` builds the clause for a `fieldN` ordering from the field's
sort method and constraint. The step cannot move into `search_context_create()`: the collection ordering depends
on the parsed search string, and the `modifyorderarray` hook would then run before `alternativeresults`.

A special search that needs something else rewrites `$s->order_by` in its builder: `!last` and the related
searches drop the table alias, `!rgb` orders by colour distance with its own parameters, and `!relatedpushed`
calls `resolve_search_order_by()` for its configured ordering. `set_search_order_by()`, the previous entry point,
had no callers left and has been removed along with the `$include_fieldx` global it wrote.

## Search providers

A search provider is a plugin that answers a search from an index of its own, such as Typesense, in place of the
keyword matching in MySQL. It uses the `search_provider` hook, fired from `search_run_provider()` in
`include/search_provider.php`.

The hook is fired after `search_query_base()` and `search_query_classify()` and before `search_query_match()`.
Nothing has been looked up in the keyword table at that point, so a provider is asked about a word MySQL has not
indexed, and no keyword matching is paid for when it answers.

| | |
| --- | --- |
| The provider is given | One `SearchProviderRequest`: the `ParsedSearch` (the string, the keywords as typed, the node restrictions), the classified `Keyword` objects (kind, field, nodes for a fixed list term, and the form: what the text asks for), the `SearchRestriction` list (every rule core wrote into the base query, with its values), the `SearchContext` (`fetchrows`, sort, the fields hidden from the user) and the ORDER BY the standard query would use. |
| The provider returns | A `SearchProviderResult`: the refs of the matching resources in result order, for the rows `fetchrows` asks for, and the total number of matches. It returns nothing to decline. |
| Core then | Loads the rows with `search_provider_statement()`: the base query restricted to those refs, in their order. It shapes them with `search_shape_result()`, as it shapes the rows of the standard query. |

What follows from core loading the rows:

- The permissions and filters of the user apply to a provider's results exactly as they do to a standard search.
  A provider cannot show a resource the base query would not.
- A ref the user may not see is left out, which leaves that page short while the total stays as the provider gave
  it. A provider should apply the restrictions it is given in its own index, so that its pages and totals are
  right, and decline a search with a rule it cannot answer for or does not know. A rule added to core later
  reaches a provider as a `SearchRule` case it has not seen.
- Two rules hand their SQL to a plugin hook, which may change it in ways the restriction does not show:
  `AllWorkflowStates` (`search_all_workflow_states_filter`) and `Editable` (`modifysearcheditable`). What core
  loads is filtered by the SQL as the plugin left it.
- A keyword must not match in a field the user cannot see. `SearchContext::$hidden_indexed_fields` lists them,
  and the `excludefieldsfromkeywordsearch` hook returns any a plugin excludes.
- The provider does not build SQL and does not shape the result. The rows have the same columns as those of a
  standard search, with `r.hit_count` as the score.

A provider is not offered:

- a special search, which is any search starting with `!` other than an `!empty` term;
- a search for a resource number when `$config_search_for_number` is set, or a search for which a plugin has set
  `$keysearch` to false;
- a search with a `NoMatch` keyword, which the standard query answers with no results;
- a search for the SQL (`$returnsql`) or for the disk usage total (`$return_disk_usage`).

Trunk's `exclude_confidential_overrides` option is retained for MCP searches. It resolves effective custom access
and any native edit exceptions before counting or pagination, using `search_page_with_custom_access()` in bounded
batches. Its options are carried by `SearchContext`. The native visibility clause is recorded as the SQL-only
reason `effective_custom_access`, so these searches are not offered to an external provider.

Other limits:

- An answer holds at most `SEARCH_PROVIDER_MAX_REFS` (30,000) refs, because each is bound twice in one statement.
  A larger answer is treated as declined and the standard query runs.
- Keyword usage is not logged for a search a provider answers, since no keyword of the keyword table was
  matched. A provider that wants the statistic calls `log_keyword_usage()` itself.
- A provider that finds nothing returns a result with no refs. The search then returns no results; the
  "did you mean" suggestions of the standard search are not made.
- `hook()` calls every plugin. When more than one provider answers, the last answer stands.

A minimal provider:

```php
function HookMyproviderAllSearch_provider(SearchProviderRequest $request)
{
    $filters = [];
    foreach ($request->restrictions as $restriction) {
        switch ($restriction->rule) {
            case SearchRule::ArchiveStates:
                $filters[] = ["archive", "in", $restriction->values["states"]];
                break;
            case SearchRule::HiddenTypes:
                $filters[] = ["resource_type", "not in", $restriction->values["types"]];
                break;
            case SearchRule::NotTemplate:
                break; // this index holds no templates
            default:
                return null; // decline: a rule this index cannot apply
        }
    }
    setup_search_chunks($request->ctx->fetchrows, $offset, $rows);
    $found = myprovider_query($request->keywords, $filters, $offset, $rows);
    return new SearchProviderResult($found["refs"], $found["total"]);
}
```

The older `external_search` hook is unchanged and still fired from `search_run_external()`, after
`search_query_match()`. A plugin on that hook is asked only once MySQL has matched every keyword, is not asked at
all when a keyword is not in the keyword table, is handed join and filter fragments that already contain the
keyword match, and must apply the filter and shape the result itself. New code should use `search_provider`.

## Hooks

| Hook | Fired from | Arguments |
| --- | --- | --- |
| `modifyfetchrows` | `search_context_create()` | fetchrows |
| `modifyuserpermissions` | `search_restrictions()` | none; the return value replaces `$userpermissions` |
| `search_all_workflow_states_filter` | `search_query_restrict()`, for the `AllWorkflowStates` rule | filter (object, so plugins can append) |
| `modifysearcheditable` | `search_restriction_editable_sql()` | editable filter, userref; the return value replaces the clause |
| `alternativeresults` | `do_search()` | go |
| `dosearchmodifykeywords` | `search_parse()` | keywords, search |
| `modifyselect`, `modifyselect2` | `search_query_select()` | none; the return value is appended to the select |
| `search_pipeline_setup` | `search_query_base()` | search, select, join, filter, "" (objects, so plugins can append). May set the global `$keysearch` to false to skip keyword matching |
| `search_provider` | `search_run_provider()` | one `SearchProviderRequest`; a returned `SearchProviderResult` answers the search, see [Search providers](#search-providers) |
| `customsearchkeywordfilter` | `search_keyword_classify_field()` | [field name, value] |
| `excludefieldsfromkeywordsearch` | `search_keyword_standard()`, `search_keyword_phrase()`, `search_keyword_empty_types()` | none; returns field refs to exclude |
| `external_search` | `search_run_external()` | the call arguments plus filter, join, select |
| `addspecialsearch` | `search_special_build()` | search, select, join, filter, sql (objects; a returned `PreparedStatementQuery` replaces the query) |
| `modifycollectionsearchsql` | `search_special_collection()` | sql; a returned query replaces it |
| `beforereturnresults` | `search_shape_result()`, `search_special_finish()` | result, archive (rows from the standard query or a search provider; the total/data structure from a special search) |
| `zero_search_results` | `search_suggest_zero_results()` | none |

Two ordering differences from the previous implementation: `modifyfetchrows` now fires while the context is
built, before `alternativeresults`; and the legacy text-filter migration runs at context creation even for
searches that return early.

## Extending

The rule for all three is the same: describe first, then write SQL from the description.

To add a keyword form: add a case to `KeywordKind`, detect it in `search_keyword_classify()` and read its text
into a form object there, write a `search_keyword_<kind>()` function that adds to the `SearchQuery` from that
form, and dispatch it in `search_query_keywords()`.
To add a restriction: add a case to `SearchRule` that documents its values, write a `search_restriction_<name>()`
function that returns it, add its SQL to `search_restriction_sql()`, and list the function in
`search_restrictions()` when it belongs to the base filter. A provider that does not know the new rule declines
the search.
To add a pipeline step: write `search_query_<step>(SearchContext $ctx, SearchQuery $query)` and call it from
`search_query_base()` when it does not depend on the search terms, so that it also applies to the results of a
search provider, and from `search_query_match()` when it does. To add a core special search: write
`search_special_<name>(SpecialSearch $s): SpecialSearch` in `search_special.php`, add its match to
`search_special_term()` at the right point in the order and its values to `search_special_term_values()`, and add
it to `search_special_archive_states()`
when the search should not be limited to the requested archive states; a plugin uses the `addspecialsearch` hook instead.
Steps take what they need from the context; a step that keeps to that can be exercised with a hand-built
`SearchContext`. Globals remain in these places: `$keysearch` in `search_query_base()`, which copies it to
`SearchQuery::$match_keywords` after the `search_pipeline_setup` hook, the helpers kept from the
previous implementation (`get_filter_sql()`), `resolve_search_order_by()`, which reads `$date_field` and
`$view_title_field` because the `!relatedpushed` builder calls it without a context, the filter steps, which read
`$userpermissions` live because the `modifyuserpermissions` hook may replace it, and the special
search builders, each of which declares the configuration globals it reads.

## Tests and tools

| Check | What it does |
| --- | --- |
| `tests/Integration/SearchSqlSnapshotTest.php` | Runs 229 searches across the keyword, special-search, filter, ordering, collection and native custom-access paths. Checks exact normalised pipeline SQL against `tests/Fixtures/Search/do_search_sql_snapshot.php`, then executes independently captured trunk r30314 SQL against the same fixtures and compares complete rows in order. Also captures and compares six executed count queries. Existing deliberate differences are asserted explicitly. |
| `tests/Integration/SearchKeywordRestrictionsTest.php` | Excluded and hidden fields are both bound in every keyword union, with matching placeholders. |
| `tests/Integration/SearchZeroResultSuggestionTest.php` | A search whose keywords never occur together suggests dropping the least used one. |
| `tests/Integration/SearchEditableStatesTest.php` | Editable-only searches exclude each configured additional archive state the user cannot edit. |
| `tests/Integration/FilterLifecycleTest.php` | Mixed required/forbidden node conditions under ALL, ANY and NONE, alone and with another rule. Search and edit filters return the expected resources and totals, agreeing with `filter_check()` for every metadata combination. |
| `tests/Integration/SearchPlanTest.php` | The provider receives both conditions of a mixed saved-filter rule, joined with AND for ALL/ANY and negated together for NONE. Its resource-type conditions also honour forced `ert` access over `XE` restrictions. |
| `tests/Integration/SearchSpecialStatesTest.php` | `!archivepending`, `!userpending`, `!resource` and `!listall` against resources in each workflow state. |
| `tests/Integration/SearchSpecialImagesTest.php` | `!images`, `!colourkey`, `!colour`, `!rgb` and `!geo` against preview columns written directly, and the base filter on both `!colour` patterns for an administrator and for a user without the 'v' permission. |
| `tests/Integration/SearchOrderByTest.php` | Every named ordering in `resolve_search_order_by()`, plus the fallbacks for an unknown value and for a field outside the table joins. |
| `tests/Integration/SearchResultOptionsTest.php` | Row limit padding, chunked fetchrows, refs only with and without a row limit, a search matching nothing, disk usage totals, the recent days limit and the archive list. |
| `tests/Integration/SearchHooksTest.php` | The keyword, select, special search, editable filter, fetchrows, alternative results, before-return and zero-results hooks through a test plugin. |
| `tests/Integration/SearchSpecialPropertiesTest.php` | Every `!properties` option, their combination, ignored values and a node restriction. Creation/modification date bounds include the full end date and are applied through the refactored special-search builder. |
| `tests/Integration/SearchSpecialFlagsTest.php` | `!integrityfail`, `!locked`, `!nopreview`, `!hasdata`, `!contributions` and `!last` against resource columns written directly. |
| `tests/Integration/SearchSpecialCollectionTest.php` | `!collection` members in every archive state, collection columns and ordering, `$collections_omit_archived`, a node restriction and access for a non-administrator. |
| `tests/Integration/SearchSpecialResultsTest.php` | Row limit padding, no padding when every row is requested, chunked fetchrows, a search matching nothing, the reduced refs-only query with and without a row limit, disk usage and returned SQL for a special search. |
| `tests/Integration/SearchCollectionAccessTest.php` | Who may search a collection: an administrator, the owner, a user or group it is shared with, public and featured collections with each 'j' permission, requested and research collections, `$ignore_collection_access`, share keys (issued for the collection, made up, issued for another collection, expired, password protected, an upload link), an upload share and the upload review collection. Also the smart collection refresh. |
| `tests/Integration/SearchDateRangeFieldTest.php` | A date range field searched with a single date: inside, on the first and last day of, and outside two ranges, written with vertical bars and with hyphens. Also a month or a year, which finds every range overlapping it, and a range whose start is a year only. |
| `tests/Integration/SearchEditableEditAccessTest.php` | Editable-only searches of an archive state the user cannot edit, with the contributor option and 'ert' permissions in each combination, compared with `get_edit_access()` for every fixture. Also `$edit_only_own_contributions` with and without those exceptions. Forced `ert` permissions override `XE` restrictions for active and archived resources, with pagination totals and non-forced denial controls. |
| `tests/Integration/SearchCollectionListedTest.php` | The list of collections a user may search without a share key, for 35 collections and 17 kinds of user: the 'R', 'Ra', 'Rb', 'r' and 'j' permissions, `$themes_in_my_collections`, `$public_collections_confine_group`, the anonymous user with session collections and an upload share. Each answer is compared with the expected one and with the list built from the list functions. |
| `tests/Integration/SearchReportSelectParametersTest.php` | A `!report` search by users whose select list has parameters: the 'g' permission with an 'X' permission, and a derestrict filter. Without the 't' permission, for a missing report and for a report with no thumbnail column the search returns nothing, and every query has as many parameters as placeholders. |
| `tests/Integration/SearchHeightMinTest.php` | The `$heightmin` setting: only resources whose original file is high enough are found, by an empty search, keywords, a field keyword, `!list` and `!last`. A tall preview does not count. A plugin that joins `dim` itself through `search_pipeline_setup` still works. |
| `tests/Integration/SearchPhraseKeywordsTest.php` | Quoted phrases with words that are not indexed: the phrase finds nothing, omitting it excludes nothing, and no search adds a row to the keyword table. |
| `tests/Integration/SearchKeywordUsageTest.php` | Unquoted searches with terms that are not indexed (`-word`, `field:word`, `word*`, `a;b`, `!empty`, a resource number) and a stemmed word with related keywords: the results are right, no search adds a row to the keyword table, and keyword usage is logged only for keywords that exist, once for each alternative of a group. |
| `tests/Integration/SearchProviderTest.php` | The `search_provider` hook through a test plugin: the provider is asked about a word that is not in the keyword table and is given the classified keywords with their forms and the restrictions of the user; its refs come back in its order as a page, a padded list, every row and refs only; a resource in another archive state or of a type the user may not see is left out; too many refs, a special search, a resource number, a term nothing can match, `$returnsql` and `$return_disk_usage` are answered by the standard path, and an `!empty` term is offered; `external_search` is still fired when the provider declines. |
| `tests/Integration/SearchDescriptionsTest.php` | The descriptions themselves, before any SQL: the form of each kind of keyword (omitted, wildcard, alternatives, common words, a field term, separator parts, `!empty` with its resource types, the three date forms, a numeric range, phrases, non-field matches), the restrictions recorded for an administrator, for requested types, states and a collection, for a restricted user and for an editable-only search, and the term read from each special search. |
| `tests/Integration/SearchResultsTest.php`, `SearchFiltersTest.php`, `SearchIndexingTest.php`, `SearchNodeMatchingTest.php`, `SearchTextAlternativesTest.php` and `SearchSuggestionsTest.php` | Trunk's own behaviour tests of search. |

The independent baseline is `tests/Fixtures/Search/do_search_sql_snapshot_trunk.php`. It was generated by
the original `do_search()` in an isolated SVN export of trunk r30314, including the selection, count and bounded
custom-access improvements. The adjacent provenance JSON records the source hashes and capture commands. The
branch-origin snapshot, `do_search_sql_snapshot_branch_origin.php`, remains a historical reference to
r30136.

The trunk fixture retains the original SQL and bindings, including faults. Its fixture IDs are replaced with
tokens and restored for the current test database before execution. Equivalent SQL text can therefore differ
while complete returned rows, access columns, relevance scores and ordering must agree. Fourteen cases exercise
previously documented fixes instead: the resource-ID ordering fallback, the unknown-word suggestion, five
invalid or misparsed `!empty` forms, the short wildcard's extra binding, three disk-usage searches and the missing
dimensions join, plus two forced-type editing cases. These assert the original failure or result and the
intended pipeline result explicitly; there is no general allowance for different results. The two forced-type
count cases also assert the corrected total rather than retaining trunk's zero count.

The capture also records keywords that had no node index entries. Old searches created some of these rows;
the pipeline avoids that write. After compiling the pipeline searches, the comparison recreates missing,
referenced orphan keywords solely as replay fixtures, verifies they have no index entries, and removes them
in teardown. Unresolved fixture tokens fail the test rather than being cast to zero by a parameter binding.

Count statements are captured by requesting zero rows, which forces the native count path. The test compares
their totals with the original count SQL and checks that standard counts omit display columns and relevance
projections. `SqlLimitWithTotalCountTest` separately checks when fetching a page avoids a count query. Behaviour
tests continue to cover ordinary pagination and permissions.

`RS_TEST_UPDATE_SNAPSHOTS=1 composer test:integration -- --filter=SearchSqlSnapshotTest` updates only the strict
pipeline snapshot. It does not accept differences from trunk. To capture the trunk fixture, copy this test and
`tests/Support/capture-search-snapshot-exit.php` into the isolated original export, with the provenance JSON and
installed test dependencies, and use the recorded commands. `RS_TEST_CAPTURE_TRUNK_SEARCH=30314` selects capture
mode; every recorded application source hash must match before capture can proceed. Verify the generated
baseline again without `RS_TEST_UPDATE_SNAPSHOTS`, using a fresh dedicated test database. Do not run these suites
concurrently or use installation data.

## Upstream changes carried into this structure

The branch was rebased onto trunk as of 2026-11-13. Trunk had changed code that this structure moved, so those
changes were applied by hand in their new places. Running the snapshot cases against trunk's own code gives the
same SQL as this structure, apart from the behaviour changes listed in the next section.

| Trunk change | Where it lives here |
| --- | --- |
| `do_search()` parameter `$resource_collection`, limiting results to one collection | `SearchContext::$resource_collection`, applied by `search_query_collection_members()` straight after the base filter, so special searches get it too |
| `r.blurhash` in the result columns | `search_query_select()` and the column list in `search_special_compile()` |
| A reduced count statement for paging | Already present as `search_query_compile_count()`, which selects the same columns; trunk's version was not copied |
| Dimensions join limited to the original file (`rdim.preview_size IS NULL`) | `search_special_properties()` |
| A quoted field search containing `;` is a set of alternatives, not a phrase | `search_keyword_classify_field()` |
| Alternatives are filtered once, an empty group matches nothing, and a group never produces a suggestion | `search_keyword_standard_form()` and `search_keyword_standard()` |
| Alternatives containing punctuation are matched literally in node names, together with any that are indexed | `search_keyword_standard()` passes them to `search_keyword_wildcard()`, where `search_keyword_wildcard_regex()` handles them; `search_keyword_alternative_refs()` supplies the indexed ones |
| `!empty`: `Global` in the requested types, candidates limited in the outer query, no candidates means no results | `search_keyword_empty()` |

Trunk's changes to `split_keywords()`, `prepare_regex_search_string()` and `refine_searchstring()` merged without
conflict, as those functions were not moved.

The branch was rebased again onto trunk as of 2026-11-27. Trunk had changed keyword matching in
`include/do_search_keywords.php`, a file this structure replaced, so those changes were applied by hand:

| Trunk change | Where it lives here |
| --- | --- |
| With stemming, a keyword is matched under its stem and under the term as typed when both are indexed | `search_keyword_resolve_unstemmed()`, called by `search_keyword_standard()` |
| With stemming, each alternative of `red;blue` is matched under its stem and under the term as typed | `search_keyword_alternative_refs()` |
| The keyword, its alternatives and the term as typed are matched by one `keyword IN (...)` list. The field restriction is applied once, where the alternatives used to repeat it | `search_keyword_union()` |
| An omitted keyword excludes resources matching any keyword of the same list | `search_keyword_omit()` |
| Stems of related keywords are taken from the lower-case word, and only when a stemmer is loaded | `search_keyword_related()` |
| Literal alternatives are always matched by the RLIKE path, never by full text or LIKE | `search_keyword_wildcard()` |

Trunk still creates a keyword for a term that is not indexed. This structure does not, see the next section. Keyword
usage is logged for one keyword for each term, as before. Trunk's changes to `split_keywords()`,
`cleanse_string()` and `resolve_keyword()` merged without conflict.

Trunk also replaced the test runner `tests/test.php` and the `tests/test_list/` tests with Pest suites in
`tests/Unit/`, `tests/Integration/` and `tests/Browser/`. The tests of this structure were converted to Pest
integration tests, one file for each old test, and are listed under "Tests and tools". They make the same
checks. Each creates its fixtures through `IntegrationFixtures`, which removes them and restores the settings
the test changed. A test that needs a plugin hook defines it under a plugin name of its own, starting
`pestsearch`. Run them with `composer test:integration -- --filter=Search`.

## Behaviour changes made during the restructuring

Each of these was a defect in the previous code, confirmed by a failing test or by reading:

- Editable-only searches applied `XE` resource-type restrictions even when `ert` grants editing access to that
  type. The allowed/blocked type builders now use `acl_can_edit_resource_of_type()`, as `get_edit_access()` does.
  The resolved conditions are shared by SQL and external providers. Explicit denials still win over ordinary
  allowlist entries when there is no forced permission.

- A saved filter rule with required and forbidden nodes joined those conditions with OR, admitting resources
  that lacked the required metadata or contained forbidden metadata. ALL and ANY now require both conditions,
  matching `filter_check()`. NONE retains OR between the negated conditions, so it rejects a resource only when
  the complete rule matches. The resolved condition is shared by SQL and external search providers.
- A wildcard union overwrote its field restriction clause instead of appending to it, while merging both
  parameter sets.
- The `!empty` visibility check called `explode()` on the hook's array, which throws on PHP 8.
- `!emptyFIELDNAME` bound the field name as an integer, so MySQL matched the first field with a non-numeric name.
- Quoted phrases applied the `excludefieldsfromkeywordsearch` hook only if an earlier keyword had already called it.
- A date range term reused a start or end bound left over from an earlier keyword in the same search.
- The zero-result suggestion bound keyword text as an integer and so picked the least used keyword of the whole
  table.
- An edit filter with no rules produced a dangling `AND`.
- A keyword that is a wildcard too short for the stop word pattern built an empty statement.
- An `!empty` search naming no field, or a field that does not exist, returns `false` (no results, as for a field
  the user may not see) instead of ending the page with `exit()`. An unloadable user search filter still exits,
  because that is a configuration fault administrators must notice.
- An `!empty` search on a non-global field whose resource types are not among the searched types built `IN ()`,
  a syntax error. It now matches no resource, since no searched resource can hold the field. Upstream made the
  same fix and also moved the resource type condition out of the subquery, where it let through every resource
  of another type.
- A wildcard keyword that takes the LIKE path and also matches a resource type or contributor name merged the
  parameters of that match without its SQL. The match is now appended to the union, as on the other wildcard paths.
- `!emptyFIELDNAME` with a special character in the short name (`!emptysnap_under`) was quoted into a phrase
  search or split at the configured separator, and returned `false`. It is now handled as an `!empty` search.
- `!unused` with `$return_disk_usage` appended the closing `) resourcelist` of the disk usage wrapper twice, and
  `!duplicatesN` left the wrapper out, so both failed or returned rows instead of a total.
- A special search asked for every row (`$fetchrows` of -1) padded its result up to the total, which for
  `!hasdata` can be a cached count that is out of date. Like the standard query, it now pads only when a row
  limit applies.
- `!relatedpushed` with `$return_disk_usage` opened the disk usage wrapper in both halves of its UNION and closed
  it once, which is a syntax error. The wrapper now opens once.
- Ordering by a field that is not among the resource table joins raised an error, because the fallback name
  `resourceid` was then treated as a field column. It now orders by resource ID, as
  `check_order_by_in_table_joins()` intends.
- `!geo` followed by keywords or nodes ran the last join condition into `WHERE` without a space.
- An editable-only search accepted any numeric suffix on an 'ert' permission where the pending filter accepted
  only an integer. Both now read the permissions through `search_filter_ert_types()` and require an integer.
- `!colour` wrote its two patterns as `a OR b AND filter`, so the base filter applied to the second pattern only
  and a resource matching the first was returned whatever its archive state, access or type permissions. The
  patterns are now bracketed.
- `!collectionN` accepted any non-empty external share key from a user without the 'a' permission, so a signed in
  user could list another user's private collection by adding a made up key to the URL. The search page checks
  the key only to decide whether to ask for a login, and leaves a failed key in place. The builder now asks
  `collection_access_key_valid()`, which accepts a key that was issued for that collection, has not expired, is
  not an upload link, belongs to an approved user and, for a share with a password, comes with the share access
  cookie. It only reads the key: `check_access_key_collection()` also emulates the sharing user and redirects,
  and without its resource check accepts a key issued for any collection. `collection_readable()` made that
  call without the resource check, so a key from sharing any collection made every collection readable. It now
  uses the same function; `tests/Integration/CollectionReadableAccessKeyTest.php` covers it.
- `!report` threw `ArgumentCountError` where it should return no results, for a user whose select list has
  parameters: one with the 'g' permission and an 'X' permission, or with a derestrict filter. The query
  used when the user lacks the 't' permission, or the report cannot be shown as resources, left the
  parameters of the select list out. It now binds them as every other special search does. Trunk has the
  same fault in `search_special()`.
- A quoted phrase created a keyword for each of its words that was not indexed, so anyone who could search
  could fill the keyword table. `search_keyword_phrase()` now uses `SEARCH_KEYWORD_NONE`, the ref of no
  keyword, for such a word. The results are the same, because a new keyword matched nothing either. Trunk
  has the same fault.
- The unquoted forms that reach `search_keyword_standard()` with a term that is not indexed (`-word`,
  `field:word`, `word*`, `a;b`, `!empty18` and a number that is a resource ID) created a keyword for it as
  well, and with stemming `search_keyword_related()` created the stem of each related keyword. Both use only
  keywords that exist now, with `SEARCH_KEYWORD_NONE` for the searched term. The results are the same. The
  created keywords had also been offered as "did you mean" suggestions for other unknown words; they no
  longer are. Trunk has the same fault.
- Keyword usage was logged against the keywords those searches created: `field:word` for a word no resource
  has, and a group of alternatives as one keyword named after the whole group (`red;blue`), which left the
  real words uncounted. Usage is now logged only for keywords that exist, and for a group of alternatives
  once for each alternative that exists. A search for a single unknown word was never logged and still is
  not. Nothing in core reads the "Keyword usage - no results found" statistic that loses the `field:word`
  rows; the "Searches with no results" report reads `search_log`.
- With `$heightmin` set every search failed with an unknown column, because the filter compared `dim.height`
  and nothing joined a table as `dim`. `search_query_media_join()` now joins the dimensions of the original
  file under that name. It runs after the `search_pipeline_setup` hook and leaves the join alone when a
  plugin has already made one, since a plugin join was the only way the setting could have worked before.
  Trunk has the same fault.
- With `$collection_allow_not_approved_share` on, a collection search with any non-empty key dropped the filter
  that hides other users' pending resources. A signed in user could add a made up key to the search of a
  collection they may see, such as a public one, and be shown them. `search_query_filter_pending()` now drops
  the filter only for a key that `collection_access_key_valid()` accepts for that collection. The key is held in
  `SearchContext::$share_key`.
- An editable-only search hid resources that `get_edit_access()` lets the user edit. In an archive state the user
  has no 'e' permission for, a resource is editable by its contributor when `$edit_access_for_contributor` is on
  and by anyone holding an 'ert' permission for its type. When both could apply, the search required both. It now
  accepts either, as `get_edit_access()` does.
- An editable-only search ignored `$edit_only_own_contributions`, which `get_edit_access()` applies before any
  permission. With the option on it returned other users' resources, so a batch edit of the results was refused
  as a whole and a collection looked fully editable when it was not. `search_editable_own_contributions()` now
  adds the rule.
- A date range field searched with a single date (`field:2024-05-17`) bound its four parameters as field, field,
  date, date against placeholders that read field, date, field, date. The second join then looked for a field
  numbered after the year, so the search never found anything. The parameters are now in placeholder order and
  the search finds every resource whose range contains the date.
- The same search with a month or a year alone (`field:2024-05`, which the search form can send) found nothing,
  because the join compared `DATE()` of a node with text that is not a date. Range nodes are named `YYYY-MM-DD`,
  so the join now compares them as text: a node on or after the value, and a node on or before the value padded
  to ten characters with `-99`. A month or year finds every range that overlaps it.

One function was removed: `set_search_order_by()` had no callers in core or the bundled plugins. A site plugin
that calls it should call `resolve_search_order_by()` and read `order_by` from the result.

Known and left alone: two consecutive alternative keywords (`a;b c;d`) are OR'd together rather than both
required.

## Changes made for search providers

The build was split into `search_query_base()` and `search_query_match()` so that a search provider can be asked
between the two. The results of every search are the same. Three things changed in how they are reached:

- The user's search filter and edit filter are part of the base query. In the WHERE clause they now come before
  the conditions a keyword adds directly (an omitted keyword, a date, a numeric range) where they used to come
  after. The conditions are AND'd, so the rows are the same. The snapshot test has two cases for the new order,
  and generating them with the previous code gave the same text in the other order. A search filter that cannot
  be loaded now ends the search before the keywords are read, where a keyword stop could come first before.
- Keywords are classified in one pass before any is matched, where each used to be classified as it was reached.
  A term containing a colon that is not a field name is split during that pass, and a keyword split at a
  separator because it matched nothing is still split while matching. A search with both therefore queues the
  two sets of parts in the other order, which changes only the numbering of the union aliases. When two stops
  apply to one search (a field the user may not search, and an `!empty` term that names no field) the first of
  them now wins; both make `do_search()` return false.
- The featured collections join for the 'J' permission is added to the base query. It is prepended, so its
  place in the statement is the same.

## Changes made to describe a search as data

Keywords, restrictions and special searches are each read into a description before any SQL is written from it.
The SQL of 212 of the 213 snapshot cases is the same to the character, and so are the bound parameters of all of
them. What changed:

- An `!empty` search on a global field with resource types asked for wrote a space after the list of types. That
  space is gone, which is the one snapshot case that differs.
- An `!empty` term is checked when the keywords are classified: that it names a field, that the field exists and
  that the user may see it. A term that fails still makes `do_search()` return false, now before any keyword is
  matched. The `excludefieldsfromkeywordsearch` hook is called once more for such a term.
- A common word that is not indexed is no longer looked up as a resource type or contributor name. Nothing was
  done with the answer.
- A search provider is offered a search that starts with an `!empty` term, which is a keyword and not a special
  search. It is not offered a search with a group of alternatives made only of common words, which finds nothing.
- The functions that wrote one clause of the base filter each (`search_query_filter_requested()` and the others)
  are replaced by the `search_restriction_...()` functions, which return a `SearchRestriction`, and by
  `search_query_restrict()`, which writes it. The `search_editable_...()` functions return a restriction where
  they returned SQL. `search_special_builder()` takes the term where it took the search string, and
  `SpecialSearch` is given the term. All of these were introduced on this branch. `search_filter()` and
  `search_special()`, which plugins call, are unchanged.

What a description does not carry:

- Two rules pass their SQL through a plugin hook, see [Search providers](#search-providers).
- A saved filter is described by its ID. Its rules are read with `get_filter()` and `get_filter_rules()`.
- The base filter still tests the search string, not the term, to see whether the search is a collection and
  which archive states it covers (`search_special_archive_states()`), because `integrityfail` counts anywhere in
  the string.
- A special search of a plugin has no term. It is known only to the plugin's `addspecialsearch` hook.
