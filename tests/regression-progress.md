# Regression automation progress

[regression-coverage.csv](regression-coverage.csv) records all 1,028 catalogue rows. A single test can provide evidence for several rows. The `test_path` and `test_name` columns identify the assertions to revisit. A blank path means no test evidence has been entered for that row. `untested` includes rows that still need a source audit.

| Status | Meaning |
| --- | --- |
| `existing` | An existing test appears to cover the stated outcome. Check the execution column before relying on it. |
| `new` | New assertions cover the stated outcome and have passed in this workspace. |
| `partial` | The cited assertions cover only some of the requested outcome or still need a successful run. |
| `blocked` | The requested run depends on a platform, service, executable or fixture still to be supplied. |
| `manual` | Visual judgement, a native desktop feature or an external action still needs a manual check. |
| `retired` | The catalogue requirement was withdrawn and is excluded from actionable totals. |
| `context` | Heading, setup text or cross-reference. |

Of **789 actionable rows**, **756 (95.8%)** have passing automated evidence. **609 (77.2%)** are fully verified and 147 are partial. 29 are blocked and 4 require manual checks.

## Coverage by area

| Catalogue sections | Evidence and remaining checks |
| --- | --- |
| 1–3 Setup, upload and download | Chromium verifies both upload modes, collection routing, alternative files, Upload Here, file picking and drag-and-drop. Pest integration verifies signed download options, original and preview bytes, and ZIP and TAR archive contents. Image upload tests verify aspect ratio and colour for JPEG, GIF, PNG, TIFF, SVG and EPS. PDF, plain text, DOCX, PPTX and ODT upload cases verify nonblank previews and original bytes. Office conversion used Unoserver. The deprecated Unoconv path and some media formats and platform installs remain open. |
| 4–6 Editing, search and collections | New bulk-edit integration cases isolate text modes and fixed-list log effects. Display-condition tests cover OR, AND and hidden dependencies. Browser cases exercise editing, file replacement, deletion and restoration, collection membership and share revocation. Search state, ordering, field widgets and collection actions have further variants. |
| 7–10 Administration, system, user menu and sharing | Pest covers managed requests, account scopes, tabs, jobs, saved searches, sharing and a password lifecycle. Tests also run all 23 provisioned report definitions and verify that paginating one management table preserves the others. Chromium verifies the shared upload terms gate, file upload and acceptance log entry. Specialist report data and several permission variants remain partial. |
| 11–16 Plugins, Dash, Login, commenting, video and staticsync | Chromium verifies the saved-search Dashboard tile lifecycle, Brand Guidelines editing and reordering, and login and account flows. Pest integration covers CSV import, Action Dates, licence and consent records, Resource Usage, RSS, annotation controls and staticsync. Plugin tests also verify downloaded bookend and splice output, reject invalid TMS identifiers before connecting to ODBC and exercise face processing against a local service fixture. |
| 17–21 SMTP, API, offline jobs, scripts and config | Pest checks signed API calls, multipart uploads, message access with remote authentication disabled, and delivery of queued archive and CSV output. Account and share email tests check message content. A local SMTP receiver negotiates STARTTLS, authenticates the sender and receives the generated password-reset link for the intended account. Worker tests check live progress and preview creation above the configured size limit. Delivery through an installation’s mail provider requires that provider. |
| 22–32 Responsive UI, browsers, help, notifications, media and IIIF | Chromium verifies the responsive shell and collection bar. Firefox passes edit, upload and search-panel smoke cases. HTTP integration checks the PWA manifest and both IIIF presentation versions. The map tracks native platforms, external dependencies and remaining browser interactions. |

The checkout's standalone Playwright workflow runs the example spec against the Playwright website. ResourceSpace's application browser tests run through Pest. Version claims in the catalogue are test targets to confirm against current application support and the separate development dependency requirements.

### Counts by section

| Section | Verified | Existing, run pending | Partial | Untested | Blocked or manual |
| --- | ---: | ---: | ---: | ---: | ---: |
| 1 | 2 | 0 | 1 | 0 | 5 |
| 2 | 42 | 0 | 1 | 0 | 1 |
| 3 | 14 | 0 | 2 | 0 | 0 |
| 4 | 77 | 0 | 8 | 0 | 0 |
| 5 | 64 | 0 | 4 | 0 | 0 |
| 6 | 29 | 0 | 8 | 0 | 0 |
| 7 | 32 | 0 | 17 | 0 | 0 |
| 8 | 78 | 0 | 35 | 0 | 1 |
| 9 | 35 | 0 | 3 | 0 | 0 |
| 10 | 20 | 0 | 2 | 0 | 1 |
| 11 | 121 | 0 | 46 | 0 | 20 |
| 12 | 8 | 0 | 1 | 0 | 1 |
| 13 | 14 | 0 | 2 | 0 | 0 |
| 14 | 4 | 0 | 2 | 0 | 0 |
| 15 | 5 | 0 | 0 | 0 | 0 |
| 16 | 8 | 0 | 1 | 0 | 0 |
| 17 | 1 | 0 | 0 | 0 | 0 |
| 18 | 3 | 0 | 1 | 0 | 0 |
| 19 | 15 | 0 | 2 | 0 | 0 |
| 20 | 3 | 0 | 0 | 0 | 0 |
| 21 | 6 | 0 | 1 | 0 | 1 |
| 22 | 7 | 0 | 1 | 0 | 0 |
| 23 | 1 | 0 | 0 | 0 | 3 |
| 24 | 1 | 0 | 1 | 0 | 0 |
| 25 | 6 | 0 | 0 | 0 | 0 |
| 26 | 1 | 0 | 0 | 0 | 0 |
| 27 | 1 | 0 | 1 | 0 | 0 |
| 28 | 2 | 0 | 0 | 0 | 0 |
| 29 | 2 | 0 | 3 | 0 | 0 |
| 30 | 5 | 0 | 1 | 0 | 0 |
| 31 | 1 | 0 | 0 | 0 | 0 |
| 32 | 1 | 0 | 3 | 0 | 0 |

Headings, setup rows and the two retired legacy facial recognition checks (1028 and 1030) are excluded from these totals. The Faces plugin retains its annotation and worker checks.

### Evidence by test layer

| Layer | Rows with cited evidence | Verified existing | Verified new | Partially verified |
| --- | ---: | ---: | ---: | ---: |
| browser | 258 | 51 | 193 | 14 |
| environment matrix | 2 | 0 | 1 | 1 |
| integration | 494 | 0 | 364 | 130 |
| manual | 0 | 0 | 0 | 0 |
| unit | 2 | 0 | 0 | 2 |

The coverage percentage counts actionable items with passing full or partial evidence.

## Outstanding release checks

A partial result leaves part of a workflow unverified. A successful suite run
does not close that gap. Use the outstanding behaviour to decide how to finish it.

| Where to finish the check | Examples |
| --- | --- |
| Local Pest suite | Use the individual gaps to identify remaining paths. The Edit form now exercises all 14 metadata field types through HTTP. Managed requests, featured-collection image order and report date boundaries also have passing integration checks. |
| Local test fixture or service | The SMTP receiver uses a disposable certificate and listens only on loopback. Controlled responses also exercise provider request construction and the application’s handling of returned data. Live provider availability and inference quality require their respective services. |
| Additional environment | Windows installation, native Safari, supported PHP/database version combinations, upgrade from an earlier release, live SAML/TMS and inference using supported plugin models need their respective environments. These can be automated on suitable runners. |
| Human or desktop check | Judge flicker or print appearance where no objective acceptance criterion exists. Native print dialogs and installed PWA context menus need the appropriate desktop. Local tests can still verify printable report content, shortcut URLs and their destinations. |
| Confirm the current requirement | The two per-layout title-trimming settings (287–288), dragging a tile onto a trash target (887), and the welcome-info switch (893) describe controls absent from this revision. Confirm the intended replacement before counting these as verified or retiring them. |

The default full run uses Chromium. A separate Firefox smoke run previously
passed search, edit and upload cases. Native Safari, Edge and Opera remain
separate browser requirements. Linux WebKit can exercise its rendering engine
when the matching browser and system libraries are installed.

## Next coverage passes

| Next checks | Approach |
| --- | --- |
| Download delivery and access (80–98, 451, 601–631) | Reuse the verified byte and archive fixtures. Extend the permitted size and share settings through the existing download routes. The external upload terms gate, uploaded collection member and acceptance log have passing browser coverage. |
| Fields, editing and collection actions (105–211, 270–288, 318–345) | Verify permissions, persistence and logs in Pest integration. Use the row-specific gaps to select additional field, permission and layout variants. The collection tests already verify resource drag-and-drop, selection downloads and contact sheet generation. |
| Administration, reports and jobs (348–403, 488–547, 959–979) | Assert exact visible rows and persisted results with isolated fixtures. Add the remaining report periods, list filtering, CSV and job cleanup using the existing HTTP and CLI helpers. |
| Plugins (634–879) | Use fixture inputs for offline conversion and import, and verify application results at the service boundary. The authenticated SMTP transport is covered locally. Live identity providers and third-party model results still require the corresponding services. |
| Installations, browsers and visual checks (6–16, 997–1012, 1033–1034) | Keep checks that can run locally in the main suite. Record exact version, OS and native browser requirements for scenarios outside the Linux environment. |

## Runtime budget and commands

The target is **under one hour wall clock** for the full local regression run, including setup and cleanup. A clean 6 December run of the earlier suite took **44m 33s**, including **30m 48s** in Chromium. Before the browser consolidations, the full suite took 48m 19s. The 24 November run took 29 minutes 17 seconds and exercised a smaller suite. Aim for 20 minutes or less by reducing repeated browser setup and keeping configuration combinations in integration tests where the user-facing browser interaction already has coverage.

```sh
time composer test:full
composer test:unit
composer test:integration
composer test:browser -- --filter='AccountWorkflowsTest|ResourceWorkflowsTest|CollectionWorkflowsTest|SearchNavigationTest|MessagePopupTest'
composer test:browser -- --browser firefox --filter='search filter panel|an edit to an existing resource|uploaded resources can be added to an existing collection'
COMPOSER_PROCESS_TIMEOUT=0 composer dev:phpstan -- --no-progress --error-format=table
```

The Composer runners give each Pest test or dataset 180 seconds, including setup, retries and teardown.
If the deadline expires the runner prints the test name and stops the suite with exit code 124.
On Unix the runner uses PHP's POSIX extension to isolate Pest and its child processes.
It sends the group SIGTERM and allows half a second before forcing remaining processes to exit.
On Windows it uses `taskkill /T /F` to stop the process tree.
Set `RS_TEST_TIMEOUT` to a positive number of seconds to change this limit, for example
`RS_TEST_TIMEOUT=300 composer test:browser`. Browser operations have a separate default timeout of 20 seconds.

The normal commands provision and clean up the dedicated test database. For a verified, already-provisioned test environment, use `composer test:browser -- --nosetup --noteardown` and run integration separately.

```sh
RS_TEST_MODE=1 php tests/Support/run-pest.php --testsuite=Integration
```

Run only one suite that writes to the shared test database at a time. Track clean Windows installs, native Safari and live-service scenarios separately from the Linux runtime target.

### Browser workflow timings

The previous and revised workflows ran consecutively on the same machine, each with one Chromium test worker, fresh test provisioning and the same disk-backed temporary storage. All 17 previous cases and all 11 revised cases passed. Pest reported 299.45 seconds before and 172.66 seconds after, a 42.3% reduction. The table sums the case times within each workflow.

| Workflow | Before | After | Coverage retained |
| --- | ---: | ---: | --- |
| Alternative files | 163.2s (10 cases) | 103.6s (8 cases) | One real Uppy transfer checks generated previews. The other cases seed the alternatives they need, then exercise the preview, deletion or download action in Chromium. PDF and MP3 responses and both download viewports retain byte checks. |
| Upload Here in a viewed collection | 79.0s (4 cases) | 43.6s (2 cases) | Each upload mode opens the ordinary button while a different collection is current. The Actions menu and empty featured-collection tile then complete one real transfer each and verify the saved membership. |
| Brand Guidelines resource layouts | 55.4s (3 cases) | 24.3s (1 case) | One session creates a captioned resource, moves it, changes between all three layouts, checks each loaded image and its grouping, edits the caption and deletes the item. |
| **Total** | **297.7s (17 cases)** | **171.5s (11 cases)** | |

### Office document previews

The document upload cases use Ghostscript and ImageMagick for PDF rendering. The DOCX, PPTX and ODT cases also use LibreOffice and a local Unoserver. With the default loopback ports 2002 and 2003 free, start a dedicated instance in a separate terminal and leave it running during the test.

```sh
unoserver --interface 127.0.0.1 --uno-interface 127.0.0.1
```

The test uses the configured `$unoconv_path`. To select another client installation on Unix, run the following against a provisioned test environment. Stop the dedicated server with Ctrl+C after the run.

```sh
RS_TEST_UNOSERVER_BIN="$(dirname "$(command -v unoconvert)")" RS_TEST_MODE=1 \
    php -d auto_prepend_file=tests/Support/bootstrap-resourcespace-test-env.php \
    vendor/bin/pest --testsuite=Integration --filter='creates document previews'
```

### Video scene detection

For the Video Scenes worker case, set `RS_VIDEO_SCENES_PYTHON` to a Python interpreter with the plugin's scene detector and model weights installed. The test uses the bundled synthetic video, checks its three scene boundaries and thumbnails, and verifies that a failed replacement job preserves the published results.

## Legacy runner retirement

The 177 former regression cases have verified Pest replacements. Revision r30152 removed the numbered files and the former runner. `composer dev:tests` runs Pest unit and integration tests. `composer test:performance` runs the standalone benchmarks, or set `RS_BENCHMARK=500` to run one of them. The working copy also contains a separate, unversioned output-escaping scanner test that runs directly with PHP.

## Verification record

- The r30310 changes affected 149 named Pest cases across the unit (1), integration (92) and Chromium (56) suites. The 6 December runs provide passing results for 92 of those cases. Focused 7 December runs provide passing results for the remaining 57, including the working-copy fixes after r30310. Dataset variants count once per named case.
- To repeat the workflow checks, run `composer test:integration -- --filter=WorkflowBatchActionTest`. For the separate message avatar regression, run `composer test:browser -- --filter=MessagePopupTest`. Both passed locally. The central VM reported the avatar failure on trunk.

- On 7 December, focused reruns verified additional integration and Chromium cases for the outstanding changes. The CSV credits catalogue outcomes asserted by passing cases. The 6 December run of the intermediate suite passed 567 unit tests and 738 integration tests, with the read-only database case skipped. Its Chromium run reported an Upload Here failure. The earlier 44m 33s result predates these additions.

- After consolidating the three browser workflows on 6 December, a freshly provisioned `composer test:full` completed in 44m 33s. Unit passed 564 cases, integration passed 731, and Chromium passed 144 with 2,618 assertions. The separate read-only database account remained the one prerequisite skip. An earlier focused run exposed a race between the file transfer and server-side processing. The shared upload helper now waits up to 60 seconds for the existing completion or failure signal and restores the previous timeout after the assertion. Both collection upload modes passed a focused rerun with 84 assertions.
- On 6 December a freshly provisioned `composer test:full` finished in 48 minutes 19 seconds with exit status 0. Unit passed 564 cases (808 assertions), integration passed 731 (10,178 assertions), and Chromium passed all 150 (2,783 assertions). Integration skipped the dedicated read-only database account case because the installation has no such account configured. The Office converter and Video Scenes detector were available during the run.
- The first pass found two CSV wizard failures when the remote browser tried to read the runner's file path. Both wizard datasets now use the shared file-input helper and verify the saved records. The responsive plugin test checks two named search results and verifies three-, two- and one-column layouts in a single session. The focused Chromium rerun passed all three cases with 51 assertions before the clean full run.

- The 6 December release run verified open and restricted external shares for both individual resources and collections. A signed-out session opened the generated URL, checked original download access and lost access on expiry. Managed requests reached the configured administrator's inbox and Actions page. Reviewer lists changed when a resource moved between workflow states.
- Real image uploads below, at and above the configured preview threshold exposed a boundary error. The upload and preview generator now agree on the fractional size limit. The job details checks cover the downloadable log from a requested job and the absence of a downloadable log from an automatic job.
- Chromium now checks the Web Uploader log after the no-collection upload and checks the administration breadcrumbs while following a collection share and changing a configuration option. The PDF extraction assertion runs in Pest integration against the uploaded fixture and the configured metadata field.

- On 6 December, focused integration runs followed each Contributions link, completed a password change through logout and fresh sign-in, approved an account from the Actions page, and checked that the same account request produced both an inbox notification and an email in the local outbox. StaticSync archived missing files, preserved the featured collection hierarchy and ingested linked files. The reindex command restored search results in two separate fields and reported every configured field. The legacy cron entry point completed all 17 jobs after a fix for an absent query cache directory. It was run separately against a provisioned test database because cron performs scheduled maintenance.
- Chromium exercised individual and bulk inbox read, unread and delete actions, including clicks on the icons. Before the fix, clicking the Mark read icon deleted the selected message. Chromium also sent a new message and a reply. Plugin integration tests verified provider iframe URLs, CLIP result filtering, face detection records and downloadable Whisper TXT, SRT and VTT bytes. CLIP, Faces and Whisper used local service or recogniser fixtures. Tesseract ran locally with real image inputs. The full unit suite passed 564 tests with 808 assertions.
- The focused Chromium run of `MessageSelectionTest` passed 2 cases with 52 assertions. The subsequent `MessagePopupTest|SubtitlePlaybackTest` run passed 3 cases with 48 assertions, including a timed caption and three sender-icon variants. Integration checks also verified a saved test key in the GPT configuration form and linked presentation filenames containing a space or an apostrophe. The final media integration run passed all 12 image, document and linked-presentation cases with 141 assertions in 101 seconds.

- On 4 December the unit suite passed 560 cases with 782 assertions. Focused MySQL 9.6 runs verified the analytics filters, all 23 provisioned report definitions, email capture and both video trimming outputs. Chromium verified the conditional fields in Simple and Advanced Search, both map editing paths, bulk editing, the shared upload terms gate and the collection contact sheet. The standalone consent suite passed 85 assertions after the PDF changes. The final focused media runs verified embedded slideshow controls and resizing, splice ordering, conversion cancellation and selection of a timed Whisper caption. Whisper used a recorded recogniser response. These figures come from separate runs.

- On 30 November the full unit suite passed 530 cases with 729 assertions. The combined integration run reported 48 passing cases and exited before printing a summary. A focused rerun of Workflow, Tesseract, Transform and Whisper passed all 15 cases with 214 assertions, including five Workflow cases already reported. Together these runs verified 58 distinct integration cases. The three focused Chromium cases for the CSV wizard and inbox passed with 57 assertions. All 29 changed PHP files passed syntax checks.
- The serial `composer test:full` run on 24 November passed 490 unit cases with 657 assertions, 523 integration cases with 5,033 assertions, and 74 Chromium cases. Integration skipped the read-only account and Ghostscript PDF checks. The command exited 1 after a standalone Upload Here case timed out at the Country autocomplete. Both upload-mode cases passed the identical assertions through the shared helper. The standalone case has been removed and row 62 now cites the retained cases. Chromium took 1,402.96 seconds.
- On a fresh environment after removing the duplicate, `composer test:browser -- --filter=UploadHereTest` passed all seven retained cases with 216 assertions in 170.76 seconds and cleaned up its test environment.
- PHPStan reported no errors when run after the full suite. All changed PHP files passed `php -l`.
- The 24 November full attempt passed 490 unit and 515 integration cases, with two prerequisite skips. Chromium was interrupted after five existing cases failed. All five passed in the subsequent focused browser run. The PHPStan process that ran alongside the first browser attempt reached Composer's 300-second limit.
- The subsequent focused runs verified the search disk usage count, archive selection and reset, external sharing controls, slideshow ordering and visibility, format conversion, and query-cache settings. Chromium verified both bulk-edit entry points, the existing-values expansion, warning dismissal and the addition of exactly the selected resources to the current collection. The profile test verified that deleting a user removes their avatar file and leaves the comment visible.
- A focused run of the collection membership, metadata persistence and share lifecycle files passed 47 cases with 377 assertions in 32.87 seconds. It adds verification for metadata pills and their search links across all five fixed-list types, per-field editing permissions, the collection log action, the empty-collection share setting and the signed-in resource share link.
- The initial clean full run passed 490 unit cases and reached the 300-second Composer timeout during integration. The integration runner now uses the same timeout configuration as the browser runner.
- The clean retry passed 490 unit cases with 657 assertions in 7.84 seconds and 402 integration cases with 3,328 assertions in 164.46 seconds. The two skips required a read-only database account and Ghostscript PDF access.
- The complete timed command finished in 28 minutes 13 seconds. Chromium ran 67 cases in 25 minutes 6 seconds, with 48 passing and 19 failing. Login, logout, account flows, alternative files and Messages passed. The failed cases included upload synchronisation, Dashboard and resource-type selectors, and Brand Guidelines navigation. The suite needs a successful rerun before the runtime target is verified for a passing build.
- The API consent and multipart cases passed with 184 assertions in 14.02 seconds. The broader focused API, offline worker, consent and news rerun passed 12 cases with 309 assertions.
- A later fresh integration run passed 452 cases with 3,870 assertions in 216.56 seconds, with the same two prerequisite skips. This run included the new media format, archive, signed download, CSV import, licence, Action Dates and metadata script tests.
- The standalone unit rerun passed 490 cases with 657 assertions in 17.36 seconds. PHPStan reported no errors after the integration corrections. `RS_BENCHMARK=500 composer test:performance` completed the standalone field search benchmark in 20.98 seconds.
- The focused Chromium run passed the new 360px dark-mode and collection-bar scenario plus both required-field checks. Several upload checks raced the server because the installed Playwright wrapper did not execute its `waitForFunction()` call. The revised tests use Pest's retrying page assertions.
- The next upload rerun passed all ten edit-first cases, all eight Upload Here cases and real file-picker and drop events. A later Chromium run passed both login cases, both locked-field cases, the PDF and MP3 preview links, the Dashboard tile lifecycle and Advanced Search switching. The latest focused Brand Guidelines reorder case passed including verification after reopening the page.
- The focused integration run for bulk editing, package delivery, resource permissions, Resource Usage and RSS passed 32 cases with 334 assertions. The focused run for IIIF, the requested preview job and site navigation passed nine cases with 137 assertions. A full attempt made before the final two integration corrections passed 477 integration cases, skipped two and failed two. That attempt stopped before Chromium.
- On PHP 8.5.4, a clean `composer test:full` exited successfully in 26 minutes 58 seconds. Unit passed 490 cases with 657 assertions in 5.50 seconds. Integration passed 482 cases with 4,287 assertions in 263.80 seconds, with the two prerequisite skips. Chromium passed 72 cases with 1,478 assertions in 1,331.57 seconds. The separate catalogue additions made after discovery are verified in focused runs.
- Firefox passed four cases with 30 assertions in 103.39 seconds, then passed a metadata phrase search with 21 assertions in 22.31 seconds. Linux WebKit could not start because the host lacks `libmanette-0.2.so.0`. Native Safari and Windows installation remain outside the local run.
- The subsequent Chromium date-controls case passed with 18 assertions in 21.64 seconds. It verifies autosave of individual date and time values, protects the stored date from invalid input, and uses the native browser date input when configured.
