# Microsoft SharePoint

The SharePoint plugin copies files between ResourceSpace and SharePoint Online on a schedule. An import rule brings files from a document library into ResourceSpace. A publishing rule supplies approved assets to a library, including a SharePoint Organisation Assets Library that appears in the native image picker. Each rule has one source of truth. Choose separate libraries for import and publication.

## Connect Microsoft 365

1. Ask a Microsoft 365 administrator to identify the SharePoint sites for the source and destination libraries. Separate sites allow the application to have read access at the source and write access at the destination.
2. In the Microsoft Entra admin centre, register a single-tenant application for ResourceSpace. Record its **Directory (tenant) ID** and **Application (client) ID**. The scheduling process authenticates as this application. It requires no redirect URI or interactive Microsoft user. [Register an application](https://learn.microsoft.com/en-us/entra/identity-platform/quickstart-register-app)
3. Under **API permissions**, add the **Microsoft Graph application** permission `Sites.Selected` and grant administrator consent. Assign the application a **read** role on each import site and a **write** role on each publication site. Consent and site assignments are separate steps. A site grant covers the site's libraries, so place sensitive libraries on other sites if necessary. See the [live setup guide](live-testing.md) for grant commands. [Microsoft Selected permissions](https://learn.microsoft.com/en-us/graph/permissions-selected-overview)
4. Under **Certificates & secrets**, create a client secret. Copy its **value** and record its expiry date. Microsoft only shows the value when you create the secret. [Microsoft client credentials flow](https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-client-creds-grant-flow)
5. Enable **Microsoft SharePoint** in ResourceSpace Plugins and open its setup page as a system administrator. Enter the tenant ID, client ID and client secret, choose an approved, unexpired ResourceSpace account by username, then save. Administrator accounts can run synchronisation with elevated ResourceSpace access. A dedicated account with limited permissions is recommended for production. The worker applies its group and user settings. An interactive IP restriction or unaccepted login terms prevents this account from running scheduled work. Give that user the minimum permissions required to create or replace imports and to view or download the selected published assets and fields. Use a publication collection visible to that account.
6. Use **Test connection** to verify the credentials. Setup shows the last credential test for the configured application. Then test access to the intended site and library. Enter the known SharePoint site URL or Graph site ID to browse. The plugin can operate without searching all sites in the organisation. The [live setup guide](live-testing.md) includes positive and negative permission checks. Perform these before enabling customer rules.

ResourceSpace stores the saved secret encrypted. The setup page shows its status and leaves the password field blank. Leave the field blank when saving to keep the current value. To rotate it, enter the new secret, save and test the connection before retiring the old value in Entra. To remove it, select **Clear the saved client secret** and save with the password field blank.

Existing deployments can keep using `RS_SHAREPOINT_CLIENT_SECRET`. A non-empty value takes precedence over the saved secret in the process that receives it. The setup page indicates when the web process is using the override. If using it, set the same value for the web process and the scheduler. Clearing the saved value leaves the override in effect until you remove it from those environments.

Microsoft documents site-specific grants and also lists broader application permissions in individual method references. In particular, the delta and upload-session method tables do not list `Sites.Selected`. Test the actual operations under the selected grants in the intended tenant. A successful token request alone confirms only the application's identity. When the application can browse the source but Graph rejects the drive delta request with HTTP 403, the import worker switches to a paged scan of the configured folder. It honours the subfolder setting and defers removal handling until an entire scan completes. This uses the existing site grant and usually costs more requests per cycle. Rebuild the rule to try delta again after a permission change. [Drive delta](https://learn.microsoft.com/en-us/graph/api/driveitem-delta?view=graph-rest-1.0) and [upload sessions](https://learn.microsoft.com/en-us/graph/api/driveitem-createuploadsession?view=graph-rest-1.0)

## Import from SharePoint

Create an import rule, give it a descriptive name and select the site, library and source folder. Choose whether to include subfolders. Select a destination resource type, initial workflow state, optional collection and interval. The rule creates resources directly in the selected workflow state. Give the service user permission to create resources in that state. Keep the rule disabled while reviewing the settings and previewing the location.

- **Default metadata** applies to new resources. Enter an object whose keys are ResourceSpace field references, for example `{"12":"Communications"}`. Replace the example reference with one from your installation. Default values fill fields without a value from a mapped column during initial import.
- **Column mapping** associates the internal name of a SharePoint library column with a ResourceSpace field reference, for example `{"PhotoCredit":18}`. Start with a single-line text column and a plain text ResourceSpace field. A SharePoint column can keep its original internal name after its display label changes.
- **Source updates** can replace the file and update mapped fields. Keep locally maintained descriptions, rights notes and other enrichment in unmapped fields. The plugin records a SharePoint rename in its mapping. To keep a ResourceSpace filename field in step with subsequent renames, map the library filename column (internal name `FileLeafRef`) to that field.
- **Source removals** retain the ResourceSpace resource by default. Alternatively select an archive workflow state. This policy also applies when a file moves out of scope. The service user must be able to perform the selected transition. Automatic permanent deletion is unavailable.

Automated imports can leave required metadata fields empty. The rule applies embedded metadata, defaults and mapped column values where available. An editor can add further metadata using the normal resource editing tools. Later file updates preserve the existing workflow state.

The first rule to reserve a given SharePoint drive and item ID owns the imported resource. Other rules covering that item skip it and report the overlap in activity. Moving the file between monitored folders on the same drive or disabling its original rule preserves ownership. Choose distinct source scopes and keep the owning rule if you want to preserve that relationship. Deleting the owning rule releases the mapping and a later import can create a new resource. A rename or move within the same library preserves identity. Moving between libraries can create a new drive/item identity. If the destination is covered by another rule it can produce a separate resource. The first run establishes a baseline. Later runs read SharePoint's changes and recheck membership of the configured folder. A large library may need several scheduler invocations.

## Publish to SharePoint

Create a publishing rule, select its source and choose a destination library and optional folder.

- **Collection** selects a named ResourceSpace collection. Smart collections and saved searches associated with a collection continue to work.
- **Filter** selects a named ResourceSpace filter. Use **Manage ResourceSpace filters** to define criteria using existing metadata options, such as a checkbox value for publication. The filter list shows the number of matching resources across workflow states, while publishing applies its own eligibility checks. Each cycle re-evaluates the filter against current metadata. Resources that cease to match follow the rule's removal setting. If a filter is deleted or unavailable, the worker records an activity error, skips that run and leaves the managed copies in place.
- **All eligible resources** considers resources visible to the synchronisation account across the library, subject to the same publication checks as the other sources.

Select the original file or an existing preview size. Column mappings use the same internal-name-to-field-reference format as imports, with the data flowing from ResourceSpace into writable SharePoint columns. To check the effect of a source before enabling it, save the rule disabled and use **Preview rule**.

Choose a source that includes only assets cleared for its intended audience. The service user must be able to search, share and download the selected file. Publication is limited to active, unrestricted, unexpired resources, including when synchronisation runs as an administrator. Watermark-only access, download limits, disabled external sharing or a requirement to accept download terms can exclude a file. An unattended worker cannot accept general or conditional download terms for a recipient. Mapped metadata must also be visible through ResourceSpace’s external-sharing field rules. A hidden mapped field makes the resource ineligible, and expiry fields are checked even if they are hidden from the service user. Leave removal enabled for assets that leave the source, expire, become restricted or move out of the approved state unless you explicitly intend to keep their copies. Test these policies using ordinary SharePoint user and ResourceSpace service accounts.

The integration tracks the SharePoint item for each published resource and updates that managed item. It avoids replacing unrelated files that already have the desired name. Changes to a published copy are never imported into the ResourceSpace original. If someone moves the managed file into another folder on the same drive, the worker can recognise its ID and recreate it in the configured destination. Moving or copying it to a different drive can assign a different ID. ResourceSpace cannot identify or retract that independent copy by filename. A failed transfer can briefly leave a small reservation file at the destination while the worker recovers. Keep editorial changes in ResourceSpace. A separate site or library makes ownership and access easier to audit.

### Make images available in the SharePoint image picker

A SharePoint administrator must designate the **destination document library** as an Organisation Assets Library of type `ImageDocumentLibrary`. Only a whole library can be registered. If the tenant already has organisation asset libraries, Microsoft requires them to be hosted on the same site. Registration enables the Microsoft 365 CDN and affects the tenant, so use a dedicated test tenant for the first trial. Microsoft requires **Everyone except external users** as visitors on the organisation assets site. Choose images whose rights permit that audience.

After publication, edit a modern SharePoint intranet page, add an **Image** web part and choose **Your organization** in the picker. Open the registered library and select an image. An ordinary destination library also accepts synchronisation but does not automatically appear under this picker entry. [Organisation Assets Library setup](https://learn.microsoft.com/en-us/sharepoint/organization-assets-library)

## Synchronisation activity

Check the rule status, last attempt, last success, next run, mapped asset count and recent activity on the setup page. Use **Preview rule** on a saved enabled or disabled rule to inspect up to 20 candidate actions under the service user’s permissions. The preview does not transfer files or advance a checkpoint. File comparisons and final eligibility checks happen during synchronisation. Browser preview requires the ResourceSpace PHP CLI path to be configured. Enable the rule after checking the source and destination. A manual run queues work for the scheduler. The scheduled task makes bounded progress and locks each rule while processing it. Concurrent invocations cannot execute the same rule together.

The normal ResourceSpace scheduled task, `php batch/cron.php`, invokes the SharePoint plugin. The legacy entry point `pages/tools/cron_copy_hitcount.php` reaches the same task. The offline job runner at `pages/tools/offline_jobs.php` processes the ResourceSpace jobs queue, which is separate from SharePoint rule scheduling. The normal ResourceSpace cron schedule is sufficient.

For an immediate run, select **Queue synchronisation** on an enabled rule, then run this command once from the ResourceSpace installation using the normal scheduler's OS account and PHP environment.

```sh
php plugins/sharepoint/batch/sync.php
```

The worker processes due rules in batches. Check **Synchronisation activity** for the outcome, or run the command again if the rule shows **Continuing**.

To preview from the CLI, run `php plugins/sharepoint/batch/sync.php --preview=12`, substituting the rule reference. Preview output is JSON and may include private file names.

The interval determines when a rule is eligible. Actual throughput also depends on scheduler frequency, library size, preview generation and Microsoft throttling. Each invocation starts up to four due batches and checks its elapsed time between batches. Publishing checks rights and remote file revisions across the source and existing mappings on every cycle. For large collections, measure the duration of a complete cycle before relying on scheduled withdrawals. The activity view displays the newest 100 entries and workers routinely remove events older than 30 days. Correct the underlying issue and request another run to retry. Rebuild the synchronisation state to reconcile the rule from a new baseline while preserving its mappings.

Disabling a rule or the plugin pauses withdrawals. Re-enabling resumes with the existing mappings and checkpoints. A rule resumes at its next due time or when an administrator requests a run. If the service account or app grant becomes unusable, restore access or remove the managed copies directly in SharePoint. Deleting a rule removes its tracking information and leaves assets in both systems. Preserve the rule while you still need ResourceSpace to manage those copies.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| Entra rejects credentials | Check that both IDs belong to the same tenant, the secret **value** is current, and both PHP processes can read it. |
| Site opens in a browser but the connection returns 403 | The browser acts as the signed-in user. Check Microsoft Graph **application** consent, the explicit site grant and its role. Test with the plugin's own app. |
| Location or file is unavailable | Browse the existing site and library again. Check folder moves, changed access and item identity, especially across drives. |
| Changes appear slowly | Check the scheduler, rule status, next run, throttling and individual item errors. The first enumeration may cover the whole drive. |
| A mapped field fails | Confirm the internal column name, ResourceSpace field reference and type, write permissions and whether the column is writable. Start with a text field. |
| Microsoft throttles or rejects a transfer | Leave the rule enabled to observe retries. Check that the server can reach Entra, Microsoft Graph and the SharePoint Online file-transfer hosts over HTTPS. [Graph throttling](https://learn.microsoft.com/en-us/graph/throttling) |
| Picker entry missing | Verify the library registration, CDN configuration, site visitors and the viewer's SharePoint permissions. Test in a modern page's Image web part. |
| The site grant permits browsing but delta returns 403 | Check activity for the switch to folder enumeration. Validate import, change and removal with that grant. If browsing itself fails, correct the site grant or location. |
| A drive delta token expires | The plugin builds a fresh baseline and reuses its file mappings. Check recent activity before starting another rebuild. |

## Limits and rights management

The default maximum file size is 8 GiB in either direction. Set `RS_SHAREPOINT_MAX_FILE_BYTES` in the worker environment to adjust it. After raising the limit, rebuild an import rule to reconsider files previously skipped. Publication streams sequential fragments. Import streams to a private temporary file and checks free space before downloading. Allow space in both the temporary filesystem and ResourceSpace storage, including room for previews and any intermediate files. The 256 MiB batch budget is checked after each file, so a larger file can complete before the worker pauses. A worker restart retries the file from the beginning. Test the chosen maximum with the actual network, PHP CLI, storage and preview-processing limits before enabling a large production rule.

The import reader accepts simple scalar column values and lists of scalars, skips absent columns and reports unsupported complex values. For publication, select writable text-compatible SharePoint columns. Test any other column types against the target library. A rule retains the identity of its site, library, folder and direction. Use a new rule to select another location. The plugin prohibits opposite-direction rules on the same library, including rules for different subfolders. Keep libraries distinct across integrations and external automations, since copying files across libraries can create new identities and can recreate a synchronisation loop.

The plugin targets SharePoint Online in Microsoft's public cloud. OneDrive, on-premise SharePoint, permission replication, real-time search and two-way editing are outside its scope. Files have separate permissions and lifecycles in each system. SharePoint can impose additional policies such as sensitivity labels, retention or required library columns. Microsoft's app-only upload API cannot replace a file protected by certain sensitivity labels. Validate your libraries and data types before production use.

Publication creates another copy. A change to ResourceSpace rights takes effect on the next successful synchronisation. Removing the managed file cannot guarantee revocation of files already downloaded, cached, copied or embedded elsewhere in Microsoft 365. Involve the asset owner when deciding which resources to publish and which user groups should see the library.
