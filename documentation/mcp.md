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
4. Set `metadata_fields` to an array of up to 25 discovered field IDs to request extra values. Results include the title, configured thumbnail display fields, effective access, workflow state and an Open in ResourceSpace URL. Original dimensions, duration, recorded rights, preview links and thumbnail images depend on available data and permissions.

Search and schema lists accept `offset` and `limit` (default 25, maximum 100). Search includes the total match count before pagination. Resource details also accept optional pagination for the metadata and alternative lists, with separate totals. Omitting pagination retains the existing full-detail response.

The optional `$mcp_search_filter_fields` setting limits option discovery to the listed metadata fields. Its default uses eligible visible fixed-list fields in advanced search. Set `$mcp_rights_fields` to the site's licence, expiry or credit fields to include recorded usage information in search summaries. Duration uses a visible field mapped to the ExifTool Duration tag, or the field selected by `$mcp_duration_field`. All three settings use local field IDs.

### Previews and downloads

The first five matches per page can include inline thumbnail images. Hosts that support MCP Apps can show a selectable gallery. Selection gives the host the resource reference for follow-up questions. Use the preview option on `get_resource` for visual analysis. Both preview sizes apply ResourceSpace's size permissions and watermark settings.

Preview and download URLs require the same OAuth bearer token in the Authorization header. Use the resource view URL to open an item in a browser. Downloads requiring terms acceptance or usage information must be completed in ResourceSpace.

Where ChatGPT provides its file upload helper, the download widget offers **Use file in ChatGPT** for files up to 8 MiB. The widget retrieves the selected original or alternative through the normal download checks and passes it to the host. Larger files remain available through the streaming endpoint. No permanent public file links are created.

The integration suite exercises these tools through the official MCP client SDK. Install the project's pnpm development dependencies and run `composer test:integration -- --filter=McpClientTest`.
