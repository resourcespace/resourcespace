# ResourceSpace coding agent instructions

## Scope and priorities

This file applies to the whole working copy. Read any nested `AGENTS.md` governing files you change;
more specific instructions take precedence within their directory. Explicit task instructions take
precedence over this file. This is ordinary Markdown following the [AGENTS.md format](https://agents.md/).

Deliver working, tested changes that follow ResourceSpace Coding standards v2.1. Legacy code is not
always a model to copy: use the standards below for new code while preserving existing contracts.
Keep changes focused on the requested task; preserve unrelated working-copy changes.

Before editing:

1. Inspect the relevant implementation, callers, configuration, hooks, and tests.
2. Check working-copy status. This project uses Subversion: use `svn status` and `svn diff` in an SVN
   checkout. Do not assume a `.git` directory means Git commands will work.
   Use the appropriate native repository commands whenever adding, removing, or renaming files
   and folders. In this checkout, use `svn add`, `svn delete`, and `svn move` so all changes
   are recorded in Subversion; do not leave new files unversioned.
3. Find an existing helper or established implementation before adding one.
4. For behaviour changes, consult the relevant developer and user documentation linked below.
   Check that online instructions actually apply to this revision.

## Project map

ResourceSpace is a PHP and JavaScript digital asset management application backed by MySQL/MariaDB.

| Location | Responsibility |
| --- | --- |
| `include/` | Shared PHP functions, bootstrap, authentication, configuration, rendering |
| `pages/` | UI pages: request handling and presentation; put reusable business logic in `include/` |
| `api/` | API endpoints, including IIIF; shared API implementation is also in `include/` |
| `batch/`, `include/job_handlers/` | Offline scripts and background work |
| `dbstruct/`, `upgrade/` | Database definitions/default data and upgrade mechanisms |
| `plugins/` | Plugins, their hooks, configuration, language files, and optional database definitions |
| `languages/` | UI translations; `en.php` supplies fallback strings |
| `css/`, `js/`, `gfx/` | Styles, scripts, and UI graphics |
| `tests/Unit/`, `tests/Integration/`, `tests/Browser/` | Pest suites, including Playwright browser tests |
| `tests/Support/`, `tests/performance_tests/` | Test environment, browser helpers and standalone benchmarks |
| `vendor/`, `lib/`, `plugins/*/lib/` | Dependencies and generated assets. Do not edit third-party code directly |
| `filestore/` | Runtime assets and temporary files, not source code |

### Page responsibilities

Files under `pages/` are limited to display logic and thin request dispatch. Do not put SQL,
database access, or business logic in a page; implement reusable data access, validation, and
state changes in the appropriate `include/` functions and have the page call those functions.
Pages may include the required bootstrap/authentication files and render the returned output.
Plugin setup pages may call the established setup/configuration helpers.

Permission decisions belong in core or plugin `include/` functions. Pages may select display
data using permission flags returned by those functions, but must not implement the underlying
permission rules themselves.

Do not expose credentials, private assets, or local configuration in code, logs, tests, or responses.
Do not modify installation-specific `include/config.php` or runtime data as a substitute for a code fix.

## Design and compatibility

- Use International English (British spelling) for project-owned names and internal language, including
  filenames, identifiers, comments, documentation and English UI text. For example, use `authorise`,
  `initialise` and `colour`. Keep the exact spelling required by protocols, third-party APIs and
  existing public contracts, such as OAuth's `authorization_endpoint`.

- Keep solutions simple. Reuse existing technology; avoid new libraries, frameworks, speculative
  abstractions, and unused extension points. Keep functions, pages, and scripts focused.
- Always use existing ResourceSpace functions where possible, including standard helpers for
  database state, files, permissions, and requests. Inspect their contracts before implementing
  lower-level replacements. Extend an existing function when necessary rather than introducing
  a parallel implementation of the same responsibility.
- Plugin development is the exception to extending core functions: keep plugin-specific behaviour
  contained and modular within the plugin where possible. Reuse existing core interfaces and hooks,
  and extend the plugin's own functions before changing core solely for that plugin.
- Do not duplicate business logic. Keep permission, validation, and other business rules in one
  authoritative implementation and reuse its helpers or returned results across callers.
- Avoid duplicating rendering and interaction code. Live forms and previews must use the same
  implementation, with explicit mode options for any differences. Reuse or extend existing helpers
  before adding parallel implementations; keep bug fixes and behaviour changes in one place.
- Keep plugin-specific commands, labels, configuration and behaviour in the owning plugin.
  When core needs a plugin contribution, use an existing hook or add a general-purpose hook
  with a fallback for unhandled input. Check the affected flow with the plugin enabled and disabled.
- Preserve public function signatures, API behaviour, hook names/arguments/return semantics, existing
  configuration, and permission behaviour unless changing them is part of the task.
- Prefer plugin hooks for site-specific customisation. Implement general core fixes in the appropriate
  core code; do not move a requested core fix into a new plugin merely to avoid changing core.
- Add a ResourceBot **Show me** sequence for new user and administrator workflows. Update or
  remove affected sequences when changing a workflow, its menus, permissions or controls.
  Maintain core workflows in `plugins/resourcebot/include/sequences.php` and authorised destinations
  in `plugins/resourcebot/include/access.php`. For plugin workflows, add or extend the owning
  plugin's `resourcebot_sequences` hook so guidance follows plugin availability and permissions.
  Keep semantic controls, localised instructions and offline tests in sync. Let the user choose
  records and perform every action. Check that the workflow works with ResourceBot disabled too.
  See [ResourceBot](plugins/resourcebot/README.md) for examples.
- Start new plugins at version **1.0** in their plugin YAML registration.
- When changing a plugin, follow its existing structure and hook conventions. Check behaviour both
  with the plugin enabled and disabled where relevant.
- Keep plugin-specific licence files in the plugin's `licenses/` directory, rather than core
  `documentation/licenses/`. Ensure build scripts and documentation use that location.
- Keep new PHP code compatible with PHP **8.1**, as required by this repository's supplied coding
  policy, and preserve operation on 8.2, 8.3, and 8.4. Note that this checkout's `composer.json` requires
  PHP `^8.2` for dependency installation. Do not silently raise the coding-policy minimum or lower
  Composer's requirement to resolve this discrepancy; distinguish source compatibility from the
  installed dependency/runtime requirements and flag conflicts relevant to the task.
- Upgrades must continue to work by replacing application files. Use `dbstruct/` and the established
  upgrade mechanisms for persistent schema/data changes. Cover existing installations as well as new
  installs; do not rely on manual SQL, reinstalling, or overwriting site-specific settings.
- Inspect `include/config.default.php` and nearby configuration handling before adding a setting.
  Supply safe defaults and preserve existing installations' behaviour unless explicitly changing it.
- Use autosaving checkboxes for configuration options that turn a feature on or off. Use a
  selector for named modes or when a group can also inherit its setting.
- Place each System Configuration option in the existing category for its function. When an
  option only applies in a particular state of another setting, declare that dependency with
  `config_with_parent($definition, 'parent_setting')`. Pass `false` as the third argument
  when the parent must be off. For nested options, link each one to its immediate parent.
  The shared renderer groups options beneath visible parents and hides them when inapplicable,
  preserving their saved values. Check the runtime behaviour in each mode before assigning a
  parent so options shared by multiple modes stay visible wherever they apply.

## PHP and file conventions

- Follow PSR-1 and PSR-12 with ResourceSpace's variations, enforced where applicable by
  `phpcs.xml.dist`. Use four spaces, never tabs for indentation.
- Store text as UTF-8 without a BOM and use LF line endings. Keep source text ASCII where practical;
  preserve required Unicode in translations and user content. Files interpreted as PHP must use
  `.php`; this does not rename JavaScript, CSS, or dependency files.
- Use `<?php` and `<?php echo ...; ?>`, never short opening tags or `<?= ... ?>`.
- Prefer lines of 80 characters or fewer; 120 is a soft limit. Split long expressions sensibly.
- Put function/method opening braces on the next line; put control-structure opening braces on the
  same line. Write `} elseif (...) {` and `} else {`; never `else if`.
- Do not add spaces between a function name and `(` or just inside call parentheses. Place one space
  after commas and none before them. Put optional parameters after required parameters.
- Document all new functions with PHPDoc, including parameter meaning/types, return values, and
  important side effects or failure behaviour. Update documentation when changing a contract.
- Follow established names in the relevant subsystem, commonly `snake_case` for PHP helpers and
  variables. Do not rename existing symbols solely for style.
- Return early for invalid input and simple exceptional cases. Return a meaningful result when
  appropriate and handle failure values explicitly.
- Never use PHP's `@` error-suppression operator. Check expected failure conditions and return
  values, and handle errors explicitly. Where warnings must be caught, use ResourceSpace's
  `use_error_exception` mechanism with `try`/`catch` and restore its previous value in `finally`.
  Log unexpected failures; do not silently discard them or copy legacy suppression patterns.
- Prefer `count`, `unset`, and `echo`; do not introduce `sizeof`, `delete`, `print`, `create_function`,
  or `eval`. See `phpcs.xml.dist` for the repository's prohibited/deprecated function checks.

## Security: check every request boundary

### Authentication and authorisation

- Use the existing bootstrap/authentication path. Protected pages must include
  `include/authenticate.php` as appropriate, including installations using anonymous access.
- Authentication is not authorisation. Apply `checkperm()` and the relevant resource, field,
  collection, download, and workflow access helpers on the server before reading or changing data.
  Inspect helper semantics and permission definitions instead of guessing permission strings.
- Enforce checks in direct page, AJAX, API, and bulk-operation paths. Hidden buttons and client-side
  checks do not enforce access. Validate each target in a bulk operation.
- Preserve external-share restrictions and restricted metadata visibility. Test an allowed user and
  a denied user, rather than testing only as an administrator.

### State changes and CSRF

- Use POST for state-changing web requests and call `enforcePostRequest($ajax)` before mutation,
  commonly `enforcePostRequest(getval('ajax', false))`.
- Render form tokens with `generateFormToken($form_id)`. Use `generateAjaxToken($form_id)` for the
  established AJAX pattern; it must be the last data entry with no trailing comma because it can
  return an empty string when CSRF protection is disabled.
- Verify valid requests work and GET/missing-token/invalid-token requests cannot mutate state.
  Follow the API's own authentication/request-validation contract for API endpoints.

### Validation and output encoding

- Validate type, range, length, and allowed values at the server boundary. Request getters alone do
  not establish that input is valid or that a user may act on it.
- Use `escape()` for HTML text and quoted attributes, including translated strings and errors.
  Use `encode_js_value()` when embedding PHP values in JavaScript; do not interpolate raw strings.
- Build rendered anchor URLs with `generateURL($url, $default_params, $overrides)` instead of manual
  query-string concatenation. It encodes parameters, not HTML: escape the result when rendering an
  HTML attribute. Validate/sanitise externally supplied URLs with the appropriate URL helper.
- For deliberately permitted rich HTML, use `strip_tags_and_attributes()` under the existing policy.
  Use DOMPurify where client-side HTML sanitisation is needed; prefer text insertion for plain text.
- Avoid shell calls where PHP can do the work. If needed, use established command helpers, validate
  inputs, and escape arguments individually. Never concatenate untrusted command fragments.
- Follow the ResourceSpace security guides and applicable OWASP guidance; review stored, reflected,
  and DOM output paths, not only the immediate response.

## Database access and consistency

All new SQL must use `ps_query()`, `ps_array()`, or `ps_value()` and prepared parameters. Write SQL
keywords in upper-case. Parameter arrays alternate type and value (`i`, `d`, `s`, `b`); do not escape
bound values or quote placeholders.

```php
$resources = ps_query(
    'SELECT ref, creation_date FROM resource WHERE file_extension = ?',
    ['s', 'jpg']
);
```

- For variable-length lists, use `ps_param_insert()` and `ps_param_fill()` and handle empty lists
  explicitly. Allowlist identifiers and sort directions; placeholders cannot bind SQL syntax.
- Do not introduce `sql_query()`, `sql_array()`, `sql_value()`, `getvalescaped()`, or SQL escaping as a
  replacement for binding. When touching genuine legacy SQL, prefer conversion to prepared calls.
  If a legacy query must remain, preserve its escaping and quoted-value requirements, including
  `escape_check_array_values()` for arrays; never copy that pattern into new code.
- Use domain helpers for writes so indexing, logging, permissions, hooks, and cache invalidation
  remain intact. Check query-cache behaviour when changing reads or writes.
- Before adding database queries, filesystem operations or network calls to a shared helper, trace
  its callers for loops, batch jobs and repeated permission checks. Short-circuit paths that already
  have enough information, including when an optional feature is disabled, and batch work where
  possible. For hot paths, verify how the operation count changes as inputs grow, with the feature
  enabled and disabled where applicable. Preserve result ordering and access.

## ResourceSpace data and user behaviour

- A resource combines its asset, previews, alternative files, and metadata. Do not assume assets
  live at predictable filenames; use the resource/file path helpers.
- Collections group independently existing resources and are not filesystem folders. A resource can
  belong to several collections. Private collection visibility does not itself make resources private;
  preserve the separate resource access checks.
- Metadata drives discovery and may also affect access. Preserve field-type behaviour, indexing,
  multilingual values, required fields, and field permissions when changing editing or searching.
- Fixed-list options are nodes. Check `$FIXED_LIST_FIELD_TYPES` in `include/definitions.php` and use
  `include/node_functions.php` helpers rather than treating all field values as free text or writing
  node/index tables directly. Preserve category-tree parent/child semantics.
- Check the relevant user guide for upload, editing, search, sharing, download, and workflow changes.
  Preserve search parameters and navigation state across links and modal/AJAX flows as appropriate.

## Files, uploads, and background processing

- Apply `resource_type_config_override()` for the effective resource type before automated resource
  creation, upload, replacement or metadata extraction. For an existing resource, use its current
  type. In workers that process multiple items or rules, restore the previous type configuration in
  `finally`. Test type-specific settings and their restoration after a failed item.
- Reuse `process_file_upload()` and `get_resource_path()` where appropriate; inspect their contracts.
  Validate extensions using the existing helpers and apply a narrow allowlist when practical.
- Use path/basename validators such as `is_valid_rs_path()`, `is_valid_upload_path()`, and
  `is_safe_basename()` as appropriate. Do not trust client filenames, MIME headers, or extensions alone.
- Prevent traversal, executable uploads, arbitrary overwrites, and access outside intended storage.
  Check upload failures and clean up temporary files through the established lifecycle.
- Preserve original assets and preview/alternative-file relationships. Use the existing job system
  for expensive work where that is the subsystem's established pattern.

## UI, CSS, JavaScript, and localisation

- Whenever you change CSS, including plugin stylesheets and PHP-generated CSS, increment
  `$css_reload_key` in `include/version.php` in the same change so browsers fetch the updated styles.
- Indent nested HTML by four spaces and put child elements on separate lines.
- Use existing rendering helpers, UI components, modal handling, and JavaScript libraries. Avoid
  adding a separate UI framework for a local change.
- Put new actions alongside existing actions for the same item or page. In a table with a
  Tools or Actions column, keep row actions and their inline controls in that column. Use
  data columns for the values and descriptions they present.
- Use existing CSS variables, e.g. `padding: var(--space-12);`, instead of duplicating available values.
  Name new CSS classes/IDs in kebab-case. Preserve existing selectors used by scripts/plugins.
- Put user-visible text in `$lang` entries, with English fallback entries in `languages/en.php` or
  the plugin's language files. Escape translated output for its rendering context.
- Developer-only scripts in `pages/tools/` may use English directly for help, progress messages,
  errors and other output. They do not require `$lang` entries or translations.
- When an existing string changes in a core or plugin `languages/en.php`, delete that key from
  every other language file for the same component. Leave those entries absent until
  `pages/tools/lang_translate_gpt.php` regenerates them from the revised English text.
- When a key is deleted from `en.php`, delete it from every other language file for the same
  component as part of the same change.
- Preserve accessible labels, keyboard operation, focus handling, and understandable error feedback.
  Verify changed UI in the actual full-page and modal contexts it supports.
- Design every UI change for mobile and desktop. Verify the affected flow at a narrow phone
  width and a desktop width, and check any breakpoint where the layout or navigation changes.
  Check for clipped content, unintended horizontal scrolling and controls that are hard to tap.
- For every visual UI change, check the affected component in both light and dark modes.
  Use semantic theme tokens for text, surfaces, borders and focus indicators. Check each
  foreground against the background it actually appears on, including a parent row or cell
  whose background changes while a nested control has focus.
- Check the affected default, hover, keyboard focus, selected, editing and error states in the
  browser. Include labels, help text, icons and focus indicators. Require at least 4.5:1 contrast
  for normal text and 3:1 for large text, meaningful icons and indicators against adjacent colours.
  For contrast regressions, add a browser assertion that exercises the failing state and checks
  the rendered colours. Use device appearance with dark-mode emulation when testing that setting.

## Development and verification

### Review the finished change against existing behaviour

Before handover, read the complete `svn diff`. Trace the changed behaviour from its normal entry
point to the core function that defines it. Check other affected callers, including plugin hooks,
APIs and background workers where relevant.

When two paths should agree, use the established path to determine the expected result. For
example, compare direct resource access with search results and report totals for the same user
and resources. Include an ordinary case, an exception that grants access and a case that must
remain denied. For paginated results, check both page contents and totals.

For a bug fix, run the focused regression against the original code where practical. Confirm it
fails for the reported reason and passes with the fix. If a check still fails, establish whether
it also fails on the original code under equivalent conditions before describing it as pre-existing.

### Run the relevant checks

For changes confined to developer-only scripts in `pages/tools/`, do not write automated tests
unless explicitly requested. Leave execution of data-changing tools to the developer unless
asked to run them. The usual testing requirements still apply to shared application code.

When shared behaviour changes, trace its callers and search core and plugin tests for the helper
name, affected page URLs, selectors and fixture setup. Read and run the existing tests that depend
on the changed behaviour, even when their names describe another feature. For example, an empty-table
change can affect a dashboard permissions assertion, and a change to the default message sender can
affect how a recipient-picker test creates its messages.

Run the Pest suites through Composer from the repository root. Browser tests use Pest's
Playwright plugin. Follow [tests/AGENTS.md](tests/AGENTS.md) for suite layout, fixtures and runner flags.

Confirm the dedicated development/test configuration and prerequisites first. The integration and
browser runners share `rs_test_db`, test storage and configuration. Run them sequentially and use
`--nosetup` only with a confirmed, provisioned test environment.

| Check | Command / guidance |
| --- | --- |
| PHP syntax | `php -l path/to/changed.php` for each changed PHP file |
| Focused unit tests | `composer test:unit -- --filter=GenerateURLTest` |
| Integration suite | `composer test:integration` |
| Browser suite | `composer test:browser`, or `composer test:browser -- --filter=LoginTest` |
| All three suites | `composer test:full` |
| Unit and integration | `composer dev:tests` |
| Performance benchmarks | `composer test:performance` |
| Static analysis | `composer dev:phpstan` or `vendor/bin/phpstan analyse -c phpstan.neon.dist` |
| PHP style | If PHPCS is installed: `phpcs --standard=phpcs.xml.dist path/to/changed.php` |

- Do not add tests for deprecated functions or features. Check `@deprecated` declarations and
  `include/config.deprecated.php` before extending coverage. Cover the supported replacement where one exists.
- Add meaningful Pest assertions for bug fixes and behaviour changes where practical. Choose the
  smallest suite that exercises the behaviour. Verify relevant failure and permission cases and
  restore modified fixtures, globals and configuration in teardown.
- For UI changes, exercise the relevant browser flow; cover full-page/AJAX/modal and permission
  variants when affected. Do not claim browser verification when only syntax checks were run.
- Use `phpstan.neon.dist` and `phpcs.xml.dist`; do not hide new problems by weakening checks, updating
  baselines indiscriminately, or adding blanket suppressions. Distinguish pre-existing failures.
- `package.json`'s `test` script is a placeholder, not a functioning test suite. Do not report it as
  validation. PHPCS is not declared in this checkout's Composer dependencies; report if unavailable.
- For documentation-only changes, review accuracy, Markdown, links, and whitespace; application tests
  are unnecessary unless executable behaviour changed.

### Dependencies and builds

- Use the existing Composer and pnpm manifests/lockfiles. Install only when needed: `composer install`
  and `pnpm install --frozen-lockfile`, subject to the configured environment and task scope.
- Inspect install scripts first: pnpm's `postinstall` rebuilds dependencies and bumps cache versions.
  `pnpm run build:dependencies` performs those operations explicitly. Review generated-file changes.
- Do not edit third-party library code. Package upgrades overwrite local edits. Use the library's
  supported configuration or change ResourceSpace's integration code. If a fix requires changing
  the library itself, report the limitation. Regenerate built assets from source using the
  documented build process. When updating dependencies, account for downstream patches in Composer.
- `composer build:release` mutates the working copy, updates SVN, and removes development files.
  It is a release operation, not a routine verification command; run only for an authorised release.

## Completion checklist

Before handing back work:

1. Review the diff for unrelated changes, secrets, debugging output, unsafe SQL/output, and accidental
   generated/runtime files. Preserve the user's existing changes.
   Resolve material findings from the diff review and state any remaining verification gap that
   affects confidence in the change.
2. Check compatibility, upgrade behaviour, hooks, permissions, configuration, and localisation for
   the paths affected by the task.
3. Run applicable checks; record exact commands, outcomes, and any unverified behaviour or blocker.
   Do not present unavailable or unrun checks as passing.
   For visual UI changes, report which appearance modes and interaction states were verified.
4. Summarise the resulting behaviour, why it changed, and material limitations. Document configuration
   or user-facing changes when needed. Do not commit, publish, or deploy unless requested.

## Reference documentation

Researched 2026-10-27. Online documentation can describe a later release; verify helper signatures,
commands, and supported features against this checkout. Keep these links as references rather than
copying version-specific commands uncritically.

- [AGENTS.md format and scope](https://agents.md/)
- [Developer documentation](https://www.resourcespace.com/knowledge-base/developers/)
- [Coding standards v2.1](https://www.resourcespace.com/knowledge-base/developers/coding_standards)
- [Software design principles](https://www.resourcespace.com/knowledge-base/developers/design_principals)
- [Project structure](https://www.resourcespace.com/knowledge-base/developers/project_structure)
- [Prepared statements](https://www.resourcespace.com/knowledge-base/developers/prepared_statements)
- [Access control](https://www.resourcespace.com/knowledge-base/developers/security/access_control)
- [CSRF](https://www.resourcespace.com/knowledge-base/developers/security/csrf)
- [Injection and output encoding](https://www.resourcespace.com/knowledge-base/developers/security/injection)
- [File management](https://www.resourcespace.com/knowledge-base/developers/security/file_management)
- [Fixed-list fields and nodes](https://www.resourcespace.com/knowledge-base/developers/fixed-list-fields)
- [Plugin development](https://www.resourcespace.com/knowledge-base/developers/modifications-and-writing-your-own-plugin)
- [Automated testing (check release applicability)](https://www.resourcespace.com/knowledge-base/developers/automated_testing)
- [Knowledge Base and user guides](https://www.resourcespace.com/knowledge-base/)
- [Resources and structure](https://www.resourcespace.com/knowledge-base/resources-and-structure)
- [Collections and visibility](https://www.resourcespace.com/knowledge-base/collections-public-and-themes)
- [Metadata](https://www.resourcespace.com/knowledge-base/metadata)
