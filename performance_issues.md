# ResourceSpace performance review

14 December 2026. The original review used SVN r30420. Implementation and comparisons use the local r30437 checkout.

## Suggested SVN message

```text
Reduce repeated work on large ResourceSpace installations with default settings

Avoid full selection reads on ordinary paging, simplify native search queries
when joins guarantee one row per resource and batch collection and metadata
operations. Bound reindexing and disk scans, skip unchanged hit-count writes
and reduce repeated reads for CSV, ZIP and watched searches.

Before and after on synthetic workloads
* 1 million resources, MySQL 9.6, broad search without custom access joins
  48-row page 97.0 to 19.5 s and 41.7 to 11.6 s in two runs with reversed
  execution order. Counts 27.6 to 9.6 s and 18.0 to 11.9 s. Page contents
  and 900,000 total matched. Server timings on a shared host.
* 10,000 flat options, PHP ordering helper, four runs with matching output
  24.3–29.4 s to 12–42 ms user CPU.
* 100,000 accepted hits, collection membership and audit SQL
  300,000 individual statements to 600 batched statements, excluding shared
  keys, initial position shift and transaction boundaries.
* 100,000 bulk-edit candidates, simulated resource reads
  100,000 single reads to 200 batches, retaining edit and lock checks.
* 2,000 resources x 28 dense CSV fields, simulated SQL
  51.2 MB to 14.9 MB peak PHP memory with identical CSV output.
* 100,000 nodes, simulated keyword resolution
  1,200,000 mapping writes to 4,000 with matching mapping digests.

Passed 589 unit, 186 focused integration and 37 focused browser tests.
One integration test skipped because no separate read-only account was set.
```

The figures measure individual operations. They do not predict end-to-end request times.
The implementation log gives the fixture details and limitations. The original review
from **Scope and scale** onwards records pre-change behaviour and priorities.

## Implementation log

Local working copy only. See Verification for test results and environment limitations.

**Scope revised to shipped defaults.** The shared defaults load License Manager and Consent Manager. The installer also enables Brand Guidelines and ZIP collection downloads. Stock groups have no positive quota and the default field set has no type 7 trees, so quota changes were withdrawn and the tree-only export query is deferred. All-options AJAX still orders flat lists such as Country and Person through the same helper.

1. **Option ordering.** Grouped by parent and used an iterative depth-first walk. Re-ran the PHP workload below four times at each size. At 10k options median user CPU fell from 17,302 ms to 30 ms. All 400 seeded comparisons (100 rows, flat and nested, both orders) matched whole arrays. Two Pest tests passed using a temporary CLI launcher without the browser plugin, which otherwise attempts to open a blocked socket.

2. **Search paging.** The only consumer of visible emptiness was inside the removal branch. Ordinary pages now skip reconciliation altogether, including its unbounded collection search. Explicit cleanup still uses the permission-filtered result and partial-removal recovery. Raw counts and membership of displayed cards are unchanged. Browser verification is listed below.

3. **Bulk edit.** Fresh 500-ref batches feed the existing edit and lock checks. Only types survive preflight. A standalone run of the two preflight loops with simulated readers reduced calls from 1,000 to 2 and 100,000 to 200. At 100k, peak extra PHP bytes fell from 57,802,872 to 7,269,120 with synthetic rows and no real cache. At 1k they increased from 577,576 to 672,064. Last-item denial, lock and success returned identical results. Added a stale-cache lock regression.

4. **CSV export.** Reused translated resource types, indexed the already unique field rows and read cells by key. Four runs of the real exporter with simulated database helpers (2,000 rows, 28 and 200 fields, dense and sparse) produced identical before/after CSV hashes, including duplicate titles, translations, restricted fields and quotes. Type-name calls fell from 2,000 to zero for known ordinary types. The 28-field dense sample was slower in one run (317 to 521 ms without SQL), so no elapsed-time claim for stock exports.

5. **Add search results to a collection.** After the existing share checks, replace membership and log each accepted occurrence in 500-hit transactions. In a SQLite replay of the PHP statements (NOW supplied as a function), 100k hits produced 200 deletes, 200 inserts and 200 multi-row audit inserts plus transaction boundaries. Checked all positions and audit refs, duplicate hits within and across batches, overlapping rows and another collection. The original 300k statement estimate excludes external shares and the initial sort shift, as does this 600-statement comparison.

6. **Daily publication.** Scan for changed keys on the primary, then update only those resources using current values. A SQLite replay with IS for MySQL null-safe equality and 100k resources × 12 links gave 2 reads and no updates unchanged, 26 updates at 1% dirty and 1,291 at 50%. Verified exact link copying including NULL and decreases, and no decrease of resource scores. The read scan remains. MySQL lock waits, execution plans, dense-case throughput and concurrent writers are unverified.

7. **Native counts.** Captured generated statements using the real search pipeline with simulated data access. The count now omits DISTINCT only with a primary-key type join and zero or more single-node joins, without access variants. The outer COUNT can then use a mergeable derived table. Eight page queries matched exactly. Multi-option OR, custom access and extra joins keep deduplication. Ranking and cache TTL are unchanged.

8. **Reindexing.** The CLI and queued full-field paths now fetch up to 100 nodes per transaction in ref order, capped at the initial maximum. They group deletes, insert up to 500 mapping triples per statement and bound the worker keyword cache. A synthetic reader and resolver produced identical ordered mapping digests at 100k nodes, reducing mapping writes from 1.2 million to 4,000 and peak extra PHP bytes from 59,788,160 to 1,434,288. The new loop also emitted 11 million triples for a million nodes under a 64 MiB PHP limit. Separate translation, HTML, partial, complete and unindexed cases matched. Simulated stemming and keyword resolution exclude real lookup cost.

9. **Map results.** Iterate only returned rows, hydrate coordinates in batches and extend Leaflet bounds directly. The stock 5,000-point cap now needs at most ten resource batch reads for coordinates and 5,000 visible markers, without a second invisible set. Preview generation and authorisation remain eager. Browser verification is listed below.

10. **Retained selection actions.** Further tracing found two more unbounded edit checks plus the actions menu loading both collections. Use permission-filtered totals for standard edit checks and a membership overlap probe for the remove action. Preserve per-ref checks for edit-grant hooks and membership overrides.

11. **Disk usage.** Fetch extensions and original paths in 500-ref windows after selecting due IDs. With synthetic data and real temporary files the stock 20k batch went from 40,000 point reads to 40 file-detail queries, excluding the unchanged due-ID query and writes. Local and external originals had identical byte counts, and missing directories still skipped the write. The daily gate, retry behaviour and 20k ceiling remain.

12. **Ordered ref searches.** Unbounded ID-only native searches reuse the grouping keys instead of display columns. Bulk edit releases intermediate rows. Ordinary watches request refs and reuse the checksum string, while special watches retain their original ordering path. A 5,000-resource SQLite replay of captured native SQL matched counts, page slices and ID sequences in 16 combinations of direction, access and node filters, including duplicate grants and denied resources. Watches still retain IDs and checksum data in memory.

13. **CSV import.** Load each mapped vocabulary once, index translations by position and extend the lookup as dynamic options are added. Removed an unused option load for every unmapped fixed-list field. Numeric inputs retain loose comparison against numeric labels. A 2,000-cell PHP comparison at 10k options went from 369 to 5 ms user CPU for validation and 2,052 to 8 ms for matching with identical ordered digests. This excludes setup, parsing, editable searches and writes. Added a validation and update regression for translated, numeric and repeated new values.

14. **CSV field loading.** Reuse hydrated resources and request only values keyed by field, retaining the shared permission checks and title fallback. Skip copying absent fields, translating unused titles and sorting rows that would immediately be indexed again. An empty chunk no longer discards earlier data. Repeated the four export comparisons with the real field loader and simulated SQL results. All CSV digests matched. At 2,000 resources with 28 dense fields, peak bytes went from 51,186,976 to 14,869,872 (736 to 196 ms elapsed in one run). For 200 dense fields, 378,486,856 to 103,126,536 bytes. No live database timings.

15. **Selection access.** A non-admin selection search enumerated all user and public collections before adding the known selection ID to its candidate list. For the current selection outside upload shares, pass it directly to the same readability check. With simulated readers across six edit checks this removed 24 list calls and retained all 12 authorisation calls. Allowed queries and parameters, rejected cases and edit-button decisions matched. The top menu no longer loads the list used only on the collection bar.

16. **Collection downloads.** Share size checks between form and archive, hydrate original paths and resource data in 500-row windows and skip deleted rows. Reuse form access levels unless a plugin changed the result list. With 10k synthetic rows, real ZIP files and simulated database, storage routing and permissions, form plus archive needed 40 batch reads versus 20,008 resource and 19,413–19,418 path lookups. Ordered entry names, file contents, logged refs and size maps matched for original, largest and screen (6,413, 7,430 and 8,072 files). This excludes the former second collection search, real storage latency, conversions and log writes.

17. **Archive names.** An append-only filename index tracks occupied suffixes. Standalone PHP returned identical lists at 20k distinct names (1,652 to 13 ms user CPU) and 1,250 identical names (3,273 to 3 ms). Extra memory at 20k rose from 1.33 to 2.64 MB. Existing callers without an index still accept plain filename lists.

18. **Native page ranking.** On the same proven unique path, skip display-row DISTINCT and group only for node sums. Keep original SQL for returned statements, custom joins, OR duplicates and select hooks. With new-install settings and all three plugin hook files loaded, eight captured queries matched the expected SQL. In a million-row SQLite model with 48 displayed rows, medians of three CPU runs fell from 4.30 to 0.48 s for a broad page and 3.82 to 1.83 s for the single-node page. Whole rows, scores (including NULL) and field order matched. A separate narrow ranking experiment took 1.03 s on the node case. It remains deferred until MySQL plans are available.

19. **Disk scan fairness.** Supersedes the age sort and retry order in entry 11. Walk due positive refs in descending order from a saved cursor, wrapping once. Retain the 30-day condition, daily lock and configured 20k limit. A missing folder no longer consumes the first slot on every run during a backlog. A million-row SQLite replay visited all 857,143 due refs in 43 runs even with no successes, checking wrap, small sets and empty ranges. This changes which due item runs first. A million eligible items still take at least 50 daily runs. No schema change.

20. **Single-column reads.** The database reader now collects values directly for uncached ps_array calls and native unbounded ID lists. Cached results still store whole rows for use by other callers. At a million values, the simulated PHP driver needed 16,783,112 extra bytes versus 409,562,784. This excludes driver buffering, server work and the input. Raw and prepared samples preserved order, duplicates, NULLs and cache sharing.

21. **Watched searches.** Defer fetching the previous ID list until a checksum changes, at the cost of one more read per changed existing watch. Five simulated 100k-hit watches produced the same messages, URLs, recipients and updates in both notification modes. Extra PHP bytes fell from 82,100,280 to 4,296,680 for unchanged queries and 92,407,464 to 19,344,392 for changed ones. Inputs and MySQL buffering excluded. No messages were sent.

22. **Bulk-edit conflict check.** Fetch one latest modification per 500 refs and one latest edit log. A SQLite replay of the PHP queries for 100k resources and 100,001 log entries on the last resource transferred 201 rows instead of 200,001 over the same 201 queries. Editor and time matched. Missing batches are skipped. Within a tied batch choose the lowest ref, keep the first batch across ties and use the newest log ref on a date tie. The old tie order was unspecified.

23. **Flat stock vocabularies.** Called the actual PHP order_tree_nodes on 10k root options with no children, alternating numeric and translated ordering twice each. All four whole-array SHA-256 hashes matched their respective baselines. User CPU ranged from 24.34 to 29.43 seconds before and 12.3 to 41.9 ms after. This excludes SQL, AJAX and rendering.

24. **MySQL check.** Ran the captured stock search SQL in a disposable MySQL 9.6.0 InnoDB initialisation script. With 10k synthetic resources, four types, overlapping node matches and duplicate custom grants, all eight page and count pairs matched the baseline byte for byte. The first million-resource attempt stopped before producing a complete pair. The repeat below supplied two complete comparisons.

25. **Broad search on MySQL.** Captured the default native search with the new-install defaults and stock plugin hooks. Compared the pre-change and current query for an empty search, archive 0, permissions v, a, g, f*, relevance descending and a 48-row first page. The SQL differed only by removal of DISTINCT and the redundant page GROUP BY. The original count plan materialised a deduplicated temporary table. The new plan aggregated the join directly. All four pages matched byte for byte. All counts were 900,000.

| Synthetic fixture of one million resources | Old page | New page | Old count | New count |
| --- | ---: | ---: | ---: | ---: |
| Old first | 96.96 s | 19.53 s | 27.59 s | 9.61 s |
| New first | 41.71 s | 11.59 s | 17.97 s | 11.93 s |

MySQL Community 9.6.0, InnoDB, 192 MiB buffer pool, binary logging off, default full grouping checks. Server elapsed time between NOW(6) samples around each SELECT INTO OUTFILE, including the output write. Test suites were running on the same host. No forced cold starts. After the two complete pairs a separate experimental narrow ranking statement failed in the temporary driver because it repeated DISTINCT inside a select list. That variant is absent from the application. No million-row node timing is claimed.

For this comparison, create a disposable resource table using the supplied columns plus field3, field8 and field12 as VARCHAR(255). Use a ref primary key and secondary keys on archive, hit_count, resource_type and disk_usage_last_updated. Insert refs 1 to 1,000,000 with four matching resource types (1 + ref modulo 4), archive 1 on every tenth row and 0 elsewhere, hit_count equal to ref modulo 137, user_rating modulo 11, a 100-character title in field8, field12 cycling over 365 dates and a 40-character blurhash. Analyse before running. Use the PHP ordering sample below for the flat-list comparison, setting every parent to null and passing (bool) ($j % 2) as the second argument. Compare SHA-256 of the serialised results outside the timed section.

## Verification

* `composer test:unit -- --colors=never` passed 589 tests and 1,090 assertions through the standard runner.
* The application filestore was not writable by the test runner. Integration checks use a private copy of the code with an empty writable filestore and the dedicated rs_test_db. No installation settings or permissions were changed.
* PHP 8.5.4. All 34 changed PHP files passed `php -l` and `vendor/bin/phpstan analyse -c phpstan.neon.dist --no-progress --error-format=raw --debug` with the changed paths. `phpcs --standard=phpcs.xml.dist --report=csv` reported violations in existing code and none on added lines.
* The full `composer test:integration -- --colors=never` attempt ended during CSV export. Another checkout was running integration tests on the same host and the retry encountered an upgrade lock. The following focused runs use a separate, network-disabled MySQL instance with a verified private socket, a disposable scratch database, the normal test provisioning process, stock configuration and the locked Node dependencies already installed on this host.
* `RS_BROWSER_PORT=8097 composer test:integration -- --filter="MetadataCsvExportTest|MetadataFieldLifecycleTest|MetadataMaintenanceScriptsTest|ResourceCreationAndDeletionTest|SavedSearchLifecycleTest|SearchFiltersTest|SearchResultsTest|SqlLimitWithTotalCountTest|WatchedSearchActionsTest|CsvImportTest" --colors=never` passed 118 tests and 1,136 assertions.
* `RS_BROWSER_PORT=8097 composer test:integration -- --filter="BulkMetadataEditingTest|CollectionDownloadTest|CollectionMembershipTest|DatabaseRoutingTest|EmbeddedMetadataTest|McpClientTest|SiteNavigationTest" --colors=never` passed 67 cases including the previous EXIF failure. One database routing case skipped because there was no separate read-only account. The MCP discovery test failed because the private copy excluded .well-known. After copying that directory, `RS_BROWSER_PORT=8097 composer test:integration -- --filter=McpClientTest --colors=never` passed. In total 186 focused integration tests passed and one skipped. The complete integration suite remains unverified.
* `RS_BROWSER_PORT=8097 composer test:browser -- --filter="SearchNavigationTest|GeographicSearchTest|CollectionWorkflowsTest|CsvWizardTest" --colors=never` passed all 37 tests and 664 assertions. Coverage included selection across pages and layouts, collection downloads, map markers, CSV import and collection bar loading in desktop light and phone dark modes. The private MySQL instance was stopped after verification.

## Scope and scale

Use a million resources as a planning case. Distinguish the number of visible hits, displayed cards, distinct metadata values, links per resource, and files per asset. A million resources with 12 assignments each means 12 million links, even if a particular taxonomy contains only 5,000 options. A shared node is indexed once, even when many resources use it. A field with a unique caption per resource has a very different cost.

Priority reflects reach, repeat frequency and growth. There were no production traces or installation prevalence figures. **Measured** below means a specific component ran on synthetic data. **Unmeasured** means the stated counts come from the execution path under the given conditions. Confidence concerns the mechanism and exposure, not a promised speedup. Measurement details and the final shortlist follow the findings.

### Workload map

| Entry | Critical path | Boundary that matters |
|---|---|---|
| Search, browse, map | `pages/search.php:503–540,1656–1827` → native search or external hook → cards or Leaflet | Normal page choices 24–240. Map cap 5,000. Count and ranking can still touch all matches. |
| Edit, import | `pages/edit.php:316–349,939–999`, `pages/csv_upload/csv_upload.php:1005` → save helpers or CSV worker → nodes, index, log | A single-field autosave, bulk edit and row-by-row import have different read sets. |
| Collections, export | `pages/collections.php:399–419`, `pages/csv_export_results_metadata.php:20–110` → membership writes or export job | Adding the actual hits differs from saving a query. Moving to a worker changes who waits. |
| View, download, preview | `pages/view.php:788–792`, `pages/collection_download.php:246`, `include/job_handlers/collection_download.php:46` → size/access checks, storage, archive, hooks | Local metadata reads, remote storage latency, image conversion and delivery need separate timers. |
| Scheduled maintenance | `batch/cron_jobs/`, `batch/search_notifications.php`, `batch/create_previews.php`, `include/job_handlers/reindex.php` | Distinguish the application process lock, a database transaction, and waiting for an external provider. |

## Interactive paths

### Broad native searches can spend most of their time outside the displayed page

**Measured SQL model · medium confidence for real searches.** The normal page passes offset and page size. Node filters join resource_node per bucket (`include/do_search_nodes.php:8–32`). Keyword unions aggregate separately (`include/do_search_union_assembly.php:38–41`). The final native path groups by ref and access variants, orders and limits (`include/do_search.php:436–462`). A short final page can establish its total directly. Otherwise a reduced DISTINCT count is available for the standard projection and can hit the schema cache (`include/database_functions.php:1223–1240`, defaults in `include/config.default.php:82–89`). The page query itself still runs. In the reduced single-node probe below the existing node index was used at every size, but 500k hits took median 17.46 s for 48 rows plus 20.56 s for an uncached count. These are separate component medians.

**Change and test.** Capture the actual generated statements and plans first. For a proven single-row-per-ref join with no access variants, test counting directly without derived DISTINCT. For ranking, test selecting only ordered identities and scores before loading display columns. Keep the general path for unions, duplicate joins, hooks, custom access and special searches. Compare first, middle, final and empty pages, scores, ties, totals and direct access for ordinary, explicitly granted and denied cases. Repeat after metadata and permission changes, with cold and warm counts. Do not extend the count TTL to conceal cost.

### Ordinary paging re-reads a retained selection

**Measured memory model · high confidence in call path.** `pages/search.php:48–53,311–322,537–540,635–675` scopes checkbox membership to displayed refs and only runs the extra intersection search on request. However, with selection enabled and a non-null selection ID, `include/collections_functions.php:665–683` still calls an unbounded !collection search, even when matches is null and the only required answer is emptiness. `include/search_functions.php:1425–1529,2019–2054` checks visibility and selects full rows including collection data. A large selection can thus dominate a small page.

A separate `php -d memory_limit=128M /tmp/rsperf.zqtpB0/selection.php` probe extracted reconcile_selection_collection unchanged and replaced do_search with a loop appending one associative ref-only row per integer ID. Three calls per size with (1, null), resetting peak usage each time, all requested −1 rows. Peak PHP bytes above baseline were approximately 0.40, 4.09 and 39.87 MiB at 1k, 10k and 100k. This excludes actual SQL and wider rows.

**Change and test.** When no reconciliation is requested, add a permission-aware existence path without a total or legacy padding. Raw membership counts include hidden items. For real reconciliation fetch only visible refs, retaining partial-removal recovery. Compare paging memory, query plans and selection state for empty, hidden-only, mixed and changed selections. Extend `tests/Integration/SearchFiltersTest.php:103–113`.

### Large taxonomies delay editing and import setup

**Measured PHP helper · high confidence on large lists.** `include/csv_upload/csv_functions.php:120–141` requests recursive options. So do conditional field renderers for category trees (`include/render_functions.php:95,4328`) and the all-options branch of `pages/ajax/get_nodes.php:87`. The named AJAX search has a separate row limit. In `include/node_functions.php:393–415,2652–2718` the SQL result can come from the schema cache, but recursive calls still order it. Each parent filters remaining nodes, checks a growing processed list and splices children into the output. Each child removal rebuilds the ref column and reindexes the remainder. This affects even shallow, wide trees. It is separate from the selected-node query used in export.

**Change and test.** Group rows by parent once, sort each sibling list with the current comparator and traverse in order, appending paths. Preserve root ordering in translated mode, missing parents, subtree calls, ties, inactive options and translation fallback. Compare the complete ordered arrays, edit form time and AJAX response at the sizes below with cold and warm SQL caches. Include deep trees and multiple languages.

### Bulk edit repeatedly materialises the selection

**Unmeasured · high confidence for large edits.** `pages/edit.php:316–349` obtains both unrestricted-by-editability and editable ref sets, retaining rows and ref arrays for differences and grant-edit hooks. Saving a search invokes another editable search in `include/resource_functions.php:1586–1624`. Collection saves start from collection refs. Both walk each ref, retain its row, check edit rights and locks, then fetch existing nodes in batches at 1652–1658. On 100,000 uncached refs that first loop alone can execute 100,000 point reads (`get_resource_data`, 378–419). A cache hit can save a read. The later bulk node fetch cannot remove the earlier cost. Single saves at 754–833 filter autosave fields, so do not extrapolate this bulk cost to every keystroke.

**Change and test.** Use `get_resource_data_batch` (432–463) in bounded groups and pass rows into the existing edit checker. Retain only data needed by later steps. Preserve full preflight before any write, plugin exceptions, per-type overrides and revalidation on submit. Compare query counts, peak PHP memory and resulting nodes/logs at 1k and 100k, including a last-item denial, a newly acquired lock and a grant. Check no partial writes on rejection.

### Adding all search results to a collection

**Unmeasured · high confidence.** `pages/collections.php:399–419` checks the destination and distinguishes saving a query from adding items. `include/collections_functions.php:2489–2648` requests [0,−1] full results, shifts existing positions, evaluates exclusions and external shares, then deletes and inserts membership per accepted resource and logs it. 100k accepted resources mean 200k membership statements plus 100k log inserts (3574–3588) even for an empty destination. Three applicable share keys can add another 300k key inserts plus logging. The existing collection/resource index helps individual probes. It does not reduce executions. The pair is non-unique in `dbstruct/index_collection_resource.txt`.

**Change and test.** Stage an ordered, permission-filtered snapshot before mutating a collection that might itself affect the search. Batch deletes by destination and refs, then insert bounded groups with the existing sort positions. Preserve replacement semantics, per-resource audit outcomes, blocked-share warnings, featured ancestors, expiry and theme/count invalidation. Do not assume an upsert handles duplicates. Measure 1k/100k with empty, overlapping and shared collections, comparing exact order, keys, logs, transaction waits and memory.

## Metadata pipelines

### CSV export bypasses batching for tree fields

**Measured SQL and call counts · high confidence.** Online and queued searches collect refs in 100k windows (`pages/csv_export_results_metadata.php:47–110`, `include/job_handlers/csv_metadata_export.php:41–74`, `include/definitions.php:522–525`). They retain the ref list. `include/csv_export_functions.php:40–63,142–198` splits it into 2,000 and spills JSON to disk for header discovery. `include/resource_functions.php:3465–3517,3599–3640` chunks by 500 for ordinary metadata, then loops over every returned tree definition and every resource **before** type filtering. `include/node_functions.php:2068–2134` executes an uncached ordered join even for empty selections. Two trees across a million resources yield two million executions. The prepared statement cache saves preparation only. Pushed metadata on `pages/view.php:1438–1439` calls the batch helper twice with different permission modes. MuseumPlus also uses it at `plugins/museumplus/include/museumplus_functions.php:273`.

**Change and test.** Batch selected tree rows for the same resource chunks, group by resource and field, then feed the existing parent repair and path builder. Inspect `get_resource_nodes_batch` at `include/node_functions.php:2383` for reusable columns and ordering. Share only raw rows within a valid read context. Keep both visibility projections separate. Compare SQL calls, memory, time to first row and byte-identical CSV for zero, two and ten trees, empty fields, omitted parents, restricted shares, translations and type-specific fields. For two trees, one combined query per 500 would require 2,000 executions at catalogue scale, a design target.

### Wide exports repeatedly search the same row

**Measured loop model · medium confidence on overall impact.** At `include/csv_export_functions.php:103–127,168–186`, each eligible field rebuilds an array of refs and searches it. After JSON reload each present header scans every field despite an existing key check. With 200 populated fields the second loop alone makes 40,000 key comparisons per row. Temp files limit live data but leave both scans intact.

**Change and test.** Build a first-match ref map once per resource and use direct keyed reads during output. Preserve deduplicated titles, numeric versus named keys, empty cells, quote escaping, language and visibility. Compare output bytes, CPU, peak memory and temporary bytes at 20–200 dense fields and sparse equivalents.

### CSV import scans vocabulary for each mapped value

**Measured loop model · high confidence for dense option lists.** `include/job_handlers/csv_upload.php:42–50` runs processing steps through `include/csv_upload/csv_functions.php`. Options are initially loaded at 120–141. In the line loop (178), tree translations are rebuilt per mapped cell (596–610). On processing, each matched resource with nonempty fixed-list input scans translated options (716–804). 50k such rows × 10k single-language options implies 500 million translation visits for one field, even with one value per cell. Matching an existing record separately performs an exact node lookup then an editable search per matching node (319–324,1012–1027). A unique indexed match is less concerning than many ambiguous names.

In `php /tmp/rsperf.zqtpB0/options.php`, four repetitions of 2,000 category cells rebuilt the two arrays from labels Opt1…OptN, then scanned one translation per option against a single matching value (ID 1 + row × 371 mod N). Median user CPU for 1k/5k/10k options was 0.56/3.19/6.76 s (ranges 0.49–0.60, 3.11–3.23, 5.94–6.90). Each pass returned 2,000 matches. This isolates the two loops, excluding parsing, parent lookup, validation and writes.

**Change and test.** Build a per-import translation-to-ordered-node-list map, updating it on option creation. Preserve duplicate translations, numeric comparisons, parent insertion, blanks, dropdown replacement and the distinction between validation and mutation. Keep editable matching live across writes. Profile validation and processing separately, check node links, joined values, errors and authorisation on repeated and unique keys.

### Reindexing a high-cardinality field retains all values

**Unmeasured · high confidence.** `include/job_handlers/reindex.php:43–81` reads an entire field before starting 100-node transactions. A million distinct captions therefore means a million PHP rows at once. `include/node_functions.php:990–1016,1059–1062,1100–1167` deletes mappings per node and inserts each surviving position separately. Ten emitted mappings per node mean roughly 11 million delete/insert executions. `include/search_functions.php:2552–2593` caches keyword IDs, not mapping writes. Shared fields with few distinct nodes cost far less.

**Change and test.** Page by field and increasing node ref against an explicit high-water mark. Use bounded multi-row mapping writes and grouped deletes within existing rollback units. Reconcile concurrent edits and clear invalid keyword IDs on rollback. Compare peak memory, statements, elapsed time and complete mapping multisets including positions, stems, translations, partial indexing, complete fields and excluded words. Verify phrase results and interrupted-job recovery.

## Second pass through browsing and delivery

### Quota-enabled users recount downloads for each preview

**Measured SQL and call counts · high confidence when limits apply.** The normal card loop seeds the resource cache and has an access level (`pages/search.php:1786–1808`). `pages/search_views/thumbs.php:58–74` chooses candidate sizes. Unless a thumbnail URL is supplied, `include/resource_functions.php:9609–9668` calls `resource_download_allowed` for each attempted size. At 5652–5688 the optional download decision cache defaults off and is keyed by resource and size anyway. With a positive limit and ordinary empty `noattach`, checks reaching the quota branch run `include/log_functions.php:484–494` each time. The resource access cache cannot answer this aggregate.

The query counts distinct resources for one user and type d. `TIMESTAMPDIFF` wraps the date column. `dbstruct/index_resource_log.txt` has separate user, type, date and resource keys. Both measured plans used user lookup with type and time filtering afterwards. In the heavier case a single 48-card equivalent spent **48.9 seconds** executing only that count on this busy host. No such count is required with limits off. This is a stronger lead for affected groups than tuning thumbnail transfer first.

**Change and test.** Reuse the count within a read-only rendering pass for the same effective user, window and time snapshot. Keep a fresh decision at download time (`pages/download.php:168–172`), invalidate after logging a download and never reuse across user switches. Separately test a direct lower date bound with a covering (user, type, date, resource) index, accounting for insert cost. Validate second boundaries, unlimited periods, repeated downloads of one resource, exact quota, expiry, concurrent downloads and restriction overrides. Compare SQL executions, rows examined and p95 first byte for 48/240 cards and limits off/on.

### Search-filter groups can run a search per visible resource

**Unmeasured · medium confidence in latency, high in call path.** Native search already attaches the configured filter at `include/do_search_filtering.php:48–60`. The thumbnail permission path above calls `get_resource_access` by ref. On the first access-cache miss reaching `include/resource_functions.php:5384–5428`, a nonempty user search filter launches `do_search("!resource" . $ref)` with all workflow states temporarily enabled. Further access checks can hit the cache. A 240-card page can therefore initiate 240 additional special searches even with basic rows cached. The same helper affects downloads and CSV. Early share and archive decisions can avoid this path.

**Change and test.** Batch only the filter-membership component under the same workflow and hook semantics. Pass scoped evidence to the shared access helper, falling back for other contexts. A hit in a collection or external engine alone does not prove access. Compare special-search calls and latency against direct checks for ordinary matches, custom grants, denied resources, external shares and a metadata change moving an item out of the filter.

### Map view does substantial work before any popup opens

**Unmeasured · high confidence in counts, medium in user impact.** With geocoding enabled, `pages/search.php:503,1660–1699,1748–1752` can fetch 5,000 rows. It iterates the total hit count, skipping missing page entries instead of stopping. It fetches basic data by ref before the ordinary card cache seeding, optionally reads marker metadata and prepares preview HTML for valid points by default. At a million hits this means a million loop iterations, up to 5,000 cold row reads and up to 5,000 preview resolutions for one map. The latter two are more concerning than the simple skips. `pages/search_views/map.php:101–115,166–211` serialises preview strings, creates an invisible Leaflet marker on the map for bounds and another marker for clustering per point. At the cap that is 10,000 marker objects. Clustering already exists.

**Change and test.** Iterate returned rows, use available coordinates or batch missing data, and extend Leaflet bounds with coordinates directly. Resolve popup content on demand with current access checks if payload remains material. Compare server queries, storage calls, response bytes, JS long tasks, DOM nodes and time to usable map at 100/5,000 valid points and a much larger total. Verify coordinates, colouring, bounds, popup order, modal navigation, withdrawn access and missing GPS on mobile and desktop.

### Storage and preview generation

**Unmeasured · medium confidence on remote stores.** `include/render_functions.php:3229–3294` and `js/preview_images.js:34–80` already defer browser image loads with IntersectionObserver when available. They cannot defer PHP's size checks. `get_resource_preview` tests candidate paths and calls `getimagesize` on successful local previews. That is up to 240 image header reads for 240 ordinary successful cards, even below the fold. This is not a full image conversion. The resource view's `get_image_sizes` already fetches dimensions together and `get_preview_size_info` validates path hash, mtime and size (`include/resource_functions.php:7880–7895,8021–8054`).

**Change and test.** Trace file opens first. On high-latency stores prefetch canonical preview dimensions in one batch and reuse the existing validity checks without adding individual SQL reads or writes on hits. Keep fallback for different paths, corrupt files, watermarks, alternatives, related resources and pages. Compare cold/warm request times and file operations on local and network storage after replacing an image. Check exact dimensions and selected URLs. Keep full download authorisation separate. The ordinary file response already streams chunks (`pages/download.php:437–442`).

### Large collection downloads and plugin conversions

**Unmeasured · medium confidence.** `pages/collection_download.php:34,171,246` starts from the complete collection search. In `include/collections_functions.php:7310–7462` the shared archive path fills incomplete worker rows individually, applies resource-type configuration, checks access and deletion, constructs candidate paths and checks availability. A second basic-data call can be a cache hit. `collection_download_log_resource_ready` (4793–4808) also updates hit counts for successful files. 10k eligible originals mean 10k resource-level decisions even offline. Format Chooser's replacement hook (`plugins/format_chooser/hooks/all.php:157–194`) skips unsupported formats and existing targets without a requested profile. Otherwise it creates a unique temporary target and invokes `convertImage`. Repeated requests can repeat conversion.

**Change and test.** Prefetch missing worker rows in small batches, retaining current deletion and access checks. Instrument path probes, conversions, archive time, peak space and logging separately before caching derivatives. Only reuse identical source versions, profile, format, dimensions, page, watermark and metadata policy after fresh permission checks. Compare archives, names, omitted files and logs for mixed types, restricted users, missing originals and repeated requests with the plugin on/off.

## Scheduled and external work

### Daily hit-count publication scans the metadata links

**Measured SQL · high confidence.** `batch/cron_jobs/002_copy_hitcount.php:3–21` checks elapsed time and holds an application process lock across `include/resource_functions.php:7860–7867`. Both UPDATEs lack a predicate. Even with no differences, the job visits the resource and resource_node tables. At 12 links per resource the latter has 12 times as many rows. Zero changed rows does not imply zero execution time. The process lock prevents another copy run. Database writer blocking was not measured.

**Change and test.** First measure writer waits and dirty fraction. Bound transactions by primary-key ranges with a resume cursor if stalls dominate. For sparse changes consider tracking dirty refs transactionally at all increment sites, with a reconciliation sweep. A difference predicate alone may still scan everything. Preserve resource GREATEST semantics, exact node copying, concurrent increments, daily ordering and failure recovery. Check search ranking, redo volume, lock waits and completion with 0%, 1% and 50% changed, including live traffic.

### Disk usage can fall behind even with fast storage

**Measured selection only · high confidence in throughput ceiling.** `batch/cron_jobs/006_update_disk_usage.php` calls `include/resource_functions.php:6279–6366` under a daily gate and process lock. The default 20,000 per run (`include/config.default.php:234`) requires at least **50 daily runs** for one million eligible resources despite a 30-day age threshold. Other updates can reduce the backlog. Missing directories return before timestamp update and can be selected again. Each item reads the extension, probes the original and walks a directory with fresh file size calls, then normally writes one row. Ten entries per directory imply 200k entry size checks per full run. The supplied resource index list lacks a last-updated key.

**Change and test.** Measure age distribution and missing-folder retries, then use resumable time-budgeted runs with fair retries and batch extension reads. Test an index on (disk_usage_last_updated, ref) with deterministic ties. Sustaining a 30-day sweep at this scale needs about 33,334 successes/day before growth. Compare examined rows, job duration, storage latency, oldest pending item and exact bytes for external originals, missing paths, previews and alternatives.

### Saved-search notifications rerun every watch

**Unmeasured · high confidence for large watch lists.** `batch/search_notifications.php:6–59` runs daily when enabled, switches owner context and holds a process lock. `include/rse_search_notifications/search_notifications_functions.php:209–308` fetches saved rows per owner, runs unbounded searches ordered by ID, retains full hits and refs, serialises refs and only then compares checksums. Changes also require differences and previous/current lists. Thumbnail limits affect the message only. 100 owners × 5 watches × 20k hits means 10 million returned hits per sweep even when unchanged.

**Change and test.** Stream ordered authorised refs through an incremental checksum with bounded temporary storage for differences. Keep owner, sort order and first-run behaviour. Never share results between owners based solely on query text. Compare memory, lock duration, notification recipients and exact additions/removals after metadata, group, archive and permission changes.

### Preview backlog and Google Vision

**Unmeasured · conditional.** `batch/create_previews.php:47–52,132–162,218–245` loads all eligible rows before dispatch under a process lock. Attempts, extension and image state already narrow the queue. A bulk ingest can still materialise hundreds of thousands of pending records before the first conversion. `include/image_processing.php:1148,1408` fires the post-preview hook. When enabled, unblocked, on the main file and an eligible type with a pre image, `plugins/google_vision/hooks/all.php:9–26` and `plugins/google_vision/include/google_vision_functions.php:12–98,273–309` read the preview, base64-encode and synchronously request annotations, optionally translating labels. Provider latency occupies that worker. Forking can overlap calls.

**Change and test.** Page eligible refs with a stable cursor, preserving attempts and avoiding reselection in a run. Measure conversion separately from provider wait. If substantial, queue idempotent annotation work keyed by file version and effective configuration, checking freshness before metadata writes. Test a simulated slow service, retries, replacement during processing, opt-out scripts and disabled plugin. Compare peak memory, queue age, lock duration, call count and resulting metadata.

## Evidence and reproduction

### PHP workloads

PHP 8.5.4 CLI, Linux. Commands from the project root were `php /tmp/rsperf.zqtpB0/repeat.php`, `php /tmp/rsperf.zqtpB0/calls.php` and `php -d memory_limit=128M /tmp/rsperf.zqtpB0/tree.php`. These were disposable drivers, not project dependencies. Four consecutive trials per size, including the first, timed with hrtime and getrusage user CPU. The first exploratory series during memory pressure was discarded. The repeat overlapped MySQL index creation on a busy host. CPU is more repeatable than elapsed time.

| Work unit | Median user CPU ms (range) | Median elapsed ms (range) |
|---|---:|---:|
| 1,000 options | 180 (174–187) | 207 (181–303) |
| 2,500 | 1,008 (803–1,153) | 1,437 (839–2,022) |
| 5,000 | 4,985 (4,762–5,014) | 10,919 (9,016–14,614) |
| 10,000 | 20,746 (20,158–21,209) | 69,061 (36,832–80,019) |
| 2,000 rows × 20 fields | 73 (68–75) | 77 (76–84) |
| × 50 | 327 (319–340) | 652 (342–1,265) |
| × 100 | 1,133 (1,125–1,141) | 1,887 (1,240–4,516) |
| × 200 | 4,341 (4,296–4,345) | 8,682 (8,338–9,314) |

Reproduce the real ordering call with this standalone command. All four outputs at each size retained the input count. The CSV model used dense integer refs 1 through F, header labels H1…HF and values V1…VF. Repeat the array_column/array_search lookup and the nested header/key equality loop described above 2,000 times, including quote replacement but excluding translation, SQL, permissions and file I/O. The table measures those two loops only.

```sh
php <<'PHP'
<?php
require 'include/node_functions.php';
require 'include/language_functions.php';
foreach ([1000, 2500, 5000, 10000] as $n) {
    $rows = [];
    for ($i = 1; $i <= $n; $i++) {
        $rows[] = ['ref' => $i, 'parent' => $i <= 100 ? null : 1 + ($i - 101) % 100,
            'name' => "N$i", 'translated_name' => "N$i", 'order_by' => $i];
    }
    for ($j = 0; $j < 4; $j++) {
        $a = getrusage();
        $start = hrtime(true);
        $out = order_tree_nodes($rows);
        $ms = (hrtime(true) - $start) / 1e6;
        $b = getrusage();
        $cpu = 1000 * ($b['ru_utime.tv_sec'] - $a['ru_utime.tv_sec'])
            + ($b['ru_utime.tv_usec'] - $a['ru_utime.tv_usec']) / 1000;
        echo count($out), " $ms $cpu\n";
        unset($out);
    }
}
PHP
```

Two isolated call-count checks used unchanged function bodies with test doubles at the database boundary.

* Extract `resource_download_allowed` and `get_user_downloads`. Allow full access, no size restrictions, no extra permissions, use default request values, return zero from a counting ps_value. Call once per distinct ref for thm, 30 days. At limits 0 and 5,000 respectively, 48/240/5,000 refs produced 0/0/0 and 48/240/5,000 counts.
* Extract `get_resource_field_data_batch`, load node_functions, supply one or two non-global tree definitions, no applicable types and empty SQL results. Count the parent-coalescing SELECT in ps_query. Call in 2,000-ref CSV batches with the normal 500-ID chunk size. For 2k/10k/1m refs, observed 2k/10k/1m calls with one tree and 4k/20k/2m with two. This deliberately tests the empty case. No million-row export was timed.

### MySQL workloads

Private, network-disabled MySQL Community 9.6.0, InnoDB, 192 MiB buffer pool, performance schema and binary logging off, disk-backed temporary data, local Unix socket, PHP PDO native prepares. The initial memory-backed instance stopped during index creation. The recorded series used the recovered disk copy after index build and ANALYZE. Driver commands in the temporary directory were `php sql.php` (fixture load), `php resume.php` (index completion, maintenance and search) and `php extra.php` (log and tree reads). Timings include client fetches, exclude fixture setup and bypass ResourceSpace caches. No forced cold starts. Quota and tree tests overlapped maintenance. The server reported redo log pressure during the sweep. Absolute times are unsuitable as service targets.

To reproduce on a **disposable instance only**, use the following reduced fixture recipe. Use INT IDs and counters, InnoDB, primary key ref unless stated, and insert IDs 1…1,000,000. The driver cross joined six 0–9 digit tables and loaded links and logs in 25k-resource ranges. The benchmark represents associations, not a full million-asset installation.

* resource has archive 1 for multiples of ten, otherwise 0, hit_count and new_hit_count both ref modulo 137, NULL disk_usage_last_updated and a 100-character title. Secondary indexes on archive and hit_count.
* resource_node has primary (resource,node), hit_count and new_hit_count zero. For ref r insert nodes r mod 2, 100 + r mod 100, 200 + r mod 10,000 and i × 1,000,000 + r for i = 3…11. Add secondary keys on resource, node, hit_count and (node,resource,hit_count) as in the supplied index file. Synthetic node 0 is used only as a bucket. Columns unrelated to these queries and most node bodies were omitted.
* resource_log has one entry per r with resource r. User 1 if r mod 10 = 1, otherwise 2 + r mod 1,000. For b = floor((r−1)/1,000), date is insertion time minus b mod 365 days, type d if b mod 3 = 0, otherwise e. Separate secondary keys on date, user, resource and type. ANALYZE after loading.
* For the selected-tree join, node contains refs 1…10,200, field 1 below 100 and field 2 otherwise, NULL parent, order_by equal to ref, active 1, name label followed by ref, secondary key (resource_type_field,ref,parent,order_by). This models a small taxonomy within a large association table. The remaining link IDs cannot match these fields.

Run EXPLAIN FORMAT=TREE on SELECTs. For the quota query at `include/log_functions.php:489` bind user and 2,592,000 seconds. Time five individual reads then one sequence of 48 executions of one prepared statement. For the exact inner join at `include/node_functions.php:2070–2083` prepare once, loop over fields 1 and 2 and refs 1 through R, consuming all rows. Repeat four times per R.

| Probe | Observed elapsed time | Cross-check |
|---|---|---|
| User 2, 1k log rows | Median 23.70 ms, 15.13–494.16 ms. 48 reads 1.235 s | 30 distinct |
| User 1, 100k log rows | Median 1,010.83 ms, 546.42–2,173.76 ms. 48 reads 48.868 s | 3,000 distinct |
| Two trees, 2k resources | Median 5.076 s, 2.821–8.148 s | 4,000 reads, 5,000 rows |
| Two trees, 10k resources | Median 18.163 s, 14.538–22.133 s | 20,000 reads, 25,000 rows |

The log fixture is narrower than real audit data. Every resource appears once. Repeated downloads may reduce distinct cardinality without reducing the user's history. No latency extrapolation from these subsets to a million-resource export is justified.

### Maintenance and search plans

Four consecutive runs per statement. The resource UPDATE using GREATEST took 16.08, 8.97, 7.97 and 4.83 s. The link UPDATE took 141.27, 126.53, 138.06 and 99.65 s. Both reported zero changed rows every time. A final COUNT confirmed 12,000,000 links. These are executions of the two statements in `copy_hitcount_to_live` against the isolated tables. No useful iterator plan was available for the UPDATEs. The separate disk-usage SELECT at `include/resource_functions.php:6336–6345` returned 20,000 refs in 4.12, 1.98, 4.87 and 4.09 s. EXPLAIN showed primary range ref > 0, filter, then sort with limit. All timestamps were NULL, representing a backlog. Recheck the proposed index with a mostly current table.

For search, run the following statements separately five times each with node 201, 101 and 1 in that order. The simplified model retains the single-node join, archive filter, grouping, display column, ranking and reduced count. All matching links contribute zero additional hits. It uses the equivalent resource score for this fixture, omitting the real SUM arithmetic, permissions, other joins, hooks, keyword logic and PHP rendering. It is a selectivity experiment, not captured application SQL.

```sql
SELECT DISTINCT r.hit_count score, r.ref, r.title, NULL user_access, NULL group_access
FROM resource r JOIN resource_node rn ON rn.resource = r.ref
WHERE rn.node = ? AND r.archive = 0
GROUP BY r.ref, user_access, group_access
ORDER BY score DESC, r.ref DESC LIMIT 48;

SELECT COUNT(*) FROM (
    SELECT DISTINCT r.ref
    FROM resource r JOIN resource_node rn ON rn.resource = r.ref
    WHERE rn.node = ? AND r.archive = 0
) t;
```

| Matches | Page median ms (range) | Uncached count median ms (range) |
|---:|---:|---:|
| 100 | 4.68 (2.02–22.45) | 6.39 (2.68–8.26) |
| 10,000 | 1,336 (793–1,732) | 944 (829–1,034) |
| 500,000 | 17,459 (7,417–20,689) | 20,564 (13,259–36,619) |

All pages returned 48 rows. EXPLAIN showed a covering node lookup, resource primary-key probes, temporary deduplication and top-48 sort. The smaller counts started from node too. The broad count instead scanned archive = 0 and probed the (resource,node) primary key, then materialised the derived result. An extra copy of the node index is unlikely to address either plan.

## Limits and lower-priority checks

* The [testing guide](https://www.resourcespace.com/knowledge-base/developers/automated_testing), [node guide](https://www.resourcespace.com/knowledge-base/developers/fixed-list-fields) and [collection guide](https://www.resourcespace.com/knowledge-base/collections-public-and-themes) provided context. The working copy determined the paths and defaults. During the original review no application code changed. That review used no live database, private assets, production traffic, end-to-end browser or Pest suites. Temporary drivers and databases were removed. Results describe a shared, CPU-contended host and reduced schemas. Verify absolute costs with production-like row widths, skew, storage, concurrent users and installed MySQL version.
* Review covered the standard native page, not every plugin search. The optional custom-access path at `include/do_search.php:80–81` and `include/search_functions.php:870–942` already restricts candidate checks to conflicts in batches of 250. Profile conflict-heavy callers separately. Selection intersection is explicitly collection-scoped at `include/do_search.php:168–173`. Neither is evidence that every ordinary page loads all catalogue refs.
* The filter panel can issue a separate GET on internal searches (`pages/search.php:620–633`, `js/header.js:304–324`). It replaces the search box. Capture a browser waterfall and panel rebuild cost before treating that one request as material. No browser timings or request totals inferred from markup.
* Typesense uses an external request and SQL hydration (`plugins/typesense_search/hooks/all.php:35–73`, `include/typesense_search_functions.php:64–177,234–300,366` within that plugin). Native MySQL figures do not predict its latency. Consent Manager cron gates notifications and archiving (`plugins/consentmanager/hooks/all.php:102–125`, `plugins/consentmanager/include/consent_functions.php:739–818`). It reads preferences per eligible user and transitions affected resources individually. Profile recipient counts and actual transition work before changing those paths. These are follow-up checks only. No plugin services, mail, OCR, conversions or external storage were exercised.
* For subsequent changes start with the existing integration tests for SearchFilters, BulkMetadataEditing, MetadataCsvExport, ResourceDownloadAccess, PreviewCacheLifecycle and SavedSearchLifecycle. Compare returned identities, ordering, totals, files and audit events as well as operations and time. The priority order below assumes large catalogues. Move conditional work down if the corresponding feature is absent.

## Original priority order

1. **Reuse download counts during rendering on quota-enabled sites.** Confirm the repeated aggregate in request traces and retain fresh enforcement on delivery.
2. **Replace repeated tree scans with ordered traversal.** The real helper showed roughly fourfold CPU growth when options doubled.
3. **Batch selected tree reads in CSV export.** The call count was reproduced at a million refs, even for inapplicable fields.
4. **Reduce the daily hit-count sweep.** Measure dirty fraction and writer stalls first. A full pass cost minutes here with nothing to publish.
5. **Capture real broad-search plans and eliminate full selection reads on paging.** Separate ranking, count misses and selection work before choosing SQL changes.
6. **Batch collection membership and bulk-edit reads.** Prioritise sites where users regularly act on entire searches.
