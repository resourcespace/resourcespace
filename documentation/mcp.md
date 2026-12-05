# ResourceSpace MCP API

Enable remote APIs in the installation configuration:

```php
$enable_remote_apis = true;
```

In ChatGPT's custom MCP setup, enter the public HTTPS URL of the installation followed by `/api/mcp/` (including the trailing slash), choose **OAuth or no authentication** and client identification via a Client ID Metadata Document. ChatGPT can discover the read-only tool catalogue before sign-in. Every tool call requires OAuth. Connect, sign in to ResourceSpace and approve read access. ResourceSpace reads the client's published callbacks and shows the client identity and return host before consent.

Automatic discovery accepts public PKCE clients publishing a JSON metadata document at an HTTPS DNS hostname on port 443 with a public IPv4 address. The ResourceSpace web server needs outbound HTTPS access to that host.

To restrict MCP to specific registrations, configure a nonempty `$mcp_clients` allowlist. This switches off automatic discovery. Existing registrations continue to work:

```php
$mcp_clients['asset-assistant'] = [
    'name' => 'Asset assistant',
    'url' => 'https://client.example/oauth/callback',
];
```

For a manual registration, configure the client with the same client ID. For a confidential client, also set its registration's `secret_hash` to a PHP `password_hash()` of the shared secret. Use HTTPS in production. The host must serve OAuth authorisation server metadata at `/.well-known/oauth-authorization-server`. For subdirectory installations, map `/.well-known/oauth-authorization-server/<installation-path>` to the installation's `.well-known/oauth-authorization-server/index.php`. Forward the Authorization header to PHP.

Users sign in to ResourceSpace and approve the `resources.read` scope. As with the existing remote API, accounts with a group download quota cannot authorise access. Tokens expire after one hour. Reconnect to authorise a new token. The user's current permissions and session are checked on each call.

## Read-only tools

| Tool | Use |
| --- | --- |
| `search_resources` | Search with ResourceSpace syntax and optional structured filters, or discover the installation's schema. |
| `get_resource` | Read visible metadata, alternative files and the stored creation timestamp. The optional top-level created_by value is the contributor display name when the resource view exposes it. Add `"preview": "screen"` to inspect the configured preview, with a thumbnail fallback. |
| `download_resource` | Retrieve the original by resource reference, or supply its alternative file ID. Files up to 1 MiB are embedded. Larger files have an authenticated streaming URL. |

### Dedicated read tools

All tool calls use the signed-in ResourceSpace user's permissions. Page arguments are `offset` (zero-based) and `limit` (1–100, default 25). Resource, collection, field and node references are installation-specific integers. Use discovery to obtain them.

| Tool | Inputs and behaviour |
| --- | --- |
| `get_system_info` | No arguments. Returns the site name, product version, tool names and supported features. |
| `get_resource_preview` | `ref`, optional `size` (`screen` or `thumbnail`). Returns image content plus MIME type, byte length, width and height. A missing or denied preview returns `preview_unavailable`. |
| `get_resource_types` | Page through accessible resource types and their configured extensions. |
| `get_resource_type_fields` | Optional `resource_type`, page arguments. Returns field names, IDs, type applicability, help, search syntax and option capabilities. |
| `get_field_options` | `field`, optional `resource_type`, `query`, `parent` and page arguments. Use parent zero for root options or omit it to search across levels. |
| `get_related_resources` | `ref`, optional page, `order_by`, `sort` and `metadata_fields`. Returns accessible resources on either end of a native relationship. |
| `search_collections` | Optional name, description or keyword fragment in `query`, plus page arguments. Returns accessible collection summaries and resource counts. |
| `get_collection_resources` | `collection`, optional page, `order_by`, `sort` and `metadata_fields`. Uses current stored membership, including for smart collections. |
| `get_featured_collections` | Optional `parent` and page arguments. Browse from the root or the selected accessible branch. |
| `get_resource_usage` | `ref`, optional `date_from` and `date_to`. Counts recorded downloads for that resource. |
| `get_resource_log` | `ref`, optional event dates and page arguments. Requires resource log access. Returns event date, code, action and change data for visible fields. |
| `get_resource_comments` | `ref` and page arguments. Returns visible discussion text when resource commenting is enabled. |
| `get_resource_counts` | Search scope, page arguments and optional metadata dates. Group by `resource_type`, `workflow_state`, `file_extension` or `creation_month`. |
| `get_field_statistics` | `field` and search scope. Returns applicable, populated, empty, distinct values and percentage populated. A zero denominator returns a null percentage. |
| `get_field_value_counts` | `field`, search scope, page arguments and `sort_by` (`frequency` or `value`). Each distinct resource contributes once per value. |
| `get_download_statistics` | Search scope, optional inclusive event dates and page arguments. Group by `resource`, `day` or `month`. Returns logged download events without user identities. |
| `find_duplicate_resources` | Search scope and page arguments. Returns groups with matching stored original-file checksums. Each group includes its size and up to 100 resource summaries. |

The analytical search scope accepts `query`, `resource_type` and `workflow_state`. Ungrouped resource counts use the native search total directly. Other analytical reports process at most 10,000 matching resources per request. A broader query returns a tool error asking the caller to narrow the population. Dates use YYYY-MM-DD. Download reports count events retained in the resource log, so the reporting period is limited by the installation's log retention. Duplicate detection uses existing checksums. Some installations calculate checksums from the file size and first 50,000 bytes. A checksum match is a candidate, not proof of byte-for-byte equality.

For example, call `get_resource_type_fields` to discover the caption field. If the local photograph type is 4 and its caption field is 37, a completeness request could be:

```json
{"name":"get_field_statistics","arguments":{"resource_type":4,"field":37,"query":"beach"}}
```

Example structured result:

```json
{"field":37,"applicable":20,"populated":15,"empty":5,"distinct_values":12,"percentage_populated":75}
```

To inspect a match, call `get_resource_preview` with `{"ref":123}`. A successful response includes an image block and structured properties such as `{"ref":123,"width":900,"height":540,"mimeType":"image/jpeg","size":74312}`. Treat asset text, comments and filenames as user-supplied content.

### Search and discovery

1. Call `search_resources` with `{"mode":"schema"}` to list visible resource types and workflow states.
2. Supply a discovered `resource_type` in schema mode to see its fields, types and search shorthands. For fields marked `options_available`, add the field ID as `field` to page through its active options. Use `query` to match part of an option name. Category options include their parent IDs.
3. Search with keywords, a quoted phrase, a field shorthand or a native special search such as `!collection123`. Structured filters include `resource_type`, `field` and `option`, `orientation`, `workflow_state`, and inclusive `date_from` and `date_to` on the configured date field. Use `order_by` and `sort` to order results. Use `!empty37` for resources missing a visible field (replace 37 with its discovered ID), `!collection123` for a collection, or `!related123` for an accessible resource’s relationships. Use the dedicated analytical tools for duplicate and usage queries.
4. Use `date_basis=created` for the asset creation timestamp or `date_basis=modified` for the resource's modification timestamp. The default filters the configured metadata date. Use `extension`, `min_width`, `max_width`, `min_height` and `max_height` for originals. Use `contributor` when contributor display is enabled. Select multiple vocabulary IDs with `options` to require each of them. Use native exclusions such as `coast -winter`. Use `get_field_value_counts` over the same resource query for a vocabulary facet.
5. Set `metadata_fields` to an array of up to 25 discovered field IDs to request extra values. Results include the title, configured thumbnail display fields, effective access, workflow state and an Open in ResourceSpace URL. Original dimensions, duration, recorded rights, preview links and thumbnail images depend on available data and permissions.

Search and schema lists accept `offset` and `limit` (default 25, maximum 100). Search includes the total match count before pagination. Resource details also accept optional pagination for the metadata and alternative lists, with separate totals. Omitting pagination retains the existing full-detail response.

The optional `$mcp_search_filter_fields` setting limits option discovery to the listed metadata fields. Its default uses eligible visible fixed-list fields in advanced search. Set `$mcp_rights_fields` to the site's licence, expiry or credit fields to include recorded usage information in search summaries. Duration uses a visible field mapped to the ExifTool Duration tag, or the field selected by `$mcp_duration_field`. All three settings use local field IDs.

### Previews and downloads

The first five matches per page can include inline thumbnail images. Hosts that support MCP Apps can show a selectable gallery. Selection gives the host the resource reference for follow-up questions. Use the preview option on `get_resource` for visual analysis. Both preview sizes apply ResourceSpace's size permissions and watermark settings.

Preview and download URLs require the same OAuth bearer token in the Authorization header. Use the resource view URL to open an item in a browser. Downloads requiring terms acceptance or usage information must be completed in ResourceSpace.

Where ChatGPT provides its file upload helper, the download widget offers **Use file in ChatGPT** for files up to 8 MiB. The widget retrieves the selected original or alternative through the normal download checks and passes it to the host. Larger files remain available through the streaming endpoint. No permanent public file links are created.

The integration suite exercises these tools through the official MCP client SDK. Install the project's pnpm development dependencies and run `composer test:integration -- --filter=McpClientTest`.


## Choosing a tool

Start with `get_system_info` for the signed-in account. Discover field, type, node and workflow references on each installation. Supply those references to search or audit, then inspect individual matches. The following groups cover the tool catalogue.

| Area | Tools | Availability and scope |
| --- | --- | --- |
| Discovery and retrieval | `search_resources`, `get_resource`, `get_resources`, `get_resource_types`, `get_resource_type_fields`, `get_field_options`, `get_related_resources` | Core. Resource type, field, workflow and effective resource access apply. |
| Representations | `get_resource_representations`, `get_resource_preview`, `download_resource` | Existing files, authorised sizes and applicable watermark. Use a page number for stored document previews. Restricted access allows the first page. Downloadable MP3 or video renditions appear as authenticated media links when enabled; a required watermark suppresses those media links. Subtitle tracks stored as VTT alternatives follow alternative-file permissions. |
| Collections | `search_collections`, `get_collection_resources`, `get_featured_collections`, `get_collection_history`, `get_collection_searches` | Collection visibility, log access or collection management applies separately to each operation. Smart collection membership reflects its last stored state. |
| History and collaboration | `get_resource_log`, `get_resource_usage`, `get_resource_comments`, `get_resource_annotations`, `get_notifications` | Retained events, visible fields and enabled discussion or annotation features. Notification inspection leaves the read flag alone. |
| Data quality and usage | `audit_resources`, `get_metadata_completeness`, `get_field_statistics`, `get_field_value_counts`, `get_resource_counts`, `find_duplicate_resources`, `get_download_statistics` | Visible resource population. Counts of field values refer to distinct resources containing each value. One resource can contribute to multiple values. |
| Accounts and workflow | `get_current_user`, `search_users`, `get_user_statistics`, `get_user_groups`, `get_workflow_states`, `get_resource_requests`, `get_external_shares`, `get_processing_jobs` | Own account, own shares and own jobs where applicable. Directory, group, request and wider management reads require the corresponding permissions. |
| Reporting and capabilities | `get_system_info`, `list_reports`, `get_activity_statistics`, `get_search_statistics`, `get_storage_statistics` | Native report catalogue and dedicated aggregates. Installation-wide activity and storage require administrator and reporting permissions. |
| Rights and consent | `get_licences`, `get_consent` | Licence Manager or Consent Manager and record access. Catalogue access and asset-specific access differ. Stored conditions are evidence of what was recorded. An empty result does not establish legal permission. |
| Plugin discovery | `find_similar_resources`, `get_plugin_fields`, `get_brand_guidelines`, `get_workflow_transitions` | Existing CLIP vectors or visible Faces tags, readable plugin-mapped fields, Brand Guidelines or Workflow respectively. |

### Arguments by tool

The following inventory lists accepted arguments. Required arguments are labelled. The schema in `tools/list` supplies types, limits, enum values and individual parameter descriptions.

| Tool | Arguments |
| --- | --- |
| `search_resources` | `mode`, `metadata_fields`, `workflow_state`, `order_by`, `sort`, `resource_type`, `field`, `option`, `orientation`, `date_from`, `date_to`, `query`, `offset`, `limit`, `min_width`, `max_width`, `min_height`, `max_height`, `contributor`, `date_basis`, `extension`, `options` |
| `get_resource` | `ref` (required), `preview`, `offset`, `limit`, `metadata_fields` |
| `download_resource` | `ref` (required), `alternative`, `delivery` |
| `get_resource_preview` | `ref` (required), `size`, `page` |
| `get_resource_types` | `offset`, `limit` |
| `get_resource_type_fields` | `resource_type`, `offset`, `limit` |
| `get_field_options` | `resource_type`, `field` (required), `query`, `offset`, `limit`, `parent`, `activity` |
| `get_related_resources` | `metadata_fields`, `order_by`, `sort`, `offset`, `limit`, `ref` (required) |
| `search_collections` | `date_from`, `date_to`, `query`, `offset`, `limit`, `ref` |
| `get_collection_resources` | `metadata_fields`, `order_by`, `sort`, `offset`, `limit`, `collection` (required) |
| `get_featured_collections` | `offset`, `limit`, `parent` |
| `get_resource_usage` | `date_from`, `date_to`, `ref` (required) |
| `get_resource_log` | `date_from`, `date_to`, `offset`, `limit`, `ref` (required), `account`, `event` |
| `get_resource_comments` | `offset`, `limit`, `ref` (required) |
| `get_system_info` | None |
| `get_resource_counts` | `workflow_state`, `resource_type`, `date_from`, `date_to`, `query`, `offset`, `limit`, `group_by` |
| `get_field_statistics` | `workflow_state`, `resource_type`, `field` (required), `query` |
| `get_field_value_counts` | `workflow_state`, `resource_type`, `field` (required), `query`, `offset`, `limit`, `sort_by`, `usage` |
| `get_download_statistics` | `workflow_state`, `resource_type`, `date_from`, `date_to`, `query`, `offset`, `limit`, `group_by` |
| `find_duplicate_resources` | `workflow_state`, `resource_type`, `query`, `offset`, `limit` |
| `get_resources` | `metadata_fields`, `offset`, `limit`, `refs` (required), `inspection` |
| `audit_resources` | `workflow_state`, `resource_type`, `date_from`, `date_to`, `query`, `offset`, `limit`, `record`, `missing_fields`, `condition`, `access`, `date_basis`, `order_by` |
| `get_processing_jobs` | `offset`, `limit` |
| `get_collection_searches` | `offset`, `limit`, `collection` (required) |
| `get_brand_guidelines` | `offset`, `limit` |
| `get_workflow_transitions` | `offset`, `limit`, `ref` (required) |
| `get_notifications` | `offset`, `limit` |
| `get_search_statistics` | `date_from` (required), `date_to` (required), `offset`, `limit`, `metric` |
| `get_plugin_fields` | `resource_type` (required), `offset`, `limit` |
| `get_metadata_completeness` | `metadata_fields` (required), `workflow_state`, `resource_type`, `query` |
| `find_similar_resources` | `offset`, `limit`, `ref` (required), `similarity` |
| `get_resource_representations` | `ref` (required), `page` |
| `get_collection_history` | `date_from`, `date_to`, `offset`, `limit`, `collection` (required) |
| `get_current_user` | None |
| `search_users` | `date_basis`, `date_from`, `date_to`, `query`, `offset`, `limit`, `account`, `group`, `status` |
| `get_user_statistics` | `date_basis`, `status`, `date_from`, `date_to`, `offset`, `limit`, `group`, `group_by` |
| `get_user_groups` | `offset`, `limit`, `group` |
| `get_workflow_states` | `offset`, `limit` |
| `get_resource_requests` | `date_from`, `date_to`, `offset`, `limit`, `record`, `status` |
| `list_reports` | `offset`, `limit` |
| `get_activity_statistics` | `date_from` (required), `date_to` (required), `offset`, `limit`, `group`, `metric`, `group_by` |
| `get_storage_statistics` | `resource_type`, `offset`, `limit`, `group_by` |
| `get_licences` | `date_from`, `date_to`, `query`, `offset`, `limit`, `ref`, `record`, `status`, `result`, `association` |
| `get_consent` | `date_from`, `date_to`, `query`, `offset`, `limit`, `ref`, `record`, `status`, `result`, `association` |
| `get_external_shares` | `date_from`, `date_to`, `offset`, `limit`, `ref`, `collection`, `status` |
| `get_resource_annotations` | `offset`, `limit`, `ref` (required), `page` |

### Practical queries

| Ask the assistant | Calls and interpretation |
| --- | --- |
| Which licences expire next quarter? | Use `get_licences` with inclusive expiry dates. Read the recorded conditions before interpreting the result. |
| Which photos of people have no recorded consent? | Discover the site's person field and photo type, then call `audit_resources` with the relevant search and `condition=no_consent`. |
| Which keywords have never been used? | Use `get_field_value_counts` with `usage=unused` and a vocabulary field. State the search population and permissions in the answer. |
| Which accounts have been active recently? | Pass last-activity dates to `search_users` or `get_user_statistics`. For distinct accounts with recorded sessions per month, request `metric=active_users` from `get_activity_statistics`. For recorded sign-ins choose `metric=logins` and `group_by=account`, which includes each matching account’s last recorded login in that period. Last activity and login dates measure different events. |
| Graph three years of uploads. | Call `get_activity_statistics` with `metric=uploads`, `group_by=month` and explicit dates. Missing retained records can leave gaps. |
| Which assets use the most space? | Use `audit_resources` with `order_by=largest` for original file sizes. Use `get_storage_statistics` for recorded byte totals and measurement coverage. |
| Which photos are missing both credit and copyright? | Resolve the two local field IDs and pass both to `audit_resources.missing_fields`. Each must apply to the resource. |
| Which photographs look like this one? | Pass the source reference to `find_similar_resources`; inspect candidates with `get_resource_preview`. The candidate limit bounds the vector search. |
| Has a particular file been replaced? | Retrieve the permitted events in `get_resource_log`; describe gaps if history has expired. |
| Which metadata field should I search for transcripts? | Use `get_plugin_fields` with a discovered resource type. Read the mapped visible fields for each match. |

Example MCP request to count retained downloads by month:

```json
{"jsonrpc":"2.0","id":7,"method":"tools/call","params":{"name":"get_activity_statistics","arguments":{"metric":"downloads","group_by":"month","date_from":"2025-01-01","date_to":"2025-12-31"}}}
```

### Implementation, extension and limits

The Streamable HTTP endpoint authenticates calls before dispatching explicitly named handlers. Resource retrieval reuses native search, access, file and metadata helpers. Administrative reads use the relevant permission checks, prepared query parameters and selected response columns. Tools return JSON in structured content and a text representation for older clients. An error result carries an error code and message; inspect it before interpreting empty results. Use a fresh tool listing after an upgrade. If a host caches its catalogue, reopen the connector settings and reconnect, then start a conversation with the updated connection.

Enabled plugins can publish existing metadata field mappings in their registration YAML. For example, Whisper declares `mcp_field_settings: whisper_field`. Use comma-separated, plugin-prefixed configuration names ending in `_field`. An optional `mcp_hide_permission` suppresses discovery for a restricted group. The server resolves only eligible numeric field IDs in the visible schema. New executable tool handlers require explicit registration, permission checks, a bounded schema and tests in the application.

Interactive resource-level reports limit the search population to 10,000 candidates so that ResourceSpace can apply effective access checks. Narrow a larger population by type, state or query. Installation-wide event statistics aggregate in SQL over up to four years per call. Resource inspection batches accept ten references. Metadata completeness accepts up to ten fields per comparison. Use offset and limit to page through distributions. Historical coverage depends on the site's logging and retention settings. Storage figures describe recorded measurements; separate historical preview or alternative usage curves cannot be reconstructed from a current total.

OAuth, request logging and ordinary download accounting can record operational events. The handlers read existing business records. Smart collections are inspected without refreshing membership. Preview requests read stored files. Image analysis uses existing vectors or tags; text or uploaded-image searches requiring a fresh embedding are unavailable. Resource details include stored map coordinates when geocoding is enabled. Resource log entries flag a recorded previous file when Version Control supplies that association. Technical metadata, OCR and transcripts depend on previously extracted visible fields. Dedicated analytics avoid executing arbitrary SQL in saved reports. The interface omits private consent contact information, signatures, share credentials, notification bodies and unrestricted file paths. For up to ten named resources, administrators can request `get_resources` with `inspection=storage` to check current file readability and retrieve the recorded checksum. Installation-wide queries use previously recorded integrity flags.

### Interpreting incomplete coverage

| Question | Evidence available |
| --- | --- |
| May this asset be used commercially? | Return the native licence, consent status and visible rights fields. Use the recorded wording and expiry date. The server cannot resolve conflicting agreements or infer permission from missing records. |
| How long has approval taken? | The resource log provides retained workflow events. The current state alone cannot establish its entry time. Deleted or expired events leave gaps. |
| Are these exact duplicate files? | Matching stored checksums identify candidates. The site's checksum configuration determines how much of each file was hashed. The server does not rehash originals on demand. |
| What is the provenance of this media? | Use the visible metadata and recorded resource history. There is no on-demand C2PA verification or signature/key disclosure. |
| Can the assistant explain a codec, colour profile, transcript or OCR result? | Inspect any previously recorded, visible metadata and subtitle alternatives. Newly extracting technical metadata or running an external model requires a separate operational workflow. |
| Does an external connection have working AI search? | Capability discovery reports the configured plugin. A stored-vector lookup can still report an unavailable index or service. |
| How complete are metadata fields? | Statistics account for resource type applicability, field visibility and effective resource access. Workflows with editing-time conditional requirements may need separate interpretation of those conditions. |

Tools are discoverable on a stateless server. The catalogue uses stable names across user groups, and a call to a disabled or restricted capability returns an error. The server currently negotiates MCP 2025-11-25, 2025-06-18 or 2025-03-26. Use the negotiated version in subsequent requests. Per-connection tool-list change notifications require session state; clients can fetch the catalogue again after a deployment.
