# ResourceBot (resourcebot)

ResourceBot is an optional, open-source ResourceSpace plugin under the
[ResourceSpace licence](../../documentation/licenses/resourcespace.txt). It answers general product questions,
explains the current interface and offers interactive guidance. The conversation starts only when a user asks.
There is no central assistant account, vector store, document upload, extra daemon or analytics service.

## Set up

1. Install the `plugins/resourcebot` directory in ResourceSpace. Go to **Admin → Configuration → Plugins** and install **ResourceBot**
   for the intended groups. It is off by default.
2. An administrator with permission `a` opens its settings and enters a dedicated OpenAI project key.
   Leave the password field to autosave. Wait for the saved indicator. Blank keeps the saved key.
   Enter a replacement to rotate it or type `REMOVE` to clear it. The form never receives a saved key.
3. Select the bot tab at the bottom of the right edge. The setup page updates after autosave.
   Without a key administrators see setup help. Other users see no launcher. Anonymous and external
   share sessions are excluded. Use HTTPS and give PHP cURL, DOM, mbstring and outbound HTTPS access
   to `api.openai.com` and `www.resourcespace.com`. The normal plugin database upgrade creates the usage table.

| Setting | Default | Effect |
| --- | --- | --- |
| Model | `gpt-6-luna` | Use a Responses model with strict function calling and stateless replay. |
| Daily turns per account | 1000 | Set to zero to disable this limit. |
| Daily turns per system | 4000 | Set to zero to disable this limit. |
| Requests per turn | 5 | 2–6 including the final answer. Fewer rounds leave less room to look up a guide. |
| Output tokens per request | 1600 | 500–4000 including reasoning. |

Choose a model enabled for your OpenAI project. Model availability alone does not verify Responses access.
Errors distinguish rejected keys, missing models, permissions, provider quota, local limits and timeouts.
If debug logging is enabled, check for `ResourceBot turn failed` and a numeric status and category.

A turn is a question or a request for help recovering from an unexpected screen. Normal guide steps
run locally without model charges. Failed or interrupted turns can consume budget.
The database date controls rollover. These are request limits. Input size, reasoning and model pricing
affect actual costs. Set spending controls with your provider too. Each turn allows eight function calls
at most, a 45-second server network budget and a 50-second browser timeout. Closing the drawer cancels the browser
request. Work already accepted upstream may still finish and incur charges.

## Using the assistant

Ask **How do collections work?** for an explanation with public help links. Select **Show me** to
start a guide. Follow the pointer and use the highlighted control yourself. ResourceBot never clicks,
navigates or submits for you. Instructions stay in chat alongside the workspace, or below it on narrow screens.
Starting with the keyboard moves focus to the target. **Stop** pauses the guide.
Escape closes the panel. Reopen it to resume. **New chat** clears this tab's conversation.

For onboarding select **Help me get started** and describe an outcome, for example
“I want a small team to organise photographs by project”. The model receives the goal and current
capabilities. It can suggest a starting point, ask follow-up questions or explain a missing permission.
Admins without either header logo also get a shortcut for adding one.
There is no automatic welcome tour. Each guide is limited to 12 steps. A new question starts a new step budget.

## Data and trust boundaries

- The existing full-page footer hook mounts the drawer outside CentralSpace. Ordinary idle loads, opening
  the drawer and reading previous answers make no model or KB requests. While guiding, trusted interactions
  followed by a changed UI prompt a local check of the next step. A recent active navigation can continue on the next
  full load. The guide waits for AJAX and checks element identity. A changed screen triggers up to two
  automatic retries between interactions. Pausing or closing cancels any outstanding browser request.
- The browser posts to `pages/ask.php` in this plugin using ResourceSpace authentication and CSRF.
  It builds an ordered tree from visible elements, parents, roles, recognised language keys and state flags.
  IDs have a random snapshot prefix. Only the browser holds the element map. Unknown labels become blank.
  There are no raw DOM IDs, selectors, arbitrary text, form values, customer URLs, filenames, assets, tokens
  or user records in the tree sent to OpenAI. The PHP validator rebuilds it from a closed vocabulary.
  ResourceSpace uses the permission inheritance checkbox locally. Form selections are excluded from
  the initial model context, subtree lookups and feature searches. Navigation tabs can indicate which is active.
  PHP resolves permitted metadata field titles from field references. Use descriptive field labels
  without customer details. Never enter personal data or credentials in chat.
- OpenAI receives the explicit question, recent conversation, goal, step event, version (including local
  SVN revision when available), language, capability flags, screen identity and sanitised UI context.
  For questions, `include/settings.php` reads the native preference and admin configuration forms.
  It sends recognised translated captions grouped by accessible section, with fixed choices for
  appearance, collection bar, upload order and results display. It excludes passwords, debug
  controls, dynamic choices, user or group names, current selections and saved values. Only admins
  receive the system settings index. Conditional fields may require enabling a parent option first.
  Do not include private data in a question. The first 60 nodes include counts by role and label.
  The model can request other slices, subtrees or keyword matches. An overflow flag identifies the
  4,000-node ceiling. Unknown, repeated or custom controls may need manual clarification.
- `include/assistant.php` contains the instructions, strict schemas, tool validation and
  [Responses function loop](https://developers.openai.com/api/docs/guides/function-calling).
  `store: false` requests non-persistent operation. Provider processing and retention policies still apply.
  Full output items, including reasoning and correlated function results, are replayed within a turn.
  The browser tab keeps up to 13 display turns and four recent pairs for model context in session storage,
  scoped to account, login and installation. Only actual questions and answers enter the recent
  conversation. The current question is a separate final message. Pointer positions stay in this tab.
  The server signs the continuation and rejects it after one
  hour without a new turn. The transcript is local browser data. Clear it before leaving a shared device.
- The key is a standard, unencrypted plugin setting. Protect the database, query cache and backups.
  The `sensitive_config` field in the plugin YAML excludes the key from the configuration activity log
  and redacts SQL parameters on save. Install the matching `include/plugin_functions.php` change with this
  plugin. The plugin stores only counters and the last usage date per
  limited account and system in `resourcebot_usage`. It does not log conversation bodies, responses or keys.
  Check infrastructure request-body logging separately.
- `include/knowledge.php` sends up to four short model-generated topic words to the public
  [Knowledge Base](https://www.resourcespace.com/knowledge-base/) search form at
  `/knowledge-base/search.php?search=...`. It parses result titles, paths and snippets.
  The filter drops tokens formatted as URLs, email addresses and filenames. It cannot recognise
  every private name. Only successfully read articles are cited. Article IDs resolve to validated results in that turn. Redirects are disabled, transfers are
  capped at 600,000 bytes and public excerpts are cached for an hour in ResourceSpace temporary storage.
  Changes to the public HTML may require parser updates. When unavailable the assistant can still answer
  from the local interface. Installed controls and permissions take priority over other releases.
- Model text is inserted as text. Only verified article links are attached. Version 3 of the destination index
  covers Featured collections, Manage collections, Advanced search, Preferences, Plugins, Resource types
  and Metadata fields. The browser traces approved links through menu triggers and labelled tab panels.
  It sends only known labels and the visible control ID. The user opens each menu, tab or link.
  Every link, change, upload, download and submission requires user action. Save unfinished work before
  leaving a page. The destination's normal authorisation, validation and confirmation prompts still apply.

- ResourceBot never runs database queries proposed in chat or retrieves business records for the
  model. Authorised report editors may request a draft SELECT built from the fixed expressions
  in `include/reports.php`. Review the SQL and the intended viewers’ access before using it.

## Extending Show me

`include/sequences.php` defines core guides in `RESOURCEBOT_SEQUENCES`. Record editors use
`RESOURCEBOT_RECORDS`, individual assets use `RESOURCEBOT_RESOURCE_TASKS` and collection rows use
`RESOURCEBOT_COLLECTION_ACTIONS`. Other action menus use `RESOURCEBOT_ACTIONS`. Preference and system
sections come from the same helpers as the application. `resourcebot_catalogue()` filters the result
against the current account, question and reachable menus. Each call to `resourcebot_next()` checks
the current screen. For a choice, the user can search, filter or page before opening the record.

The model can use `offer_guide` with an eligible guide ID and an optional caption in `field_label`
(empty for general navigation). The browser checks the destination for a unique best matching visible,
enabled field. It uses the label or accessible name locally and skips ambiguous or missing matches.
The hint cannot contain executable navigation. The user performs every action.

Enabled plugins contribute via their own `hooks/all.php`. Check the same permissions as the feature.
Use a local page basename for a menu link, or set `start` to `view`, `image_tools`, `search` or
`manage_users` for a control on an existing page. Both `label` and `finish` are language keys.
For example, the News plugin contributes this definition for users with permission `o`.

```php
return [
    'manage_news' => [
        'page' => 'news_edit.php',
        'label' => 'news_manage',
        'finish' => 'news_manage-tooltip',
    ],
];
```

See `HookNewsAllResourcebot_sequences()` and `HookRefineresultsAllResourcebot_sequences()`.
The plugin name prefixes the guide ID. Per-resource tools still depend on the selected resource,
its type, permissions and the available toolbar. Add browser coverage with the plugin enabled and disabled.

## Extending the UI map

Use native controls with accessible labels. The scanner recognises standard controls, headings, menus,
breadcrumbs, overlays, forms, rows and common ResourceSpace controls. A recurring ambiguous button can use
`data-guide="upload"` with a reviewed key from `RESOURCEBOT_LABELS` in `include/context.php`.
Keep the accessible name as well. Use `data-guide-private` to exclude an entire subtree.
Never derive a key from customer content. Add read-only routes in `resourcebot_routes()` only after checking
the actual destination's configuration, permissions and GET behaviour. Cover both allowed and denied cases.
The provider transport in `include/transport.php` is injectable. A new API dialect would also need a
request and response adapter in `include/assistant.php`.

## Offline verification

Use a dedicated development checkout with the project's existing test dependencies. Run these sequentially
from the repository root. Integration and browser tests recreate the dedicated test database and storage.

```sh
composer test:unit -- --filter=ResourceBotTest
composer test:integration -- --filter=ResourceBotQuotaTest
composer test:browser -- --filter=ResourceBotBrowserTest
```

No OpenAI account, key or live KB is needed. Test mode blocks the production transport.
The browser fixture serves both the API and public HTML locally. It exercises navigation through the account
menu, admin tabs, an AJAX detour, a modal, full-page form navigation, scrolling, a user-created test collection, restricted permissions,
settings, CSRF, stale controls, plain-text rendering and desktop and phone layouts.
The unit workflow cases exercise the protocol with synthetic trees. They do not assess model intelligence.

## Optional funded evaluation

Outside CI, use a disposable installation with synthetic data, a separately supplied low-budget project
key and access to the public KB. Never put the key in code, fixture files or screenshots.
Test each prompt with **New chat**. Check the linked article, visible control, explanation on arrival
and the point at which user confirmation is required. Repeat as a restricted user. Record only outcomes.

| Example question or goal | Expected evidence |
| --- | --- |
| What is a resource? | Plain explanation with public documentation. |
| Help me organise my team's first photographs. | Goal-specific onboarding and a permitted first step. |
| How do I upload? | Correct local upload sequence, no automatic file selection. |
| How do I find a file? | Simple search, no transmission of entered search terms. |
| How do I filter by date? | Filter panel or Advanced search, then a fresh step. |
| How do I edit metadata? | Open a permitted resource, respect field restrictions and autosave. |
| How do collections work? | Explain membership, open Manage collections and wait before creation. |
| How do I share a collection? | Your collections → Actions on the correct row → Share → email or link. Stop before sending or generating. |
| How do I batch edit? | Select results and choose Edit selected, or Actions → Edit all resources. Review mode and changes before saving. |
| How do I review group permissions? | Cog → System → User groups. Choose any group, then open its permissions manager. |
| Is there a dark mode? | Account → Preferences → User Interface → Appearance. |
| Where is my API key? | Account → Profile → Show hidden property, when remote APIs are enabled. Leave it hidden during tests. |
| How do I change the logo? | Cog → Configuration → User Interface → Application logo, then use the relevant Upload button. |
| How do I show a cookie warning? | Under the same section, tick Show a cookie notice. Consent records are separate. |
| How do I slow the slideshow down? | Change the delay in User Interface, between 2 and 60 seconds. |
| Where are download options? | Show a permitted control without starting a download. |
| How do I add a resource type? | Admin page and explicit user creation, or explain missing access. |
| How do I create a new field? | Admin → System → Metadata fields. The user fills in the field name. |
| How do I enable a plugin? | Admin → Configuration → Plugins. Search or choose from Available plugins. |
| How do I create a featured collection? | Featured collections → Create new collection. Wait for user input. |

Try a different menu route, close the target, stop midway, resume, switch appearance and block the KB.
Confirm that the guide replans or pauses and that an idle page makes no requests. Clear the chat, remove the
key from settings and revoke the evaluation key afterwards.
