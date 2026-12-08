# Opt-in SharePoint Online acceptance test

Run this procedure manually, with a dedicated Microsoft 365 tenant and a disposable ResourceSpace installation. It creates real files and site-level application grants. Ordinary Pest tests use mocked Microsoft Graph responses and require no Microsoft account or credentials. Use non-sensitive test photographs and a separate account for the ordinary SharePoint page author.

## Prepare the tenant and site grants

1. Use a dedicated Microsoft 365 Business Basic tenant with SharePoint Online enabled, or provision an E5 developer sandbox from the Microsoft 365 Developer Program dashboard if your organisation qualifies. Create a licensed test page author and a separate administrator. Confirm that both can open SharePoint. [Business Basic](https://www.microsoft.com/en-us/microsoft-365/business/microsoft-365-business-basic) and [Developer Program eligibility](https://learn.microsoft.com/en-us/office/developer-program/microsoft-365-developer-program-faq)
2. In **SharePoint admin centre → Active sites → Create**, create separate modern sites called **RS Intake** and **RS Brand**. Add the page author to the brand site with permission to edit a page. Create an **Incoming** document library on the intake site with a **Ready** folder and a **PhotoCredit** single-line text column. Create an **Approved images** document library and **PhotoCredit** column on the brand site. Keep a third site outside the application's grants as a negative control. [Creating a SharePoint site](https://learn.microsoft.com/en-us/sharepoint/create-site-collection)
3. Register the single-tenant Entra application as described in the [plugin setup guide](sharepoint.md). Grant Microsoft Graph `Sites.Selected` application consent. Record the tenant and application IDs. Create a disposable client secret and record its expiry date. Use TLS for any remote administration.
4. Use a **separate administrative identity** with the SharePoint Administrator role or higher and membership of each target site. Install the Microsoft Graph PowerShell authentication module if needed and use delegated `Sites.FullControl.All` in that administrative session solely to provision the assignments. The ResourceSpace application uses `Sites.Selected`. [Grant site permissions](https://learn.microsoft.com/en-us/graph/api/site-post-permissions?view=graph-rest-1.0)
5. In a Graph PowerShell session, replace the sample hostname, paths and IDs below. Use the app registration's application ID, which is distinct from its object ID. Keep track of both site IDs and the **grant IDs returned by the POSTs** to support later revocation. If a matching grant already exists, review it before making another. [Get a site by path](https://learn.microsoft.com/en-us/graph/api/site-getbypath?view=graph-rest-1.0)

```powershell
Connect-MgGraph -TenantId '<tenant-id>' -Scopes 'Sites.FullControl.All' -ContextScope Process
$base = 'https://graph.microsoft.com/v1.0'
$spHost = 'contoso.sharepoint.com'
$appId = '<application-client-id>'
$intake = Invoke-MgGraphRequest -Method GET -Uri "$base/sites/${spHost}:/sites/RSIntake"
$brand = Invoke-MgGraphRequest -Method GET -Uri "$base/sites/${spHost}:/sites/RSBrand"
$targets = @(
    @{ Site = $intake.id; Role = 'read' },
    @{ Site = $brand.id; Role = 'write' }
)
foreach ($target in $targets) {
    $grant = @{
        roles = @($target.Role)
        grantedToIdentities = @(@{
            application = @{ id = $appId; displayName = 'ResourceSpace SharePoint test' }
        })
    } | ConvertTo-Json -Depth 5
    Invoke-MgGraphRequest -Method POST -Uri "$base/sites/$($target.Site)/permissions" -Body $grant -ContentType 'application/json'
}
Disconnect-MgGraph
```

## Verify the connection and its boundaries

Enable the plugin on the test installation. Enter the tenant ID, client ID and client secret, choose the service user by username, then save. Select an administrator briefly to confirm that the setup advisory appears, then choose the limited test account before enabling the rules. Reopen setup and check that the password field is blank and the status shows a saved secret. Confirm a blank save preserves the connection, and test replacing the secret before retiring the original in Entra. Prepare a ResourceSpace collection visible to this user, a writable destination collection for imports and a plain text ResourceSpace field for PhotoCredit. Give the account only the upload, workflow, metadata, collection and download access required by the test rules. Ensure there is at least one file the service user cannot download.

Use the plugin connection and location controls as a ResourceSpace administrator. Confirm that the two granted sites resolve and their libraries and folders are visible. Check a known URL on the ungranted third site and expect access to fail. A correctly authenticated client can still receive a 403 or a 404 for an inaccessible location. Record the tenant type, grant roles, date, ResourceSpace revision and pass/fail for each operation. Keep tokens, signed URLs, cursor values and client secrets out of notes and screenshots.

Verify the following operations using the running plugin under its **own application credentials**. An interactive Graph Explorer session uses a different identity. The read-only location test cannot establish that the application may create, replace or remove items.

| Site grant | Operation verified by the steps below | Expected result |
| --- | --- | --- |
| Intake, read | Open drive root delta; follow a next page and reuse the delta checkpoint | Delta enumeration succeeds, or a denied delta is recorded and the paged source-folder fallback imports and reconciles the fixtures |
| Intake, read | Resolve a changed item, read its library fields and download content | Correct file and metadata arrive |
| Brand, write | Start an upload session, upload ranges, read back the item and set a mapped column | A usable file and its credit appear |
| Brand, write | Replace a managed file and remove it by ID | Same target on replacement, only the intended file withdrawn |
| No grant | Resolve the third site or browse its library | Access denied or location hidden |

Microsoft's selected-permission documentation establishes the consent and assignment model. Its method-specific documentation lists broader permissions for some drive operations. Record whether delta succeeds or the plugin uses folder enumeration after a 403. For the latter, verify new, changed, moved and removed files across multiple folder pages, and confirm an incomplete scan does not trigger archiving. A denial on an authorised folder, on the mapped library columns or on a required publishing operation calls for checking the role, target ID, app identity and method. Confirm that the third control site stays inaccessible. [Selected permissions](https://learn.microsoft.com/en-us/graph/permissions-selected-overview), [drive delta](https://learn.microsoft.com/en-us/graph/api/driveitem-delta?view=graph-rest-1.0) and [upload sessions](https://learn.microsoft.com/en-us/graph/api/driveitem-createuploadsession?view=graph-rest-1.0)

## Verify import and retries

1. Add an image in **Ready**, another in **Ready/Child**, and a third outside **Ready**. Set distinct PhotoCredit values. Use an unlabelled disposable document larger than 4 MiB to exercise file transfer in addition to small images. For a paging test, add at least 25 small files.
2. Create a disabled import rule for **Ready**. Select a resource type, initial state, writable destination collection, a short interval and source updates. Configure one default field and map PhotoCredit to the test text field. Save the disabled rule and choose **Preview rule**. Confirm up to 20 candidate actions appear, with no transfers or changes to the rule checkpoint. Repeat using `php plugins/sharepoint/batch/sync.php --preview=12`, substituting its actual reference. Set the ResourceSpace PHP CLI path if browser preview is unavailable.
3. Enable the rule and request synchronisation. Run the worker from the project root periodically until the activity shows a successful complete cycle. Background work can span several invocations. Check the correct files, previews, collection, state and metadata. Toggle subfolder inclusion and confirm that the independent nested file follows the setting.
4. Record the imported resource reference. Add a manual, unmapped caption, replace the source image and change PhotoCredit. Rename the source and move it inside the permitted scope. Synchronise again. Verify that the reference and manual caption survive, while the file and mapped credit update. Repeat an unchanged run and check for duplicates.
5. Move an imported file outside **Ready**, then move it back. Repeat with a disposable source deletion. Confirm the configured retain behaviour and the absence of permanent ResourceSpace deletions. With a second disposable fixture and a configured archive state, verify the archive transition.
6. Rebuild the rule's state. Confirm existing resources retain their references. Add a second import rule for an overlapping folder and verify that the original rule retains ownership, that the second rule records the skipped item and that no duplicate resource appears. During another multiple-page baseline, stop the test worker between batches, then run it again. Check for missing or duplicate files. Start two workers together and verify that one rule is processed once. Disable a rule after it finishes and confirm future scheduled cycles skip it.

## Verify publication and withdrawal

1. Create a collection with an active unrestricted test image, a restricted fixture and an archived fixture. Select a rendition available to the service user and create a publishing rule for **Approved images**. Set the removal policies to remove. Verify the service account can search, share and download the selected rendition, the mapped text field is externally visible, and the trial fixture has no interactive download terms. Configure PhotoCredit and preview before enabling.
2. Enable and synchronise. Check that only eligible assets appear, with the selected rendition and correct credit. Save the target item's ID from the library or Graph inspection. Update a ResourceSpace file and mapped credit, synchronise and confirm that the same item changes. Run unchanged again and compare file versions.
3. Add two resources with the same original filename. Also create an unrelated file in the publication library using an anticipated target filename. Record its content and ID. Synchronise and verify that no unrelated file is overwritten or adopted. Check activity if a collision needs intervention.
4. Remove an approved resource from the source. For separate fixtures, archive one, restrict another and apply a past expiry date to another using the site's rights-management settings. After a successful run, each managed copy should have been withdrawn under the selected policies. Confirm that the unrelated file survives. Repeat using a saved-search source on a disposable collection.
5. Disable then delete a separate test rule that owns a disposable file. Confirm that the file stays in its destination and the source remains intact. Rule deletion relinquishes management of the copy.
6. Publish and import an unlabelled disposable video larger than 256 MiB using the original-file setting. Compare checksums and resource or item IDs. Interrupt a transfer before completion and rerun the worker. Verify the completed file and a single mapping, check free disk space after recovery, and record the peak worker memory, elapsed time and any temporary reservation visible to a SharePoint user. Repeat with a file representative of your intended production maximum.
7. Disable and re-enable the plugin with a rule and a managed file in place. Change a test asset's expiry while the plugin is disabled. Confirm the pause, then run the rule after re-enabling and verify the managed copy is withdrawn without recreating unrelated items. Separately remove the service user's access to a test source collection and confirm withdrawal under the default ineligibility policy.

## Verify the native SharePoint picker

On the dedicated test tenant, grant **Everyone except external users** visitor access to the brand site, then register **Approved images** using SharePoint Online Management Shell as a SharePoint administrator. Check for existing organisation asset libraries first. Microsoft requires all such libraries to be on the same site. Registration can enable the CDN across the tenant. The default is a private CDN. [Microsoft organisation assets instructions](https://learn.microsoft.com/en-us/sharepoint/organization-assets-library)

```powershell
Connect-SPOService -Url 'https://contoso-admin.sharepoint.com'
Get-SPOOrgAssetsLibrary
Add-SPOOrgAssetsLibrary -LibraryUrl 'https://contoso.sharepoint.com/sites/RSBrand/Approved%20images' -OrgAssetType ImageDocumentLibrary
Get-SPOOrgAssetsLibrary
```

Use the actual library URL from its settings. Publish an eligible photograph to the library. As the ordinary test page author, create or edit a modern page, add an **Image** web part, open its file picker and select **Your organization**. Verify the registered library appears and the page displays the selected photograph. Check library permissions and allow time for Microsoft 365 propagation if the entry is missing. Record the page author, selected file and outcome. A successful Graph upload alone does not verify picker availability.

## Clean up

Disable the test rules and stop the test worker. Inspect the integration-managed copies and remove test files and test pages deliberately. Rule deletion leaves the files in place. Remove only the organisation asset registration created for this test using `Remove-SPOOrgAssetsLibrary -LibraryUrl <test-library-url>`. Review CDN settings separately with the tenant administrator. In the separate Graph administrative session, revoke the test app's recorded grants with `DELETE /sites/{site-id}/permissions/{permission-id}`. Retire the test secret in Entra and clear its saved value in the plugin. If you used the environment override, remove it from both the web and scheduler environments. Record any tenant-specific restrictions before considering a production deployment.
