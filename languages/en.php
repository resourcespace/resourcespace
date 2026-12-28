<?php

# English Language File for ResourceSpace
# Note: when translating to a new language, preserve the original case if possible.

# User group names (for the default user groups)
$lang["usergroup-administrators"] = "Administrators";
$lang["usergroup-general_users"] = "General Users";
$lang["usergroup-super_admin"] = "Super Admin";
$lang["usergroup-archivists"] = "Archivists";
$lang["usergroup-restricted_user_-_requests_emailed"] = "Restricted User - Requests Emailed";
$lang["usergroup-restricted_user_-_requests_managed"] = "Restricted User - Requests Managed";

# Resource type names (for the default resource types)
$lang["resourcetype-photo"] = "Photo";
$lang["resourcetype-document"] = "Document";
$lang["resourcetype-video"] = "Video";
$lang["resourcetype-audio"] = "Audio";
$lang["resourcetype-global_fields"] = "Global fields";
$lang["resourcetype-archive_only"] = "Archive Only";
$lang["resourcetype-photo-2"] = "Photos";
$lang["resourcetype-document-2"] = "Documents";
$lang["resourcetype-video-2"] = "Videos";
$lang["resourcetype-audio-2"] = "Audio";

# Image size names (for the default image sizes)
$lang["imagesize-thumbnail"] = "Thumbnail";
$lang["imagesize-preview"] = "Preview";
$lang["imagesize-screen"] = "Screen";
$lang["imagesize-low_resolution_print"] = "Low resolution print";
$lang["imagesize-high_resolution_print"] = "High resolution print";
$lang["imagesize-collection"] = "Collection";
$lang["imagesize-largest"] = "Largest available";

# Field titles (for the default fields)
$lang["fieldtitle-keywords"] = "Keywords";
$lang["fieldtitle-country"] = "Country";
$lang["fieldtitle-title"] = "Title";
$lang["fieldtitle-story_extract"] = $lang["storyextract"] = "Story Extract";
$lang["fieldtitle-credit"] = "Credit";
$lang["fieldtitle-date"] = $lang["date"] = "Date";
$lang["fieldtitle-expiry_date"] = "Expiry date";
$lang["fieldtitle-caption"] = "Caption";
$lang["fieldtitle-notes"] = "Notes";
$lang["fieldtitle-named_persons"] = "Named person(s)";
$lang["fieldtitle-camera_make_and_model"] = "Camera make / model";
$lang["fieldtitle-original_filename"] = "Original filename";
$lang["fieldtitle-video_contents_list"] = "Video contents list";
$lang["fieldtitle-source"] = "Source";
$lang["fieldtitle-website"] = "Website";
$lang["fieldtitle-artist"] = "Artist";
$lang["fieldtitle-album"] = "Album";
$lang["fieldtitle-track"] = "Track";
$lang["fieldtitle-year"] = "Year";
$lang["fieldtitle-genre"] = "Genre";
$lang["fieldtitle-duration"] = "Duration";
$lang["fieldtitle-channel_mode"] = "Channel mode";
$lang["fieldtitle-sample_rate"] = "Sample rate";
$lang["fieldtitle-audio_bitrate"] = "Audio bitrate";
$lang["fieldtitle-frame_rate"] = "Frame rate";
$lang["fieldtitle-video_bitrate"] = "Video bitrate";
$lang["fieldtitle-aspect_ratio"] = "Aspect ratio";
$lang["fieldtitle-video_size"] = "Video size";
$lang["fieldtitle-image_size"] = "Image size";
$lang["fieldtitle-extracted_text"] = "Extracted text";
$lang["fieldtitle-file_size"] = $lang["filesize"] = "File size";
$lang["fieldtitle-category"] = "Category";
$lang["fieldtitle-subject"] = "Subject";
$lang["fieldtitle-author"] = "Author";
$lang["fieldtitle-owner"] = "Owner";

# Field types
$lang["fieldtype-text_box_single_line"] = "Text box (single line)";
$lang["fieldtype-text_box_multi-line"] = "Text box (multi-line)";
$lang["fieldtype-text_box_large_multi-line"] = "Text box (large multi-line)";
$lang["fieldtype-text_box_formatted_and_tinymce"] = "Text box (formatted / TinyMCE)";
$lang["fieldtype-check_box_list"] = "Check box list";
$lang["fieldtype-drop_down_list"] = "Drop down list";
$lang["fieldtype-date"] = "Date";
$lang["fieldtype-date_and_optional_time"] = "Date and optional time";
$lang["fieldtype-date_and_time"] = "Date / time";
$lang["fieldtype-expiry_date"] = "Expiry date";
$lang["fieldtype-category_tree"] = "Category tree";
$lang["fieldtype-dynamic_keywords_list"] = "Dynamic keywords list";
$lang["fieldtype-radio_buttons"] = "Radio buttons";
$lang["fieldtype-warning_message"] = "Warning message";
$lang["fieldtype-date_range"] = "Date Range";
$lang["fieldtype-geo_location"] = "Geolocation";

# Property labels (for the default properties)
$lang["property-reference"] = "Reference";
$lang["property-name"] = "Name";
$lang["property-permissions"] = "Permissions";
$lang["property-permissions_inherit"] = "Inherit from parent group";
$lang["group_config_inherit"] = "Group config is inherited from parent user group. Nothing to configure here.";
$lang["information-permissions"] = "NOTE: Global permissions from config may also be in effect";
$lang["property-fixed_theme"] = "Fixed theme";
$lang["property-parent"] = "Parent";
$lang["property-search_filter"] = "Search filter";
$lang["property-edit_filter"] = "Edit filter";
$lang["property-resource_defaults"] = "Resource defaults";
$lang["property-override_config_options"] = "Override config options";
$lang["property-config_inherit"] = "Inherit from parent group";
$lang["property-group_preferences_inherit"] = "Inherit from parent group";
$lang["property-email_welcome_message"] = "Email welcome message";
$lang["information-ip_address_restriction"] = "Wildcards are supported for IP address restrictions, e.g. 128.124.*";
$lang["property-ip_address_restriction"] = "IP address restriction";
$lang["property-request_mode"] = "Request mode";
$lang["property-allow_registration_selection"] = "Allow registration selection";
$lang["property-support_non_correlated_sql"] = "Support search results";

$lang["property-resource_type_id"] = "Resource type id";
$lang["information-allowed_extensions"] = "If set, only files of the specified types are allowed upon upload to this type. Use MIME types e.g. image/jpeg,image/gif";
$lang["property-allowed_extensions"] = "Allowed file types";
$lang["information-resource_type_config_override"] = "Allows custom configuration values for each resource type, affecting search results, resource view and edit pages. Don't forget to revert any settings changed here in the config override for the other resource types.";
$lang["icon_picker_placeholder"] = "Type to filter";

# Metadata field properties
$lang["property-field_id"] = "Field id";
$lang["property-title"] = "Title";
$lang["property-resource_type"] = "Resource type";
$lang["property-field_type"] = "Field type";
$lang["property-field_active"] = "Enabled";
$lang["property-field_constraint"] = "Field constraint";
$lang["property-field_constraint-none"] = "None";
$lang["property-field_constraint-number"] = "Number";
$lang["property-field_constraint-singlekeyword"] = "Single select";
$lang["property-field_raw_edtf"] = "If date range is input in EDTF format store raw data in this field";

$lang["property-options"] = "Comma separated list of options. The first option will be the default option. If you do not wish to set a default value, use a starting comma to default to blank. E.g. <br />,Option1,Option2 - will default to blank.";
$lang['property-options_edit_link'] = 'Manage options';
$lang['property-automatic_nodes_ordering_label'] = 'Automatic ordering';
$lang["property-required"] = "Required";
$lang["property-order_by"] = "Order by";
$lang["property-indexing"] = "<b>Indexing</b>";
$lang["information-if_you_enable_indexing_below_and_the_field_already_contains_data-you_will_need_to_reindex_this_field"] = "If you enable or disable indexing and the field already contains data, you will need to <a target=_blank href=../tools/reindex_field.php?field=%ref>reindex this field</a>."; # %ref will be replaced with the field id
$lang["property-index_this_field"] = "Index this field";
$lang["information_index_warning"] = "Please refer to the <a href='https://www.resourcespace.com/knowledge-base/resourceadmin/indexing-metadata' target='_blank'>Knowledge Base</a> for detailed information on field indexing.";
$lang["information-enable_partial_indexing"] = "Partial keyword indexing (prefix+infix indexing) should be used sparingly as it will significantly increase the index size. See the Knowledge Base for details. This option is incompatible with complete indexing.";
$lang["property-enable_partial_indexing"] = "Enable partial indexing";
$lang["information-enable_complete_indexing"] = "Index field values as one unbroken keyword for this field. This option is incompatible with partial indexing.";
$lang["property-enable_complete_indexing"] = "Enable complete indexing";
$lang["information-shorthand_name"] = "Important: Shorthand name must be set for the field to appear on the search bar, in Advanced search or to be used in search/edit filters. It must contain only lowercase alphabetical characters and/or numbers - no spaces or symbols.";
$lang["property-shorthand_name"] = "Shorthand name";
$lang["property-display_field"] = "Display field";
$lang['property-field_full_width'] = "Display full width on view page";
$lang["property-enable_advanced_search"] = "Enable advanced search";
$lang["property-system_date_help_text"] = "Unable to disable this as this field is set as the system specific date field, you can change this via configuration or asking an administrator";
$lang["property-enable_simple_search"] = "Enable simple search";
$lang["property-iptc_equiv"] = "Iptc equiv";
$lang["property-display_template"] = "Display template";
$lang["property-value_filter"] = "Value filter";
$lang["property-regexp_filter"] = "Regexp filter";
$lang["information-regexp_filter"] = "Regular Expression filtering - e.g. '[A-Z]+' will ensure only upper case letters can be entered.";
$lang["information-regexp_fail"] = "The entered value was not in the required format.";
$lang["property-tab_name"] = "Tab name";
$lang["property-push_metadata"] = "Push metadata";
$lang["property-icon"] = "Icon";
$lang["property-smart_theme_name"] = "Smart featured collection name";
$lang["property-exiftool_field"] = "Exiftool field";
$lang['property-fits_field'] = 'FITS field';
$lang['property-read_only_field'] = 'Read-only metadata field (ie. will not write back on Download)';
$lang['information-fits_field'] = 'FITS (File Information Tool Set) field will overwrite Exiftool values if a value can be found!';
$lang["property-exiftool_filter"] = "Exiftool filter";
$lang["property-help_text"] = "Help text";
$lang["property-tooltip_text"] = "Tooltip text";
$lang["information-tooltip_text"] = "Tooltip text: Text that will appear in simple/advanced search when the cursor hovers over the field";
$lang["information-display_as_dropdown"] = "Checkbox lists and dropdown boxes: display as a dropdown box on the advanced search? (the default is to display both as checkbox lists on the advanced search page to enable OR functionality)";
$lang["property-display_as_dropdown"] = "Display as dropdown";
$lang["property-external_user_access"] = "External user access";
$lang["property-autocomplete_macro"] = "Autocomplete macro";
$lang["property-hide_when_uploading"] = "Hide when uploading";
$lang["property-hide_when_restricted"] = "Hide when restricted";
$lang["property-omit_when_copying"] = "Omit when copying";
$lang["information-copy_field"] = "<a href=field_copy.php?ref=%ref>Copy field</a>";
$lang["property-display_condition"] = "Display condition";
$lang["information-display_condition"] = "Display condition: this field will only display if the following conditions are met. The conditioning field being checked must be one of the fixed types: dropdown list, checkbox list, radio buttons, dynamic keyword or category tree. Uses same format as group search filter i.e. shortname=value1|value2, shortnamea=validoptiona;shortnameb=validoptionb1|validoptionb2";
$lang["property-onchange_macro"] = "On change macro";
$lang["information-onchange_macro"] = "On change macro: code to be executed when field value is changed. CAUTION ADVISED";
$lang["information-derestrict_filter"] = "Derestrict filter. Intended for use in conjunction with the 'Restrict access to all available resources' permission. With this combination enabled all resources will be restricted unless the filter condition is met.";
$lang["information-push_metadata"] = "If set, the metadata for this resource will be displayed on the resource view page for any related resources. For example, you may relate several photos to a person resource. If this property is set on the person resource, then the person metadata will appear on all related photo resource records, avoiding duplication of data in the system.";
$lang["property-sort_method"] = "Sort Method";
$lang["information-sort_method"] = "Ordering to use when displaying search results ordered by this field.";
$lang["property-geomapping"] = "Geolocation type";
$lang["information-geomapping"] = "Store the geolocation in this field as either latitude, longitude, or both.<br />Only a single field can be set to both or one field to each latitude and longitude.<br />Only available for singe line text fields.";
$lang["disabled-geomapping-title"] = "Geolocation is set to a different field or fields, to change it to this field it must be removed from other fields";
$lang["geo_location-none"] = "None";
$lang["geo_location-latitude"] = "Latitude";
$lang["geo_location-longitude"] = "Longitude";
$lang["geo_location-both"] = "Both";
$lang["property-query"] = "Query";

$lang["information-id"] = "Note: 'Id' below MUST be set to a three character unique code.";
$lang["information_field_restype_deselect_cleanup"] = "To remove existing field data from the deselected resource types, click on the following link [cleanup_link]";
$lang["property-id"] = "Id";
$lang["property-width"] = "Width";
$lang["property-height"] = "Height";
$lang["property-quality"] = "Quality";
$lang["property-pad_to_size"] = "Pad to size";
$lang["property-internal"] = "Internal";
$lang["property-allow_preview"] = "Allow preview";
$lang["property-allow_restricted_download"] = "Allow restricted download";

$lang["property-total_resources"] = "Total resources";
$lang["property-total_keywords"] = "Total keywords";
$lang["property-resource_keyword_relationships"] = "Resource keyword relationships";
$lang["property-total_collections"] = "Total collections";
$lang["property-collection_resource_relationships"] = "Collection resource relationships";
$lang["property-total_users"] = "Total users";

# Used for activity log
$lang["property-resource-field"] = "Resource field";
$lang["property-old_value"] = "Old value";
$lang["property-new_value"] = "New value";
$lang["property-table"] = "Table";
$lang["property-column"] = "Column";
$lang["property-table_reference"] = "Table reference";
$lang["property-code"] = "Code";
$lang["property-operation"] = "Operation";

# Top navigation bar (also reused for page titles)
$lang["mainmenu"] = "Main menu";
$lang["logout"] = "Log out";
$lang["contactus"] = "Contact us";
# next line
$lang["home"] = "Home";
$lang["searchresults"] = "Search results";
$lang["themes"] = "Featured collections";
$lang["themeselector"]=&$lang["themes"];
$lang["mycollections"] = "Collections";
$lang["myrequests"] = "My requests";
$lang["collections"] = "Collections";
$lang["mycontributions"] = "Contributions";
$lang["researchrequest"] = "Research request";
$lang["helpandadvice"] = "Help & advice";
$lang['knowledgebase'] = "Knowledge Base";
$lang["teamcentre"] = "Admin";

# footer link
$lang["aboutus"] = "About us";
$lang["interface"] = "Interface";
$lang["changethemeto"] = "Change theme to";

# Search bar
$lang["simplesearch"] = "Simple search";
$lang["search_filter_panel_toggle"] = "Toggle search filters";
$lang["searchbutton"] = "Search";
$lang["clearbutton"] = "Clear";
$lang["bycountry"] = "By country";
$lang["bydate"] = "By date";
$lang["anyyear"] = "Any year";
$lang["anymonth"] = "Any month";
$lang["anyday"] = "Any day";
$lang["anycountry"] = "Any country";
$lang["resultsdisplay"] = "Results display";
$lang['xlthumbs'] = 'X-large';
$lang["xlthumbstitle"] = "Extra large thumbnails";
$lang['largethumbs'] = 'Large';
$lang["largethumbstitle"] = "Large thumbnails";
$lang["strip"] = "Strip";
$lang["striptitle"] = "Strip view";
$lang['list'] = 'List';
$lang["listtitle"] = "List view";
$lang["perpage"] = "per page";
$lang["perpage_option"] = "? per page";
$lang['search_resources'] = 'Search resources';
$lang['search_tab_key'] = 'Tab';
$lang['clear_filters'] = 'Clear filters';

$lang["on"] = "On";
$lang["off"] = "Off";
$lang["seconds"] = "seconds";
$lang["reload"] = "Reload";
$lang["pause"] = "Pause";
$lang["filterbutton"] = "Filter";
$lang["stopbutton"] = "Stop";
$lang["loadmorebutton"] = "Load more";

$lang["gotoadvancedsearch"] = "Advanced search";
$lang["viewnewmaterial"] = "View new material";

# Admin
$lang["manageresources"] = "Resources";
$lang["overquota"] = "Over disk space quota; cannot add resources";
$lang["managearchiveresources"] = "Archive resources";
$lang["managethemes"] = "Manage featured collections";
$lang["manageresearchrequests"] = "Research requests";
$lang["manageusers"] = "Users";
$lang["managecontent"] = "Site content";
$lang["viewreports"] = "Reports";
$lang["viewreport"] = "View report";
$lang["treeobjecttype-report"] = $lang["report"] = "Report";
$lang["sendbulkmail"] = "Send bulk mail";
$lang["systemsetup"] = "System";
$lang["systemlog"] = "Log";
$lang["usersonline"] = "Users currently online (idle time minutes)";
$lang["diskusage"] = "Disk usage";
$lang["available"] = "available";
$lang["used"] = "used";
$lang["free"] = "free";
$lang["editresearch"] = "Edit research";
$lang["editproperties"] = "Edit properties";
$lang["selectfiles"] = "Select files";
$lang["searchcontent"] = "Search content";
$lang["ticktodeletehelp"] = "Tick to delete this section";
$lang["createnewhelp"] = "Create a new help section";
$lang["searchcontenteg"] = "(page, name, text)";
$lang["copyresource"] = "Copy Resource";
$lang["resourceidnotfound"] = "The resource ID was not found";
$lang["inclusive"] = "(inclusive)";
$lang["pluginssetup"] = "Plugins";
$lang["pluginmanager"] = "Plugins";
$lang["users"] = "Users";

# Admin - Bulk E-mails
$lang["emailrecipients"] = "E-mail recipient(s)";
$lang["emailsubject"] = "E-mail subject";
$lang["emailtext"] = "E-mail text";
$lang["emailhtml"] = "Enable HTML support - mail body must use HTML formatting";
$lang["send"] = "Send";
$lang["emailsent"] = "The e-mail has been sent.";
$lang["mustspecifyoneuser"] = "You must specify at least one user";
$lang["couldnotmatchusers"] = "Could not match all the usernames, or usernames were duplicated";

# Admin - User management
$lang["comments"] = "Comments";
$lang["emailmarkedinvalid"] = "Email has been marked as invalid";

# Admin - Resource management
$lang["viewuserpending"] = "View user contributed resources pending review";
$lang["userpending"] = "User contributed resources pending review";
$lang["viewuserpendingsubmission"] = "View user contributed resources pending submission";
$lang["userpendingsubmission"] = "User contributed resources pending submission";
$lang["searcharchivedresources"] = "Search archived resources";
$lang["viewresourcespendingarchive"] = "View resources pending archive";
$lang["resourcespendingarchive"] = "Resources pending archive";
$lang["uploadresourcebatch"] = "Upload resource batch";
$lang["uploadinprogress"] = "Upload and preview creation in progress";
$lang["donotmoveaway"] = "IMPORTANT: Do not navigate away from this page until the upload has completed!";
$lang["pleaseselectfiles"] = "Please select one or more files to upload.";
$lang["previewstatus"] = "Created previews for resource [file] of %filestotal%."; # [file], %filestotal% will be replaced, e.g. Created previews for resource 2 of 2.
$lang["uploadedstatus"] = "Resource [file] of %filestotal% uploaded - %path%"; # [file], %filestotal% and %path% will be replaced, e.g. Resource 2 of 2 uploaded - pub/pictures/astro-images/JUPITER9.JPG
$lang["upload_failed_for_path"] = "Upload failed for %path%"; # %path% will be replaced, e.g. Upload failed for abc123.jpg
$lang["uploadcomplete"] = "Upload complete";
$lang["upload_summary"] = "Upload summary";
$lang["resources_uploaded-0"] = "0 resources uploaded OK.";
$lang["resources_uploaded-1"] = "1 resource uploaded OK.";
$lang["resources_uploaded-n"] = "%done% resources uploaded OK."; # %done% will be replaced, e.g. 17 resources uploaded OK.
$lang["resources_failed-0"] = "0 resources failed.";
$lang["resources_failed-1"] = "1 resource failed.";
$lang["resources_failed-n"] = "%done% resources failed."; # %failed% will be replaced, e.g. 2 resources failed.
$lang["usesmtp"] = "Use an SMTP Server for email sending / receiving";
$lang["smtpsecure"] = "SMTP Secure";
$lang["smtphost"] = "SMTP Host";
$lang["smtpport"] = "SMTP Port";
$lang["smtpauth"] = "Use Authentication for SMTP Server";
$lang["smtpusername"] = "SMTP Username";
$lang["smtppassword"] = "SMTP Password";


# Admin - Tabs management
$lang['system_tabs'] = "Tabs";
$lang['manage_tabs_instructions'] = "Use this section to manage tabs. These can be selected for metadata fields and resource types.";
$lang['tabs_create_new'] = "Create tab called...";
$lang['tabs_migration_log_note'] = "Migrated to system tab: %s";


$lang["connect"] = "Connect";

# User contributions
$lang["contributenewresource"] = "Contribute new resource";
$lang["view_my_contributions_ws"] = "View my contributions - %workflow_state_name"; # %workflow_state_name is a placeholder
$lang["contribution_status-2_description"] = "Find uploads you can finish preparing for submission.";
$lang["contribution_status-1_description"] = "Check which of your submissions are awaiting review.";
$lang["contribution_status0_description"] = "Browse the resources you contributed that are now active.";
$lang["contribution_status1_description"] = "See which of your contributions are waiting to be archived.";
$lang["contribution_status2_description"] = "Find your contributions that have been moved to the archive.";
$lang["contribution_status3_description"] = "See which of your contributions have been marked as deleted.";
$lang["contribution_status_description"] = "Find the resources you contributed that are currently in the \"%workflow_state_name\" state.";
$lang["viewcontributedps"] = "View my contributions - pending submission";
$lang["viewcontributedpr"] = "View my contributions - pending review";
$lang["viewcontributedsubittedl"] = "View my contributions - active";
$lang["contributedps"] = "My contributions - pending submission";
$lang["contributedpr"] = "My contributions - pending review";
$lang["contributedsubittedl"] = "My contributions - active";

# Collections
$lang["editcollection"] = "Edit collection";
$lang["editcollectionresources"] = "Edit collection previews";
$lang["access"] = "Access";
$lang["private"] = "Private";
$lang["public"] = "Public";
$lang["attachedusers"] = "Attached users";
$lang["themecategory"] = "Featured collection category";
$lang["collection_set_theme_category"] = "Add to featured collection category";
$lang["collection_set_theme_category_title"] = "Add collection to featured collection category";
$lang["theme"] = "Featured collection";
$lang["newcategoryname"] = "OR: Enter a new featured collection category name...";
$lang["allowothersaddremove"] = "Allow other users to add/remove resources";
$lang["resetarchivestatus"] = "Reset archive status for all resources in collection";
$lang["editallresources"] = "Edit all resources in collection";
$lang["editresources"] = "Edit resources";
$lang["multieditnotallowed"] = "Mult-edit not allowed - all the resources are not in the same status or of the same type.";
$lang["emailcollectiontitle"] = "E-mail collection";
$lang["collectionname"] = "Collection name";
$lang["collection-name"] = "Collection: %collectionname%"; # %collectionname will be replaced, e.g. Collection: Cars
$lang["collectionid"] = "Collection ID";
$lang["collectionidprefix"] = "Col_ID";
$lang["_dupe"] = "_dupe";
$lang["emailtousers"] = "E-mail to users<br><br><b>For existing users</b> start typing the user's name to search, select the user when found and then click plus<br><br><b>For non-registered users</b> type the e-mail address then click plus";
$lang["emailtousers_internal"] = "E-mail to users<br><br>Start typing the user's name to search, then click the required user when found";
$lang["removecollectionareyousure"] = "Are you sure you wish to remove this collection from your list?";
$lang["managemycollections"] = "Manage my collections";
$lang["createnewcollection"] = "Create new collection";
$lang["create_new_here"] = "Create here";
$lang["create_new_below"] = "Create in a new category";
$lang["findpubliccollection"] = "Public collections";
$lang["searchpubliccollections"] = "Search public collections";
$lang["addtomycollections"] = "Add to my collections";
$lang["action-addtocollection"] = "Add to collection";
$lang["action-removefromcollection"] = "Remove from collection";
$lang["addtocollection"] = "Add to collection";
$lang["cantmodifycollection"] = "You can't modify this collection.";
$lang["cantaddresourcestocollection"] = "One or more resources couldn't be added to the collection.";
$lang["cantremoveresourcesfromcollection"] = "One or more resources couldn't be removed from the collection.";
$lang["currentcollection"] = "Current collection";
$lang['create_new_collection'] = 'Create new';
$lang["viewcollection"] = "View collection";
$lang['hide_collection'] = "Hide from collection bar";
$lang["viewall"] = "View all";
$lang["selectall"] = "Select all";
$lang['view_all_resources'] = 'View all resources';
$lang["action-editall"] = "Edit all";
$lang['edit_all_resources'] = 'Edit all resources';
$lang["hidethumbnails"] = "Hide thumbnails";
$lang["showthumbnails"] = "Show thumbnails";
$lang["resize"] = "Resize";
$lang["contactsheet"] = "Contact sheet";
$lang["mycollection"] = "Default Collection";
$lang['geolocatecollection'] = 'Geolocate collection';
$lang['geoemptycollection'] = 'You provided an empty collection. Please add assets and try again.';
$lang["editresearchrequests"] = "Edit research requests";
$lang["research"] = "Research";
$lang["savedsearch"] = "Saved search";
$lang["mustspecifyoneusername"] = "You must specify at least one username";
$lang["couldnotmatchallusernames"] = "Could not match all the usernames";
$lang["emailcollectionmessage"] = "has e-mailed you a collection of resources from [applicationname] which has been added to your 'my collections' page."; # suffixed to user name e.g. "Fred has e-mailed you a collection..."
$lang['collectionprivate_attachedusermessage'] = "%user% has added you to their collection '%colname%'.";
$lang["nomessage"] = "No message";
$lang["nomessages"] = "No messages";
$lang["emailcollectionmessageexternal"] = "has e-mailed you a collection of resources from [applicationname]."; # suffixed to user name e.g. "Fred has e-mailed you a collection..."
$lang["clicklinkviewcollection"] = "Use the link below to view the collection.";
$lang["zippedcollectiontextfile"] = "Include text file with resource/collection data.";
$lang["archivesettings"] = "Archive settings";
$lang["archive-zip"] = "ZIP";
$lang["archive-7z"] = "7Z";
$lang["download-of-collections-not-enabled"] = "Download of collections is not enabled.";
$lang["archiver-utility-not-found"] = "Couldn't find the archiver utility.";
$lang["collection_download_settings-not-defined"] = "\$collection_download_settings is not defined.";
$lang["collection_download_settings-not-an-array"] = "\$collection_download_settings is not an array.";
$lang["listfile-argument-not-defined"] = "\$archiver_listfile_argument is not defined.";
$lang["nothing_to_download"] = "Nothing to download.";
$lang["copycollectionremoveall"] = "Remove all resources before copying";
$lang["purgeanddelete"] = "Purge";
$lang["purgecollectionareyousure"] = "Are you sure you want to remove this collection AND DELETE all resources in it?";
$lang["collectionsdeleteempty"] = "Delete empty collections";
$lang["collectionsdeleteemptyareyousure"] = "Are you sure you want to delete all of your own empty collections?";
$lang["collectionsnothemeselected"] = "You must select or enter a featured collection category name.";
$lang["downloaded"] = "Downloaded";
$lang["contents"] = "Contents";
$lang["forthispackage"] = "for this package";
$lang["didnotinclude"] = "Did not include";
$lang["selectcollection"] = "Select collection";
$lang["total"] = "Total";
$lang["lastmatching"] = "Last matching";
$lang["ownedbyyou"] = "owned by you";
$lang["edit_theme_category"] = "Edit featured collection category";
$lang["emailthemecollectionmessageexternal"] = "has e-mailed you collections of resources from [applicationname].";
$lang["emailthememessage"] = "has e-mailed you a selection of featured collections from [applicationname] which have been added to your 'My collections' page.";
$lang["clicklinkviewthemes"] = "Use the link below to view the featured collections.";
$lang["clicklinkviewcollections"] = "Use the links below to view the collections.";
$lang["background_image"] = "Background image";
$lang["background_most_popular_image"] = "Most popular image";
$lang["background_most_popular_images"] = "Most popular %n images";
$lang["background_most_recent_image"] = "Most recent image";
$lang["background_manual_selection"] = "Choose an image";
$lang["background_manual_selection_resource_label"] = "Background image - resource ID";
$lang["share_fc_warning"] = "Please note that when sharing a featured collection category only featured collections that contain resources will be externally shared.";
$lang["featured_collection_root_category"] = "(top level)";
$lang["delete_multiple_collections"] = "Are you sure you wish to delete the selected collections?";
$lang["page_collections_message"] = "Continuing will deselect the collections marked for deletion on this page";
$lang["delete_all_selected"] = "Delete all selected";
$lang["range_no_start_header"] = "Range Error";
$lang["range_no_start"] = "Cannot end range without a start. Please release the shift key.";

# Resource create / edit / view
$lang["createnewresource"] = "Create new resource";
$lang["treeobjecttype-resource_type"] = $lang["resourcetype"] = "Resource type";
$lang["resourcetypes"] = "Resource types";
$lang["downloadresource"] = "Download resource";
$lang["rightclicktodownload"] = "Right click this link and choose 'Save Target As' to download your resource..."; # For Opera/IE browsers only
$lang["downloadinprogress"] = "Download in progress";
$lang["editmultipleresources"] = "Edit Multiple Resources";
$lang["edit_multiple_existing_values"] = 'Existing keywords on resources in this selection';
$lang["edit_multiple_show_more"] = 'Show more';
$lang["edit_multiple_too_many"] = 'Showing top 100 most used values. Others also exist.';
$lang["edit_multiple_action_text_rt"] = 'All text / options(s) will be replaced with the following keywords';
$lang["edit_multiple_action_text_ap"] = 'These keywords will be appended';
$lang["edit_multiple_action_text_rm"] = 'These keywords will be removed';
$lang["editresource"] = "Edit resource";
$lang["resources_selected-1"] = "1 resource selected"; # 1 resource selected
$lang["resources_selected-2"] = "%number resources selected"; # e.g. 17 resources selected
$lang["image"] = "Image";
$lang["previewimage"] = "Preview image";
$lang["file"] = "File";
$lang["upload"] = "Upload";
$lang["action-upload"] = "Upload";
$lang["action-upload-to-collection"] = "Upload to this collection";
$lang["uploadafile"] = "Upload a file";
$lang["replacefile"] = "Replace file";
$lang["showwatermark"] = "Show watermark";
$lang["hidewatermark"] = "Hide watermark";
$lang["imagecorrection"] = "Edit preview images";
$lang["previewthumbonly"] = "(preview / thumbnail only)";
$lang["rotateclockwise"] = "Rotate clockwise";
$lang["rotateanticlockwise"] = "Rotate anti-clockwise";
$lang["increasegamma"] = "Brighten previews";
$lang["decreasegamma"] = "Darken previews";
$lang["restoreoriginal"] = "Restore original";
$lang["createpreviews"] = "Create previews";
$lang["recreatepreviews"] = "Recreate previews";
$lang["recreatepreviews_pending"] = "Resource(s) have been flagged for preview recreation.";
$lang["retrypreviews"] = "Retry preview creation";
$lang["specifydefaultcontent"] = "Specify default metadata";
$lang["properties"] = "Properties";
$lang["relatedresources"] = "Related resources";
$lang['related-resources-total'] = '[count] total';
$lang["relatedresources-filename_extension"] = "Related resources - %EXTENSION"; # Use %EXTENSION, %extension or %Extension as a placeholder. The placeholder will be replaced with the filename extension, using the same case. E.g. "Related resources - %EXTENSION" -> "Related resources - JPG"
$lang["relatedresources-id"] = "Related resources for %id%"; # %id% will be replaced, e.g. Related Resources - ID57
$lang["relatedresources-restype"] = "Related resources - [restype]"; # Use [restype], [restype] or [restype] as a placeholder. The placeholder will be replaced with the resource type in plural, using the same case. E.g. "Related resources - [restype]" -> "Related resources - photos"
$lang["relatedresources_onupload"] = "Relate All Resources on Upload";
$lang["indexedsearchable"] = "Indexed, searchable fields";
$lang["clearform"] = "Clear form";
$lang["emailresourcetitle"] = "E-mail resource";
$lang["resourcetitle"] = "Resource title";
$lang["requestresource"] = "Request resource";
$lang["action-viewmatchingresources"] = "View matching resources";
$lang["nomatchingresources"] = "No matching resources";
$lang["matchingresources"] = "matching resources"; # e.g. 17 matching resources
$lang["advancedsearch"] = "Advanced search";
$lang["archiveonlysearch"] = "Archived resources";
$lang["allfields"] = "All fields";
$lang["typespecific"] = "Type specific";
$lang["resource_type_specific_fields"] = "%resourcetype specific fields";
$lang["youfound"] = "You found"; # e.g. you found 17 resources
$lang["youfoundresources"] = "resources"; # e.g. you found 17 resources
$lang["youfoundresource"] = "resource"; # e.g. you found 1 resource
$lang["youfoundresults"] = "results"; # e.g. you found 17 resources
$lang["selected"] = "selected";
$lang["youfoundresult"] = "result"; # e.g. you found 1 resource
$lang["display"] = "Display"; # e.g. Display: thumbnails / list
$lang["sortorder"] = "Sort order";
$lang['sortorder-asc']  = 'ASC';
$lang['sortorder-desc'] = 'DESC';
$lang["relevance"] = "Relevance";
$lang["asadded"] = "As added";
$lang["popularity"] = "Popularity";
$lang["rating"] = "Rating";
$lang["colour"] = "Colour";
$lang["modified"] = "Modified";
$lang["random"] = "Random";
$lang["jumptopage"] = "Page";
$lang["jump"] = "Jump";
$lang["titleandcountry"] = "Title / country";
$lang["title"] = "Title";
$lang["torefineyourresults"] = "To refine your results, try";
$lang["verybestresources"] = "The very best resources";
$lang["addtocurrentcollection"] = "Add to current collection";
$lang["addresource"] = "Create new resource record";
$lang["addresourcebatch"] = "Add resource batch";
$lang["fileupload"] = "File upload";
$lang["clickbrowsetolocate"] = "Click browse to locate a file";
$lang["resourcetools"] = "Resource tools";
$lang["resourcedownloads"] = "Resource downloads";
$lang["fileinformation"] = "File information";
$lang["filedimensions"] = "File dimensions";
$lang["options"] = "Options";
$lang["previousresult"] = "Previous result";
$lang["viewallresults"] = "View all results";
$lang["vieworiginalresource"] = "View original resource";
$lang["nextresult"] = "Next result";
$lang["pixels"] = "pixels";
$lang["download"] = "Download";
$lang["preview"] = "Preview";
$lang["previewithsizename"] = "%sizename Preview";
$lang["fullscreenpreview"] = "Full screen preview";
$lang["originalfileoftype"] = "Original %EXTENSION File"; # Use %EXTENSION, %extension or %Extension as a placeholder. The placeholder will be replaced with the filename extension, using the same case. E.g. "Original %EXTENSION File" -> "Original PDF File"
$lang["fileoftype"] = "? File"; # ? will be replaced, e.g. "MP4 File"
$lang["cell-fileoftype"] = "%EXTENSION File"; # Use %EXTENSION, %extension or %Extension as a placeholder. The placeholder will be replaced with the filename extension, using the same case. E.g. "%EXTENSION File" -> "JPG File"
$lang["field-fileextension"] = "%EXTENSION"; # Use %EXTENSION, %extension or %Extension as a placeholder. The placeholder will be replaced with the filename extension, using the same case. E.g. "%EXTENSION" -> "JPG"
$lang["fileextension-inside-brackets"] = "[%EXTENSION]"; # Use %EXTENSION, %extension or %Extension as a placeholder. The placeholder will be replaced with the filename extension, using the same case. E.g. "[%EXTENSION]" -> "[JPG]"
$lang["fileextension"] = "%EXTENSION"; # Use %EXTENSION, %extension or %Extension as a placeholder. The placeholder will be replaced with the filename extension, using the same case. E.g. "%EXTENSION" -> "JPG"
$lang["mp3_preview_file"] = "MP3 Preview File";
$lang["log"] = "Log";
$lang["resourcedetails"] = "Resource details";
$lang["offlineresource"] = "Offline resource";
$lang["action-request"] = "Request";
$lang["request"] = "Request";
$lang["requestlog"] = "Request log";
$lang['findtextinpdf'] = 'Find text in PDF';
$lang["clicktoviewasresultset"] = "View these resources as a result set";
$lang["searchnomatches"] = "Your search did not have any results.";
$lang["try"] = "Try";
$lang["tryselectingallcountries"] = "Try selecting \"all\" in the countries box, or";
$lang["tryselectinganyyear"] = "Try selecting \"any year\" in the year box, or";
$lang["tryselectinganymonth"] = "Try selecting \"any month\" in the month box, or";
$lang["trybeinglessspecific"] = "Try being less specific by";
$lang["enteringfewerkeywords"] = "entering fewer search keywords."; # Suffixed to any of the above 4 items e.g. "Try being less specific by entering fewer search keywords"
$lang["match"] = "match";
$lang["matches"] = "matches";
$lang["inthearchive"] = "in the archive";
$lang["nomatchesinthearchive"] = "No matches in the archive";
$lang["savethissearchtocollection"] = "Save search query to collection";
$lang["mustspecifyonekeyword"] = "You must specify at least one search keyword.";
$lang["hasemailedyouaresource"] = "has e-mailed you a resource."; # Suffixed to user name, e.g. Fred has e-mailed you a resource
$lang["clicktoviewresource"] = "Click the link below to view the resource.";
$lang["statuscode"] = "Status code";
$lang["unoconv_pdf"] = "generated by Open Office";
$lang['calibre_pdf'] = "generated by Calibre";
$lang["resourcenotfound"] = "Resource not found.";
$lang['remove_custom_access_no_users_found'] = 'No users or groups with custom access found.';
$lang['action-generate_pdf'] = 'Generate PDF';
$lang['lock-tooltip'] = 'Lock field to be copied to next resource';
$lang['resource_type_not_found'] = 'Resource type not found.';
$lang["view_directly_in_browser"] = "View directly in browser";
$lang["view_in_browser"] = "View in browser";
$lang['view_in_browser_new_tab'] = 'View in browser (opens in a new tab)';
$lang["createdfromapi"] =                   "Created from API";
$lang["createdfromstaticsync"] =            "Created from StaticSync";
$lang["createdfromcontactsheet"] =          "Created from Contact Sheet";
$lang["createdfrommergerssystems"] =        "Created from Merge RS Systems";
$lang["createdfromwebuploader"] =           "Created from Web Uploader";
$lang["createdfromsplittingpdf"] =          "Created from splitting PDF";
$lang["createdfromteamcentre"] =            "Created from Resource menu";

# Resource log - actions
$lang["resourcelog"] = "Resource log";
$lang["log-u"] = "Uploaded file";
$lang["log-c"] = "Created resource";
$lang["log-d"] = "Downloaded file";
$lang["log-e"] = "Edited resource field";
$lang["log-m"] = "Edited resource field (multi-edit)";
$lang["log-E"] = "Shared resource via e-mail to ";//  + notes field
$lang["log-v"] = "Viewed resource";
$lang["log-x"] = "Deleted resource";
$lang["log-l"] = "Logged in"; # For user entries only.
$lang["log-o"] = "Changed contributed by";
$lang["log-t"] = "Transformed file";
$lang["log-s"] = "Change status";
$lang["log-a"] = "Change access";
$lang["log-r"] = "Reverted metadata";
$lang["log-b"] = "Created alternate";
$lang["log-y"] = "Deleted alternate";
$lang["log-sf"] = "Staticsync file modified";
$lang["log-rtchange"] = "Edited resource type";
$lang["log-missinglang"] = "[type] (missing lang)"; # [type] will be replaced.
$lang["log-adminpermissionsrequired"] = "Full admin permission required!";
$lang["log-removedcustomuseraccess"] = "Removed custom access for user: ";
$lang["log-deleted_all"] = "All resources of this collection deleted (moved to state %ARCHIVE)";
$lang["log-f"] = "Replaced file";
$lang["log-X"] = "Locked resource";
$lang["log-Y"] = "Unlocked resource";
$lang["log-XK"] = "Deleted external access key";
$lang["log-EUP"] = "External share upload";
$lang["log-NOFIL"] = "Marked as having no file";
$lang["log-FIL"] = "Marked as having file";
$lang["log-EDT"] = "Edited resource";
$lang["log-up"] = "Uploaded preview image";

/* Universal log codes (generic - not for example, resource specific) */
$lang["log_code_a"] = "Access changed";
$lang["log_code_b"] = $lang["log-b"];
$lang["log_code_c"] = "Created";
$lang["log_code_C"] = "Copied";
$lang["log_code_d"] = $lang["log-d"];
$lang["log_code_e"] = "Edited";
$lang["log_code_E"] = "Emailed";
$lang["log_code_l"] = $lang["log-l"];
$lang["log_code_m"] = "Multi-edited";
$lang['log_code_O'] = 'User opt-in';
$lang["log_code_p"] = "Paid";
$lang["log_code_r"] = "Reverted or re-uploaded";
$lang["log_code_R"] = "Reordered";
$lang["log_code_s"] = $lang["log-s"];
$lang["log_code_S"] = "System";
$lang["log_code_t"] = $lang["log-t"];
$lang["log_code_u"] = $lang["log-u"];
$lang["log_code_U"] = "Unspecified";
$lang["log_code_v"] = "Viewed";
$lang["log_code_x"] = "Deleted";
$lang["log_code_+"] = "Enabled";
$lang["log_code_-"] = "Disabled";
$lang["log_code_Xl"] = "Failed Login Attempt";

/* Offline jobs log codes */
$lang["log_code_J"] = "Job added";
$lang["log_code_JC"] = "Job completed";
$lang["log_code_JD"] = "Job deleted";


$lang['user_created_by'] = 'Created by';

$lang["backtoresourceview"] = "Back to resource view";
$lang["backtoshareresource"] = "Back to share resource";
$lang["backtosharecollection"] = "Back to share collection";
$lang["continuetoresourceview"] = "Continue to resource view";
$lang['backtogeolocatecollection'] = 'Back to geolocate collection';

# Resource status
$lang["status"] = "Status";
$lang["status-2"] = "Pending submission";
$lang["status-1"] = "Pending review";
$lang["status0"] = "Active";
$lang["status1"] = "Waiting to be archived";
$lang["status2"] = "Archived";
$lang["status3"] = "Deleted";
$lang["statusinvalid"] = "Invalid";

# Charts
$lang["activity"] = "Activity";
$lang["summary"] = "summary";
$lang["mostinaday"] = "Most in a day";
$lang["totalfortheyear"] = "Total for the year";
$lang["totalforthemonth"] = "Total for the month";
$lang["dailyaverage"] = "Daily average for active days";
$lang["nodata"] = "No data for this period.";
$lang["max"] = "Max"; # i.e. maximum
$lang["statisticsfor"] = "Statistics for"; # e.g. Statistics for 2007
$lang["printallforyear"] = "Print all statistics for this year";

# Log in / user account
$lang["nopassword"] = "Apply for an account";
$lang["forgottenpassword"] = "Forgot your password?";
$lang["keepmeloggedin"] = "Keep me logged in on this device";
$lang["email_username"] = "Email / username";
$lang["columnheader-username"] = $lang["username"] = "Username";
$lang["password"] = "Password";
$lang["login"] = "Log in";
$lang["loginincorrect"] = "Email / username or password are incorrect";
$lang["request_new_password"] = "If you have forgotten your password, use the link below to request a new one.";
$lang["accountexpired"] = "Your account has expired. Please contact the resources team.";
$lang["accountnotfound-reset-not-emailed"] = "Password reset link was not sent because there is no account with that email";
$lang["accountnoemail-reset-not-emailed"] = "Password reset link was not sent because the account has no email address";
$lang["accountexpired-reset-not-emailed"] = "Password reset link was not sent because the account has expired";
$lang["accountnotapproved-reset-not-emailed"] = "Password reset link was not sent because the account is not approved";
$lang["useralreadyexists"] = "An account with that e-mail or username already exists, or you have reached your user allocation.";
$lang["useremailalreadyexists"] = "An account with that e-mail already exists.";
$lang["email_conflicts_username"] = "Email cannot be the same as the username of a different user.";
$lang["username_conflicts_email"] = "Username cannot be the same as the email address of a different user.";
$lang["ticktoemail"] = "E-mail this user their username and new password";
$lang["ticktodelete"] = "Tick to delete this user";
$lang["edituser"] = "Edit user";
$lang["columnheader-full_name"] = $lang["fullname"] = "Full name";
$lang["email"] = "Email";
$lang["columnheader-e-mail_address"] = $lang["emailaddress"] = "E-mail address";
$lang["suggest"] = "Suggest";
$lang["accountexpiresoptional"] = "Account expires (optional)";
$lang["lastactive"] = "Last active";
$lang["lastbrowser"] = "Last browser";
$lang["searchusers"] = "Search users";
$lang["createuserwithusername"] = "Create user with username...";
$lang["yourname"] = "Full name";
$lang["youremailaddress"] = "Email";
$lang["sendreminder"] = "Send reminder";
$lang["sendnewpassword"] = "Send email";
$lang["requestuserlogin"] = "Request user login";
$lang["accountlockedstatus"] = "Account is locked";
$lang["accountunlock"] = "Unlock";
$lang['account_request_label'] = 'Account request';
$lang['account_request_confirmation_email_to_requester'] = 'Your request for a new user account has been received. Someone will be in contact soon. Thank you!';
$lang["accountdoesnotexist"] = "This user account does not exist.<br /> If you arrived at this page because of a link in the user messages area, please note that another admin might have already handled an account request and removed this account.";
$lang["accountdisabled"] = "Your account has been disabled. Please contact the resources team.";
$lang["accountorpasswordexpired"] = "Account / password has expired.";
$lang["enter_username_or_email"] = "Enter a username or email address";
$lang["enter_a_password"] = "Enter a password";
$lang["enter_a_full_name"] = "Enter a full name";
$lang["enter_an_email_address"] = "Enter an email address";
$lang["new_to_resourcespace"] = "New to [applicationname]?";
$lang["show_password"] = "Show password";
$lang["hide_password"] = "Hide password";
$lang["select_a_user_group"] = "Select a user group";

# Research request
$lang["nameofproject"] = "Name of project";
$lang["descriptionofproject"] = "Description of project";
$lang["descriptionofprojecteg"] = "(eg. Audience / style / subject / geographical focus)";
$lang["deadline"] = "Deadline";
$lang["nodeadline"] = "No deadline";
$lang["noprojectname"] = "You must specify a project name";
$lang["noprojectdescription"] = "You must specify a project description";
$lang["contacttelephone"] = "Contact telephone";
$lang["finaluse"] = "Final use";
$lang["finaluseeg"] = "(eg. Powerpoint / leaflet / poster)";
$lang["noresourcesrequired"] = "Number of resources required for final product?";
$lang["shaperequired"] = "Shape of images required";
$lang["portrait"] = "Portrait";
$lang["landscape"] = "Landscape";
$lang["square"] = "Square";
$lang["either"] = "Either";
$lang["sendrequest"] = "Send request";
$lang["editresearchrequest"] = "Edit research request";
$lang["requeststatus0"] = $lang["unassigned"] = "Unassigned";
$lang["requeststatus1"] = "In progress";
$lang["requeststatus2"] = "Complete";
$lang["copyexistingresources"] = "Copy the resources in an existing collection to this research brief";
$lang["deletethisrequest"] = "Tick to delete this request";
$lang["requestedby"] = "Requested by";
$lang["requesteditems"] = "Requested items";
$lang["assignedtoteammember"] = "Assigned to team member";
$lang["typecollectionid"] = "(Type collection ID below)";
$lang["researchid"] = "Research ID";
$lang["assignedto"] = "Assigned to";
$lang["createresearchforuser"] = "Create research request for user";
$lang["searchresearchrequests"] = "Search Research Requests";
$lang["requestasuser"] = "Request as user";
$lang["haspostedresearchrequest"] = "has posted a research request"; # username is suffixed to this
$lang["newresearchrequestwaiting"] = "New research request waiting";
$lang["researchrequestassignedmessage"] = "Your research request has been assigned to a member of the admin team. Once we've completed the research you'll receive an e-mail with a link to all the resources that we recommend.";
$lang["researchrequestassigned"] = "Research request assigned";
$lang["researchrequestcompletemessage"] = "Your research request is complete and has been added to your 'my collections' page.";
$lang["researchrequestcomplete"] = "Research request completed";
$lang["researchrequest_custom_field_required"] = "Required custom field '%field' missing";


# Misc / global
$lang["selectgroupuser"] = "Select group/user...";
$lang["select"] = "Select...";
$lang["selectloading"] = "Select....";
$lang["add"] = "Add";
$lang["create"] = "Create";
$lang["treeobjecttype-group"] = $lang["group"] = "Group";
$lang["groupsmart"] = "Group (Smart)";
$lang["confirmaddgroup"] = "Are you sure you want to add all the current members in this group?";
$lang["confirmaddgroupsmart"] = "Are you sure you want to dynamically include members in this group?";
$lang["back_to"] = "Back to %area";
$lang["back_to_login"] = "Back to login";
$lang["columnheader-resource_id"] = $lang["resourceid"] = "Resource ID";
$lang["id"] = "ID";
$lang["todate"] = "To date";
$lang["fromdate"] = "From date";
$lang["just_now"] = "Just now";
$lang["minute"] = "Min";
$lang["minutes"] = "Mins";
$lang["hour"] = "Hour";
$lang["hours"] = "Hours";
$lang["day"] = "Day";
$lang["days"] = "Days";
$lang["week"] = "Week";
$lang["weeks"] = "Weeks";
$lang["month"] = "Month";
$lang["months"] = "Months";
$lang["year"] = "Year";
$lang["years"] = "Years";
$lang["hour-abbreviated"] = "HH";
$lang["minute-abbreviated"] = "MM";
$lang["ago"] = "ago";
$lang["itemstitle"] = "Items";
$lang["tools"] = "Tools";
$lang["created"] = "Created";
$lang["user"] = "User";
$lang["owner"] = "Owner";
$lang["message"] = "Message";
$lang["name"] = "Name";
$lang["action"] = "Action";
$lang["treeobjecttype-field"] = $lang["field"] = "Field";
$lang["save"] = "Save";
$lang["save-return"] = "Save & Return";
$lang["revert"] = "Revert";
$lang['continue'] = 'Continue';
$lang["cancel"] = "Cancel";
$lang["view"] = "View";
$lang["type"] = "Type";
$lang["text"] = "Text";
$lang["yes"] = "Yes";
$lang["no"] = "No";
$lang["key"] = "Key:"; # e.g. explanation of icons on search page
$lang["default"] = "Default";
$lang["languageselection"] = "Language";
$lang["language"] = "Language";
$lang["changeyourpassword"] = "Change password";
$lang["currentpassword"] = "Current password";
$lang["newpassword"] = "New password";
$lang["newpasswordretype"] = "New password (retype)";
$lang["passwordnotvalid"] = "This is not a valid password";
$lang["passwordnotmatch"] = "The entered passwords did not match";
$lang["wrongpassword"] = "Incorrect password, please try again";
$lang["action-view"] = "View";
$lang['action-view_as_search_results'] = "View as search results";
$lang["action-preview"] = "Preview";
$lang["action-expand"] = "Expand";
$lang["action-more"] = "More";
$lang["action-less"] = "Less";
$lang["action-select"] = "Select";
$lang["action-selectresource"] = "Select resource";
$lang["action-selectrequesteditems"] = "Show all requested items in my collection bar";
$lang["action-download"] = "Download";
$lang['download_header_original'] = 'Download original';
$lang['download_header_hpr'] = 'Download large';
$lang['download_header_lpr'] = 'Download medium';
$lang['download_header_scr'] = 'Download small';
$lang['download_options'] = 'Download options';
$lang['download_size_large'] = 'Large';
$lang['download_size_medium'] = 'Medium';
$lang['download_size_small'] = 'Small';
$lang['all_files_and_alternatives'] = 'All files and alternatives';
$lang["action-email"] = "E-mail";
$lang["action-edit"] = "Edit";
$lang["action-edit-image"] = "Edit Image";
$lang["action-edit-video"] = "Edit Video";
$lang['image_tool_discard_changes'] = 'Discard your unsaved changes? Choose Cancel to stay here and keep editing.';
$lang["action-editmetadata"] = "Edit metadata";
$lang["action-delete"] = "Delete";
$lang["action-deletechecked"] = "Delete checked";
$lang["action-deletecollection"] = "Delete collection";
$lang["action-revertmetadata"] = "Revert metadata";
$lang["confirm-revertmetadata"] = "Are you sure you want to re-extract the original metadata from this file? This action will simulate a re-upload of the file, and you will lose any altered metadata.";
$lang["action-remove"] = "Remove";
$lang['action-replace'] = 'Replace';
$lang["complete"] = "Complete";
$lang["backtohome"] = "Back to the home page";
$lang["continuetohome"] = "Continue to the home page";
$lang["backtohelphome"] = "Back to help home";
$lang["backtosearch"] = "Back to my search results";
$lang["backtoview"] = "Resource view";
$lang["backtoeditmetadata"] = "Back to edit metadata";
$lang["backtouser"] = "Back to user login";
$lang["continuetouser"] = "Continue to user login";
$lang["termsandconditions"] = "Terms and conditions";
$lang["iaccept"] = "I accept the terms";
$lang["mustaccept"] = "You must tick the box to accept the terms before you can proceed";
$lang["termsmustindicateusage"] = "You must indicate planned usage before you can proceed";
$lang["termsmustspecifyusagecomment"] = "You must supply planned usage comments before you can proceed";
$lang["proceed"] = "Proceed";
$lang["contributedby"] = "Contributed by";
$lang["format"] = "Format";
$lang["notavailableshort"] = "N/A";
$lang["allmonths"] = "All months";
$lang["allgroups"] = "All groups";
$lang["status-ok"] = "OK";
$lang["status-fail"] = "FAIL";
$lang["status-warning"] = "WARNING";
$lang["status-notinstalled"] = "Not installed";
$lang["status-never"] = "Never";
$lang["softwareversion"] = "? version"; # E.g. "PHP version"
$lang["softwarenotfound"] = "'?' not found"; # ? will be replaced.
$lang["client-encoding"] = "(client-encoding: %encoding)"; # %encoding will be replaced, e.g. client-encoding: utf8
$lang["db-default-encoding"] = "(database-encoding: %encoding)"; # %encoding will be replaced
$lang["browseruseragent"] = "Browser user-agent";
$lang['serverplatform'] = "Server platform";
$lang["are_available-0"] = "are available";
$lang["are_available-1"] = "is available";
$lang["are_available-2"] = "are available";
$lang["were_available-0"] = "were available";
$lang["were_available-1"] = "was available";
$lang["were_available-2"] = "were available";
$lang["resource-0"] = "resources";
$lang["resource-1"] = "resource";
$lang["resource-2"] = "resources";
$lang["status-note"] = "NOTE";
$lang["action-changelanguage"] = "Change language";
$lang["loading"] = "Loading...";
$lang['collection-bar-load-error'] = 'Could not load the collection bar.';
$lang['disable_languages'] = 'Disable language selection options';
$lang['import_export'] = 'Import/ Export';
$lang['import'] = 'Import';
$lang['export'] = 'Export';
$lang['origin'] = "Origin";
$lang['unknown'] = 'Unknown';
$lang['from'] = 'From';
$lang['to'] = 'To';
$lang['social_media'] = 'Social media';
$lang['single'] = 'Single';
$lang['double'] = 'Double';
$lang['single_width'] = 'Single width';
$lang['double_width'] = 'Double width';
$lang['filter_by_table'] = 'Filter by table...';
$lang['upload_here'] = "Upload here";
$lang['help-tooltip'] = "Get more information on this page";
$lang["unauthorized"] = "Unauthorized";
$lang["warning_duplicate_shortname_fields"] = "There is already a resource type field with the same shortname. Please make it unique!";
$lang["edit_selected"] = "Edit selected";
$lang["clear_selected"] = "Clear selected";
$lang["counting_resources"] = "counting resources...";
$lang["not_allowed"] = "Not allowed";
$lang["no_results_found"] = "No results found";
$lang["function_not_enabled"] = "This function is not enabled.";
$lang['remaining'] = 'remaining';
$lang['web_server'] = 'Web Server';
$lang['php'] = 'PHP';
$lang["required"] = "required";
$lang["select_a"] = "Select a";


# Pager
$lang["next"] = "Next";
$lang["previous"] = "Previous";
$lang["page"] = "Page";
$lang["of"] = "of"; # e.g. page 1 of 2
$lang["items"] = "items"; # e.g. 17 items
$lang["item"] = "item"; # e.g. 1 item

# Statistics
$lang["stat-addpubliccollection"] = "Add public collection";
$lang["stat-addresourcetocollection"] = "Add resources to collection";
$lang["stat-addsavedsearchtocollection"] = "Add saved search to collection";
$lang["stat-addsavedsearchitemstocollection"] = "Add saved search items to collection";
$lang["stat-advancedsearch"] = "Advanced search";
$lang["stat-archivesearch"] = "Archive search";
$lang["stat-assignedresearchrequest"] = "Assigned research request";
$lang["stat-createresource"] = "Create resource";
$lang["stat-e-mailedcollection"] = "E-mailed collection";
$lang["stat-e-mailedresource"] = "E-mailed resource";
$lang["stat-keywordaddedtoresource"] = "Keyword added to resource";
$lang["stat-keywordusage"] = "Keyword usage";
$lang["stat-newcollection"] = "New collection";
$lang["stat-newresearchrequest"] = "New research request";
$lang["stat-printstory"] = "Print story";
$lang["stat-processedresearchrequest"] = "Processed research request";
$lang["stat-resourcedownload"] = "Resource download";
$lang["stat-resourceedit"] = "Resource edit";
$lang["stat-resourceupload"] = "Resource upload";
$lang["stat-resourceview"] = "Resource view";
$lang["stat-search"] = "Search";
$lang["stat-usersession"] = "User session";
$lang["stat-addedsmartcollection"] = "Added smart collection";
$lang['all_workflow_states'] = 'All workflow states';
$lang["stat-removedresourcefromcollection"] = "Removed resource from collection";
$lang["stat-keywordusage-noresultsfound"] = "Keyword usage - no results found";
$lang["stat-downloadedkb"] = "Downloaded file data (KB)";

# Access
$lang["access0"] = "Open";
$lang["access1"] = "Restricted";
$lang["access2"] = "Confidential";
$lang["access3"] = "Custom";
$lang["accessinvalid"] = "Invalid";
$lang["statusandrelationships"] = "Status and relationships";

# Lists
$lang["months_list"] = array("January","February","March","April","May","June","July","August","September","October","November","December");
$lang["false-true"] = array("False","True");

# Formatting
$lang["plugin_field_fmt"] = "%A (%B)"; // %A and %B are replaced by content defined by individual plugins. See, e.e., config_db_single_select in /include/plugin_functions.php


#Sharing
$lang["share"] = "Share";
$lang["share_selected"] = "Share selected";
$lang["sharecollection"] = "Share collection";
$lang["sharecollection-name"] = "Share collection - %collectionname"; # %collectionname will be replaced, e.g. Share Collection - Cars
$lang["share_theme_category"] = "Share featured collection category";
$lang["share_theme_category_subcategories"] = "Include featured collections in subcategories for external users?";
$lang["email_theme_category"] = "E-mail featured collection category";
$lang["generateurl"] = "Generate URL";
$lang["generateurls"] = "Generate URLs";
$lang["generateexternalurl"] = "Generate external URL";
$lang["generateexternalurls"] = "Generate external URLs";
$lang["generateurlinternal"] = "The below URL will work for existing users only.";
$lang["generateurlexternal"] = "The below URL will work for everyone and does not require a login.";
$lang["generatethemeurlsexternal"] = "The below URLs will work for everyone and do not require a login.";
$lang["showexistingthemeshares"] = "Show existing shares for featured collections in this category";
$lang["internalusersharing"] = "Internal user sharing";
$lang['share-links'] = 'Links';
$lang['share-existing-user-link'] = 'Existing user link';
$lang['share-external-link'] = 'External link';
$lang['share-email-failed'] = 'The email could not be sent.';
$lang['share-no-external-recipients'] = 'No external recipients currently have recorded access.';
$lang['share-add-custom-permissions'] = 'Add custom permissions';
$lang['share-open-access'] = 'Open access';
$lang['share-email-to-users'] = 'Email to users';
$lang['share-search-internal-hint'] = 'Search by name or email and select a recipient.';
$lang['share-search-hint'] = 'Search by name or email and select an existing user. For an external recipient, enter their email address and select +.';
$lang['share-selected-recipients'] = 'Selected recipients';
$lang['share-recipient-search'] = 'Search by name or email';
$lang["externalusersharing"] = "External user sharing";
$lang["externalusersharing-name"] = "External user sharing - %collectionname%"; # %collectionname will be replaced, e.g. External User Sharing - Cars
$lang["external"] = "External";
$lang["accesskey"] = "Access key";
$lang["sharedby"] = "Shared by";
$lang["sharedwith"] = "Shared with";
$lang["lastupdated"] = "Last updated";
$lang["lastused"] = "Last used";
$lang["noattachedusers"] = "No attached users.";
$lang["confirmdeleteaccess"] = "Are you sure you wish to delete this access key? Users that have been given access using this key will no longer be able to access this collection.";
$lang["confirmdeleteaccessresource"] = "Are you sure you wish to delete this access key? Users that have been given access using this key will no longer be able to access this resource.";
$lang["confirmdeleteaccessmulticol"] = "Are you sure you wish to delete these access keys? Users that have been given access using these keys will no longer be able to access the relevant collections.";
$lang["confirmdeleteaccessmultires"] = "Are you sure you wish to delete these access keys? Users that have been given access using these keys will no longer be able to access the relevant resources.";
$lang["confirmdeleteaccessmultimix"] = "Are you sure you wish to delete these access keys? Users that have been given access using these keys will no longer be able to access the relevant collections and resources.";
$lang["editingexternalshare"] = "Editing external share";
$lang["noexternalsharing"] = "No external URLs generated yet.";
$lang["sharedcollectionaddwarning"] = "Warning: This collection has been shared with external users. The resource you have added has now been made available to these users. Click 'share' to manage the external access for this collection.";
$lang["sharedcollectionaddwarningupload"] = "The selected collection has been shared with external users. The resources you upload will be made available to these users. Click 'share' in the bottom bar to manage the external access for this collection.";
$lang["confirmdeleteusercustomaccessresource"] = 'Are you sure you wish to delete custom access for this user?';

$lang["sharedcollectionaddblocked"] = "You are not permitted to add resources to a collection that has been shared with external users.";
$lang["restrictedsharecollection"] = "You have restricted access to one or more of the resources in this collection and therefore sharing is prohibited.";
$lang["selectgenerateurlexternal"] = "To create a URL that will work for external users (people that do not have a login) please choose the access level you wish to grant to the resources.";
$lang["selectgenerateurlexternalthemecat"] = "To create URLs that will allow access to external users (people that do not have a login) please choose the access level you wish to grant to the resources.";
$lang["externalselectresourceaccess"] = "If you are e-mailing external users, please select the level of access you would like to grant to this resource.";
$lang["externalselectresourceexpires"] = "If you are e-mailing external users, please select an expiry date for the generated URL.";
$lang["externalshareexpired"] = "Sorry, this share has expired and is no longer available.";
$lang["notapprovedsharecollection"] = "One or more resources in this collection are not active and therefore sharing is prohibited.";
$lang["notapprovedsharetheme"] = "Sharing is prohibited for at least one collection, because one or more resources is not active.";
$lang["notapprovedresources"] = "The following resources are not active and cannot be added to a shared collection: ";
$lang["notsharableresources"] = "The following resources are not shareable by this user and cannot be added to a shared collection: ";
$lang['error_generating_access_key'] = 'Could not generate an access key';
$lang['access_key_deleted'] = "Access key '%access_key' deleted";
$lang['email_error_user_list_not_valid'] = 'No valid notifications to send (users might not be approved)';
$lang['email_error_user_list_some_skipped'] = 'Skipped notifications for following users (users might not be approved)';


# New for 1.3
$lang["savesearchitemstocollection"] = "Save results to collection";
$lang["add_selected_to_collection"] = "Add selected to collection";
$lang["removeallresourcesfromcollection"] = "Remove all resources from this collection";
$lang["remove_selected_from_collection"] = "Remove selected from collection";
$lang['deleteallresourcesfromcollection'] = 'Delete all resources';
$lang['deleteselectedfromcollection'] = 'Delete selected resources';
$lang["deleteallsure"] = "Are you sure you wish to DELETE these resources? This will delete the resources themselves, not just remove them from this collection.";
$lang['deleteallselectedsure'] = 'Are you sure you wish to DELETE the selected resources? This will delete the resources themselves, not just remove them from these search results.';
$lang["batchdonotaddcollection"] = "(do not add to a collection)";
$lang["collectionsthemes"] = "Related featured and public collections";
$lang["recent"] = "Recent";

$lang["batchcopyfrom"] = "Copy the data below from resource with ID";
$lang["copy"] = "Copy";
$lang["zipall"] = "Download";
$lang["downloadzip"] = "Download collection as an archive";
$lang["collection_download_format"] = "Download file format";
$lang["collection_download_no_tar"] = "Standard archive download";
$lang["collection_download_use_tar"] = "TAR archive";
$lang["collection_download_tar_info"] = "TAR files will start downloading instantly. If you do not use this option you may find that your download is limited.";
$lang["collection_download_tar_started"] = "TAR files will start downloading shortly.";
$lang["collection_download_tar_applink"] = "Can't open TAR files? <a href='http://www.7-zip.org/download.html' target='_blank'>Get the open source 7-zip here</a>";
$lang["collection_download_include_alternatives"] = "Include alternative files?";
$lang["downloadsize"] = "Download size";
$lang["existingkeywords"] = "Existing keywords:";
$lang["extrakeywords"] = "Extra keywords";
$lang["leaderboard"] = "Leaderboard";
$lang["confirmeditall"] = "Are you sure you wish to save? This will overwrite the existing values(s) for the selected field(s) for all the resources in your current collection.";
$lang["confirm_edit_all_selected_resources"] = "Are you sure you wish to save? This will overwrite the existing values(s) for the selected field(s) for all the selected resources.";
$lang["confirmsubmitall"] = "Are you sure you wish to submit all for review? This will overwrite the existing values(s) for the selected field(s) for all the resources in your current collection and submit them all for review.";
$lang["confirmunsubmitall"] = "Are you sure you wish to unsubmit all from the review process? This will overwrite the existing values(s) for the selected field(s) for all the resources in your current collection and unsubmit them all from review.";
$lang["confirmpublishall"] = "Are you sure you wish to publish? This will overwrite the existing values(s) for the selected field(s) for all the resources in your current collection and publish them all for public viewing";
$lang["confirmunpublishall"] = "Are you sure you wish to unpublish these resources? This will overwrite the existing values(s) for the selected field(s) for all the resources in your current collection and remove them from public viewing";
$lang["collectiondeleteconfirm"] = "Are you sure you wish to delete this collection?";
$lang["hidden"] = "(hidden)";
$lang["requestnewpassword"] = "Request new password";

# New for 1.4
$lang["reorderresources"] = "Reorder resources within collection (hold and drag)";
$lang['resourcetypereordered'] = "Resource type position reordered";
$lang['resourcetypefieldreordered'] = "Resource type field position reordered";
$lang["addorviewcomments"] = "Add or view comments";
$lang["collectioncomments"] = "Collection comments";
$lang["collectioncommentsinfo"] = "Add a comment to this collection for this resource. This will only apply to this collection.";
$lang["comment"] = "Comment";
$lang["warningexpired"] = "Resource expired";
$lang["warningexpiredtext"] = "Warning! This resource has exceeded the expiry date. You must click the link below to enable the download functionality.";
$lang["warningexpiredok"] = "Enable resource download";
$lang["userrequestcomment"] = "Comment";
$lang["addresourcebatchbrowser"] = "Upload resources";

$lang["replaceresourcebatch"] = "Replace resource batch";
$lang["editmode"] = "Edit mode";
$lang["replacealltext"] = "Replace all text / option(s)";
$lang["findandreplace"] = "Find and replace";
$lang["prependtext"] = "Prepend text";
$lang["appendtext"] = "Append text / option(s)";
$lang["removetext"] = "Remove text / option(s)";
$lang["find"] = "Find";
$lang["andreplacewith"] = "...and replace with...";
$lang["relateallresources"] = "Relate all resources in this collection";
$lang["unrelateallresources"] = "Un-relate all resources in this collection";
$lang["relate_selected_resources"] = "Relate selected resources";
$lang['relateallresources_confirmation'] = 'All resources in this collection are now related';
$lang['unrelateallresources_confirmation'] = 'None of the resources in this collection are now related';

# New for 1.5
$lang["columns"] = "Columns";
$lang['select_columns'] = 'Select columns';
$lang["contactsheetconfiguration"] = "Contact sheet configuration";
$lang["contactsheet_data_field_value_limit"] = "Maximum characters per field";
$lang["contactsheet_data_toolong"] = "There is too much data to fit on one page. Please reduce the maximum characters per field, the amount of fields shown or choose an alternative page view";
$lang["thumbnails"] = "Thumbnails";
$lang["contactsheetintrotext"] = "Please select the configuration options you'd like for your contact sheet PDF. The preview will update automatically when you change your options. If you change the selected metadata fields or the order of resources in the collection you'll need to press the \"Update Preview\" button to update.<br />When you're ready, press \"Create\" to generate and download your contact sheet PDF.";
$lang["contactsheetintrotext_no_preview"] = 'Choose the settings for your contact sheet, then select "Create" to download the PDF.';
$lang["size"] = "Size";
$lang["orientation"] = "Orientation";
$lang["requiredfield"] = "This is a required field";
$lang["requiredfield_resource_type"] = "Resource type: This is a required field";
$lang["requiredfields"] = "Some fields have errors";
$lang["requiredfields-general"] = "Please complete all required fields";
$lang["requiredfields-status-required_fields"] = "Required fields must be completed to change status to %%STATUS%%. Please set the following fields and try again: %%FIELDS%%";
$lang["requiredantispam"] = "The anti-spam code has not been entered correctly, please try again";
$lang["expiredantispam"] = "The anti-spam code has expired, please try again";
$lang["viewduplicates"] = "View duplicate resources";
$lang["duplicateresources"] = "Duplicate resources";
$lang["duplicateresourcesfor"] = "Duplicate resources for ";
$lang["duplicateresourcefound"] = "Duplicates have been found within this upload, please consult the log below";
$lang["noresourcesfound"] = "No resources found";
$lang["userlog"] = "User log";
$lang["ipaddressrestriction"] = "IP address restriction (optional)";
$lang["searchfilteroverride"] = "Search filter override";
$lang["wildcardpermittedeg"] = "Wildcard permitted e.g.";

# New for 1.6
$lang["collection_download_original"] = "Original file";
$lang["newflag"] = "NEW!";
$lang['new-item'] = 'New';
$lang["link"] = "Link";
$lang["uploadpreview"] = "Upload preview image";
$lang['select_user_suggestion'] = 'Select a user from the suggestions.';
$lang["starttypingusername"] = "(start typing username / full name / group name)";
$lang["requestfeedback"] = "Request feedback<br />(you will be e-mailed the response)";
$lang["sendfeedback"] = "Send feedback";
$lang["feedbacknocomments"] = "You have not left any comments for the resources in the collection.<br />Click the speech bubble next to each resource to add comments.";
$lang["collectionfeedback"] = "Collection feedback";
$lang["collectionfeedbackemail"] = "You have received the following feedback:";
$lang["feedbacksent"] = "Your feedback has been sent.";
$lang["newarchiveresource"] = "Add single archived resource";
$lang["nocategoriesselected"] = "No categories selected";
$lang["showhidetree"] = "Show/hide tree";
$lang["clearall"] = "Clear all";
$lang["clearcategoriesareyousure"] = "Are you sure you wish to clear all selected options?";

$lang["archive"] = "Archive";
$lang["collectionviewhover"] = "See all resources in this collection";
$lang["collectioncontacthover"] = "Create a contact sheet with the resources in this collection";
$lang["original"] = "Original";

$lang["password_not_min_length"] = "The password must be at least ? characters in length";
$lang["password_not_min_alpha"] = "The password must have at least ? alphabetical (a-z, A-Z) characters";
$lang["password_not_min_uppercase"] = "The password must have at least ? upper case (A-Z) characters";
$lang["password_not_min_numeric"] = "The password must have at least ? numeric (0-9) characters";
$lang["password_not_min_special"] = "The password must have at least ? non alpha-numeric characters (!@$%&* etc.)";
$lang["password_matches_existing"] = "The entered password is the same as your existing password";
$lang["password_expired"] = "Your password has expired and you must now enter a new password";
$lang["done__password_changed"] = "Your password has been changed and you may now log in.";
$lang["max_login_attempts_exceeded"] = "You have exceeded the maximum number of login attempts. You must now wait ? minutes before you can attempt to log in again.";

$lang["newlogindetails"] = "Please find your new login details below."; # For new password mail
$lang["youraccountdetails"] = "Your account details"; # Subject of mail sent to user on user details save

$lang["copyfromcollection"] = "Copy from collection";
$lang["donotcopycollection"] = "Do not copy from a collection";

$lang["resourcesincollection"] = "resources in this collection"; # E.g. 3 resources in this collection
$lang["removefromcurrentcollection"] = "Remove from current collection";
$lang["archivedresource"] = "Archived resource";

$lang["managerelatedkeywords"] = "Related keywords";
$lang["keyword"] = "Keyword";
$lang["relatedkeywords"] = "Related Keywords";
$lang["matchingrelatedkeywords"] = "Matching related keywords";
$lang["newkeywordrelationship"] = "Create new relationship for keyword...";
$lang["searchkeyword"] = "Search keyword";
$lang["keywordfailedregexfilter"] = "Keyword failed expression validation";

$lang["exportdata"] = "Export system data";
$lang['exportdata-instructions'] = "This will export system configuration data from your system for troubleshooting purposes. All data (field options, usernames, emails and metadata etc.) will be obfuscated unless permitted by your server administrator.</br>Select the information you want to export and click 'Export'. An offline job will be created and you will receive a notification when your download is ready.";
$lang["exporttype"] = "Export type";
$lang["exportobfuscate"] = "Obfuscate exported data?";
$lang['export_separate_sql']  = "Create separate SQL export files for each database table?";
$lang['exportcollection'] = "Include resources and associated metadata from this collection ID. Leave blank if no data required";
$lang["exportcomplete"] = "Your system configuration export is ready";
$lang["exportfailed"] = "Your system configuration export failed. Please contact your system administrator";

$lang["managealternativefiles"] = "Alternative files";
$lang["managealternativefilestitle"] = "Alternative files";
$lang["alternativefiles"] = "Alternative files";
$lang["filetype"] = "File type";
$lang["filedeleteconfirm"] = "Are you sure you wish to delete this file?";
$lang["altfiledeletefail"] = "Unable to delete alternative file.";
$lang["altfilesdeletefail"] = "Unable to delete one or more alternative files.";
$lang["addalternativefile"] = "Add alternative file";
$lang["editalternativefile"] = "Edit alternative file";
$lang["description"] = "Description";
$lang["notuploaded"] = "Not uploaded";
$lang["uploadreplacementfile"] = "Upload replacement file";
$lang["backtomanagealternativefiles"] = "Back to manage alternative files";
$lang["alternatetype"] = "Alternative type";

$lang["resourceistranscoding"] = "Resource is currently being transcoded";

$lang["maxcollectionthumbsreached"] = "There are too many resources in this collection to display thumbnails. Thumbnails will now be hidden.";

$lang["ratethisresource"] = "How do you rate this resource?";
$lang["ratingthankyou"] = "Thank you for your rating.";
$lang["ratings"] = "ratings";
$lang["rating_lowercase"] = "rating";
$lang["ratingremovehover"] = "Remove your rating";
$lang["ratingremoved"] = "Your rating has been removed.";

$lang["cannotemailpassword"] = "You cannot e-mail the user their existing password as it is not stored (a cryptographic hash is stored instead).<br /><br />You must use the 'Suggest' button above which will generate a new password and enable the e-mail function.";

$lang["userrequestnotification1"] = "The User Login Request form has been completed with the following details:";
$lang["userrequestnotification2"] = "If this is a valid request, please visit the system at the URL below and create an account for this user.";
$lang["userrequestnotificationemailprotection1"] = "The User Login Request form has been completed with an existing email address and the following details:";
$lang["userrequestnotificationemailprotection2"] = "Please visit the system at the URL below to compare this request with the existing account.";
$lang["ipaddress"] = "IP Address";
$lang["userresourcessubmitted"] = "The following user contributed resources have been submitted for review:";
$lang["userresourcessubmittednotification"] = "This user has submitted resources for review.";
$lang["userresourcesapproved"] = "Your submitted resources have been approved:";
$lang["userresourcesunsubmitted"] = "The following user contributed resources have been unsubmitted, and no longer require review:";
$lang["userresourcesunsubmittednotification"] = "This user has changed the status of these resources so no longer require review.";
$lang["viewalluserpending"] = "View all user contributed resources pending review:";

# New for 1.7
$lang["installationcheck"] = "Installation check";
$lang["managefieldoptions"] = "Field options";
$lang["matchingresourcesheading"] = "Matching resources";
$lang["backtofieldlist"] = "Back to field list";
$lang["rename"] = "Rename";
$lang["showalllanguages"] = "Show all languages";
$lang["hidealllanguages"] = "Hide all languages";
$lang["clicktologinasthisuser"] = "Log in as this user";
$lang["clicktoviewlog"] = "View log";
$lang["addkeyword"] = "Add keyword";
$lang["selectedresources"] = "Selected resources";
$lang["phpextensions"] = "PHP extensions";

# Setup Script
$lang["setup-alreadyconfigured"] = "Your ResourceSpace installation is already configured.  To reconfigure, you may delete <pre>include/config.php</pre> and point your browser to this page again.";
$lang["setup-successheader"] = "Congratulations!";
$lang["setup-successdetails"] = "Your initial ResourceSpace setup is complete.  Be sure to check out 'include/config.default.php' for more configuration options.";
$lang["setup-successnextsteps"] = "Next steps:";
$lang["setup-successremovewrite"] = "You can now remove write access to 'include/'.";
$lang["setup-visitwiki"] = 'Visit the <a target="_blank" href="https://www.resourcespace.com/knowledge-base/">ResourceSpace Knowledge Base</a> for more information about customizing your installation.';
$lang["php-config-file"] = "PHP config: '%phpinifile'"; # %phpinifile will be replaced, e.g. PHP config: '/etc/php5/apache2/php.ini'
$lang["setup-checkconfigwrite"] = "Write access to config directory:";
$lang["setup-checkstoragewrite"] = "Write access to storage directory:";
$lang["setup-welcome"] = "Welcome to ResourceSpace";
$lang["setup-introtext"] = "This configuration script will help you setup ResourceSpace.  This process only needs to be completed once. Required items are marked with a <strong>*</strong>";
$lang["setup-checkerrors"] = "Pre-configuration errors were detected.<br />  Please resolve these errors and return to this page to continue.";
$lang["setup-errorheader"] = "There were errors detected in your configuration.  See below for detailed error messages.";
$lang["setup-warnheader"] = "Some of your settings generated warning messages.  See below for details.  This doesn't necessarily mean there is a problem with your configuration.";
$lang["setup-dbaseconfig"] = "Database configuration";
$lang["setup-mysqlerror"] = "There was an error with your MySQL settings:";
$lang["setup-mysqlerrorversion"] = "MySQL version should be 5 or greater.";
$lang["setup-mysqlerrorserver"] = "Unable to reach server.";
$lang["setup-mysqlerrorlogin"] = "Login failed. (Check username and password.)";
$lang["setup-mysqlerrordbase"] = "Unable to access database.";
$lang["setup-mysqlerrorperns"] = "Check user permissions.  Unable to create tables.";
$lang["setup-mysqltestfailed"] = "Test failed (unable to verify MySQL)";
$lang["setup-mysqlserver"] = "MySQL server";
$lang["setup-mysqlusername"] = "MySQL username";
$lang["setup-mysqlpassword"] = "MySQL password";
$lang["setup-mysqldb"] = "MySQL database";
$lang["setup-mysqlbinpath"] = "MySQL binary path";
$lang["setup-generalsettings"] = "General settings";
$lang["setup-baseurl"] = "Base URL";
$lang['setup-admin_fullname'] = 'Admin full name';
$lang['setup-admin_email'] = 'Admin e-mail';
$lang['setup-admin_username'] = 'Admin username';
$lang['setup-admin_password'] = 'Admin password';
$lang["setup-mysql_read_only_username"] = "MySQL read-only username";
$lang["setup-mysql_read_only_password"] = "MySQL read-only password";
$lang["setup-if_mysql_read_only_username"] = "The username used to connect to your MySQL server in read-only mode. This user must have SELECT rights only. It is optional and does NOT require rights to create tables or insert data.";
$lang["setup-emailfrom"] = "Email from address";
$lang["setup-emailnotify"] = "Email notify";
$lang["setup-spiderpassword"] = "Spider password";
$lang["setup-paths"] = "Paths";
$lang["setup-pathsdetail"] = "For each path, enter the path without a trailing slash to each binary.  To disable a binary, leave the path blank.  Any auto-detected paths have already been filled in.";
$lang["setup-applicationname"] = "Application name";
$lang["setup-download_filename_format"] = "Download file name format";
$lang["setup-if_mysqlserver"] = 'The IP address or <abbr title="Fully Qualified Domain Name">FQDN</abbr> of your MySQL server installation.  If MySql is installed on the same server as your web server, use "localhost".';
$lang["setup-if_mysqlusername"] = "The username used to connect to your MySQL server.  This user must have rights to create tables in the database named below.";
$lang["setup-if_mysqlpassword"] = $lang["setup-if_mysql_read_only_password"] = "The password for the MySQL username entered above.";
$lang["setup-if_mysqldb"] = "The Name of the MySQL database RS will use. (This database must exist.)";
$lang["setup-if_mysqlbinpath"] = "The path to the MySQL client binaries - e.g. mysqldump. NOTE: This is only needed if you plan to use the export tool.";
$lang["setup-if_baseurl"] = "The 'base' web address for this installation.  NOTE: No trailing slash.";
$lang['setup-if_admin_username'] = 'The username used to connect to ResourceSpace. This user will be the first user of the system.';
$lang['setup-if_admin_password'] = 'The password for the Admin username entered above.';
$lang["setup-if_emailfrom"] = "The address that emails from RS appear to come from.";
$lang["setup-if_emailnotify"] = "The email address to which resource/user/research requests are sent.";
$lang["setup-if_applicationname"] = "The name of your implementation / installation (e.g. 'MyCompany Resource System').";
$lang["setup-err_mysqlbinpath"] = "Unable to verify path.  Leave blank to disable.";
$lang["setup-err_baseurl"] = "Base URL is a required field.";
$lang["setup-err_baseurlverify"] = "Base URL does not seem to be correct (could not load license.txt).";
$lang["setup-err_path"] = "Unable to verify location of";
$lang["setup-err_phar_injection"] = "Potential Phar PHP Object Injection detected.";
$lang["setup-emailerr"] = "Not a valid email address.";
$lang["setup-admin_fullname_error"] = "You must complete the full name field";
$lang["setup-rs_initial_configuration"] = "ResourceSpace: Initial Configuration";
$lang["setup-include_not_writable"] = "'/include' not writable. Only required during setup.";
$lang["setup-binpath"] = "%bin Path"; #%bin will be replaced, e.g. "Imagemagick Path"
$lang["setup-begin_installation"] = "Begin installation!";
$lang["setup-smtp-settings"] = "SMTP Settings";
$lang["setup-if-usesmtp"] = "Use an external SMTP server for outgoing emails (e.g. Gmail). Uses PHPMailer";
$lang["setup-if-smtpsecure"] = "'', 'tls' or 'ssl'. For Gmail, 'tls' or 'ssl' is required.";
$lang["setup-if-smtphost"] = "Hostname, e.g. 'smtp.gmail.com'.";
$lang["setup-if-smtpport"] = "Port number, e.g. 465 for Gmail using SSL.";
$lang["setup-if-smtpauth"] = "Send credentials to SMTP server (false to use anonymous access)";
$lang["setup-if-smtpusername"] = "Username (full email address).";
$lang["setup-if-smtppassword"] = "Password";
$lang["setup-login_to"] = "Login to";
$lang["setup-configuration_file_output"] = "Configuration file output";
$lang["more-information"] = "More information";
$lang["setup-structuralplugins"] = "System templates";

# Collection log - actions
$lang["collectionlog"] = "Collection log";
$lang["collectionlogheader"] = "Collection log - %collection"; # %collection will be replaced, e.g. Collection Log - Default Collection
$lang["collectionlog-r"] = "Removed resource";
$lang["collectionlog-R"] = "Removed all resources";
$lang["collectionlog-D"] = "Deleted all resources";
$lang["collectionlog-d"] = "Deleted resource"; // this shows external deletion of any resources related to the collection.
$lang["collectionlog-a"] = "Added resource";
$lang["collectionlog-c"] = "Added resource (copied)";
$lang["collectionlog-m"] = "Added resource comment";
$lang["collectionlog-*"] = "Added resource rating";
$lang["collectionlog-S"] = "Shared collection with "; //  + notes field
$lang["collectionlog-E"] = "E-mailed collection to ";//  + notes field
$lang["collectionlog-s"] = "Shared resource with ";//  + notes field
$lang["collectionlog-T"] = "Stopped sharing collection with ";//  + notes field
$lang["collectionlog-t"] = "Stopped access to resource by ";//  + notes field
$lang["collectionlog-X"] = "Collection deleted";
$lang["collectionlog-b"] = "Batch transformed";
$lang["collectionlog-A"] = "Changed access to "; // +notes field
$lang["collectionlog-Z"] = "Collection downloaded";
$lang["collectionlog-U"] = "Allow users to modify";
$lang["collectionlog-e"] = "Edited"; // Generic edit
$lang["collectionlog-SEU"] = "Shared upload link externally";
$lang["collectionlog-EEU"] = "Edited external upload";
$lang['collectionlog-XK'] = "Deleted external access key";


$lang["viewuncollectedresources"] = "View resources not used in collections";

# Collection requesting
$lang["requestcollection"] = "Request collection";

# Metadata report
$lang["metadata-report"] = "Metadata report";

# Video Playlist
$lang["videoplaylist"] = "Video playlist";

$lang["collection"] = "Collection";
$lang["idecline"] = "I decline"; # For terms and conditions

$lang["mycollection_notpublic"] = "You cannot make your 'Default Collection' into a featured or public collection. Please create a new collection for this purpose.";

$lang["resourcemetadata"] = "Resource metadata";
$lang["columnheader-expires"] = $lang["expires"] = "Expires";
$lang["expires-date"] = "Expires: %date%"; # %date will be replaced, e.g. Expires: Never
$lang["never"] = "Never";

$lang["approved"] = "Approved";
$lang["notapproved"] = "Not approved";
$lang["disabled"] = "Disabled";

$lang["userrequestnotification3"] = "If this is a valid request, click the link to review the details and approve the user account.";

$lang["ticktoapproveuser"] = "You must set the status to approved if you wish to enable this account";

$lang["managerequestsorders"] = "Requests";
$lang["editrequestorder"] = "Edit request";
$lang["requestorderid"] = "Request ID";
$lang["viewrequesturl"] = "To view this request, click the link below:";
$lang["requestreason"] = "Reason for request";

$lang["resourcerequeststatus0"] = "Pending";
$lang["resourcerequeststatus1"] = "Approved";
$lang["resourcerequeststatus2"] = "Declined";

$lang["ppi"] = "PPI"; # (Pixels Per Inch - used on the resource download options list).

$lang["useasthemethumbnail"] = "Use this resource as a featured collection category thumbnail?";
$lang["sessionexpired"] = "You have been automatically logged out because you were inactive for more than 30 minutes. Please enter your login details to continue.";

$lang["resourcenotinresults"] = "The current resource is no longer within your active search results so next/previous navigation is not possible.";
$lang["publishstatus"] = "Save with publish status:";
$lang["addnewcontent"] = "New content (page, name)";
$lang["hitcount"] = "Hit count";
$lang["downloads"] = "Downloads";

$lang["addremove"] = "Select";
$lang["list_file_extension"] = "Extension";

##  Translations for standard log entries
$lang["all_users"] = "all users";
$lang["new_resource"] = "new resource";

$lang["invalidextension_mustbe"] = "Invalid extension, must be";
$lang["invalidextension_mustbe-extensions"] = "Invalid extension, must be %EXTENSIONS."; # Use %EXTENSIONS, %extensions or %Extensions as a placeholder. The placeholder will be replaced with the filename extensions, using the same case. E.g. "Invalid extension, must be %EXTENSIONS" -> "Invalid extension, must be JPG"
$lang["allowedextensions"] = "Allowed extensions";
$lang["allowedextensions-extensions"] = "Allowed extensions: %EXTENSIONS"; # Use %EXTENSIONS, %extensions or %Extensions as a placeholder. The placeholder will be replaced with the filename extensions, using the same case. E.g. "Allowed Extensions: %EXTENSIONS" -> "Allowed Extensions: JPG, PNG"

$lang["alternativebatchupload"] = "Upload alternative files";

$lang["confirmdeletefieldoption"] = "Are you sure you wish to DELETE this field option?";

$lang["cannotshareemptycollection"] = "This collection is empty and cannot be shared.";
$lang["cannotshareemptythemecategory"] = "This featured collection category contains no featured collections and cannot be shared.";

$lang["requestall"] = "Request all";
$lang["requesttype-email_only"] = $lang["resourcerequesttype0"] = "Email only";
$lang["requesttype-managed"] = $lang["resourcerequesttype1"] = "Managed request";

$lang["requestsent"] = "Your resource request has been submitted for approval ";
$lang["requestsenttext"] = "Your resource request has been submitted for approval and will be looked at shortly.";
$lang["requestupdated"] = "Your resource request has been updated ";
$lang["requestassignedtouser"] = "Your resource request has been assigned to % for approval.";
$lang["requestapprovedmail"] = "Your request has been approved. Click the link below to view and download the requested resources.";
$lang["requestapprovedmail_email"] = "[img_headerlogo]<br/><br/>[message]<br/>[expires]<br/><br/>Click the link below to view and download the requested resources.<br/><br/><a href='[url]'>[url]</a>";

$lang["requestdeclinedmail"] = "Sorry, your request for the resources in the collection below has been declined.";
$lang["requestdeclined_email"] = "[img_headerlogo]<br/><br/>[message]<br/><br/>Click the link below to view the requested resources.<br/><br/><a href='[url]'>[url]</a>";

$lang["resourceexpirymail"] = "The following resources have expired:";
$lang['resource_expiry_x_days'] = "A resource that you have previously downloaded expires in %X day(s)"; # %X should be replaced (it's a placeholder)
$lang["resourceexpiry"] = "Resource expiry";

$lang["requestapprovedexpires"] = "Your access to these resources will expire on";

$lang["pleasewaitsmall"] = "(please wait)";
$lang["removethisfilter"] = "(remove this filter)";

$lang["no_exif"] = "Do not import embedded EXIF/IPTC/XMP metadata for this upload";
$lang["difference"] = "Difference";
$lang["viewdeletedresources"] = "View deleted resources";
$lang["diskerror"] = "Quota exceeded";

$lang["nocookies"] = "A cookie could not be set correctly. Please make sure you have cookies enabled in your browser settings.";

$lang["selectedresourceslightroom"] = "Selected resources (Lightroom compatible list):";

# Plugins Manager
$lang['plugins-noneinstalled'] = "No plugins currently installed.";
$lang['plugins-noneavailable'] = "No plugins currently available.";
$lang['plugins-availableheader'] = 'Available plugins';
$lang['plugins-installedheader'] = 'Currently installed plugins';
$lang['plugins-search-results-header'] = 'Plugins search results';
$lang['plugins-author'] = 'Author';
$lang['plugins-version'] = 'Version';
$lang['plugins-instversion'] = 'Installed version';
$lang['plugins-icon'] = 'Icon';
$lang['plugins-deactivate'] = 'Uninstall';
$lang['plugins-confirm-uninstall'] = 'Are you sure you want to uninstall the %plugin plugin?';
$lang['plugins-moreinfo'] = 'Docs';
$lang['plugins-activate'] = 'Install';
$lang['plugins-purge'] = 'Purge configuration';
$lang['plugins-headertext'] = 'Plugins extend the functionality of ResourceSpace.';
$lang['plugins-legacyinst'] = 'Installed via config.php';
$lang['plugins-upload-title'] = 'Get configuration from file';
$lang['plugins-upload'] = 'Upload configuration';
$lang['plugins-getrsc'] = 'File to use:';
$lang['plugins-saveconfig'] = 'Save configuration';
$lang['plugins-saveandexit'] = 'Save and exit';
$lang['plugins-configvar'] = 'Sets configuration variable: $%cvn'; //%cvn is replaced by the name of the config variable being set
$lang['plugins-search-plugin-placeholder'] = 'Search plugins';
$lang['plugins-disabled-plugin-message'] = 'Disabled in configuration';

// Location Data
$lang['location-title'] = 'Location Data';
$lang['resource-view-location'] = 'Location';
$lang['attached-resources'] = 'Attached resources';
$lang['location-add'] = 'Add location';
$lang['location-edit'] = 'Edit location';
$lang['location-details'] = 'Use "Drag mode" to switch between pin positioning and panning. Use zoom controls to zoom in and out. Click Save to save pin position and zoom level.';
$lang['location-missing'] = "The following resources lack geolocation data and are not displayed on the map below.  Click on 'Add location' to edit the geolocation data for each resource listed in this table.";
$lang['maps-disabled'] = 'Maps disabled.';
$lang['mapadd-introtext'] = 'Pan and zoom to the map view of interest for this resource, then click the Add Marker button below the zoom control on the map left and click the map location where the resource is located.  Change the basemap using the upper right map button.  Save the map to a PNG file using the lower left map button.';
$lang['mapadd2-introtext'] = 'The blue marker indicates the location for the resource which can be moved by dragging.  Change the basemap using the upper right map button.  Save the map to a PNG file using the lower left map button.';
$lang['location-noneselected'] = 'No location selected';
$lang['location'] = 'Location';
$lang['mapzoom'] = 'Map zoom';
$lang['openstreetmap'] = 'OpenStreetMap';
$lang['google_terrain'] = 'Google terrain';
$lang['google_default_map'] = 'Google default map';
$lang['google_satellite'] = 'Google satellite';
$lang['marker'] = 'Marker';
$lang['markers'] = 'Markers';
$lang['map_configuration'] = 'Search Results Map';
$lang['map_introtext1'] = 'The map below shows resources from the search result that have a geolocation associated with them. The marker color is set to the resource type or a custom metadata field (key below the map). When markers would overprint other markers, green-colored clustering is used with a number indicating the number of clustered markers, zoom-in or double click a cluster.  Click on an individual marker to load a popup for that resource showing a preview image.  Click the preview image to load a window for that resource.  Hover over an individual marker for the geocoordinates.  Change the basemap using the upper right map button.  Save the map to a PNG file using the lower left map button.';
$lang['search_map_introtext'] = '';
$lang['edit_map_introtext'] = "Pan and zoom to the map view of interest, then click on the map to locate the resource location marker.  Save the most recent geolocation using the Save button and then click 'Back to resource edit or geolocate collection' to return.  To search for a specific location or geographic feature name, use the upper right search button.  Change the basemap using the upper right map layers button.  Save the map to a PNG file using the lower left map button.";
$lang['mapview'] = 'Map';
$lang['maptitle'] = 'Map view';
$lang['mapemptysearch'] = 'No search results.';
$lang['map_print_title'] = 'Search Results Map';
$lang['leaflet_mapdownload'] = 'Map Download';
$lang['geolocate_collection_map_text'] = 'The map below shows resources from this collection that have a geolocation associated with them. The marker color is set to the resource type or a custom metadata field (key below the map). When markers would overprint other markers, green-colored clustering is used with a number indicating the number of clustered markers, zoom-in or double click a cluster.  Click on an individual marker to load a popup for that resource showing a preview image.  Click the preview image to load a window for that resource.  Hover over an individual marker for the geocoordinates.  Change the basemap using the upper right map button.  Save the map to a PNG file using the lower left map button.';
$lang['location-validation-error'] = "Invalid location specified";
$lang['resource_type_marker_colour'] = "Map marker colour";

// Search map options.
$lang['map_options'] = 'Search Map Options';
$lang['legend_text'] = 'Resource Types:';
$lang['map_download'] = 'Download map as a PNG file, select a size to the right';

// OpenSteetMap basemap group.
$lang['map_osm_group'] = 'OpenStreetMap (OSM)';
$lang['map_osm'] = 'Default';
$lang['map_osmde'] = 'German Style';
$lang['map_osmfrance'] = 'OSM France';
$lang['map_osmch'] = 'OSM Switzerland';
$lang['map_osmbzh'] = 'OSM Luxembourg';
$lang['map_osmhot'] = 'Humanitarian';
$lang['map_osmmtb'] = 'Mountain Bike Map of Europe';
$lang['map_osmhikebike'] = 'Hike & Bike Map';
$lang['map_otm'] = 'OSM Topographic';

// Thunderforest basemap group.
$lang['map_tf_group'] = 'Thunderforest';
$lang['map_tfapi'] = 'API Code';
$lang['map_tfocm'] = 'OpenCycleMap (OCM)';
$lang['map_tftransport'] = 'Transport';
$lang['map_tftransportdark'] = 'Transport Dark';
$lang['map_tflandscape'] = 'Landscape';
$lang['map_tfoutdoors'] = 'Outdoors';
$lang['map_tfpioneer'] = 'Pioneer';
$lang['map_tfmobileatlas'] = 'Mobile Atlas';
$lang['map_tfneighbourhood'] = 'Neighbourhood';

// Hydda basemap group.
$lang['map_hydda_group'] = 'Hydda';
$lang['map_hyddafull'] = 'Default Map';
$lang['map_hyddabase'] = 'Base';

// Stamen basemap group.
$lang['map_stamen_group'] = 'Stamen';
$lang['map_stamentoner'] = 'Toner';
$lang['map_stamentonerlt'] = 'Toner Light';
$lang['map_stamentonerback'] = 'Toner Background';
$lang['map_stamenterrain'] = 'Terrain';
$lang['map_stamenterrainback'] = 'Terrain Background';
$lang['map_stamenrelief'] = 'Relief';
$lang['map_stamenwatercolor'] = 'Watercolor';

// ESRI basemap group.
$lang['map_esri_group'] = 'ESRI';
$lang['map_esristreet'] = 'Streets';
$lang['map_esridelorme'] = 'DeLorme';
$lang['map_esritopo'] = 'Topographic';
$lang['map_esriimagery'] = 'Imagery';
$lang['map_esriterrain'] = 'Terrain';
$lang['map_esrirelief'] = 'Shaded Relief';
$lang['map_esriphysical'] = 'Physical';
$lang['map_esriocean'] = 'Ocean';
$lang['map_esrinatgeo'] = 'National Geographic';
$lang['map_esrigray'] = 'Gray Canvas';

// NASA GIBS basemap group.
$lang['map_nasagibs_group'] = 'NASA GIBS';
$lang['map_nasagibscolor'] = 'Modis/Terra Color Imagery';
$lang['map_nasagibsfalsecolor'] = 'Modis/Terra False Color Imagery';
$lang['map_nasagibsnight'] = 'Night Imagery';

// Mapbox basemap group.
$lang['map_mapbox_group'] = 'Mapbox';
$lang['map_mapboxid'] = 'ID';
$lang['map_mapboxtoken'] = 'Access Token';
$lang['map_mapbox'] = 'Default Map';

// U.S. Geological Survey The National Map group.
$lang['map_usgs_group'] = 'The National Map';
$lang['map_usgstopo'] = 'US Topographic';
$lang['map_usgsimagery'] = 'US Imagery';
$lang['map_usgsimagerytopo'] = 'US Imagery & Topographic';

$lang["publiccollections"] = "Public collections";
$lang["viewmygroupsonly"] = "View my groups only";
$lang["usemetadatatemplate"] = "Use metadata template";
$lang["undometadatatemplate"] = "(undo template selection)";
$lang["usemetadatatemplatesure"] = "Are you sure you wish to apply this metadata template? This will clear the current data that has been entered.";
$lang["removemetadatatemplatesure"] = "Are you sure you wish to remove this metadata template? This will clear the current data that has been entered.";

$lang["accountemailalreadyexists"] = "An account with that e-mail address already exists";

$lang["backtothemes"] = "Back to featured collections";
$lang["downloadreport"] = "Download report";

#Bug Report Page
$lang['reportbug'] = "Prepare bug report for ResourceSpace team";
$lang['reportbug-detail'] = "The following information has been compiled for inclusion in the bug report.  You'll be able to change all values before submitting a report.";
$lang['reportbug-login'] = "NOTE: Click here to login to the bug tracker BEFORE clicking prepare.";
$lang['reportbug-preparebutton'] = "Prepare bug report";

$lang["antispam"] = "Anti-Spam";
$lang["enterantispamcode"] = "Please enter the following code";

$lang["groupaccess"] = "Access";
$lang["plugin-groupsallaccess"] = "This plugin is available to all groups";
$lang["plugin-groupsspecific"] = "This plugin is available to the selected groups only";

$lang["associatedcollections"] = "Associated collections";

$lang["previewpage"] = "Preview page";
$lang["nodownloads"] = "No downloads";
$lang["uncollectedresources"] = "Resources not used in collections";
$lang["nowritewillbeattempted"] = "No write will be attempted";
$lang["notallfileformatsarewritable"] = "Not all file formats are writable by exiftool";
$lang["filetypenotsupported"] = "%EXTENSION filetype not supported"; # Use %EXTENSION, %extension or %Extension as a placeholder. The placeholder will be replaced with the filename extension, using the same case. E.g. "%EXTENSION filetype not supported" -> "JPG filetype not supported"
$lang["exiftoolprocessingdisabledforfiletype"] = "Exiftool processing disabled for file type %EXTENSION"; # Use %EXTENSION, %extension or %Extension as a placeholder. The placeholder will be replaced with the filename extension, using the same case. E.g. "Exiftool processing disabled for file type %EXTENSION" -> "Exiftool processing disabled for file type JPG"
$lang["nometadatareport"] = "No metadata report";
$lang["metadatawritewillbeattempted"] = "Metadata write will be attempted.";
$lang["metadatatobewritten"] = "Metadata which will be written";
$lang["embeddedvalue"] = "Embedded value";
$lang["exiftooltag"] = "Exiftool tag";
$lang["error"] = "Error";
$lang["success"] = "Success";
$lang["exiftoolnotfound"] = "Could not find Exiftool";
$lang["exiftoolconflictingversions"] = "Conflicting versions of Exiftool detected";
$lang["existing_tags"] = "Existing Exiftool tags";
$lang["new_tags"] = "New Exiftool tags (which will be added upon download)";
$lang["date_of_download"] = "[Date of download]";
$lang["field_ref_and_name"] = "%ref% - %name%"; # %ref% and %name% will be replaced, e.g. 3 – Country
$lang['metadata-report-fits_section'] = 'FITS tags mapped';

$lang["indicateusage"] = "Please describe your planned use for this resource.";
$lang["usage"] = "Usage";
$lang["usagecomments"] = "Usage";
$lang["indicateusagemedium"] = "Usage medium";
$lang["usageincorrect"] = "You must describe the planned usage and select a medium";

$lang["savesearchassmartcollection"] = "Save search as smart collection";
$lang["smartcollection"] = "Smart collection";
$lang["dosavedsearch"] = "Do saved search";

$lang["all"] = "All";
$lang["backtoresults"] = "Back to results";
$lang["continuetoresults"] = "Continue to results";

$lang["usagebreakdown"] = "Usage breakdown";
$lang["usagetotal"] = "Total downloads";
$lang["usagetotalno"] = "Total number of downloads";
$lang["ok"] = "OK";

$lang["userratingstatsforresource"] = "User rating stats for resource";
$lang["average"] = "Average";
$lang["popupblocked"] = "The popup has been blocked by your browser.";
$lang["closethiswindow"] = "Close this window";

$lang["requestaddedtocollection"] = "This resource has been added to your current collection. You can request the items in your collection by clicking \'Request All\' on the collection bar below.";

$lang["subcategories"] = "Subcategories";
$lang["subcategory"] = "Subcategory";
$lang["back"] = "Back";

$lang["pleasewait"] = "Please wait...";

$lang["autorotate"] = "Autorotate images?";
$lang["user_pref_autorotate"] = "Automatically rotate images at upload?";

# Reports
$lang['run_report_on_search_results'] = "Run report on these results";
$lang['report_error_no_reports_supporting_search_results'] = "There are no reports which support being run on search results.";
# Report names (for the default reports)
$lang["report-keywords_used_in_resource_edits"] = "Keywords used in resource edits";
$lang["report-keywords_used_in_searches"] = "Keywords used in searches";
$lang["report-resource_download_summary"] = "Resource download summary";
$lang["report-resource_views"] = "Resource views";
$lang["report-resources_sent_via_e-mail"] = "Resources sent via e-mail";
$lang["report-resources_added_to_collection"] = "Resources added to collection";
$lang["report-resources_created"] = "Resources created";
$lang["report-resources_with_zero_downloads"] = "Resources with zero downloads";
$lang["report-resources_with_zero_views"] = "Resources with zero views";
$lang["report-resource_downloads_by_group"] = "Resource downloads by group";
$lang["report-resource_download_detail"] = "Resource download detail";
$lang["report-user_details_including_group_allocation"] = "User details including group allocation";
$lang["report-expired_resources"] = "Expired resources";
$lang['report_delete_periodic_email_link'] = 'To delete this report, click the link below:';
$lang['report_periodic_email_delete_title'] = 'Delete periodic email';
$lang['report_periodic_email_delete_confirmation'] = 'Please confirm you want to delete it';
$lang['deleted'] = 'Deleted';
$lang['report_periodic_email_deletion_confirmed'] = 'Periodic report has been deleted';
$lang['report_periodic_email_option_me'] = 'me';
$lang['report_periodic_email_option_all_users'] = 'all users';
$lang['report_periodic_email_option_selected_user_groups'] = 'selected user group(s)';
$lang['report_periodic_email_unsubscribe_title'] = 'Unsubscribe from periodic emails';
$lang['report_periodic_email_unsubscribe_confirmation'] = 'Please confirm you would like to unsubscribe';
$lang['report_periodic_email_report_attached'] = 'The report \'[report_title]\' is attached.';
$lang['report-select-required'] = "Please select a report";

#Column headers (for the default reports)
$lang["columnheader-keyword"] = "Keyword";
$lang["columnheader-entered_count"] = "Entered count";
$lang["columnheader-searches"] = "Searches";
$lang["columnheader-date_and_time"] = "Date / time";
$lang["columnheader-downloaded_by_user"] = "Downloaded by user";
$lang["columnheader-user_group"] = "User group";
$lang["columnheader-resource_title"] = "Resource title";
$lang["columnheader-title"] = "Title";
$lang["columnheader-downloads"] = "Downloads";
$lang["columnheader-group_name"] = "Group name";
$lang["columnheader-resource_downloads"] = "Resource downloads";
$lang["columnheader-views"] = "Views";
$lang["columnheader-added"] = "Added";
$lang["columnheader-creation_date"] = "Creation date";
$lang["columnheader-sent"] = "Sent";
$lang["columnheader-last_seen"] = "Last seen";

$lang["period"] = "Period";
$lang["lastndays"] = "Last ? days"; # ? is replaced by the system with the number of days, for example "Last 100 days".
$lang["specificdays"] = "Specific number of days";
$lang["specificdaterange"] = "Specific date range";

$lang["emailperiodically"] = "Create new periodic e-mail";
$lang["emaileveryndays"] = "E-mail this report every ? days to:";
$lang["newemailreportcreated"] = "A new periodic e-mail has been created. You can cancel this using the link at the bottom of the e-mail.";
$lang["unsubscribereport"] = "To unsubscribe from this report, click the link below:";
$lang["unsubscribed"] = "Unsubscribed";
$lang["youhaveunsubscribedreport"] = "You have been unsubscribed from the periodic report e-mail.";
$lang["sendingreportto"] = "Sending report to";
$lang["reportempty"] = "No matching data was found for the selected report and period.";
$lang["viauser"] = "via user";
$lang["expand"] = "Expand";
$lang["close"] = "Close";

# Installation Check
$lang["repeatinstallationcheck"] = "Repeat installation check";
$lang["shouldbeversion"] = "should be ? or greater"; # E.g. "should be 4.4 or greater"
$lang["phpinivalue"] = "PHP.INI value for '?'"; # E.g. "PHP.INI value for 'memory_limit'"
$lang['filestore'] = 'Filestore';
$lang['rs_ext_dependencies'] = 'ResourceSpace External Dependencies';
$lang["nowriteaccesstofilestore"] = " not writable";
$lang["writeaccesstoplugins"] = "Write access to /plugins";
$lang["nowriteaccesstoplugins"] = "/plugins folder not writable";
$lang["writeaccess_sql_log"] = "Write access to SQL log:";
$lang['write_access_to'] = 'Write access to ';
$lang["nowriteaccesstohomeanim"] = " is not writable. Check the folder permissions.";
$lang["blockedbrowsingoffilestore"] = "Blocked browsing of 'filestore' directory";
$lang["noblockedbrowsingoffilestore"] = "filestore folder appears to be browseable. Please remove 'Indexes' from Apache 'Options' list or disable the 'autoindex' module from Apache.";
$lang["php_extension_not_enabled"] = "PHP extension [extension] is not enabled";
$lang["execution_failed"] = "Unexpected output when executing %command command. Output was '%output'.";  # %command and %output will be replaced, e.g. Execution failed; unexpected output when executing convert command. Output was '[stdout]'.
$lang["exif_extension"] = "EXIF extension";
$lang["archiver_utility"] = "Archiver utility";
$lang["lastscheduledtaskexection"] = "Last scheduled task execution (days)";
$lang["executecronphp"] = "Relevance matching will not be effective and periodic e-mail reports will not be sent. Ensure <a href='../batch/cron.php'>batch/cron.php</a> is executed at least once daily via a cron job or similar.";
$lang["shouldbeormore"] = "should be ? or greater"; # E.g. should be 200M or greater
$lang["config_file"] = "(config: %file)"; # %file will be replaced, e.g. (config: /etc/php5/apache2/php.ini)
$lang['large_file_support_64_bit'] = 'Large file support (64 bit platform)';
$lang['large_file_warning_32_bit'] = 'WARNING: Running 32 bit PHP. Files larger than 2GB will not be supported.';
$lang['server_timezone_check'] = 'PHP timezone is the same as the one MySQL uses';
$lang['server_timezone_check_fail'] = 'PHP timezone is "%phptz%" and MySQL timezone is "%mysqltz%"';
$lang['server_apcu_check_fail'] = 'The php-apcu extension is not installed. Enable this to make uploads faster and more resilient';
$lang["error_suggest_apcu"] = "Please contact your system administrator to enable the php-apcu module";
$lang["upload_error_unknown"] = "An unexpected error was encountered. Please check that the filename is valid. If the problem persists please contact your system administrator";
$lang['upload_quota_busy'] = 'Another upload is being finalised. Please try again shortly.';

$lang["starsminsearch"] = "Stars (minimum)";
$lang["anynumberofstars"] = "Any number of stars";
$lang["star"] = "Star";
$lang["stars"] = "Stars";



$lang["permissions"] = "Permissions";

# System Setup Properties Pane
$lang["file_too_large"] = "File too large";
$lang["field_updated"] = "Field updated";
$lang["zoom"] = "Zoom";
$lang["deletion_instruction"] = "Leave blank and save to delete the file";
$lang["upload_file"] = "Upload file";
$lang["item_deleted"] = "Item deleted";
$lang["viewing_version_created_by"] = "Viewing version created by";
$lang["on_date"] = "on";
$lang["launchpermissionsmanager"] = "Launch permissions manager";
$lang["editgroupconfigoverrides"] = "Edit group config overrides";
$lang["confirm-deletion"] = "Are you sure you want to delete?";
$lang["accept_png_gif_only"] = "Only .png or .gif extensions accepted";
$lang["ensure_file_extension_match"] = "Ensure file and extension match";

# Permissions Manager
$lang["permissionsmanager"] = "Permissions manager";
$lang["backtogroupmanagement"] = "Back to group management";
$lang["copypermissions"] = "Copy the permissions from user group with ID";
$lang["confirmcopypermissions"] = "This will overwrite all the permissions currently defined for this user group. Are you sure?";
$lang["searching_and_access"] = "Searching / access";
$lang["metadatafields"] = "Metadata fields";
$lang["resource_creation_and_management"] = "Resource creation / management";
$lang["themes_and_collections"] = "Collections";
$lang["administration"] = "Administration";
$lang["other"] = "Other";
$lang["custompermissions"] = "Custom permissions";
$lang["searchcapability"] = "Search";
$lang["access_to_restricted_and_confidential_resources"] = "Can download restricted resources and view confidential resources<br>(normally admin only)";
$lang["restrict_access_to_all_available_resources"] = "Restrict access to all available resources";
$lang["restrict_access_to_workflow_state"] = "Restrict access to resources in workflow %workflow_state_name"; # %workflow_state_name is placeholder
$lang["can_make_resource_requests"] = "Can make resource requests";
$lang["show_watermarked_previews_and_thumbnails"] = "Show watermarked previews/thumbnails";
$lang["can_see_all_fields"] = "Can see all fields";
$lang["can_see_field"] = "Can see field";
$lang["can_edit_all_fields"] = "Can edit all fields<br>(for editable resources)";
$lang["can_edit_field"] = "Can edit field";
$lang["can_see_resource_type"] = "Can see resource type '%TYPE'";
$lang["restricted_access_only_to_resource_type"] = "Restricted access only to resource type";
$lang["restricted_upload_for_resource_of_type"] = "Restricted upload for resource of type";
$lang["deny_edit_resource_type"] = "Deny edit access to resource of type";
$lang["deny_edit_all_resource_types"] = "Deny edit access to all resource types except those specified by \"Can edit resources of type\" permissions";
$lang["can_edit_resource_type"] = "Can edit resources of type [resourcetype]. Ignored if \"Deny edit access to all resource types\" permission (see above) is not present";
$lang["edit_access_to_workflow_state"] = "Edit access to workflow state";
$lang["edit_access_to_access"] = "Edit access to access state '[state]'";
$lang["can_create_resources_and_upload_files-admins"] = "Can create resources / upload files<br>(admin users; resources go to 'Active' state)";
$lang["can_create_resources_and_upload_files-general_users"] = "Can create resources / upload files<br>(normal users; resources go to 'Pending Submission' state via My Contributions)";
$lang["can_upload_preview_images"] = "Can upload preview images";
$lang["can_delete_resources"] = "Can delete resources<br>(to which the user has write access)";
$lang["can_manage_archive_resources"] = "Can manage archive resources";
$lang["can_manage_alternative_files"] = "Can manage alternative files";
$lang["enable_bottom_collection_bar"] = "Enable bottom collection bar ('Lightbox')";
$lang["can_publish_collections_as_themes"] = "Can publish collections as featured collections";
$lang["can_see_all_theme_categories"] = "Can see all featured collection categories";
$lang["can_see_theme_category"] = "Can see featured collection category";
$lang["can_see_theme_sub_category"] = "Can see featured collection subcategory";
$lang["can_see_featured_collection"] = "Can see featured collection ";
$lang["display_only_resources_within_accessible_themes"] = "When searching, display only resources that exist within featured collections to which the user has access";
$lang["can_access_team_centre"] = "Can access the admin area";
$lang["can_manage_research_requests"] = "Can manage research requests";
$lang["can_manage_resource_requests"] = "Can manage resource requests";
$lang["can_manage_content"] = "Can manage content (intro/help text)";
$lang["can_bulk-mail_users"] = "Can bulk-mail users";
$lang["can_manage_users"] = "Can manage users";
$lang["can_manage_keywords"] = "Can manage keywords";
$lang["can_access_system_setup"] = "Can access the System Setup area";
$lang["can_change_own_password"] = "Can change own account password";
$lang["can_manage_users_in_children_groups"] = "Can manage users in children groups to the user's group only";
$lang["can_email_resources_to_own_and_children_and_parent_groups"] = "Can only message and share resources with other users in child, parent and own groups";
$lang["permission_nolock"] = "Disable locking of editable resources (locking is used to prevent resources being edited by other users)";
$lang["nodownloadcollection"] = "You do not have access to download any of the resources in this collection.";

$lang["progress"] = "Progress";
$lang["ticktodeletethisresearchrequest"] = "Tick to delete this request";

$lang["done"] = "Done.";

$lang['latlong'] = 'Lat / long';
$lang['geographicsearch'] = 'Geographic search';
$lang['geographicsearchresults'] = 'Geographic search results';
$lang['geographicsearchmissing'] = 'Geographic search criteria missing';
$lang['geographicsearch_help'] = 'Drag to select a search area';
$lang['search_results_overlimit'] =  "Too many resources found. Please refine your search to enable this view";
$lang["error-geotile-server-error"] = "Unable to retrieve tiles from your tile server.";

$lang["purge"] = "Purge";
$lang["purgeuserstitle"] = "Purge users";
$lang["purgeusers"] = "Purge users";
$lang["purgeuserscommand"] = "Delete user accounts that have been inactive for the last % months and were created prior to this period.";
$lang["purgeusersconfirm"] = "This will delete % user accounts. Are you sure?";
$lang["purgeusersconfirmdisable"] = "This will disable % user accounts. Are you sure?";
$lang["pleaseenteravalidnumber"] = "Please enter a valid number";
$lang["purgeusersnousers"] = "There are no users to purge.";

$lang["editallresourcetypewarning"] = "Warning: changing the resource type will delete any resource type specific metadata currently stored for the selected resources.";
$lang["editresourcetypewarning"] = "Warning: changing the resource type will delete any resource type specific metadata currently stored for this resource.";

$lang['geodragmode'] = 'Drag mode';
$lang['geodragmodearea'] = 'position pin';
$lang['geodragmodeareaselect'] = 'select search area';
$lang['geodragmodepan'] = 'pan';

$lang["substituted_original"] = "substituted original";
$lang["use_original_if_size"] = "Use original if selected size is unavailable?";

$lang["originals-available-0"] = "available"; # 0 (originals) available
$lang["originals-available-1"] = "available"; # 1 (original) available
$lang["originals-available-2"] = "available"; # 2+ (originals) available

$lang["inch-short"] = "in";
$lang["centimetre-short"] = "cm";
$lang["megapixel-short"] = "MP";
$lang["at-resolution"] = "@"; # E.g. 5.9 in x 4.4 in @ 144 PPI

$lang["deletedresource"] = "Deleted resource";
$lang["deletedresources"] = "Deleted resources";
$lang["nopreviewresources"] = "Resources without previews";
$lang["action-delete_permanently"] = "Delete permanently";

$lang["horizontal"] = "Horizontal";
$lang["vertical"] = "Vertical";

$lang["cc-emailaddress"] = "CC %emailaddress"; # %emailaddress will be replaced, e.g. CC [your email address]
$lang["list-recipients-label"] = "List all recipients in e-mail?";
$lang["list-recipients"] = "This message was sent to the following e-mail addresses:";

$lang["sort"] = "Sort";
$lang["sortcollection"] = "Sort collection";
$lang["emptycollection"] = "Remove all resources";
$lang["emptycollectionareyousure"] = "Are you sure you want to remove all resources from this collection?";

$lang["error-cannoteditemptycollection"] = "You cannot edit an empty collection.";
$lang["error-permissiondenied"] = "Permission denied.";
$lang["error-cant-request-all-are-open"] = "You cannot request all resources because you have access to download them all.";
$lang["error-editpermissiondenied"] = "You do not have edit permissions for some or all of the resources.";
$lang["error-permissions-login"] = "Please log in to access this page";
$lang["error-oldphp"] = "Requires PHP version %version or higher."; # %version will be replaced with, e.g., "5.2"
$lang["error-collectionnotfound"] = "Collection not found.";
$lang['error_fieldidnotfound'] = 'Field ID not found.';
$lang["error-csrf-verification"] = "CSRF verification";
$lang["error-csrf-verification-failed"] = "CSRF verification failed! Try reloading page.";
$lang["error-method-not_allowed"] = "Method Not Allowed.";
$lang["error-405-method-not_allowed"] = "405 Method Not Allowed.";
$lang["error-403-forbidden"] = "403 Forbidden.";
$lang["error-plugin-not-activated"] = "Plugin not installed";
$lang["error-failed-to-delete"] = "Failed to delete";
$lang["error-failed-to-move"] = "Failed to move";
$lang["error-type-mismatch"] = "Argument '%arg' must be of type %expected-type, %type given";
$lang["error-request-missing-key"] = "Request missing the '%key' parameter."; # %key will be replaced with the missing POST param name required
$lang["error-collection-unreadable"] = "Your user doesn't have read access to collection #%ref."; # %ref will be replaced with the actual collection ref
$lang['error-unable_to_register_filter'] = "Unable to register stream filter '%FILTER_NAME'! Filtering may not work properly.";
$lang['error-invalid_name'] = 'Invalid name';
$lang['error-unable_to_upload'] = 'Unable to upload files';

$lang["no-options-available"] = "No options available";
$lang["header-upload-subtitle"] = "Step %number: %subtitle"; # %number, %subtitle will be replaced, e.g. Step 1: Specify Default Content For New Resources
$lang["local_upload_path"] = "Local upload folder";
$lang["foldercontent"] = "Folder content";
$lang["intro-local_upload"] = "Select one or more files from the local upload folder and click 'Upload'. Once the files are uploaded they can be deleted from the upload folder.";
$lang["intro-single_upload"] = "Click  'Browse' to locate a file and then click  'Start upload'.";
$lang["intro-plupload"] = "Browse for files or drag and drop, then click 'Start upload'";
$lang["intro-plupload_upload-replace_resource"] = "Click 'Add files' to locate a file and then click 'Start upload'.";
$lang["intro-batch_edit"] = "Please specify the default upload settings and the default values for the metadata of the resources you are about to upload.";
$lang["upload_complete_processing"] = "File upload complete. Processing...";
$lang["upload_log_selected"] = "File selected";
$lang["upload_log_started"] = "Upload started";
$lang["upload_log_processing_complete"] = "Processing complete";
$lang["upload_finished_processing"] = "Completed processing. Files: %COUNT%. Errors: %ERRORS%";
$lang["plupload-maxfilesize"] = "The maximum allowed upload file size is %s.";
$lang["collections-1"] = "(<strong>1</strong> Collection)";
$lang["collections-2"] = "(<strong>%d</strong> Collections with <strong>%d</strong> items)"; # %number will be replaced, e.g. 3 Collections
$lang["total-collections-0"] = "<strong>Total: 0</strong> Collections";
$lang["total-collections-1"] = "<strong>Total: 1</strong> Collection";
$lang["total-collections-2"] = "<strong>Total: %number</strong> Collections"; # %number will be replaced, e.g. Total: 5 Collections
$lang["owned_by_you-0"] = "(<strong>0</strong> owned by you)";
$lang["owned_by_you-1"] = "(<strong>1</strong> owned by you)";
$lang["owned_by_you-2"] = "(<strong>%mynumber</strong> owned by you)"; # %mynumber will be replaced, e.g. (2 owned by you)

$lang["listresources"] = "Resources:";
$lang["action-log"] = "View log";


$lang["searchbypage"] = "Search page";
$lang["searchbyname"] = "Search name";
$lang["searchbytext"] = "Search text";
$lang["saveandreturntolist"] = "Save and return to list";
$lang["backtomanagecontent"] = "Back to manage content";
$lang["editcontent"] = "Edit content";

$lang['collection_download'] = 'Collection Download';
$lang["confirmcollectiondownload"] = "Please wait while we create the archive. This might take a while, depending on the total size of your resources.";
$lang["collectiondownloadinprogress"] = 'Please wait while we create the archive. This might take a while, depending on the total size of your resources.<br /><br />To continue working, you may  <a href=\"home.php\" target=\"_blank\">> Open a New Browser Window</a><br /><br />';
$lang["preparingzip"] = "Preparing...";
$lang["filesaddedtozip"] = "files copied";
$lang["fileaddedtozip"] = "file copied";
$lang["zipping"] = "Zipping";
$lang["zipcomplete"] = "Your Zip file download should have started. You may leave this page.";

$lang["starttypingkeyword"] = "Start typing keyword...";
$lang["createnewentryfor"] = "Create new entry for";
$lang["noentryexists"] = "No entry exists for";
$lang['inactive_entry_matched'] = 'Inactive entry matched for';

$lang["editresourcepreviews"] = "Edit Resource Previews";
$lang["can_assign_resource_requests"] = "Can assign resource requests to others";
$lang["can_be_assigned_resource_requests"] = "Can be assigned resource requests (also; can only see resource requests assigned to them in the Manage Resource Requests area)";

$lang["declinereason"] = "Reason for declining";
$lang["approvalreason"] = "Reason for approving";

$lang["requestnotassignedtoyou"] = "Sorry, this request is no longer assigned to you. It is now assigned to user %.";
$lang["requestassignedtoyou"] = "Resource request assigned to you";
$lang["requestassignedtoyoumail"] = "A resource request has been assigned to you for approval. Please use the link below to approve or deny the resource request.";

$lang["manageresources-overquota"] = "Resource management disabled - you have exceeded your disk usage quota";
$lang["searchitemsdiskusage"] = "Disk space used by results";
$lang["selected_items_disk_usage"] = "Disk space used by selected";
$lang['collection_disk_usage'] = 'Disk space used by all resources';
$lang["matchingresourceslabel"] = "Matching resources";

# CSV Export of Search results
$lang['csvExportResultsMetadata'] = 'CSV Export - metadata';
$lang['csvExportResultsMetadataPersonal'] = 'Only include data from fields expected to contain personal data';
$lang['csvExportResultsMetadataAll'] = 'Include data from all accessible fields e.g. technical metadata and detailed file information';
$lang['csvAddMetadataCSVToArchive'] = 'Include metadata CSV file to the archive?';

$lang["saving"] = "Saving...";
$lang["saved"] = "Saved";
$lang["changessaved"] = "Changes Saved";

$lang["resourceids"] = "Resource ID(s)";

$lang["warningrequestapprovalfield"] = "Warning - resource ID % - please take note of the following before approving";

$lang["yyyy-mm-dd"] = "YYYY-MM-DD";

$lang["resources-with-requeststatus0-0"] = "(0 pending)"; # 0 Pending
$lang["resources-with-requeststatus0-1"] = "(1 pending)"; # 1 Pending
$lang["resources-with-requeststatus0-2"] = "(%number pending)"; # %number will be replaced, e.g. 3 Pending
$lang["researches-with-requeststatus0-0"] = "(0 unassigned)"; # 0 Unassigned
$lang["researches-with-requeststatus0-1"] = "(1 unassigned)"; # 1 Unassigned
$lang["researches-with-requeststatus0-2"] = "(%number unassigned)"; # %number will be replaced, e.g. 3 Unassigned

$lang["byte-symbol"] = "B";
$lang["kilobyte-symbol"] = "KB";
$lang["megabyte-symbol"] = "MB";
$lang["gigabyte-symbol"] = "GB";
$lang["terabyte-symbol"] = "TB";
$lang["kilobyte-symbol-binary"] = "KiB";
$lang["megabyte-symbol-binary"] = "MiB";
$lang["gigabyte-symbol-binary"] = "GiB";
$lang["terabyte-symbol-binary"] = "TiB";

$lang["upload_files"] = "Upload files";
$lang["upload_files-to_collection"] = "Upload files (to the collection '%collection')"; # %collection will be replaced, e.g. Upload Files (to the collection 'Default Collection')

$lang["ascending"] = "Ascending";
$lang["descending"] = "Descending";
$lang["sort-type"] = "Sort type";
$lang["collection-order"] = "Collection order";
$lang["sort-method_default"] = "Default - Alphanumeric";
$lang["sort-method_dot-notation"] = "Accession number - dot notation";
$lang["save-error"] = "Error auto saving - please save manually";
$lang["save-error-invalid"] = "Error auto saving - please review the content and try again";
$lang["save-error-invalid-latlong"] = "Error auto saving - geolocation invalid, Use: latitude, longitude (e.g. 40.7128, -74.0060). Resource location has not been updated.";
$lang["save-error-invalid-lat"] = "Error auto saving - geo latitude invalid, must be between -90 and 90. Resource location has not been updated.";
$lang["save-error-invalid-long"] = "Error auto saving - geo longitude invalid, must be between -180 and 180. Resource location has not been updated.";
$lang["save-conflict-error"] = "Edit conflict. Please reload the page";
$lang["save-conflict-multiple"] = "Edit conflict. Please reload the page";
$lang["save-conflict-title"] = "Edit conflict";

$lang["theme_home_promote"] = "Promote on the home page?";
$lang["theme_home_page_text"] = "Home page text";
$lang["theme_home_page_image"] = "Home page image";
$lang["ref-title"] = "%ref - %title"; # %ref and %title will be replaced, e.g. 3 - Sunset

$lang["error-pageload"] = "Sorry, there has been an error loading this page. If you are performing a search please try refining your search query. If the problem persists please contact your system administrator";

$lang["copy-field"] = "Copy field";
$lang["copy-to-resource-type"] = "Copy to resource type";
$lang["copy-completed"] = "Copy completed. New field has ID ?.";

$lang["nothing-to-display"] = "Nothing to display.";
$lang["report-send-all-users"] = "Send the report to all active users?";

$lang["contactsheet-single"] = "1 per page";
$lang["contact_sheet-include_header_option"] = "Include header?";
$lang["contact_sheet-add_link_option"] = "Add clickable links to resource view page?";
$lang['contact_sheet_field_template'] = 'Select contact sheet metadata field template';
$lang["contact_sheet-field_name_option"] = 'Include field names with data?';
$lang['contact_sheet_field_template_fields'] = 'Displayed fields';
$lang['contact_sheet_select_fields'] = 'Select metadata fields to display on contact sheet';
$lang["contact_sheet-add_logo_option"] = "Add logo to top of each page?";
$lang["contact_sheet-single_select_size"] = "Image quality";
$lang['contact_sheet_footer_address'] = 'XXX MAIN STREET, CITY, ABC 123 - TEL: (111) 000-8888 - FAX: (000) 111-9999';
$lang['contact_sheet_footer_copyright'] = '&#0169; ResourceSpace. All Rights Reserved.';
$lang['contact_sheet_update_preview'] = 'Update Preview';
$lang["contact_sheet_pdf_failed"] = "The contact sheet could not be generated, Please contact your system administrator.";

$lang["caps-lock-on"] = "Warning! Caps Lock is on";
$lang["collectionnames"] = "Collection names";
$lang["findcollectionthemes"] = "Featured collections";
$lang["upload-options"] = "Upload options";
$lang["user-preferences"] = "Preferences";
$lang["allresources"] = "All Resources";

$lang["smart_collection_result_limit"] = "Smart collection: result count limit";

$lang["untaggedresources"] = "Resources with no %field data";

$lang["secureyouradminaccount"] = "Welcome! To secure your server, you are required to change the default password now.";
$lang["resources-all-types"] = "Resources of all types";
$lang["search-mode"] = "Search for...";
$lang["action-viewmatchingresults"] = "View matching results";
$lang["nomatchingresults"] = "No matching results";
$lang["matchingresults"] = "matching results"; # e.g. 17 matching results=======
$lang["resources"] = "Resources";
$lang["share-resource"] = "Share resource";
$lang["scope"] = "Scope";
$lang["downloadmetadata"] = "Download Metadata";
$lang["downloadingmetadata"] = "Downloading Metadata";
$lang["file-contains-metadata"] = "The file you are now downloading contains all of the Metadata for this resource.";
$lang["metadata"] = "Metadata";
$lang["textfile"] = "Text File";
$lang['pdffile'] = 'PDF File';
$lang['metadata-pdf-title'] = 'Metadata download for resource';

# Comments field titles, prompts and default placeholders
$lang['comments_box-title'] = "Comments";
$lang['comments_box-policy'] = "Comments Policy";
$lang['comments_box-policy-placeholder'] = "Please add text to comments_policy entry in the site text";       # only shown if Admin User and no policy set
$lang['comments_in-response-to'] = "in response to";
$lang['comments_respond-to-this-comment'] = "Reply";
$lang['comments_in-response-to-on'] = "on";
$lang['comments_anonymous-user'] = "Anonymous";
$lang['comments_submit-button-label'] = "Submit";
$lang['comments_submit-comment'] = "Submit comment";
$lang['comments_body-placeholder'] = "Add a comment. Use @(username) to tag people.";
$lang['comments_body-placeholder-anon'] = "Add a comment.";
$lang['comments_fullname-placeholder'] = "Your Name (required)";
$lang['comments_email-placeholder'] = "Your E-mail (required)";
$lang['comments_website-url-placeholder'] = "Website";
$lang['comments_flag-this-comment'] = "Flag";
$lang['comments_flag-has-been-flagged'] = "Comment flagged";
$lang['comments_flag-reason-placeholder'] = "Reason to flag comment";
$lang['comments_validation-fields-failed'] = "Please ensure all mandatory fields are correctly completed";
$lang['comments_block_comment_label'] = "block comment";
$lang['comments_flag-email-default-subject'] = "Notification of flagged comment";
$lang['comments_flag-email-default-body'] = "This comment has been flagged:";
$lang['comments_flag-email-flagged-by'] = "Flagged by:";
$lang['comments_flag-email-flagged-reason'] = "Reason for flagging:";
$lang['comments_hide-comment-text-link'] = "Delete";
$lang['comments_hide-comment-text-confirm'] = "Are you sure that you want to remove the text for this comment?";

# testing updated request emails
$lang["request_id"] = "Request ID:";
$lang["user_made_request"] = "The following user has made a request:";

$lang["download_collection"] = "Download Collection";

$lang["all-resourcetypes"] = "resources"; # Will be used as %resourcetypes% if all resourcetypes are searched.
$lang["all-collectiontypes"] = "collections"; # Will be used as %collectiontypes% if all collection types are searched.
$lang["resourcetypes-no_collections"] = "All %resourcetypes%"; # Use %RESOURCETYPES%, %resourcetypes% or %Resourcetypes% as a placeholder. The placeholder will be replaced with the resourcetype in plural (or $lang["all-resourcetypes"]), using the same case. E.g. "All %resourcetypes%" -> "All photos"
$lang["no_resourcetypes-collections"] = "All %collectiontypes%"; # Use %COLLECTIONTYPES%, %collectiontypes% or %Collectiontypes% as a placeholder. The placeholder will be replaced with the collectiontype (or $lang["all-collectiontypes"]), using the same case. E.g. "All %collectiontypes%" -> "All my collections"
$lang["resourcetypes-collections"] = "All %resourcetypes% and all %collectiontypes%"; # Please find the comments for $lang["resourcetypes-no_collections"] and $lang["no_resourcetypes-collections"]!
$lang["resourcetypes_separator"] = ", "; # The separator to be used when converting the array of searched resourcetype to a string. E.g. ", " -> "photos, documents"
$lang["collectiontypes_separator"] = ", "; # The separator to be used when converting the array of searched collections to a string. E.g. ", " -> "public collections, themes"
$lang["hide_view_access_to_workflow_state"] = "Block access to workflow state";
$lang["collection_share_status_warning"] = "Warning - this collection has resources in the following states, please check that these resources will be accessible to other users";
$lang["contactadmin"] = "Contact administrator";
$lang["contactadminintro"] = "Please enter your message and click 'Send'.";
$lang["contactadminemailtext"] = " has emailed you about a resource";
$lang['showgeolocationpanel'] = 'Show location information';
$lang['hidegeolocationpanel'] = 'Hide location information';
$lang["download_usage_option_blocked"] = "This usage option is not available. Please check with your administrator";

$lang["tagcloudtext"] = "With which metadata terms have people been tagging resources? The more a term has been used, the larger it appears in the cloud.<br /><br />You may also click on any term below to execute the search.";
$lang["tagcloud"] = "Tag Cloud";

$lang["email_link_expires_never"] = "This link will never expire.";
$lang['email_link_expires_date'] = "This link will expire on ";
$lang['email_link_expires_days'] = "Link expires: ";
$lang['expire_days'] = 'days';
$lang['expire_day'] = 'day';
$lang["collection_order_description"] = "Collection order";
$lang["view_shared_collections"] = "View shared collections";
$lang["shared_collections"] = "Shared collections";
$lang["internal"] = "Internal";
$lang["managecollectionslink"] = "Manage collections";
$lang["showcollectionindropdown"] = "Show in collection bar";
$lang["embedded_metadata"] = "Embedded metadata";
$lang["embedded_metadata_extract_option"] = "Extract";
$lang["embedded_metadata_donot_extract_option"] = "Do not extract";
$lang["embedded_metadata_append_option"] = "Append";
$lang["embedded_metadata_prepend_option"] = "Prepend";
$lang["embedded_metadata_custom_option"] = "Custom";
$lang["related_resource_confirm_delete"] = "This will remove the relationship but will not delete the resource. ";
$lang["batch_replace_filename_intro"] = "To replace a batch of resources you can upload files with names matching the unique resource IDs. Alternatively you can select a metadata field containing the file names and the system will look for a match with the uploaded file names to identify the file that needs to be replaced";
$lang["batch_replace_use_resourceid"] = "Match filenames with resource IDs";
$lang["batch_replace_filename_field_select"] = "Please select the field containing the file name.";
$lang["batch_replace_alternatives"] = "Replace original files or alternative files";
$lang["batch_replace_upload_resources"] = "Original files";
$lang["batch_replace_upload_alternatives"] = "Alternative files";
$lang["plupload_log_intro"] = "Upload summary - server time : ";
$lang["no_access_to_collection"] = "Sorry, you don't have access to this collection.";
$lang["internal_share_grant_access"] = "Grant open access to selected internal users?";
$lang["internal_share_grant_access_collection"] = "Grant open access to internal users (for resources that you can edit)?";

# For merging filename with title functionality:
$lang['merge_filename_title_question'] = 'Use filename in title (if no embedded title is found)?';
$lang['merge_filename_title_do_not_use'] = 'Do not use';
$lang['merge_filename_title_replace'] = 'Replace';
$lang['merge_filename_title_prefix'] = 'Prefix';
$lang['merge_filename_title_suffix'] = 'Suffix';
$lang['merge_filename_title_include_extensions'] = 'Include extensions?';
$lang['merge_filename_title_spacer'] = 'Spacer';

# For sending a collection with all the resources uploaded at one time:
$lang['send_collection_to_admin_emailedcollectionname'] = 'User submitted resources';
$lang['send_collection_to_admin_emailsubject'] = 'Collection uploaded by ';
$lang['send_collection_to_admin_usercontributedcollection'] = ' uploaded these resources as a whole collection';
$lang['send_collection_to_admin_additionalinformation'] = 'Additional information';
$lang['send_collection_to_admin_collectionname'] = 'Collection name: ';
$lang['send_collection_to_admin_numberofresources'] = 'Number of resources: ';

# User group management
$lang['user_group'] = "user group";
$lang['page-title_user_group_management'] = "User groups";
$lang['page-subtitle_user_group_management'] = "Use this section to add, remove and modify user groups.";
$lang['action-title_create_user_group_called'] = "Create user group called...";
$lang['action-title_filter_by_parent_group'] = "Parent user group filter";
$lang['action-title_filter_by_permissions'] = "Permissions filter";
$lang["fieldhelp-permissions_filter"] = "You may enter a single permission or comma separated permissions.  Partial permission names and wildcards are not allowed.  Permissions are case sensitive.";

$lang['group_download_limit_title'] = "Resource download limit. Set to 0 for no limit";
$lang['group_download_limit_period'] = "Download limit period (limit in last X days). Set to 0 for absolute download limit";
$lang['download_limit_error'] = "Your download limit has been reached.";
$lang['download_limit_collection_error'] = "This collection download would exceed your download limit.";
$lang['download_limit_summary'] = "You have downloaded [downloaded]/[limit] resources.";
$lang['download_limit_request_text'] = "Download limit reached: [downloaded]/[limit]";

# User group management edit
$lang['page-title_user_group_management_edit'] = "Edit user group";
$lang['page-subtitle_user_group_management_edit'] = "Use this section to modify user group properties.";
$lang["action-title_remove_user_group_logo"] = "Tick to remove user group logo";
$lang["action-title_remove_user_group_logo_dark"] = "Tick to remove user group logo - Dark";
$lang["action-title_see_wiki_for_user_group_advanced_options"] = "Please refer to the <a href='https://www.resourcespace.com/knowledge-base/systemadmin/advanced-user-group-options'>Knowledge Base</a> for further help with Advanced options.";

# admin web edit
$lang['page-title_web_edit'] = "Edit file";
$lang['page-subtitle_web_edit'] = "Use this section to directly edit files - use with caution.";

# User group permissions
$lang['page-title_user_group_permissions_edit'] = "Edit user group permissions";
$lang['page-subtitle_user_group_permissions_edit'] = "Use this section to modify user group permissions.";

# User group config
$lang["fieldtitle-usergroup_config"] = "Group overrides";
$lang["page-title_usergroup_config"] = "Edit group config overrides";
$lang["action-title_usergroup_override_detail"] = 'Any settings configured here will override the system defaults for users in this group.';

# Report management
$lang['page-title_report_management'] = "Report editor";
$lang['page-subtitle_report_management'] = "Use this section to modify system reports.";
$lang['action-title_create_report_called'] = "Create report called...";

# Report management edit
$lang['page-title_report_management_edit'] = "Edit report";
$lang['page-subtitle_report_management_edit'] = "Use this section to modify report contents.";
$lang["fieldtitle-tick_to_delete_report"] = "Tick to delete this report";
$lang["report_query_required"] = "Report query is required";

# size management
$lang['page-title_size_management'] = "Image sizes";
$lang['page-subtitle_size_management'] = "Use this section to modify sizes for downloads and previews.";
$lang['action-title_create_size_with_id'] = "Create size with " . $lang['property-id'] . "...";

# size management edit
$lang['page-title_size_management_edit'] = "Edit size";
$lang['page-subtitle_size_management_edit'] = "Use this section to modify size details.";
$lang["fieldtitle-tick_to_delete_size"] = "Tick to delete this size";

# Resource type management
$lang["resource_types_manage"]      = "Resource types";
$lang["resource_type_new"]          = "New resource type";
$lang["resource_type_field_new"]    = "New metadata field";

# Page Titles
$lang["page-title_login"]                       = "Login";
$lang["page-title_about"]                       = "About Us";
$lang["page-title_alternative_file"]            = "Alternative File";
$lang["page-title_alternative_files"]           = "Alternative Files";
$lang["page-title_annotate_pdf_config"]         = "Annotate PDF";
$lang["page-title_annotate_pdf_gen"]            = "Annotate PDF";
$lang["page-title_api_test"]                    = "API Test";
$lang["page-title_change_language"]             = "Change Language";
$lang["page-title_check"]                       = "Installation Check";
$lang["page-title_collection_comment"]          = "Collection Comments";
$lang["page-title_collection_copy_resources"]   = "Copy Collection Resources";
$lang["page-title_collection_download"]         = "Collection Download";
$lang["page-title_collection_edit"]             = "Edit Collection";
$lang["page-title_collection_edit_previews"]    = "Edit Collection Previews";
$lang["page-title_collection_email"]            = "Email Collection";
$lang["page-title_collection_feedback"]         = "Collection Feedback";
$lang["page-title_collection_log"]              = "Collection Log";
$lang["page-title_collection_manage"]           = "Manage Collections";
$lang["page-title_collection_public"]           = "Public Collections";
$lang["page-title_collection_request"]          = "Request Collection";
$lang["page-title_collection_set_category"]     = "Set Collection Category";
$lang["page-title_collections_featured"]        = "Featured Collections";
$lang["page-title_collection_share"]            = "Share Collection";
$lang["page-title_collections"]                 = "Collections";
$lang["page-title_contact"]                     = "Contact Us";
$lang["page-title_contactsheet_settings"]       = "Contact Sheet Configuration";
$lang["page-title_content"]                     = "Preview Site Content";
$lang["page-title_contribute"]                  = "Contributions";
$lang["page-title_csv_export_results_metadata"] = "CSV Export";
$lang["page-title_dash_tile"]                   = "Edit Dash tile";
$lang["page-title_done"]                        = "Done";
$lang["page-title_download"]                    = "Download";
$lang["page-title_download_progress"]           = "Download Progress";
$lang["page-title_download_usage"]              = "Download Usage";
$lang["page-title_edit_fields"]                 = "Edit Metadata Field";
$lang["page-title_edit"]                        = "Edit Resource";
$lang["page-title_geo_edit"]                    = "Edit Location";
$lang["page-title_geo_search"]                  = "Location Search";
$lang["page-title_graph"]                       = "Graph";
$lang["page-title_help"]                        = "Help";
$lang["page-title_home"]                        = "Dash";
$lang["page-title_job_details"]                 = "Offline Job Details";
$lang["page-title_log_entry"]                   = "Resource Log";
$lang["page-title_log"]                         = "Resource Log";
$lang["page-title_manage_external_shares"]      = "Manage Shares";
$lang["page-title_manage_jobs"]                 = "Manage Offline Jobs";
$lang["page-title_metadata_download"]           = "Download Metadata";
$lang["page-title_mp3_play"]                    = "Play Audio File";
$lang["page-title_no_uploads"]                  = "Uploading Unavailable";
$lang["page-title_preview"]                     = "Preview";
$lang["page-title_request_log"]                 = "Request Log";
$lang["page-title_requests"]                    = "Requests";
$lang["page-title_research_request"]            = "Research Request";
$lang["page-title_resource_collection_list"]    = "Collection List";
$lang["page-title_resource_email"]              = "Email Resource";
$lang["page-title_resource_request"]            = "Request Resource";
$lang["page-title_resource_share"]              = "Share Resource";
$lang["page-title_search_advanced"]             = "Advanced Search";
$lang["page-title_search_disk_usage"]           = "Disk Usage";
$lang["page-title_search"]                      = "Search";
$lang["page-title_setup"]                       = "Setup";
$lang["page-title_share_access"]                = "Share Access";
$lang["page-title_share_upload"]                = "Upload Share";
$lang["page-title_simple_search"]               = "Search";
$lang["page-title_system_down"]                 = "System Down";
$lang["page-title_terms"]                       = "Usage Terms";
$lang["page-title_themes"]                      = "Featured Collections";
$lang["page-title_upload_batch"]                = "Upload Resources";
$lang["page-title_upload_preview"]              = "Upload Preview";
$lang["page-title_upload_replace_batch"]        = "Batch Replace Resources";
$lang["page-title_user_password"]               = "Change Password";
$lang["page-title_user_ratings"]                = "User Rating Stats For Resource";
$lang["page-title_user_request"]                = "Request User";
$lang["page-title_video_player"]                = "Video Player";
$lang["page-title_view_alternative_files"]      = "View Alternative File";
$lang["page-title_view_metadata"]               = "View Resource Metadata";
$lang["page-title_view"]                        = "View Resource";
$lang["page-title_view_shares"]                 = "View Share";

$lang["page-title_admin_content_edit"] = "Edit Site Content";
$lang["page-title_admin_content"] = "Site Content";
$lang["page-title_admin_copy_field"] = "Copy Resource Type Field";
$lang["page-title_admin_download_config"] = "Download System Configuration";
$lang["page-title_admin_filter_edit"] = "Edit Filter";
$lang["page-title_admin_filter_manage"] = "Manage Filter";
$lang["page-title_admin_group_config_edit"] = "Edit User Group Config Overrides";
$lang["page-title_admin_group_management_edit"] = "Edit User Group";
$lang["page-title_admin_group_management"] = "User Groups";
$lang["page-title_admin_group_permissions"] = "Edit User Group Permissions";
$lang["page-title_admin_home"] = "System Menu";
$lang["page-title_admin_manage_field_options"] = "Manage Field Options";
$lang["page-title_admin_manage_slideshow"] = "Manage Slideshow";
$lang["page-title_admin_report_management_edit"] = "Edit Report";
$lang["page-title_admin_report_management"] = "Manage Reports";
$lang["page-title_admin_resource_type_edit"] = "Edit Resource Type";
$lang["page-title_admin_resource_type_field_edit"] = "Edit Resource Type Field";
$lang["page-title_admin_resource_type_fields"] = "Resource Type Fields";
$lang["page-title_admin_resource_types"] = "Resource Types";
$lang["page-title_admin_size_management_edit"] = "Edit Image Size";
$lang["page-title_admin_size_management"] = "Image Sizes";
$lang["page-title_admin_system_config"] = "System Configuration";
$lang["page-title_admin_system_log"] = "System Log";
$lang["page-title_admin_system_performance"] = "System Performance";
$lang["page-title_tabs"] = "Manage Tabs";

$lang["page-title_team_analytics_edit"] = "Edit Analytics Report";
$lang["page-title_team_analytics"] = "Analytics Report";
$lang["page-title_team_archive"] = "Archive Resources";
$lang["page-title_team_copy"] = "Copy Resource";
$lang["page-title_team_dash_admin"] = "Manage Dash";
$lang["page-title_team_dash_tile"] = "Dash Tiles";
$lang["page-title_team_dash_tile_special"] = "Create Special Dash Tile";
$lang["page-title_team_export"] = "Export System Data";
$lang["page-title_team_external_shares"] = "Manage External Shares";
$lang["page-title_team_home"] = "Admin Menu";
$lang["page-title_team_mail"] = "Send Bulk Mail";
$lang["page-title_team_plugins_groups"] = "Manage User Group Plugin Access";
$lang["page-title_team_plugins"] = "Manage Plugins";
$lang["page-title_team_related_keywords_edit"] = "Edit Related Keywords";
$lang["page-title_team_related_keywords"] = "Related Keywords";
$lang["page-title_team_report"] = "View Report";
$lang["page-title_team_request_edit"] = "Edit Request";
$lang["page-title_team_request"] = "Requests";
$lang["page-title_team_research_edit"] = "Edit Research Request";
$lang["page-title_team_research"] = "Research Request";
$lang["page-title_team_resource"] = "Resources Menu";
$lang["page-title_team_user_edit"] = "Edit User";
$lang["page-title_team_user"] = "Manage Users";
$lang["page-title_team_user_purge"] = "Purge Users";

$lang["page-title_user_actions"] = "User Actions";
$lang["page-title_user_api_session"] = "Remote System API Access";
$lang["page-title_user_change_password"] = "Change Password";
$lang["page-title_user_dash_admin"] = "Manage User Dash";
$lang["page-title_user_home"] = "User Menu";
$lang["page-title_user_message"] = "User Message";
$lang["page-title_user_messages"] = "User Messages";
$lang["page-title_user_preferences"] = "User Preferences";
$lang["page-title_user_profile_edit"] = "My Profile";
$lang["page-title_user_profile"] = "User Profile";


##########################################################################################
# Non page-specific items that need to be merged above when system admin project completed
##########################################################################################

$lang["admin_advanced_field_properties"] = "Advanced field properties";
$lang["admin_delete_field_confirm"] = "There are [affected_resources] resource(s) with data in this field. Some of the affected resource IDs are listed below. The metadata associated with this field will be lost if you continue. Are you sure you want to proceed with deletion?";
$lang["admin_delete_field_error"] = "Unable to delete field. Please contact your system administrator. This field is used for the following configuration options:-";
$lang["admin_delete_field_error_scopes"] = "Unable to delete field. Please contact your system administrator. This field is still used in these scopes: ";
$lang["admin_resource_type_create"] = "Create resource type called...";
$lang["admin_resource_type_field"] = "Metadata field";
$lang["admin_resource_type_field_count"] = "Metadata fields";
$lang["admin_resource_type_field_create"] = "Create metadata field called...";
$lang["admin_resource_type_field_reorder_information"] = "To amend the display order, rearrange the rows in the table by dragging and dropping.";
$lang["admin_resource_type_field_reorder_information_normal_order"] = "Reordering is only available when Resource type 'All' is selected.";
$lang["admin_resource_type_field_reorder_information_tab_order"] = "Reordering is only available when viewing all fields in display order.";
$lang["admin_resource_type_field_reorder_mode"] = "Show in display order to enable reordering of fields using drag and drop";
$lang["admin_resource_type_field_reorder_mode_all"] = "Show all fields in display order to enable reordering of fields using drag and drop";
$lang["admin_resource_type_field_reorder_select_restype"] = "Select 'All' for Resource Type in order to enable reordering ";
$lang["admin_resource_type_field_reorder_select_enable_reordering"] = "Select 'Show in display order' to enable reordering";
$lang["admin_resource_type_fields"] = "Metadata fields";
$lang["admin_resource_type_field_migrate_data_prompt"] = "Do you want to migrate existing data?";
$lang["admin_resource_type_field_cannot_migrate_data_prompt"] = "Resource data cannot be migrated from a fixed list field to a text field. Do you want to continue?";
$lang["admin_resource_type_field_migrate_data"] = "Migrate free text data to fixed list options";
$lang["admin_resource_type_field_migrate_delete_data"] = "Delete redundant data after migration?";
$lang["admin_resource_type_field_migrate_dry_run"] = "Run without changing any data?";
$lang["admin_resource_type_field_migrate_separator"] = "Separator e.g. ,  - ; :";
$lang["admin_resource_type_field_no_action"] = "No action required, node names already set";
$lang["admin_resource_type_reorder_information_tab_order"] = "Reordering is only available when viewing resource types in display order.";
$lang["admin_resource_type_reorder_mode"] = "Show in display order to enable reordering of resource types using drag and drop ";
$lang["admin_resource_type_tab_info"] = "Setting a tab name means that related resources of this type will be displayed in that tab along with the metadata. The resource type will effectively be part of the \$related_type_show_with_data array). This setting requires that tabs are correctly set for all fields.";
$lang["admin_report_create"] = "Create report called...";
$lang["action_copy_report"] = "Copy report";
$lang["copy_of"] = "Copy of";
$lang["fieldhelp-add_to_config_override"] = "Select config override to view help";
$lang["fieldhelp-no_config_override_help"] = "There is no help for this config item";
$lang["fieldhelp-tick_to_delete_group"] = "You are not allowed to delete user groups that contain active users or are the parent of other groups";
$lang["fieldtitle-add_to_config_override"] = "Add to config override";
$lang["fieldtitle-advanced_options"] = "Advanced options";
$lang["fieldtitle-derestrict_filter"] = "Derestrict filter";
$lang["fieldtitle-group_logo"] = "Group specific logo";
$lang["fieldtitle-group_logo_replace"] = "Replace group specific logo";
$lang["fieldtitle-group_logo_dark"] = "Group specific logo - Dark";
$lang["fieldtitle-group_logo_dark_replace"] = "Replace group specific logo - Dark";
$lang["fieldtitle-tick_to_delete_group"] = "Tick to delete this group";
$lang["property-contains"] = "Contains";
$lang["property-groups"] = "Groups";
$lang["property-user_group"] = "User group";
$lang["property-user_group_parent"] = "Parent user group";
$lang["property-user_group_remove_parent"] = "(remove parent)";
$lang["resource_type_delete_confirmation"] = "There are [resource_count] resource(s) of this type.";
$lang["resource_type_delete_assoc_rtf_confirm"] = "There are %COUNT metadata field(s) associated with this resource type.";
$lang["resource_type_delete_select_new"] = "Please select the resource type that these will be switched to.";
$lang["resourcetype-global_field"] = "Global";
$lang["search_title_hasdata"] = "Resources with data in field";
$lang["search_title_empty"] = "Resources with no data in field";
$lang["show_resources"] = "Show resources";
$lang["team_user_contributions"] = "Contributions";
$lang["team_user_view_contributions"] = "View contributions";
$lang['action-title_apply'] = "Apply";
$lang['property-orphaned'] = "Orphaned";
$lang['admin_field_deleted'] = "Deleted field";
$lang['action-move-up'] = 'Move up';
$lang['action-move-down'] = 'Move down';
$lang['action-move-to'] = 'Move to';
$lang['delete_user_group_checkbox_alert_message'] = 'Please note this action will also delete all content text that was relevant to this user group. There are [recordscount] records found in Manage Content.';



$lang["about__about"] = "Your about text goes here.";
$lang["admin_home__introtext"] = "Welcome to the system area. Use the links below to administer user groups, resource types, metadata fields, filters, report editing, image sizes and more.";
$lang["all__comments_flag_notification_email_body"] = "";
$lang["all__comments_flag_notification_email_subject"] = "";
$lang["all__comments_policy"] = "";
$lang["all__comments_removal_message"] = "";
$lang["all__emailbulk"] = "<br /><br />\n[text]<br /><br />\n[text_footer]\n";
$lang["all__emailcollection"] = "<br />\n[fromusername] [lang_emailcollectionmessage] <br /><br /> \n[lang_message] : [message]<br /><br /> \n[lang_clicklinkviewcollection] [list]\n";
$lang["all__emailcollectionexternal"] = "<br />\n[fromusername] [lang_emailcollectionmessageexternal] <br /><br /> \n[lang_message] : [message]<br /><br /> \n[lang_clicklinkviewcollection] [list]\n";
$lang["all__emailcontactadmin"] = "<br />[fromusername] ([emailfrom])[lang_contactadminemailtext]<br /><br />[message]<br /><br /><a href=\"[url]\">[embed_thumbnail]</a><br /><br />[text_footer]";
$lang["all__emaillogindetails"] = "<br />\n[welcome]<br /> \n[lang_newlogindetails]<br /><br /> \n[lang_username] : [username] <br /><br />\n<a href=\"[url]\">[url]</a><br /><br />\n[text_footer]\n";
$lang["all__emailnewresearchrequestwaiting"] = "<br />\n[username] ([userfullname] - [useremail])\n[lang_haspostedresearchrequest]<br /><br />\n[lang_nameofproject]:[name]<br /><br />\n[lang_descriptionofproject]:[description]<br /><br />\n[lang_deadline]:[deadline]<br /><br />\n[lang_contacttelephone]:[contact]<br /><br />\n[lang_finaluse]: [finaluse]<br /><br />\n[lang_shaperequired]: [shape]<br /><br />\n[lang_noresourcesrequired]: [noresources]<br /><br />\n<a href=\"[url]\">[url]</a><br /><br />\n<a href=\"[teamresearchurl]\">[teamresearchurl]</a><br /><br />\n[text_footer]\n";
$lang["all__emailnotifyresourcesapproved"] = "<br />\n[lang_userresourcesapproved]\n[list] <br />\n[lang_viewcontributedsubittedl] <br /><br /> \n<a href=\"[url]\">[url]</a><br /><br />\n[text_footer]\n";
$lang["all__emailnotifyresourcessubmitted"] = "<br />\n[lang_userresourcessubmitted]\n[list] <br />\n[lang_viewalluserpending] <br /><br /> \n<a href=\"[url]\">[url]</a><br /><br />\n[text_footer]\n";
$lang["all__emailnotifyresourcesunsubmitted"] = "<br />\n[lang_userresourcesunsubmitted]\n[list] <br />\n[lang_viewalluserpending] <br /><br /> \n<a href=\"[url]\">[url]</a><br /><br />\n[text_footer]\n";
$lang["all__emailresearchrequestassigned"] = "<br />\n[lang_researchrequestassignedmessage]<br /><br />\n[text_footer]\n";
$lang["all__emailresearchrequestcomplete"] = "<br />\n[lang_researchrequestcompletemessage] <br /><br /> \n[lang_clicklinkviewcollection] <br /><br /> \n<a href=\"[url]\">[url]</a><br /><br />\n[text_footer]\n";
$lang["all__emailresource"] = "<br />\n[fromusername] [lang_hasemailedyouaresource]<br /><br />\n[message]<br /><br />\n<a href=\"[url]\">[embed_thumbnail]</a><br /><br />\n[lang_clicktoviewresource]<br /><a href=\"[url]\">[resourcename] - [url]</a><br /><br />\n[text_footer]\n";
$lang["all__emailresourcerequest"] = "<br />\n[lang_username] : [username] <br />\n[list] <br />\n[details]<br /><br />\n[lang_clicktoviewresource] <br /><br />\n<a href=\"[url]\">[url]</a>\n";
$lang["all__footer"] = "Powered by <a target=\"_blank\" href=\"https://www.resourcespace.com/\">ResourceSpace Open Source Digital Asset Management</a>";
$lang["all__researchrequest"] = "Let our resources team find the resources you need.";
$lang["change_language__introtext"] = "Please select your language below.";
$lang['collection_download__write_metadata_on_download_label'] = 'Embed resource metadata in the downloaded file(s)? Enabling this will slow down your download.';
$lang["collection_edit__introtext"] = "Organise and manage your work by grouping resources together. Create collections to suit your way of working.\n\n<br />\n\nAll the collections in your list appear in the 'My Collections' panel at the bottom of the screen\n\n<br /><br />";
$lang["collection_email__introtext"] = "Please complete the form below.<br />The recipients will receive an email or system message containing links to the collections rather than file attachments so they can choose and download the appropriate resources.";
$lang["collection_email__introtextthemeshare"] = "Complete the form below to e-mail the featured collections in this featured collection category. The recipients will receive an email containing links to each of the featured collections.";
$lang["collection_manage__findpublic"] = "Public collections are groups of resources made widely available by users of the system. Enter a collection ID, or all or part of a collection name or username to find public collections. Add them to your list of collections to access the resources.";
$lang["collection_manage__introtext"] = "Organise and manage your work by grouping resources together. Create 'Collections' to suit your way of working. You may want to group resources under projects that you are working on independently, share resources amongst a project team or simply keep your favourite resources together in one place. All the collections in your list appear in the 'My Collections' panel at the bottom of the screen.";
$lang["collection_manage__newcollection"] = "To create a new collection, enter a short name.";
$lang["collection_public__introtext"] = "Public collections are created by other users.";
$lang["contact__contact"] = "Your contact details here.";
$lang["contribute__introtext"] = "You can contribute your own resources. When you initially create a resource it is in the \"Pending Submission\" status. When you have uploaded your file and edited the fields, set the status field to \"Pending Review\". It will then be reviewed by the resources team.";
$lang["done__collection_email"] = "An email containing a link to the collection has been sent to the users you specified.";
$lang["done__deleted"] = "The resource has been deleted.";
$lang["done__research_request"] = "A member of the research team will be assigned to your request. We'll keep in contact via email throughout the process, and once we've completed the research you'll receive an email with a link to all the resources that we recommend.";
$lang["done__resource_email"] = "An email containing a link to the resource has been sent to the users you specified.";
$lang["done__resource_request"] = "Your request has been submitted and we will be in contact shortly.";
$lang["done__user_password"] = "An e-mail containing your username and password has been sent.";
$lang["done__user_request"] = "Your request for a user account has been sent. Your login details will be sent to you shortly.";
$lang["download_click__introtext"] = "To download the resource file, right click the link below and choose \"Save As...\". You will then be asked where you would like to save the file. To open the file in your browser simply click the link.";
$lang["download_progress__introtext"] = "Your download will start shortly. When your download completes, use the links below to continue.";
$lang["download_progress__files_introtext"] = "Your download should start shortly. You can return to Files while it downloads.";
$lang["downloadfile_nofile"] = "The file requested was not found.";
$lang["edit__batch"] = "";
$lang["edit__multiple"] = "Please select which fields you wish to overwrite. Fields you do not select will be left untouched.";
$lang["help__introtext"] = '<p>Get the most out of ResourceSpace. The Knowledge Base will help you use the system and the resources more effectively.</p><p><a href="https://www.resourcespace.com/knowledge-base/" target="_blank" rel="noopener noreferrer">ResourceSpace Knowledge Base</a></p>';
$lang["home__restrictedtext"] = "Please click on the link that you were e-mailed to access the resources selected for you.";
$lang["home__restrictedtitle"] = "Welcome to ResourceSpace [ver]";
$lang["home__welcometext"] = "The leading open source enterprise digital asset management system.";
$lang["home__welcometitle"] = "Welcome to ResourceSpace [ver]";
$lang["login__welcomelogin"] = "Welcome to ResourceSpace. Please log in.";
$lang["local_tz"] = "Local time zone";
$lang["research_request__introtext"] = "Our professional researchers are here to assist you in finding the very best resources for your projects. Complete this form as thoroughly as possible so we're able to meet your criteria accurately. <br /><br />A member of the research team will be assigned to your request. We'll keep in contact via email throughout the process, and once we've completed the research you'll receive an email with a link to all the resources that we recommend.  ";
$lang["resource_email__introtext"] = "Quickly share this resource with other users by email. A link is automatically sent out. You can also include any message as part of the email.";
$lang["resource_request__introtext"] = "Your request is almost complete. Please include the reason for your request so we can respond efficiently.";
$lang["search_advanced__introtext"] = "<strong>Search Tip</strong><br />Any section that you leave blank, or unticked will include ALL those terms in the search. For example, if you leave all the country boxes empty, the search will return results from all those countries. If you select only 'Algeria' then the results will ONLY contain resources from 'Algeria'. ";
$lang["team_archive__introtext"] = "To edit individual archive resources, simply search for the resource, and click edit in the 'Resource Tool' panel on the resource screen. All resources that are ready to be archived are listed Resources Pending list. From this list it is possible to add further information and transfer the resource record into the archive. ";
$lang["team_content__introtext"] = "";
$lang["team_copy__introtext"] = "Enter the ID of the resource you would like to copy. Only the resource data will be copied - any uploaded file will not be copied.";
$lang["team_home__introtext"] = "Welcome to the admin area. Use the links below to administer resources, respond to resource requests, manage users, dash tiles, external shares, analytics and more.";
$lang["team_report__introtext"] = "Please choose a report and a date range. The report can be opened in Microsoft Excel or similar spreadsheet application.";
$lang["team_report__err_report_too_long"] = "The report is too big to display and was truncated, please download it instead!";
$lang["team_research__introtext"] = "Organise and manage 'Research Requests'. <br /><br />Choose 'edit research' to review the request details and assign the research to a team member. It is possible to base a research request on a previous collection by entering the collection ID in the 'edit' screen. <br /><br />Once the research request is assigned, choose 'edit collection' to add the research request to 'Default collection' panel. Using the standard tools, it is then possible to add resources to the research. <br /><br />Once the research is complete, choose 'edit research',  change the status to complete and an email is automatically  sent to the user who requested the research. The email contains a link to the research and it is also automatically added to their 'Default Collection' panel.";
$lang["team_resource__introtext"] = "Add individual resources or batch upload resources. To edit individual resources, simply search for the resource, and click edit in the 'Resource Tool' panel on the resource screen.";
$lang["team_stats__introtext"] = "Charts are generated on demand based on live data. Tick the box to print all charts for your selected year.";
$lang["team_user__introtext"] = "Use this section to add, remove and modify users.";
$lang['team_user__confirm-deletion'] = "Are you sure you want to permanently delete this user?";
$lang["terms__introtext"] = "Before you proceed you must accept the terms and conditions.\n\n";
$lang["terms__terms"] = "Your terms and conditions go here.";
$lang["terms__upload_terms"] = "Your terms and conditions for uploads go here.";
$lang["themes__findpublic"] = "Public collections are collections of resources that have been shared by other users.";
$lang["themes__introtext"] = "Featured collections are groups of resources that have been selected by the administrators to provide an example of the resources available in the system.";
$lang["themes__manage"] = "Organise and edit the featured collections available online. Featured collections are specially promoted collections. <br /><br /> <strong>1 To create a new entry under a Featured collection -  build a collection</strong><br /> Choose <strong>My Collections</strong> from the main top menu and set up a brand new <strong>public</strong> collection. Remember to include a featured collection name during the setup. Use an existing featured collection name to group the collection under a current featured collection (make sure you type it exactly the same), or choose a new title to create a brand new featured collection. Never allow users to add/remove resources from featured collections. <br /> <br /><strong>2 To edit the content of an existing entry under a featured collection </strong><br /> Choose <strong>edit collection</strong>. The items in that collection will appear in the <strong>My Collections</strong> panel at the bottom of the screen. Use the standard tools to edit, remove or add resources. <br /> <br /><strong>3 To alter a featured collection name or move a collection to appear under a different featured collection</strong><br /> Choose <strong>edit properties</strong> and edit featured collection category or collection name. Use an existing featured collection name to group the collection under an current featured collection (make sure you type it exactly the same), or choose a new title to create a brand new featured collection. <br /> <br /><strong>4 To remove a collection from a featured collection </strong><br /> Choose <strong>edit properties</strong> and delete the words in the featured collection category box. ";
$lang["upload__introtext"] = "";
$lang["user_password__introtext"] = "Enter your e-mail address and your username and password will be sent to you.";
$lang["user_preferences__introtext"] = "Enter a new password below to change your password.";
$lang["user_preferences__introtext_new"] = "Please enter a password below.";
$lang["user_request__introtext"] = "Please complete the form below to request a user account.";
$lang["view__storyextract"] = "Story extract:";
$lang["notify_resource_change_email_subject"] = "A resource has been modified";
$lang["notify_resource_change_email"] = "A resource that you downloaded in the past [days] days has been modified . Click the link below to view the resource.<br /><br /><a href='[url]'>[url]</a>";
$lang["notify_resource_change_notification"] = "A resource that you downloaded in the past [days] days has been modified.";
$lang["passwordresetemail"] = "Please click on the link below to reset your password.";
$lang['password_reset_email_html'] = 'Username: [username]<br /><br />Please click on the link below to reset your password.<br /><br /><a href="[url]" target="_blank" >[url]</a>';
$lang["passwordnewemail"] = "Please click on the link below to set a new password for your account.";
$lang["passwordresetexternalauth"] = "Your account is not authenticated by ResourceSpace. Please contact your system administrator for login instructions";
$lang["passwordlinkexpired"] = "Password reset link has either expired or been used. Please log in or request a new link.";
$lang["passwordresetnotpossible"] = "Your password reset request could not be completed.";
$lang["done__user_password_link_sent"] = "If your email address was recognised as belonging to a valid account then an e-mail containing a link to reset your password has been sent.<br /><br /> If you do not receive an email and you believe your account is valid please check your email filters before contacting your system administrator.";
$lang["user_password__introtextreset"] = "Enter your e-mail address and a link you can use to reset your password will be sent to you.";
$lang["ticktoemaillink"] = "E-mail user a link so that they can reset their password";
$lang["resetpassword"] = "Reset password";
$lang["customaccesspreventshare"] = "You do not have permission to share one or more resources in this collection";

$lang["prevent_user_group_sharing_externally"] = "Prevent users from sharing resources with external users";

$lang["allow_user_group_selection_for_access_when_sharing_externally"] = "Allow user group select for determining access level when sharing externally";
$lang["share_using_permissions_from_user_group"] = "Share using permissions from user group";
$lang["externalshare_using_permissions_from_user_group"] = "If you are e-mailing external users, please select the user group to use for access";

$lang["collection_download_too_large"] = "Sorry, this collection is too large to download as one file. Try reducing the size of the collection or selecting a smaller image size.";
$lang["all__passwordnewemailhtml"] = "[img_headerlogo][welcome]<br/><br/>Please click on the link below to set a new password for your account.<br/><br/><a href=\"[url]\" target=\"_blank\" >[url]</a><br/><br/>Your new username: [username]<br/><br/>[text_footer]" ;

$lang['disk_size_no_upload_heading'] = "Uploading temporarily unavailable";
$lang['disk_size_no_upload_explain'] = "Due to space constraints, uploading has been temporarily disabled. We apologize for any inconvenience.";

/*
 * Start - User Dash Strings
 */
$lang["dash"] = "Dash";
$lang["savethissearchtodash"] = "Save to dash tile";
$lang["createnewdashtile"] = "Create new dash tile";
$lang["specialdashtiles"] = "Special dash tiles";
$lang["editdashtile"] = "Edit dash tile";
$lang["existingdashtilefound-2"] = "The tile specified already exists. Please visit the following page to review and update: <a href=\"?edit=[existing_tile_ref]\">" . $lang["editdashtile"] . "</a>";
$lang["createdashtilefreetext"] = "Create text only dash tile";
$lang["enterdefaultorderby"] = "Enter default position number";
$lang["dashtiletitle"] = "Title";
$lang["dashtiletext"] = "Text";
$lang["dashtilelink"] = "Tile target link";
$lang["nodashtilefound"] = "No matching dash tile was found";
$lang["existingdashtilefound"] = "The tile specified already exists on your Dash.";
$lang["invaliddashtile"] = "Invalid dash tile reference";
$lang["dashtilestyle"] = "Dash tile style";
$lang["returntopreviouspage"] = "Return to previous page";
$lang["showresourcecount"] = "Show resource count?";
$lang["tilebin"] = "Remove";
$lang["last"] = "Last";
$lang["managedefaultdash"] = "All user tiles";
$lang["dashtile"] = "Dash tile";
$lang["manage_own_dash"] = "Can manage own dash";
$lang["manage_all_dash_h"] = "Manage default dash / all user tiles (Requires \"Can publish collections as featured collections\" permission)";
$lang["manage_all_dash"] = "Default dash / all user tiles";
$lang["manage_all_dash_perm"] = "Manage default dash / all user tiles";
$lang["dashtiledeleteaction"] = "What delete action would you like to take?";
$lang["confirmdashtiledelete"] = "Delete tile from my dash";
$lang["dashtiledeleteusertile"] = "This is a tile that you have created and will be permanently deleted if you continue with this action";
$lang["confirmdefaultdashtiledelete"] = "Delete tile for all users";
$lang["dashtiledelete"] = "Delete dash tile";
$lang["error-missingtileheightorwidth"] = "Missing tile height or width";
$lang["dashtileimage"] = "Dash tile image";
$lang["dashtilesmalldevice"] = "Required drag functionality is not available on devices with a small screen";
$lang["dashtileshow"] = "Show tile";
$lang['dasheditmodifytiles'] = 'View list';
$lang['confirmdeleteconfigtile'] = "This tile is controlled by configuration option(s). To permanently delete this tile, turn off the relevant options and then perform this action again.";
$lang["error-dashactionmissing"] = "No action or invalid data was submitted to this page. No tile template available to build. <br />Please return to this page from a suitable creation / edit link";
$lang["dasheditchangeall_users"] = "Turning off this setting will not remove this tile from all dashes, you must do this from manage all user tiles. However, new users will no longer receive this tile on their dash.";
$lang["dashtilevisitlink"] = "Visit target link";
$lang["alluserprebuiltdashtiles"] = "Create pre-constructed dash tiles (added for all users)";
$lang["manageowndashinto"] = "Manage dash tiles available for your dash. You can add / remove or edit tiles on your dash if you have the permissions to do so.";
$lang['manage_all_user_dash_tiles_note'] = 'Note: Tiles shown with a red border are hidden to the users. Admins see them as there are other tiles available but hidden from these users';
$lang['manage_dash_tiles'] = 'Dash tiles';
$lang['view_tiles'] = 'View tiles';
$lang['upgrade_available_title'] = 'Upgrade available';
$lang['upgrade_available_text'] = 'View version information on the ResourceSpace website';
$lang["upgrade_in_progress"] = "Upgrade in progress";
$lang["upgrade_script"] = "Upgrade script";
$lang['upgrade_026_notification'] = "The upgrade has deprecated some configuration options which your %entity% is overriding.\r\n\r\nTo continue having the download filename formatted as close as possible to the old way please update its configuration override with:\r\n\$download_filename_format = '%format%';";
$lang['upgrade_026_error_unable_to_set_config_system_wide'] = "Unable to set system wide config option 'download_filename_format' to '%format%'. Please retry manually.";
$lang['upgrade_026_error_unable_to_process_deprecated_config_options'] = "Unable to process deprecated config options for %entity%. Please retry manually. Reason:-\r\n\r\n%error%";
$lang['upgrade_028_notify_config_not_set'] = "Unable to set the (system wide) config option %name% to %value%";
$lang['or'] = 'or';
$lang['view_all_fcs'] = 'View all featured collections';
$lang['dashtile_upload'] = 'Add resources to your system';

/* User group dash tiles */
$lang['manage_user_group_dash_tiles']  = 'Manage user group dash tiles';
$lang['who_should_see_dash_tile']      = 'Who should see this tile?';
$lang['dash_tile_audience_me']         = 'only me';
$lang['dash_tile_audience_all_users']  = 'all users';
$lang['dash_tile_audience_user_group'] = 'specific user group(s)';
/* End of user group dash tiles */

/* Create Config dash tile link descriptions (text) */
$lang["createdashtilependingsubmission"] = "User contributions pending submission (hides if none in state)";
$lang["createdashtilependingreview"] = "User contributions pending review (hides if none in state)";
$lang["createdashtilethemeselector"] = "Featured collections with a selector for a specific collection category";
$lang["createdashtilethemes"] = "Featured collections";
$lang["createdashtilemycollections"] = "My collections (user specific)";
$lang["createdashtileadvancedsearch"] = "Advanced search link";
$lang["createdashtilemycontributions"] = "My contributions (user specific)";
$lang["createdashtilehelpandadvice"] = "Help and advice link";
$lang["createdashtileuserupload"] = "Upload tile (user specific)";
#Tile style strings
$lang["tile_thmbs"] = "Single";
$lang["tile_multi"] = "Multi";
$lang["tile_blank"] = "Blank";
$lang["tile_analytics"] = "Analytics";
$lang['tile_style'] = 'Tile style';
$lang["tile_ftxt"] = "Text only";
$lang["tile_thmsl"] = "Featured Collection";
$lang["tile_custm"] = "Custom";
$lang["tile_pend"] = "Pending";
/* * End - User Dash Strings * */

/* * Start - Plugin Category Strings * */
$lang["plugin_category_general"] = "General";
$lang["plugin_category_api"] = "API";
$lang["plugin_category_advanced"] = "Advanced";
$lang["plugin_category_design"] = "Design";
$lang["plugin_integrations"] = "Integrations";
/* * End - Plugin Category Strings * */

/* System Down page strings */
$lang['system_down_title'] = 'Attention!';
$lang['system_down_message'] = 'System is down for maintenance. Thank you for your patience.';
/* End of System Down page strings */

/* System Console (no longer available, these are re-used in System Config) */
$lang["systemconsoledebuglog"] = "Debug log";
$lang["systemconsoleturnoffafter"] = "Turn off after";
$lang["systemconsoleonpermallusers"] = "On (permanently for all users)";
$lang["systemconsoleonallusers"] = "On (all users)";

/* My Account Strings */
$lang["managecontent_defaulttextused"] = "The text for the default language (?) is currently being used. Edit the text below to create an alternative version for this language / user group selection";
$lang["myaccount"] = "My account";
$lang["userpreferences"] = "Preferences";
$lang["modifyuserpreferencesintro"] = "Options on this page allow you to make changes to some of the functionality  and interface that are available to you.";

/* User preferences*/
$lang['userpreference_colourtheme'] = 'Colour theme';
$lang["userpreferencecolourtheme"] = "Interface colour theme";
$lang['userpreference_user_interface'] = 'User Interface';
$lang['userpreference_enable_option'] = 'Enable';
$lang['userpreference_disable_option'] = 'Disable';
$lang['userpreference_default_sort_label'] = 'Default sort';
$lang['userpreference_default_sort_order_label'] = 'Default sort direction';
$lang['userpreference_default_perpage_label'] = 'Default per page';
$lang['userpreference_default_display_label'] = 'Default display';
$lang['userpreference_use_checkboxes_for_selection_label'] = 'Use checkboxes to add to collection';
$lang["userpreference_modal_default"] = "Show standard pages in a modal (popup) window where enabled?";
$lang['userpreference_thumbs_default_label'] = 'Default collection bar display';
$lang['userpreference_hide_search_resource_types'] = 'Hide resource types on simple and advanced search';
$lang['userpreference_cc_me_label'] = 'CC me when sending resources and collections';
$lang['userpreference_email_me_label'] = 'Send me emails instead of system notifications where possible';
$lang['userpreference_email_digest_label'] = 'Send me a daily digest of notifications, instead of separate emails';
$lang['userpreference_system_management_notifications'] = "Send me messages about important system events e.g. low disk space.";
$lang['userpreference_user_management_notifications'] = "Send me user administration messages e.g. new user account requests";
$lang['userpreference_resource_access_notifications'] = "Send me messages about resource access e.g. resource requests";
$lang['userpreference_resource_notifications'] = "Send me resource messages about resource management e.g. resource state changes, metadata changes";
$lang['userpreference_exiftool_write_metadata_label'] = 'Write embedded metadata on download (provides option to choose this only on collection download)';
$lang['userpreference_keyboard_navigation'] = 'Keyboard navigation';
$lang['userpreference_high_contrast_mode'] = 'Higher contrast mode';

/* System Config */
$lang['systemconfig'] = 'Configuration';
$lang['systemconfig_customfont_label'] = 'Custom font file';
$lang['systemconfig_customheadingfont_label'] = 'Custom heading font file';
$lang['systemconfig_invalid_extension'] = "File type not valid for this selection. Please choose from: [extensions]";
$lang['systemconfig_linkedheaderimgsrc_label'] = 'Application logo - light mode';
$lang['systemconfig_linkedheaderimgsrc_dark_label'] = 'Application logo - dark mode';
$lang['systemconfig_header_favicon_label'] = 'Application favicon';
$lang['watermark_header'] = 'Watermark';
$lang['systemconfig_watermark_open'] = 'Apply watermark to thumb / preview for groups with the "w" permission even when access is "Open"';
$lang['systemconfig_watermark_open_search'] = 'If watermark applied to thumb / preview (above option), also apply the watermark to the search page';

$lang['watermark_single_image_enabled'] = 'Use a single watermark instead of repeating it';
$lang['watermark_single_image_position'] = 'Watermark position';
$lang['watermark_single_image_scale'] = 'Watermark size relative to the shorter side of the preview (%)';
$lang['watermark_positions'] = [
    'NorthWest' => 'Top left', 'North' => 'Top centre', 'NorthEast' => 'Top right',
    'West' => 'Middle left', 'Center' => 'Centre', 'East' => 'Middle right',
    'SouthWest' => 'Bottom left', 'South' => 'Bottom centre', 'SouthEast' => 'Bottom right',
];
$lang['contact_sheet_force_watermarks'] = 'Use watermarked previews by default on contact sheets';
$lang['contact_sheet_force_watermark_option'] = 'Let users choose whether to request watermarked previews';
$lang['watermark_label'] = 'Watermark image - Recreate previews after changing watermark to update existing resources. Removing file will disable watermarking.';
$lang['search_all_settings'] = 'Search all settings';
$lang['systemconfig_description'] = 'The options on this page are system wide and can change some of the functionality available to the users. Please note that any option that is also user specific will take precedence if set.';
$lang['systemconfig_multilingual'] = 'Languages';
$lang['systemconfig_default_language_label'] = 'Default language';
$lang['systemconfig_browser_language_label'] = 'Browser language detection';
$lang['systemconfig_display_resource_id_in_thumbnail_label'] = 'Display resource ID on the thumbnail';
$lang['systemconfig_advanced_search_contributed_by_label'] = 'Show "Contributed by" on Advanced Search';
$lang['systemconfig_advanced_search_media_section_label'] = 'Show Media section on Advanced Search';
$lang['systemconfig_minyear'] = 'Earliest date to include in date selector on the search form. Normally year of first upload';
$lang['systemconfig_searchbyday'] = 'Include day in search in addition to month/year';
$lang['systemconfig_default_collection_sort'] = 'Default sort order when viewing collection resources. When users are expecting resources to be shown in the order they provided this should be collection';
$lang['systemconfig_systemconfig_searchbyday'] = 'Show the resource workflow state (icon and text) in search results when in thumbnail display mode';
$lang['systemconfig_category_tree_search_use_and'] = 'Selecting a value in a category tree field on the search page will automatically select all parent values';
$lang['systemconfig_category_tree_search_use_and_logic'] = 'Require all selected category tree values to match a search result';
$lang['systemconfig_recent_search_quantity'] = 'Number of resources to display with Recent and View new material links';
$lang['systemconfig_navigation'] = 'Navigation';
$lang['systemconfig_help_link_label'] = 'Show "Help & advice" link';
$lang['systemconfig_recent_link_label'] = 'Show "Recent" link';
$lang['systemconfig_mycollections_link_label'] = 'Show "Collections" link';
$lang['systemconfig_myrequests_link_label'] = 'Show "My requests" link';
$lang['systemconfig_themes_navlink_label'] = 'Show "Featured collections" link';
$lang['systemconfig_use_theme_as_home_label'] = 'Use the "Featured collections" page as the home page?';
$lang['systemconfig_use_recent_as_home_label'] = 'Use the "Recent" page as the home page?';
$lang['systemconfig_workflow'] = 'Workflow';
$lang['systemconfig_general'] = 'General';
$lang['systemconfig_date_yyyy'] = 'Display year in a four digit format';
$lang['systemconfig_imperial_measurements'] = 'Use imperial instead of metric for the download size guidelines';
$lang['systemconfig_site_text_custom_create'] = 'Allow for the creation of new site text entries from Manage Content (intended for developing new pages)';
$lang['systemconfig_no_welcometext'] = 'Hide welcome text on home page';
$lang['systemconfig_internal_preview_sizes_editable'] = 'Allow editing of internal sizes';
$lang['systemconfig_edit_autosave'] = 'Automatically save changes on the edit page. If no, the Save button must be used';
$lang['systemconfig_resource_request_reason_required'] = 'When requesting a resource or resources, is the "Reason for request" field mandatory';
$lang['systemconfig_research_request'] = 'Enable the Research Request functionality';
$lang['systemconfig_custom_access'] = 'Enable "custom access" level for additional resource access control';
$lang['systemconfig_enable_related_resources'] = 'Enable the "Related resources" field when editing resources.';
$lang['systemconfig_minyear_label'] = 'The year of the earliest resource record';
$lang['systemconfig_user_accounts'] = 'User Accounts';
$lang['systemconfig_allow_account_request_label'] = 'Allow users to request accounts';
$lang['systemconfig_terms_download_label'] = 'Terms and conditions for download';
$lang['systemconfig_terms_upload_label'] = 'Terms and conditions for external upload shares';
$lang['systemconfig_terms_login_label'] = 'Terms and conditions on first login';
$lang['systemconfig_user_rating_label'] = 'User rating of resources';
$lang['systemconfig_inactive_user_disable_days'] = 'Automatically disable inactive users after a set number of days (0 disables this feature)';
$lang['systemconfig_sharing'] = 'Sharing';
$lang['systemconfig_external_share_groups_config_options'] = 'Honor group config options when sharing externally as a specific user group';
$lang['systemconfig_resource_share_expire_days_default'] = 'Default number of days ahead to select for share expiry (set 0 to use first option)';
$lang['systemconfig_restricted_share'] = 'Should those with "restricted" access to a resource be able to share the resource';
$lang['systemconfig_blank_edit_template'] = 'When uploading resources (batch upload) and editing the template, reset values to blank or the default value every time';
$lang['systemconfig_enable_copy_data_from'] = 'When batch uploading, enable the "Copy resource data from existing resource" feature';
$lang['systemconfig_resource_view'] = 'Resource View';
$lang['systemconfig_show_resourceid'] = 'Show the resource ID on the view page';
$lang['systemconfig_show_resource_type'] = 'Show the resource type on the view page';
$lang['systemconfig_show_access_field'] = 'Show resource access on the view page';
$lang['systemconfig_show_contributed_by'] = 'Show the "contributed by" user on the view page';
$lang['systemconfig_show_related_themes'] = 'Show related collections and public collections panel on view page';
$lang['systemconfig_metadata_download'] = ' Show "Download metadata" option on the view page';
$lang['systemconfig_uploading'] = 'Uploading';
$lang['systemconfig_upload_review_in_sheet'] = 'Review uploaded batches in Edit as sheet';
$lang['systemconfig_upload_review_in_sheet_help'] = 'Applies when metadata is added after upload. Single resources and '
    . 'batches above the Edit as sheet limit open in the standard editor.';
$lang['systemconfig_upload_add_to_new_collection'] = '"Add to New Collection" option will be used for batch uploads. Turn off to default to "Do not Add to Collection"';
$lang['systemconfig_upload_add_to_new_collection_opt'] = 'For batch uploads, enable the "Add to New Collection" option';
$lang['systemconfig_upload_do_not_add_to_new_collection_opt'] = 'For batch uploads, enable the "Do Not Add to New Collection" option (if not enabled will force upload to a collection)';
$lang['systemconfig_upload_collection_name_required'] = 'Require that a collection name is entered for batch uploads. Will override the Upload[timestamp] default behavior';
$lang['systemconfig_security'] = 'Security';
$lang['systemconfig_password_min_length_label'] = 'Minimum length of password';
$lang['systemconfig_password_min_alpha_label'] = 'Minimum number of alphabetical characters (a-z, A-Z)';
$lang['systemconfig_password_min_numeric_label'] = 'Minimum number of numeric characters (0-9)';
$lang['systemconfig_password_min_uppercase_label'] = 'Minimum number of upper case alphabetical characters (A-Z)';
$lang['systemconfig_password_min_special_label'] = 'Minimum number of non-alphanumeric characters (e.g. !@$%&)';
$lang['systemconfig_password_expiry_label'] = 'How often do passwords expire, in days';
$lang['systemconfig_max_login_attempts_per_ip_label'] = 'How many failed login attempts per IP address until a temporary ban is placed on this IP';
$lang['systemconfig_max_login_attempts_per_username_label'] = 'How many failed login attempts per username until a temporary ban is placed on this IP';
$lang['systemconfig_max_login_attempts_wait_minutes_label'] = 'Waiting time (in minutes) for temporary banned users due to failed login attempts';
$lang['systemconfig_password_brute_force_delay_label'] = 'Delay (in seconds) after failed attempts';
$lang['systemconfig_external_share_requires_password_label'] = 'External sharing links require password';
$lang['systemconfig_case_insensitive_username'] = 'Treat usernames as case-insensitive at login';
$lang['systemconfig_login_autocomplete'] = 'Allow autocomplete on the login form';
$lang['systemconfig_login_autocomplete_help'] = 'Browsers and password managers may ignore this preference.';
$lang['systemconfig_allow_password_change'] = 'Allow password change';
$lang['systemconfig_allow_password_reset'] = 'Allow users to request new password via the login screen';
$lang['systemconfig_allow_keep_logged_in'] = 'Show "Keep me logged in on this device" option on the login screen';
$lang['systemconfig_remember_me_checked'] = '"Keep me logged in on this device" option selected by default';
$lang['systemconfig_session_length'] = 'User session length (minutes)';
$lang['systemconfig_session_autologout'] = 'Automatically log user out at the end of session (idle time equal to session length)';
$lang['systemconfig_option_not_allowed_error'] = 'Option not allowed! Please contact system admin';
$lang['systemconfig_comments'] = 'Resource comments';
$lang['systemconfig_featured_collections'] = 'Featured Collections';
$lang['systemconfig_themes_category_split_pages'] = 'Display Featured Collection categories as links, and Featured Collections on separate pages?';
$lang['systemconfig_theme_category_levels'] = 'How many levels of theme category to show?';
$lang['systemconfig_enable_themes'] = 'Enable Featured Collections';
$lang["systemconfig_modal_default"] = "Enable modals for standard pages where configured? User preferences may override this.";
$lang["systemconfig_slideshow_photo_delay"] = "Number of seconds for slideshow to wait before changing image";
$lang['systemconfig_user_local_timezone'] = 'User local time zone';
$lang['systemconfig_show_collection_name'] = "Show collection name and description when viewing collection resources";
$lang['systemconfig_only_show_modified'] = 'Only show modified values';
$lang['systemconfig_debug'] = 'Developer tools';
$lang['systemconfig_debug_log_on_specific_user'] = "On (specific user)";
$lang['systemconfig_use_native_input_for_date_field'] = "Use native date input for displaying a 'date' metadata field type";
$lang['systemconfig_native_date_input_no_partials_supported'] = "IMPORTANT: If enabled, partial dates (e.g May 2023) will no longer be supported and existing data will get cleared after the next resource edit.";
$lang['systemconfig_downloads'] = 'Downloading';
$lang['systemconfig_resource_share_expire_days'] = 'Latest expiry offered for external shares (days)';
$lang['systemconfig_user_account_auto_creation_usergroup'] = 'Default user group for new account requests';
$lang['systemconfig_portrait_landscape_field'] = 'Metadata field for image orientation';
$lang['systemconfig_portrait_landscape_field_help'] = 'Select an active text field reserved for orientation. '
    . 'Resource processing writes Portrait, Landscape or Square to this field.';
$lang['systemconfig_configured_choice_unavailable'] = 'Current selection unavailable (%s)';
$lang['systemconfig_list_view_status_column'] = 'Show workflow status in list view';
$lang['systemconfig_public_collections_top_nav'] = 'Show "Public collections" link';
$lang['systemconfig_mycontributions_link'] = 'Show "Contributions" link';
$lang['systemconfig_allow_smart_collections'] = 'Allow saved searches as smart collections';
$lang['systemconfig_allow_smart_collections_help'] = 'Smart collections update their membership from the saved search.';
$lang['systemconfig_themes_in_my_collections'] = 'Include featured collections in My Collections';
$lang['systemconfig_resource_share_expire_never'] = 'Offer a Never expiry option for external shares';
$lang['systemconfig_resource_share_expire_never_help'] = 'The share form must offer at least one expiry day '
    . 'if Never is turned off.';
$lang['systemconfig_external_share_view_as_internal'] = 'Show external shares in the internal view for signed-in users';
$lang['systemconfig_external_share_view_as_internal_help'] = 'Signed-in recipients use their own account permissions '
    . 'when opening an external share.';
$lang['systemconfig_tabs_on_edit'] = 'Use tabs on the resource edit form';
$lang['restricted_document_page_previews'] = 'Allow users with restricted access to preview all document pages (excluding external shares)';
$lang['systemconfig_view_resource_collections'] = 'Show the user\'s collections on the resource page';
$lang['systemconfig_disable_geocoding'] = 'Disable maps and location metadata';
$lang['systemconfig_disable_geocoding_help'] = 'Disables map views and location editing, '
    . 'and stops extracting GPS coordinates from uploaded files.';
$lang['systemconfig_relate_on_upload'] = 'Offer to relate resources uploaded together';
$lang['systemconfig_relate_on_upload_default'] = 'Relate resources uploaded together by default';
$lang['systemconfig_show_status_and_access_on_upload'] = 'Show workflow status and access controls on upload';
$lang['systemconfig_show_status_and_access_on_upload_help'] = 'The configured upload permissions still apply.';
$lang['systemconfig_replace_resource_preserve_option'] = 'Offer to keep the previous file when replacing a resource';
$lang['systemconfig_replace_resource_preserve_default'] = 'Keep the previous file by default when replacing a resource';
$lang['systemconfig_replace_resource_preserve_default_help'] = 'Previous files are retained as alternative files '
    . 'and continue to use storage.';
$lang['systemconfig_user_account_auto_creation'] = 'Create accounts from submitted account requests';
$lang['systemconfig_user_account_auto_creation_help'] = 'Requests normally require approval. '
    . 'Existing automatic approval rules still apply.';
$lang['systemconfig_registration_group_select'] = 'Let applicants choose their user group';
$lang['systemconfig_registration_group_select_help'] = 'Applicants can choose groups marked for registration '
    . 'in User Groups.';
$lang['systemconfig_download_summary'] = 'Show a download summary on the resource page';
$lang['systemconfig_download_usage'] = 'Ask users how they intend to use downloads';
$lang['systemconfig_download_usage_options'] = 'Download usage options';
$lang['systemconfig_download_usage_options_help'] = 'Keep at least one option. '
    . 'Past downloads display the new label when you rename an option. '
    . 'Removing an option keeps its label in existing records.';
$lang['systemconfig_option_label'] = 'Option label';
$lang['systemconfig_add_option'] = 'Add option';
$lang['systemconfig_remove_option'] = 'Remove option';
$lang['systemconfig_move_option_up'] = 'Move option up';
$lang['systemconfig_move_option_down'] = 'Move option down';
$lang['systemconfig_add_field'] = 'Add field';
$lang['systemconfig_list_display_fields'] = 'Metadata columns in search list view';
$lang['systemconfig_thumbs_display_fields'] = 'Metadata fields on search thumbnails';
$lang['systemconfig_sort_fields'] = 'Metadata fields available for sorting';
$lang['systemconfig_sort_fields_help'] = 'To remove the default sort field, select a different default first. '
    . 'New fields may need to be prepared by an offline job.';
$lang['systemconfig_search_display_fields_help'] = 'Fields appear in this order in search results. '
    . 'New fields may need to be prepared by an offline job.';
$lang['systemconfig_sort_fields_keep_default'] = 'Select a different default sort before removing this field.';
$lang['systemconfig_search_fields_jobs_required'] = 'Offline jobs must be enabled to prepare the new fields.';
$lang['systemconfig_search_fields_queued'] = 'Queued for preparation. Changes take effect when the offline job finishes.';
$lang['systemconfig_search_fields_job_pending'] = 'An offline job is already preparing this list.';
$lang['systemconfig_search_fields_job_complete'] = 'The search field configuration has been saved.';
$lang['systemconfig_search_fields_job_failed'] = 'The search field configuration could not be saved. '
    . 'Review the current setting before trying again.';
$lang['job_list_prepare_search_fields'] = 'Prepare search fields';
$lang['systemconfig_option_list_save_error'] = 'Could not save the options. Try again.';
$lang['systemconfig_option_list_conflict'] = 'Could not save the options. Refresh the page to get the latest options.';
$lang['systemconfig_download_usage_email'] = 'Ask for an email address on the download usage form';
$lang['systemconfig_usage_comment_blank'] = 'Make the download usage comment optional';
$lang['systemconfig_usage_comment_blank_help'] = 'The comment must be optional if the usage form is configured '
    . 'to hide the comment box.';
$lang["blue"] = "Blue";
$lang["green"] = "Green";
$lang["red"] = "Red";
$lang["purple"] = "Purple";
$lang["orange"] = "Orange";
$lang["navy"] = "Navy";

/* Error Messages */
$lang['error_check_html_first'] = 'Please Check HTML! The text used does not contain valid HTML.';
$lang['error_generic'] = 'Sorry, there has been an error. If this error persists please contact your system administrator';
$lang['error_generic_misconfiguration'] = "Please contact your system administrator and ask them to resolve the issues found on the 'Installation check' page.";
$lang['error_invalid_input'] = 'Invalid request received. If you believe this is a legitimate request please contact your system administrator';
$lang['error_no_metadata'] = 'No metadata was found for this resource type.';
$lang["maximise"] = "Maximise";

$lang["actions-select"] = "Actions...";
$lang["actions"] = "Actions";
$lang["actions-total"] = "Total actions";
$lang['actions-enable'] = 'Enable actions functionality';
$lang["submit_review_prompt"] = "Submit for review";
$lang["submit_dialog_text"] = "The uploaded resources are now in the pending submission state. Submit the resources for review or continue editing?";
$lang["action_submit_review"] = "Submit for review";
$lang["action_continue_editing"] = "Continue editing";
$lang["action-addrow"] = "Add row";

$lang['config_integer_invalid_range'] = 'Invalid value. Enter a number between %MIN% and %MAX%';

/* User profile */
$lang['profile'] = "My Profile";
$lang['profile_introtext'] = "Through this page you can enter your profile information and upload a profile image in JPG / JPEG format.";
$lang['profile_bio'] = "Profile / Bio";
$lang['profile_image'] = "Profile image";
$lang['no_profile_image'] = "Profile image not set";
$lang['delete_current'] = "Delete profile image";
$lang['current_profile'] = "Current profile image";
$lang['error_not_jpeg'] = "The selected file is not in jpg / jpeg format.";
$lang['error_upload_failed'] = "An error occurred while uploading the file.";

/* Messaging */
$lang["seen"] = "Seen";
$lang['message_open_failed'] = 'Unable to open the message. Please try again.';
$lang["mymessages"] = "Messages";
$lang["backtomessages"] = "Back to Messages";
$lang["viewallmessages"] = "View all Messages";
$lang["mymessages_markread"] = "Mark read";
$lang["mymessages_markunread"] = "Mark unread";
$lang["mymessages_markallread"] = "Mark all read";
$lang["mymessages_youhavenomessages"] = "You have no messages to show";
$lang["screen"] = "Screen";
$lang["message_type"] = "Message type";
$lang["message_url"] = "Message URL";
$lang["sendbulkmessage"] = "Send bulk message";
$lang["message_sent"] = "Message sent";
$lang['email_and_screen'] = "Email and screen";
$lang["sendbulkmailandmessage"] = "Send bulk email and message";
$lang["emailandmessagesent"] = "Email and message sent";

$lang["confirm_remove_custom_usergroup_access"] = "This will revoke all custom user group access. Are you sure?";
$lang["applogo_does_not_exists"] = "The uploaded logo is no longer available";

$lang["show_affected_resources"] = "Show affected resources";
$lang["group_no"] = "Group";

/* Edit field options */
$lang["manage_metadata_field_options"] = "Metadata field options";
$lang['manage_metadata_field_options_import_options'] = 'Import options';
$lang["system_performance"] = "Performance";
$lang["mysql_throughput"] = "MySQL throughput";
$lang["cpu_benchmark"] = "CPU benchmark";
$lang["disk_write_speed"] = "Disk write speed";
$lang["manage_metadata_text"] = "Use this page to modify the field options available. This will automatically update any existing selected resource options";
$lang['confirm_delete_field_value'] = 'Are you sure you wish to DELETE this field option? This will permanently remove the value from all resources it is applied to.';

/* Manage slideshows */
$lang["manage_slideshow"] = "Slideshow";
$lang["action-add-new"] = "Add new";
$lang["action-submit-button-label"] = "Submit";
$lang["slideshow_use_static_image"] = "Use a single random image from the set (image will not change unless page is reloaded)";
$lang["slideshow-image"] = "slideshow image";
$lang["manage-slideshow-instructions"] = "A slideshow image can be shown in multiple areas on the system. To select other locations, please tick the check boxes below. You can also click on the preview of an image and see details of the resource it is linked to (if any).";

$lang["emailcollectionrequest"] = "<br />The following user has made a request:<br />Username: [username]<br />User email: [useremail]<br /><br />Reason for request: [requestreason]<br /><br />Use the link below to view the request.<br /><a href='[requesturl]'>[requesturl]</a>";
$lang["emailusercollectionrequest"] = "<br />Your resource request has been submitted for approval and will be looked at shortly.:<br /><br />Reason for request: [requestreason]<br /><br />Use link below to view the requested resources.<br /><a href='[url]'>[url]</a>";
$lang['user_pref_show_notifications'] = "Show me system notifications on screen as they are received. If disabled, the counter will still update to indicate the presence of new messages";
$lang['user_pref_daily_digest'] = "Send me a daily email with all unread notifications from the last 24 hours";
$lang['email_daily_digest_subject'] = "Notification summary";
$lang['email_daily_digest_text'] = "This is a summary of your unread messages from the last 24 hours";
$lang['email_daily_digest_actions'] = "You have the following actions outstanding.";
$lang['user_pref_daily_digest_mark_read'] = "Mark messages as read once I have been sent the summary email";
$lang['user_pref_email_and_user_notifications'] = "Send me emails in addition to system notifications";
$lang['notification_email_subject'] = "Notification email";
$lang['mymessages_introtext'] = "You can configure which messages appear here by changing your user preferences";
$lang["login_slideshow_image_notes"] = "This image will be used for the login page background only";
$lang['media'] = "Media";
$lang["pixel_height"] = "Pixel height";
$lang["pixel_width"] = "Pixel width";
$lang["file_extension_label"] = "File extension";
$lang["signin_required"] = "You must be signed in to perform this action";
$lang["signin_required_request_account"] = "You must be signed in to perform this action. If you do not have an account you can request one using the above link";
$lang["error_batch_edit_resources"] = "The following resources have not been updated";
# Job queue message strings
$lang["job_queue_manage"] = "Job queue";
$lang["job_queue_manage_job"] = "Job";
$lang["job_queue_type"] = "Job type";
$lang["job_queue_duplicate_message"] = "Job creation failed. There is already a matching job in the queue.";
$lang["alternative_file_created"] = "Alternative file successfully created.";
$lang["alternative_file_creation_failed"] = "Alternative file creation failed";
$lang["alternative_file_replaced"] = "Alternative file successfully replaced";
$lang["download_file_created"] = "Your file is ready for download.";
$lang["download_file_creation_failed"] = "Your file download request failed.";
$lang["replace_resource_preserve_original"] = "Keep the existing file as an alternative?";
$lang["replace_resource_original_description"] = "Original %EXTENSION file"; // %EXTENSION  will be relaced by originl file extension
$lang['replace_resource_original_alt_filename'] = 'Alternative filename';
$lang['jq_create_previews_success_text'] = 'Previews created for resource #%RESOURCE successfully';
$lang['jq_create_previews_failure_text'] = 'Failed to create previews for resource #%RESOURCE';
$lang['jq_create_alt_previews_success_text'] = 'Previews created for alternative file #%ALTFILE successfully';
$lang['jq_create_alt_previews_failure_text'] = 'Falied to create previews for alternative file #%ALTFILE';
$lang['jq_notify_user_preparing_archive'] = 'Preparing archive for collection download. You can safely navigate away from this page and will receive a notification once the archive is ready for download.';

/* Manage external shares */
$lang['permission_manage_external_shares'] = 'Can manage external shares with expiry set to "Never"';
$lang['manage_external_shares'] = 'External shares';
$lang['external_shares_options'] = 'External share options';
$lang['email_shares_options_summary'] = 'These options will only apply for shares created using an external email address';
$lang['filter_label'] = 'Filter';
/* end of Manage external shares */


$lang["rse_analytics"] = "Analytics";
$lang["new_report"] = "New report";
$lang["edit_report"] = "Edit report";
$lang["all_activity"] = "All activity";
$lang["all_resource_types"] = "All resource types";
$lang["error_report_execution"] = "An error occurred when running the report, please check the query is valid";

$lang["report-graph-by-pie"] = "breakdown";
$lang["report-graph-by-piegroup"] = "by user group";
$lang["report-graph-by-pieresourcetype"] = "by resource type";
$lang["report-graph-by-line"] = "over time";
$lang["report-graph-by-summary"] = "summary";
$lang["update_report"] = "Update report";
$lang["save_report"] = "Save report";
$lang["save_report_as"] = "Save report as...";
$lang["print_report"] = "Print report";

$lang["report_graph_types"] = "Graph types";
$lang["report_no_data"] = "No data for the selected criteria";
$lang["report_resource_type"] = "Resource type";

$lang["report_breakdown_pie"] = "Breakdown pie";
$lang["report_user_group_pie"] = "User group pie";
$lang["report_resource_type_pie"] = "Resource type pie";
$lang["report_time_line"] = "Time line";
$lang["report_summary_block"] = "Summary block";

$lang["report_total"] = "Total";
$lang["report_average"] = "Daily average";
$lang["report_maximum"] = "Maximum";
$lang["report_name"] = "Report name";
$lang["report_please_enter_name"] = "Please enter a report name to save this report.";
$lang["report_create_new"] = "Create new report";
$lang["report_filter_to_collection"] = "Include only resources within a collection";
$lang["report_all_resources"] = "(no collection filtering)";
$lang["report_no_matching_activity_types"] = "The selected activity type was not appropriate for collection filtering. Please choose another activity type or deselect the collection.";
$lang["report_external_options"] = "External shares...";
$lang["report_external_option0"] = "...are ignored";
$lang["report_external_option1"] = "...are combined with the user group of the sharing user";
$lang["report_external_option2"] = "...are reported as a separate user group";
$lang["report_external_share"] = "External share";
$lang['report_add_to_dash'] = $lang['add_to_dash'] = 'Add to dash';
$lang["collection_restype_blocked"] = "The following resource types cannot be added";

$lang["retina_mode"] = "Retina mode";

$lang["private-api-key"] = "Private API key";
$lang["api-key"] = "API key";
$lang["api-url"] = "API URL";
$lang["force_edit_resource_type"] = "Force edit access to resource type: ";

// Responsive
$lang['linkedheaderimgsrc'] = "Location of the logo image in the header (Defaults to ResourceSpace):";

/* Actions */
$lang["actions_myactions"] = "Actions";
$lang["actions_introtext"] = "You can configure the criteria for actions that appear here by changing your user preferences";
$lang["actions_noactions"] = "You have no outstanding actions";
$lang["actions_email_new_actions_title"] = "New actions";
$lang["actions_email_new_actions_intro"] = "There are new actions to be completed.";
$lang["actions_resource_review"] = "Show me editable resources in my actions list";
$lang["actions_modal"] = "Show action links e.g. user requests, resource requests in a modal (popup) window?";
$lang["actions_resource_review_default"] = "Show editable resources by default in action lists";
$lang["actions_notify_states"] = "Editable resources in the following states will be shown";
$lang["actions_resource_types_hide"] = "Do not show editable resources of the following types";
$lang["actions_resource_requests"] = "Show resource requests in my actions list";
$lang["actions_resource_requests_default"] = "Show resource requests by default in action lists";
$lang["actions_account_requests"] = "Show user account requests in my actions list";
$lang["actions_account_requests_default"] = "Show account requests by default in action lists";
$lang["actions_approve_hide_groups"] = "Do not show account requests for the following groups";
$lang["actions_type_resourcereview"] = "Resource review";
$lang["actions_type_resourcerequest"] = "Resource request";
$lang["actions_type_userrequest"] = "Account request";
$lang["actions_add_editable_to_collection"] = "Add all editable resources to collection";
$lang["field_search_no_results"] = "Try without specifying a metadata field, or";
$lang["actions_view_editable_as_resultset"] = "View resources to review as a result set";
$lang['email_actions_truncated'] = "Only the most recent 1000 actions are shown here. You have [total] actions. Login to [application_name] to view them all.";


$lang["refinemetadata"] = "Refine metadata";
$lang["saveandnext"] = "Save and next";
$lang["save_and_auto"] = "Save all with locked values";

$lang["upload_sequence"] = "Upload sequence";
$lang["default_upload_sequence"] = "Default upload sequence";
$lang["upload_first_then_set_metadata"] = "Upload first, then set metadata";
$lang["set_metadata_then_upload"] = "Set metadata first, then upload";


/* Annotations */
$lang['annotate_text_link_label'] = 'Annotate mode toggle';
$lang['annotate_annotation_label'] = 'Annotation';
$lang['annotate_annotations_label'] = 'Annotations';
$lang['annotate_annotations_and_comments_label'] = 'Annotations & comments';
$lang['annotate_tagging_fields'] = 'Tagging fields';
$lang['annotate_text_adds_comment'] = 'Add comment for resource text annotations. (N/A for fixed list field annotations)';
$lang['annotate_public_view'] = 'Are annotations publicly visible (e.g. external shares)?';
$lang['annotate_show_author'] = 'Display annotation author?';
$lang['annotate_exclude_restypes'] = 'Resource Types to exclude (tick to exclude and not be annotated)';
$lang['annotate_pseudo_rtf_comment_title'] = 'Comments (mode)';
$lang['annotorious_add_a_comment'] = 'Add a Comment...';
$lang['annotorious_type_to_search_field'] = 'Type to search field...';
$lang['annotate_pdf_sheet_tool'] = 'Annotations PDF';
$lang['annotate_pdf_view_preview'] = 'View preview';
$lang['annotate_pdf_create'] = 'Create PDF';
$lang['annotate_pdf_intro_text'] = 'Select the page size for your Annotations PDF.';
$lang['annotate_pdf_no_annotations'] = 'There are no annotations.';

$lang["byte_prefix_mode_decimal"] = "Use decimal for file sizes (1000 multiples, KB/MB/GB/TB) as opposed to binary (1024 multiples , KiB/MiB/GiB/TiB)";


/* Errors */
$lang['error_upload_resource_alternatives_batch'] = 'When using this feature (see $upload_alternatives_suffix) your original file MUST be the first one in the queue!';
$lang['error_upload_resource_not_found'] = 'A resource ID could not be found!';
$lang['error_user_registration_opt_in'] = 'Please check the box to indicate your consent';
$lang['error_resource_id_non_numeric'] = 'ERROR - Resource IDs should be numeric please check your submission';
$lang['error_resource_not_image_extension'] = 'ERROR - Selected resource is not an image type file extension';
$lang["error_save_not_allowed_fc_has_children"] = "Unable to save the change. Please make sure there are no other featured collections or featured collection categories under this collection";
$lang["error_save_not_allowed_dash_tile_set_public"] = "Unable to save the change. Please make sure there are no dash tiles set for all or multiple users that are linked to this collection";
$lang["error_multiple_preview_tools"] = "Please disable the current preview tool and then try again.";
$lang["missing_folder"] = 'ERROR - The path to the upload folder has not been set.';
$lang["error_upload_replace_file_fail"] = "Failed to replace resource file";
$lang["error_upload_replace_file_fail_invalid_collection"] = "Failed to replace resource file. Collection reference supplied is invalid.";
$lang["error_upload_replace_no_matching_file"] = "No valid resource to replace found with filename [filename]";
$lang["error_upload_replace_multiple_matching_files"] = "Multiple valid resources found with filename [filename]";
$lang["error_upload_invalid_file"] = "Invalid file type: [filetype]";
$lang['error_upload_authorisation_expired'] = 'Upload authorisation expired. Reload the upload page to continue.';
$lang['error_upload_authorisation_renewal_failed'] = 'Upload authorisation could not be renewed.';
$lang["error_upload_invalid_temporary_identifier"] = "The upload could not be processed because its temporary identifier was invalid. Please try uploading the file again.";
$lang["error_upload_size_mismatch"] = "Something went wrong while uploading '[filename]'. The received file size does not match the original file. Please try uploading the file again.";
$lang["error_upload_duplicate_hidden"] = "Duplicate file upload. A matching file already exists.";
$lang["error_upload_duplicate_file"]  = "Duplicate file upload, file matches resources: [resources]";
$lang["error_upload_file_move_failed"] = "Failed to move uploaded file. Please check the size of the file you are trying to upload.";
$lang["error_upload_replace_alternative_file_not_found"] = "Failed to update alternative file. No matching alternative file record found with filename [filename]";
$lang["error_upload_replace_alternative_multiple_found"] = "Failed to update alternative file. Multiple matching alternative file records found with filename [filename], limit by resource ID or collection";
$lang["error_fail_save"] = "Unable to save";
$lang['error_file_upload_cond-InvalidUploadPath'] = 'Invalid upload path detected';
$lang['error_file_upload_cond-SpecialFile'] = '"Special" file detected which is not allowed';
$lang['error_file_upload_cond-InvalidExtension'] = 'Invalid extension';
$lang['error_file_upload_cond-InvalidMimeType'] = 'Invalid MIME type';
$lang['error_file_upload_cond-MimeTypeMismatch'] = 'MIME type mismatch';
$lang['error_file_upload_cond-FileMoveFailure'] = 'Unable to move the (uploaded) file';
$lang['error_file_upload_cond-MissingSourceFile'] = 'The source file is missing. Please contact your system administrator';
$lang['error_file_upload_cond-EmptySourceFile'] = 'Invalid source file because it is empty (has no content; file size is zero)';


$lang['image_quality_100'] = "Maximum";
$lang['image_quality_92'] = "Print";
$lang['image_quality_80'] = "Web";
$lang['image_quality_50'] = "Low";
$lang['image_quality_40'] = "Very low";

/* IIIF */
$lang['systemconfig_api'] = "API";
$lang["iiif_enable_option"] = "Enable IIIF support";
$lang["iiif_disabled"] = "IIIF is not configured";
$lang["iiif"] = "IIIF";

$lang["property-personal_data"] = "May contain personal data";
$lang["api-test-tool"] = "API test tool";
$lang["api-function"] = "API function";
$lang["api-help"] = 'Please refer to the <a target="_blank" href="https://www.resourcespace.com/knowledge-base/api">API documentation</a> for function specifics. <strong>Be careful - any commands you enter will be executed using your live data.</strong>';
$lang["api-view-documentation"] = "View documentation";
$lang["api-php-code"] = "PHP code";
$lang["api-php-help"] = "Use the below PHP code on a remote system to call the entered API function with the provided parameters.";
$lang["api-curl-example"] = "cURL example";
$lang["api-curl-help"] = "The below one line bash script can be executed on any UNIX system with OpenSSL and cURL installed.";

$lang["font"] = "Font";

$lang["upload_success"] = "Success";
$lang['user_registration_opt_in_message'] = "I consent to the personal data I have provided above being processed for the purposes of accessing this system. This processing includes logging my activity and contacting me as necessary for the use of the system.";
$lang['activity_log_admin_log_in_as'] = "Admin user '%USERNAME_FROM' logged in as '%USERNAME_TO'";

$lang["property-include_in_csv_export"] = "Include in CSV export";
$lang["share-set-password"] = "Share password";
$lang["share-enter-password"] = "Please enter the access password to continue";
$lang["share-invalid"] = "Invalid access key or password";
$lang["share-password-not-set"] = "External shares must be protected by a password. Please enter a share password to continue.";

/* Offline jobs */
$lang["oj-collection-download-success-text"] = "Collection ready for download";
$lang["oj-collection-download-failure-text"] = "Unable to prepare collection archive for download";
$lang["oj-batch-replace-local-success-text"] = "Batch replace has successfully replaced %TOTALRESOURCES resources";
$lang["oj-batch-replace-local-alternatives-success-text"] = "Batch replace has successfully replaced %TOTALFILES alternative files";
$lang["oj-batch-replace-local-failure-text"] = "Batch replace failed. Please check logs for errors";
$lang["oj-creation-failure-text"]            = "An error occurred. Failed to create offline job";
$lang["oj-creation-success"]                 = "Offline job [jobnumber] created. You will be notified when it has completed.";
$lang["job_priority_immediate"] = "Urgent job";
$lang["job_priority_user"] = "User job";
$lang["job_priority_system"] = "System job";
$lang["job_priority_completed"] = "Job completed";
$lang["job_status_error"] = "An error occurred";
/* End of offline jobs */

$lang["email_auto_digest_inactive"] = "This is a summary of your unread messages";
$lang["email_digest_disable"]       = "You can disable these notifications by logging in and adjusting your user preferences at the link below:-";
$lang["user_pref_inactive_digest"]  = "Send me a daily email with all unread notifications if not logged on for more than [days] days?";
$lang["edit_copy_from_field"]       = "Copy data from field";

$lang['home_page'] = "Home page";
$lang['login_word'] = "Login";

$lang['error-duplicatesfound'] = "Duplicate found: resource(s) %resourceref% matches file %filename%"; # %resourceref to be replaced by list of refs that match incoming file and %filename to be replaced by the incoming files name or location
$lang['see_log'] = "Please refer to the log below for more details on this upload.";
// Filter rules
$lang["filter_migration"]           = "Filter migration";
$lang["filter_migrate_success"]     = "Filter has been successfully migrated.";
$lang["filter_migrate_error"]       = "An error was encountered migrating a filter. Please check the filter.";
$lang["filter_delete_error"]        = "Filter is in use by the following users or groups";
$lang["filter_manage"]              = "Filters";
$lang["filter_edit"]                = "Edit filter";
$lang["filter_new"]                 = "New filter";
$lang["filter_none"]                = "No filter";
$lang["filter_create_name"]         = "Create filter with name...";
$lang["filter_edit_text"]           = "Set the rules that must be met for resources to match the filter";
$lang["filter_name"]                = "Filter name";
$lang["filter_rules"]               = "Filter rules";
$lang["filter_rules_none"]          = "There are no rules for this filter";
$lang["filter_rule_edit"]           = "Edit filter rule";
$lang["filter_rule_add"]            = "Add filter rule";
$lang["filter_rule_save"]           = "Save filter rule";
$lang["filter_rule_edit_text"]      = "Select the conditions that can satisfy this filter rule. Any one of these can be met to satisfy the rule";
$lang["filter_rule_name"]           = "Filter rule name";
$lang["filter_condition_label"]     = "Criteria";
$lang["filter_criteria_all"]        = "ALL of the rules must be met";
$lang["filter_criteria_none"]       = "NONE of the rules must be met";
$lang["filter_criteria_any"]        = "ANY of the rules must be met";
$lang["filter_is_in"]               = "IS ";
$lang["filter_is_not_in"]           = "IS NOT ";
$lang["filter_or"]                  = "OR";
$lang["filter_and"]                 = "AND";
$lang["filter_err_field_disabled"] = "Field '%NAME' is disabled";
$lang['error-sessionexpired'] = "Your session has expired or is otherwise invalid";

# Updates to workflow
$lang["userresources_status_change"]    = "Resources that you have contributed have been moved to the state: ";

$lang["collection_description"]         = "Description";

# Batch replace updates
$lang["replacebatchlocalfolder"]        = "Retrieve files from local folder on server? (this will create an offline job)";
$lang["replacebatch_resource_min"]      = "Lowest resource ID to replace (ignored if a collection is specified)";
$lang["replacebatch_resource_max"]      = "Highest resource ID to replace";
$lang["replacebatch_collection"]        = "Enter a collection ID if you only want to replace resources within this collection";
$lang["replacebatch_job_created"]       = "Batch replacement job created. You will receive a notification message when the job has completed.";
$lang["replacebatch_collection_alternatives"]   = "Enter a collection ID if you only want to add or replace alternative files to resources within this collection";
$lang["replacebatch_resource_min_alternatives"] = "Lowest resource ID to replace alternative files for (ignored if a collection is specified)";
$lang["replacebatch_resource_max_alternatives"] = "Highest resource ID to replace alternative files for";

$lang["error_saveorigalternative"]      = "Error saving original as alternative file";
$lang["start"]                          = "Start";

# File integrity checks
$lang["file_integrity_summary"]             = "File integrity report";
$lang["file_integrity_summary_failed"]      = "Resource files have failed integrity checks or are missing. Please follow the link(s) to see these resources and take action as required e.g. restore files from backup.";
$lang["file_integrity_fail_search"]         = "File integrity failures";
$lang["file_integrity_fail_latest"]         = "View latest file integrity failures";
$lang["file_integrity_fail_all"]            = "View all resources with file integrity failures";
$lang["all__file_integrity_fail_email"]     = "[img_headerlogo]<br />\n[lang_file_integrity_summary_failed] <br /><br /> \n[lang_file_integrity_fail_search] <br /><br /> \n<a href=\"[url]\">[url]</a><br /><br />\n[text_footer]\n";
$lang["team_resource_integrity_fail"]       = "View file integrity failures";
$lang["team_resource_integrity_fail_info"]  = "Resources with missing or possibly corrupted files";
$lang["collection_copy_resources"]          = "Copy collection resources";
$lang["collection_actiontype_1"]            = "Resources";
$lang["collection_actiontype_2"]            = "Collection";
$lang["collection_actiontype_3"]            = "Edit";
$lang["collection_actiontype_4"]            = "Share";
$lang["collection_actiontype_5"]            = "Research";
$lang["collection_actiontype_6"]            = "Advanced";
$lang["collection_actiontype_999"]          = "Other";

# Date checks
# %row% row number if in csv or similar, %date% field data, %field% field name
$lang["unknown_date_format_error"]          = "Error: %row% '%date%' in [%field%] invalid yyyy-mm-dd hh:mm format (partials allowed e.g. no time, day or month)";
# %row% row number if in csv or similar, %date% field data, %field% field name, %parts% an imploded array of parts that are invalid
$lang["date_format_error"]                  = "Error: %row% '%date%' in [%field%] invalid entry into the %parts% part(s)";
# %row% row number if in csv or similar, %date% field data, %field% field name
$lang["invalid_date_error"]                 = "Error: %row% '%date%' in [%field%] is not a valid date";
$lang["invalid_date_error2"]                = "Error: invalid date value: '%date%'. Please use format: 'yyyy-mm-dd hh:mm:ss' (time is optional)";
$lang["invalid_date_generic"]               = "You have entered an invalid date";
$lang["error_server_missing_module"]        = "The server is missing the required software: [module]. Please contact your system administrator";
$lang["error_check_config"]                 = "Please check config option [config_option]";
$lang["useaspreviewimage"]                  = "Use as preview image";
$lang["filechecksum"]                       = "File checksum";
$lang["system_notification"]                = "[application_name] - system notification";
$lang["system_notification_email"]          = "[img_headerlogo]<br />\n[message]<br /><br /> \n<a href=\"[url]\">[url]</a><br /><br />\n[text_footer]\n";
$lang["error_edit_filter_invalid"]          = "The edit filter is not correctly configured for this user group. Please contact your administrator";
$lang["error_search_filter_invalid"]        = "The search filter is not correctly configured for this user group. Please contact your administrator";
$lang["action_lock"]                        = "Lock";
$lang["action_unlock"]                      = "Unlock";
$lang["status_locked"]                      = "Locked";
$lang["status_unlocked"]                    = "Unlocked";
$lang["status_locked_by"]                   = "Locked by [user]";
$lang["status_locked_self"]                 = "You have locked this resource";
$lang["error_locked_by_user"]               = "Resource is locked by [user]";
$lang["error_locked_other_user"]            = "Resource is locked by another user";
$lang["error-edit_noaccess_resources"]      = "No edit access to resources: ";
$lang["error-edit_noaccess_related_resources"] = "Unable to relate resources. No access to: ";
$lang["error-edit_locked_resources"]        = "The following resources are locked: ";
$lang["error-edit_status_change_missing_required_fields"] = "It is not possible to change the archive status of all resources. The following resources were skipped as they have data missing in required fields:";
$lang["locked_resource_search"]             = "Locked resources";
$lang["autocomplete_log_note"]              = "(Autocomplete)";
$lang["posted-file-not-found"]              = "The file posted has not been found";
$lang["error-theme-missing"]                = "Featured collection missing or has not been specified.";
$lang["system_config_search_engines"]       = "Search Engines";
$lang["search_engine_noindex"]              = "Request that search engines don't index this site";
$lang["search_engine_noindex_external_shares"] = "Request that search engines do not index external shares";

$lang["job_details"]                        = "Job details";
$lang["job_text"]                           = "Job";
$lang['manage_jobs']                        = "Jobs";
$lang["manage_jobs_title"]                  = "Jobs";
$lang["my_jobs"]                            = "Jobs";
$lang["job_reset"]                          = "Reset";
$lang['job_filter_active_and_failed'] = 'Active and failed';
$lang["job_status_0"]                       = "Disabled";
$lang["job_status_1"]                       = "Active";
$lang["job_status_2"]                       = "Complete";
$lang["job_status_3"]                       = "In Progress";
$lang["job_status_5"]                       = "Failed";
$lang['jobs_action_purge_complete']         = "Purge completed and failed jobs";
$lang["job_filter_type"]                    = "Filter by type";
$lang["job_filter_status"]                  = "Filter by status";
$lang["job_filter_user"]                    = "Filter by user";
$lang["job_confirm_purge"]                  = "Are you sure you want to delete all completed or failed jobs?";
$lang["job_data"]                           = "Job data";
$lang["job_value"]                          = "Value";
$lang["job_boost"]                          = "Boost job";
$lang["job_priority"]                       = "Priority";

$lang['csv_export_offline_option']          = "Generate CSV file offline? This should be used for large result sets. You will be notified via a ResourceSpace message once the CSV is available";
$lang["csv_export_filename"]                = "metadata_export_[search]_[time]";
$lang["csv_export_file_ready"]              = "Your CSV export is ready";
$lang["offline_processing_disabled"]        = "Offline job processing is not configured on this system. To enable this please contact your system administrator";
$lang['csv_export_offline_only']            = "Offline processing must be used when exporting data for more than [resource_count] resources";

$lang["setup_google_vision_settings"]       = "Google Vision settings";
$lang["setup_google_vision_enable"]         = "Enable Google Vision plugin?";

$lang["tagged_notification"] = "You have been tagged in a comment: ";

// Share upload link
$lang["action-share-upload-link"]           = "Share upload link";
$lang["action-email-upload-link"]           = "Email link directly";
$lang["title-upload-link-create"]           = "Create external upload link";
$lang["permission_share_upload_link"]       = "Can create external collection  upload links";
$lang["button-upload-link-create"]          = "Create link";
$lang["title-upload-link-edit"]             = "Edit external upload link";
$lang["warning-upload-link"]                = "WARNING: creating an external upload URL will allow anyone who obtains the link to upload files";
$lang["warning-upload-instructions"]        = "Please set the required upload link options";
$lang["upload_share_email_users"]           = "E-mail to users<br><br>Type each e-mail address, separated by a comma";
$lang["upload_share_email_subject"]         = "You've been sent an upload link from ";
$lang["upload_share_email_text"]            = " has sent you a link to upload files to ";
$lang["upload_share_email_password"]        = "Use this password to access the link";
$lang["upload_share_email_clicklink"]       = "Please use the link below to start uploading";
$lang["upload_share_email_template"]        = "<br />\n[from_name] [lang_upload_share_email_text] [applicationname]<br /><br /> \n[lang_message] : [message]<br /><br />\n[lang_upload_share_email_clicklink]<br />\n<br />\n[link]\n<br />\n<br />\n[passwordtext]";
$lang["upload_share_complete"]              = "Thank you for uploading. Please use the button below to upload more resources";
$lang["error_invalid_usergroup"]            = "Invalid usergroup";
$lang["error_invalid_date"]                 = "Invalid date";
$lang["error_invalid_key"]                  = "Invalid key";
$lang["error_invalid_email"]                = "Invalid email address";
$lang["upload_shares_emailed"]              = "The shares have been created and the following URLs are now active";
$lang["error_no_resources_edit"]            = "No resources found to edit. If you have just uploaded files please report this error.";
$lang["password_unchanged"]                 = "(unchanged)";
$lang["notify_upload_share_new"]            = "Resources have been uploaded to your shared collection";
$lang["notify_upload_share_new_subject"]    = "New external uploads";
$lang["all__emailnotifyuploadsharenew"]     = "<br />\n[lang_notify_upload_share_new]\n<br />\n[lang_clicklinkviewcollection] <br /><br /> \n<a href=\"[url]\">[url]</a><br /><br />\n[text_footer]\n";
$lang["my_shares"]                          = "My shares";
$lang["manage_shares_title"]                = "External shares";
$lang["share_purge_text"]                   = "Delete expired shares";
$lang["shares_purged_message"]              = "Deleted [deleted_count] shares";
$lang["share_confirm_purge"]                = "Are you sure you want to delete all expired shares?";
$lang["external_shares_view_existing"]      = "View existing upload shares for this collection.";
$lang["share_user"]                         = "Shared by";
$lang["share_usergroup"]                    = "Shared as";
$lang["share_type"]                         = "Share type";
$lang["share_type_view"]                    = "View";
$lang["share_type_upload"]                  = "Upload";
$lang["intro-plupload_external_share"]      = "Please use this page to upload your files. Once they have uploaded you will be redirected to a page where you can enter information about yourself and the files you have uploaded. Please complete these details or your files may be deleted.";
$lang["log-reference"]                      = "Log entry";
$lang['log-back'] = 'Back to log';
$lang['log-confirm-revert'] = 'Confirm revert';
$lang['log-revert-stale'] = 'This change is out of date. Reopen the log entry to review the current version.';
$lang['log-revert-failed'] = 'The change could not be reverted.';
$lang["log_column"]                         = "Log data";
$lang["log_value"]                          = "Value";
$lang['error_slideshow_invalid']            = "Invalid sequence number. Please enter a numeric value";
$lang['error-file-permissions']             = "Unable to perform file operation. Please check file permissions on [path]";
$lang["share_expired_icon_title"]           = "Expired";

$lang["new_message"]                        = "New message";
$lang["message_recipients"]                 = "Recipient(s)";
$lang["error_invalid_user"]                 = "Invalid user specified";
$lang["error_not_logged_in"]                = "You are not logged in";
$lang["reply"]                              = "Reply";
$lang["upload_browse"]                      = "add files";
$lang["upload_droparea_text"]               = "Drag and drop files here or %{browse}";
$lang["upload_start"]                       = "Start upload";
$lang["status_processing"]                  = "Processing";
$lang["upload_process_successful"]          = "Continue";
$lang["upload_view_log"]                    = "View log";

$lang["code_sign_required"]                 = "Inline code signing";
$lang["code_sign_required_warning"]         = "Warning: Inline code has been changed and the updated code has not been signed using the command line utility. Macros performed on metadata may not complete as expected.";
$lang["search_full_text"]                   = "Search all text (full text search)";

$lang["error_invalid_revert_option"]        = "The previously stored value '[value]' could not be found in the current options. Please check if the name of this option has changed and manually update the resource if required.";
$lang["error_invalid_revert_date"]          = "The previously stored date '[value]' is invalid. Please update the resource manually if required.";
$lang["error_invalid_date_format"]          = "\"[value]\" is an invalid date. All values in this field must be formatted as YYYY-MM-DD";
$lang["batch_edit_save_warning_message"]    = "Errors were encountered while editing the following resources-";
$lang["batch_edit_save_warning_alert"]      = "Some errors were encountered performing this operation. Please refer to your messages for more detail";
$lang["related_resource_create"]            = "Create new related resource";
$lang["skip-to-main-content"]               = "Skip to main content";
$lang["cleanup_invalid_nodes"]              = "Clean field data from invalid resource types";
$lang["cleanup_invalid_node_dry_run"]       = "Don't delete data, just return the number of rows to be deleted?";
$lang["advancedsearch_resource_section"]    = "Resource data";
$lang["error-reload-required"]              = "ResourceSpace has been updated. Please reload the page";
$lang["user_pref_new_action_emails"]        = "Email me if new actions are created";

$lang["email_rate_limit_active"] = "The maximum number of e-mails per hour sent by this system has been exceeded. E-mails are not currently being sent by this system.";
$lang["email_rate_limit_inactive"] = "The e-mail limit has been lifted and e-mails are now being sent.";

$lang["severity-level_0"]                   = "Critical";
$lang["severity-level_1"]                   = "Warning";
$lang["severity-level_2"]                   = "Notice";
$lang["pull_images"]                        = "Pull images";
$lang["pull_images_text"]                   = "Use images from related resources if none available";
$lang["system_user_default"]                = "SYSTEM";

$lang["userlimitreached"] = "You have reached your user limit. An existing user must be disabled or deleted before you can create new accounts or enable existing accounts.";

$lang["user_api_session_title"]             = "Remote system API access";
$lang["user_api_session_text"]              = "The remote system '[system]' is requesting access to [applicationname] using your credentials. Click 'Grant access' only if you have initiated this request. The following credentials will be shared:";
$lang["user_api_session_invalid_system"]    = "Invalid system requested";
$lang["user_api_session_invalid_request"]   = "Invalid access request or API access unavailable. "
    . "Please reconnect from the remote system.";
$lang["user_api_session_grant_access"]      = "Grant access";
$lang["user_api_session_grant_success"]     = "Key issued successfully.";
$lang["user_api_session_grant_error"]       = "Key issuance failed.";

$lang["no_file"]                            = "No file";
$lang["missing_file"]                       = "This file is missing. Please contact your system administrator";
$lang["action_set_no_file"]                 = "Mark as having no file";
$lang["action_unset_no_file"]               = "Mark as file missing";
$lang["completed_set_no_file"]              = "Resource marked as having no file";
$lang["completed_unset_no_file"]            = "Resource marked as file missing";

$lang["plugin-category-asset-processing"] = "Asset Processing";
$lang["plugin-category-authentication"] = "Authentication";
$lang["plugin-category-collaboration"] = "Collaboration";
$lang["plugin-category-integrations"] = "Integrations";
$lang["plugin-category-system"] = "System";
$lang["plugin-category-user-interface"] = "User Interface";
$lang["plugin-category-workflow-and-access"] = "Workflow and Access";
$lang["call-function"] = "Call function";


$lang["processing_preview_video"] = "Resource [resource]: Generating preview video";
$lang["processing_alternative_video"] = "Resource [resource]: Generating alternative video '[name]'";
$lang["processing_alternative_image"] = "Resource [resource]: Generating alternative image '[name]'";
$lang["processing_extracting_metadata"] = "Resource [resource]: Extracting metadata";
$lang["processing_creating_previews"] = "Resource [resource]: Creating previews";
$lang["processing_updating_previews"] = "Resource [resource]: Updating previews";
$lang["processing_creating_preview"] = "Resource [resource]: Creating preview '[name]'";
$lang["processing_preview_source"] = "Resource [resource]: Generating previews from a [width] × [height] image";
$lang["processing_preview_tiles"] = "Resource [resource]: Created [done] of [total] preview tiles";
$lang["processing_created_preview"] = "Resource [resource]: Created preview '[name]'";
$lang["processing_updating_resources"] = "Updating metadata ([done]/[total])";
$lang["processing_calculating_updates_required"] = "Calculating updates required ([count]/[total])";
$lang["processing_batch_edit_save"] = "Applying changes to [field_count] fields for [resource_count] resources";
$lang["processing_resource_in_group"] = "Processing resources [count]/[total]";



$lang["language-en"] = "International English";
$lang["language-en-US"] = "American English";
$lang["language-ar"] = "Arabic";
$lang["language-id"] = "Indonesian";
$lang["language-be"] = "Belarusian";
$lang["language-bg"] = "Bulgarian";
$lang["language-bn"] = "Bengali";
$lang["language-ca"] = "Catalan";
$lang["language-cs"] = "Czech";
$lang["language-cy"] = "Welsh";
$lang["language-da"] = "Danish";
$lang["language-de"] = "German";
$lang["language-el"] = "Greek";
$lang["language-es"] = "Spanish";
$lang["language-es-AR"] = "Spanish (Argentina)";
$lang["language-fa"] = "Persian";
$lang["language-fi"] = "Finnish";
$lang["language-fr"] = "French";
$lang["language-hi"] = "Hindi";
$lang["language-hr"] = "Croatian";
$lang["language-hu"] = "Hungarian";
$lang["language-it"] = "Italian";
$lang["language-jp"] = "Japanese";
$lang["language-ko"] = "Korean";
$lang["language-ku"] = "Kurdish";
$lang["language-mr"] = "Marathi";
$lang["language-ms"] = "Malay";
$lang["language-nl"] = "Dutch";
$lang["language-no"] = "Norwegian";
$lang["language-pa"] = "Punjabi";
$lang["language-pl"] = "Polish";
$lang["language-pt"] = "Portuguese";
$lang["language-pt-BR"] = "Brazilian Portuguese";
$lang["language-ro"] = "Romanian";
$lang["language-ru"] = "Russian";
$lang["language-si"] = "Sinhala";
$lang["language-sk"] = "Slovak";
$lang["language-sv"] = "Swedish";
$lang["language-sw"] = "Swahili";
$lang["language-ta"] = "Tamil";
$lang["language-te"] = "Telugu";
$lang["language-tl"] = "Filipino";
$lang["language-th"] = "Thai";
$lang["language-tr"] = "Turkish";
$lang["language-uk"] = "Ukranian";
$lang["language-ur"] = "Urdu";
$lang["language-vi"] = "Vietnamese";
$lang["language-zh-CN"] = "Simplified Chinese";
$lang["language-zh-TW"] = "Traditional Chinese";


$lang["workflow-actions-archive"] = "Archive";
$lang["workflow-actions-return-to-user-review"] = "Return to user review";
$lang["workflow-actions-return-to-review"] = "Return to review";
$lang["workflow-actions-publish"] = "Publish";
$lang["workflow-actions-make-this-resource-active"] = "Make this resource active";

$lang["error_invalid_path"] = "The configured %variable path does not exist: %path";
$lang["error_invalid_field_type"] = "The configured %variable is of the wrong field type. Should be %type";
$lang["facial-recognition"] =  "Facial recognition";

$lang['ui_removed_config_message'] = 'This must now be set in the configuration file as %variable';
$lang["welcome_generic"] = "Welcome to %applicationname";

// User menu links
$lang['user_menu_profile'] = 'Profile';
$lang['user_menu_contributions'] = 'Your contributions';
$lang['user_menu_collections'] = 'Your collections';
$lang['user_menu_actions'] = 'Your actions';
$lang['user_menu_shares'] = 'Your shares';
$lang['user_menu_dashboard_tiles'] = 'Your dashboard tiles';
$lang['user_menu_watched_searches'] = 'Your watched searches';

// User/System/Admin menu tool tips
$lang["profile-tooltip"] = "Manage your profile details";
$lang["password-tooltip"] = "Change your account password";
$lang["languageselection-tooltip"] = "Change the interface language";
$lang["mycontributions-tooltip"] = "View your contributed resources";
$lang["mycollections-tooltip"] = "Manage your collections and perform actions on them";
$lang["actions_myactions-tooltip"] = "View actions that require your attention";
$lang["mymessages-tooltip"] = "Read and manage all messages sent to you";
$lang["my_jobs-tooltip"] = "Check the status of your offline jobs";
$lang["my_shares-tooltip"] = "Manage your external shares";
$lang["dash-tooltip"] = "Manage dash tiles available for your dash";
$lang["userpreferences-tooltip"] = "Configure your personal preferences";
$lang["logout-tooltip"] = "Log out of ResourceSpace";
$lang["addresource-tooltip"] = "Start a resource record by entering its metadata without uploading a file.";
$lang["addresourcebatchbrowser-tooltip"] = "Choose files from your device and upload them as new resources.";
$lang["replaceresourcebatch-tooltip"] = "Upload replacement files for several existing resources at once.";
$lang["copyresource-tooltip"] = "Enter a resource ID to create a copy of that record.";
$lang["viewuserpendingsubmission-tooltip"] = "Find contributions that users have started but have yet to submit.";
$lang["viewuserpending-tooltip"] = "Find submitted contributions that are waiting for review.";
$lang["viewcontributedps-tooltip"] = "Return to your own drafts to finish them before submission.";
$lang["viewdeletedresources-tooltip"] = "Find resources that have been moved to the deleted state.";
$lang["viewduplicates-tooltip"] = "Find resources whose original files have matching checksums.";
$lang["viewuncollectedresources-tooltip"] = "Find resources that do not belong to any collection.";
$lang["team_resource_non_ingested_search-tooltip"] = "Find resources whose original files are stored outside the filestore.";
$lang["managearchiveresources-tooltip"] = "Search the archive, add a record or review resources awaiting archiving.";
$lang["managerelatedkeywords-tooltip"] = "Link related terms so users can discover them when searching.";
$lang["manageresources-tooltip"] = "Create, replace and view resources";
$lang["managerequestsorders-tooltip"] = "Manage requests from users to access resources";
$lang["manageresearchrequests-tooltip"] = "Organise and manage research requests";
$lang["manageusers-tooltip"] = "Create and manage user accounts";
$lang["manage_dash_tiles-tooltip"] = "Manage default user dash tiles";
$lang["manage_external_shares-tooltip"] = "View and manage external share links";
$lang["rse_analytics-tooltip"] = "Create charts of resource usage and system statistics";
$lang["viewreports-tooltip"] = "View tables of data from the system";
$lang["knowledgebase-tooltip"] = "View ResourceSpace (Knowledge Base) documentation";
$lang["systemsetup-tooltip"] = "System setup area";
$lang["page-title_user_group_management-tooltip"] = "Manage user groups and permissions";
$lang["resource_types_manage-tooltip"] = "Create and configure resource types";
$lang["admin_resource_type_fields-tooltip"] = "Create and configure metadata fields";
$lang["filter_manage-tooltip"] = "Create and configure search filters to control access to resources";
$lang["page-title_report_management-tooltip"] = "Create or edit reports to run on the system";
$lang["page-title_size_management-tooltip"] = "Manage sizes for resource preview images";
$lang["managecontent-tooltip"] = "Edit any text in the user interface";
$lang["pluginssetup-tooltip"] = "Enable and configure plugins to add extra functionality";
$lang["manage_slideshow-tooltip"] = "Configure slideshow images and where they can be viewed";
$lang["manage_jobs-tooltip"] = "Check the status of offline jobs system wide";
$lang["exportdata-tooltip"] = "Export system configuration data";
$lang["api-test-tool-tooltip"] = "Test API functions and view the results";
$lang["system_tabs-tooltip"] = "Manage tabs to group metadata for resources";
$lang["installationcheck-tooltip"] = "Check the system setup and dependencies";
$lang["systemlog-tooltip"] = "View the system log";
$lang["system_performance-tooltip"] = "Run a performance benchmark";
$lang["systemconfig-tooltip"] = "Configure system level options";
$lang["error-processlock-aborting"] = "Process already running. Exiting";

$lang["user_pref_appearance"] = "Appearance";
$lang["user_pref_appearance_light"] = "Light";
$lang["user_pref_appearance_dark"] = "Dark";
$lang["user_pref_appearance_device"] = "Device default";
$lang["team_resource_non_ingested_search"] = "View non-ingested resources";

$lang["missing_required_fields"] = 'Resources with incomplete required fields';
$lang["missing_required_fields_intro"] = 'Resources in the collection appear below sorted by incomplete require fields.';

$lang['action_update_now'] = "Update now";
$lang['errors'] = "Errors";
$lang['error_savefirst'] = "Please save your changes";
$lang['show_hidden_property']="Show hidden property";

$lang['min_ago'] = "%TIME% minute ago";
$lang['mins_ago'] = "%TIME% minutes ago";
$lang['hour_ago'] = "%TIME% hour ago";
$lang['hours_ago'] = "%TIME% hours ago";
$lang['day_ago'] = "%TIME% day ago";
$lang['days_ago'] = "%TIME% days ago";
$lang['week_ago'] = "%TIME% week ago";
$lang['weeks_ago'] = "%TIME% weeks ago";
$lang['month_ago'] = "%TIME% month ago";
$lang['months_ago'] = "%TIME% months ago";

$lang['int_ranges_empty'] = "Input is empty";
$lang['int_ranges_range_below_1'] = "Numbers must be 1 or greater in range %%PART%%";
$lang['int_ranges_range_reversed'] = "Start of range %%PART%% cannot be greater than end";
$lang['int_ranges_range_above_max'] = "Range %%PART%% exceeds maximum number of %%MAX_VAL%%";
$lang['int_ranges_single_below_1'] = "Numbers must be 1 or greater (%%PART%%)";
$lang['int_ranges_single_above_max'] = "%%PART%% exceeds maximum number of %%MAX_VAL%%";
$lang['int_ranges_not_valid'] = "%%PART%% is not a valid number or range (use formats like 3 or 5-9)";

// Job runner and log streaming/download
$lang['no_requests_to_display'] = 'There are no requests to display';
$lang["new_job"] = "New job";
$lang["job_trigger"] = "Start a new job";
$lang["job_configure"] = "Configure Job";

$lang["jobs_action_stream_log"] = "Stream log file";
$lang["jobs_action_download_log"] = "Download log file";
$lang["jobs_action_not_started"] = "Job has not started yet";
$lang["jobs_action_missing_job_progress"] = "Unable to load job progress";
$lang["job_action_not_found"] = "Job not found.";

$lang["job_list_core"] = "Core";
$lang["job_list_recreate_previews"] = "Recreate Previews";
$lang["job_list_exif_data"] = "Regenerate EXIF data";
$lang["job_list_purge_duplicates"] = "Purge duplicate resources";
$lang["job_list_reindex"] = "Re-index data";
$lang["job_list_checksums"] = "Update checksums";
$lang["job_list_extracted_text"] = "Update extracted text";

// Offline job config - common
$lang["oj_common_create_job"] = "Create Job";
$lang["oj_common_field_refs"] = "Field Refs";
$lang["oj_common_collection_refs"] = "Collection Refs";
$lang["oj_common_error_required"] = "Field required";
$lang["oj_common_error_invalid"] = "Invalid value passed for field";
$lang["oj_common_error_invalid_field_ref"] = "%FIELD_REF% does not refer to a valid field";

// Offline job config - recreate previews
$lang['oj_recreate_previews_target'] = "What type of Refs are provided?";
$lang['oj_recreate_previews_refs'] = "Refs";
$lang['oj_recreate_previews_image_sizes'] = "Image Sizes to generate";
$lang['oj_recreate_previews_resource_types'] = "Resource Types to target";
$lang['oj_recreate_previews_use_existing'] = "Use existing uploaded previews?";
$lang['oj_recreate_previews_video_update'] = 'Update previews for all video resources that do not have the required \'$ffmpeg_preview_extension\' extension?';
$lang['oj_recreate_previews_delete_existing'] = "Delete all existing previews";
$lang['oj_recreate_previews_refs_help'] = "Setting this option controls what references (either resource or collection references) will be used for processing. Valid inputs include comma-separated lists, ranges and wildcards e.g * would process all references, 1-100 would process the first 100 references, 101-* would process references 101 and onwards and 1,3,5 would process references 1, 3 and 5. These can be combined to target exactly the references required e,g 1,5-10,15-* would target 1, 5 to 10 and 15 onwards.";
$lang['oj_recreate_previews_use_existing_help'] = "Setting this option will attempt to preserve any previews which have been manually replaced on resources. If not used, any manually uploaded previews will be replaced with previews derived from the original file.";
$lang['oj_recreate_previews_video_update_help'] = 'Setting this option will update any videos that do not match the current configured \'$ffmpeg_preview_extension\' extension. This is useful when this setting has been changed, to target only those resources that need a new preview generating.';
$lang['oj_recreate_previews_delete_existing_help'] = "Setting this option will remove all existing previews before recreating them.";

// Offline job config - exif data
$lang['oj_exif_data_blanks'] = "Blank field value where no EXIF data exists";
$lang['oj_exif_data_overwrite'] = "Overwrite existing field values where EXIF data exists";
$lang['oj_exif_data_field_refs_help'] = "These are the refs of the fields that you would like EXIF data to be extracted for. These fields must have \"Exiftool field\" configured. A comma-separated list can be used to specify the fields e.g 1,3,5.";
$lang['oj_exif_data_collection_refs_help'] = "Setting this option will mean only resources in the listed collections will be updated. If no collections are specified then EXIF data will be updated for ALL suitable resources. Collections can be specified using a comma-separated list as well as ranges e.g 100,105,110-115";
$lang['oj_exif_data_blanks_help'] = "Setting this option will cause the specified field to be cleared if the file has no embedded EXIF data for it.";
$lang['oj_exif_data_overwrite_help'] = "Setting this option will cause the specified field to have any existing value overwritten by embedded EXIF data, if present in the file.";

// Offline job config - purge duplicates
$lang['oj_purge_duplicates_intro'] = "<strong>Warning: This script allows resources to be PERMANENTLY DELETED - please use the Dry run option to validate your settings if you are unsure.</strong>";
$lang['oj_purge_duplicates_manage_method'] = "Manage method";
$lang['oj_purge_duplicates_lifo'] = "Keep oldest and remove newer duplicates";
$lang['oj_purge_duplicates_fifo'] = "Keep newest and remove older duplicates";
$lang['oj_purge_duplicates_dry_run'] = "Dry run";
$lang['oj_purge_duplicates_delete_perm'] = "Delete permanently";
$lang['oj_purge_duplicates_delete_error'] = "Permanent deletion is not possible during a dry run";
$lang['oj_purge_duplicates_collection_refs_help'] = "Sets the collections as the scope of the duplicate detection. You don't need to have all duplicates in the collections, just one of them will be enough. Duplicates will then be processed system-wide and purged via the manage method selected. Collections can be specified using a comma-separated list as well as ranges e.g 100,105,110-115";
$lang['oj_purge_duplicates_manage_method_help'] = "Setting this option controls how the script will deal with the duplicates removal.";
$lang['oj_purge_duplicates_dry_run_help'] = "Setting this option will perform a trial run with no changes made to any resources. The log file containing the results of the trial run can be downloaded to review.";
$lang['oj_purge_duplicates_delete_perm_help'] = "Setting this option will cause duplicated resources to be deleted permanently, otherwise resources will be moved to the configured resource deletion state.";

// Offline job config - reindex
$lang['oj_reindex_field_refs_help'] = "Setting this option will limit which fields are reindexed, a comma-separated list can be used to specify the fields e.g 1,3,5. If no fields are entered, ALL fields will be reindexed.";

// Offline job config - checksums
$lang['oj_checksums_recreate'] = "Recreate all checksums";
$lang['oj_checksums_recreate_help'] = "Setting this option will force ALL resource checksums to be recreated rather than just those that currently don't have an existing checksum.";

// Offline job config - extracted text
$lang['oj_extracted_text_update_all'] = "Update even if there is existing data, and overwrite old values";
$lang['oj_extracted_text_collection_refs_help'] = "Setting this option will limit processed resources to those in the listed collections only. If no collections are specified then extracted text will be updated for ALL suitable resources. Collections can be specified using a comma-separated list as well as ranges e.g 100,105,110-115";
$lang['oj_extracted_text_update_all_help'] = "Setting this option will run the extraction even if there is existing data, and overwrite the old value.";

$lang["requiredfield_multiple"] = "This is a required field when changing the archive state";

$lang["reorder_invalid"] = "Collection can not be re-ordered unless the sort order is collection order";
$lang["reorder_permissions_fail"] = "Collection can not be re-ordered as you do not have access to all resources in this collection";

// Resource card menu
$lang["resource-card-menu-delete"] = "Are you sure you wish to delete this resource?";
$lang["resource-card-menu-delete-button"] = "Yes, delete resource";
$lang["resource-card-menu-delete-perm"] = "Are you sure? This action cannot be reversed.";
$lang["resource-card-menu-delete-perm-button"] = "Yes, delete permanently";

$lang['noresources_collection'] = "No resources in collection";
$lang['hide_collection_bar'] = "Hidden";
$lang['minimal_collection_bar'] = "Minimal bar";
$lang['thumbnails_collection_bar'] = "Thumbnails";

$lang['readmore'] = "Read more";
$lang['showwelcometext'] = "Show welcome info";

$lang['collection_category_blocked'] = "Can't add resources to a featured collection category, blocked by the following collections: ";

$lang["info"] = "Info";
$lang["files"] = "Files";
$lang["relations"] = "Relations";
$lang["rights"] = "Rights";
$lang["analytics"] = "Analytics";
$lang['analytics_views_by_group'] = 'Views by user group';
$lang['analytics_views_over_time'] = 'Views over time';
$lang['analytics_downloads_by_group'] = 'Downloads by user group';
$lang['analytics_downloads_over_time'] = 'Downloads over time';
$lang['analytics_unattributed'] = 'Unattributed';
$lang['analytics_weeks'] = 'Weekly totals for the last eight weeks';
$lang["uploaddate"] = "Upload Date";
$lang['displayall'] = 'Display all';
$lang['show'] = 'Show';

$lang['backtofilesoverview'] = 'Back to files overview';
$lang['deleteselected'] = 'Delete selected';

$lang['savealternativefile'] = 'Save alternative file';

$lang['alternative_preview_job_in_progress'] = 'A job to create previews for this alternative file is already queued or running. Please wait until it finishes.';

$lang['show_calendar'] = 'Show calendar';
$lang['date_minute'] = 'Minute';


// Installation storage diagnostics
$lang['storage_test_title'] = 'Storage performance test';
$lang['storage_test_start'] = 'Test storage performance';
$lang['storage_test_running'] = 'Performing storage performance test...';
$lang['storage_test_intro'] = 'Tests the configured asset filestore using up to 74 MiB of generated data. No existing assets are changed. Work stops after 45 seconds to reserve time for cleanup; stalled filesystem calls can exceed the 60-second target.';
$lang['storage_test_written'] = 'Bytes written';
$lang['storage_test_read_bytes'] = 'Bytes read';
$lang['storage_test_operation'] = 'Current operation';
$lang['storage_test_progress'] = 'Test stage progress';
$lang['storage_test_directories'] = 'Creating nested directories';
$lang['storage_test_write'] = 'Writing asset files';
$lang['storage_test_read'] = 'Reading asset files';
$lang['storage_test_small_create'] = 'Creating preview-sized files';
$lang['storage_test_small_read'] = 'Opening and reading preview-sized files';
$lang['storage_test_stat'] = 'Looking up file metadata';
$lang['storage_test_random'] = 'Reading random file regions';
$lang['storage_test_enumerate'] = 'Enumerating directories';
$lang['storage_test_cleanup'] = 'Cleaning up test files';
$lang['storage_test_done'] = 'Storage performance test complete.';
$lang['storage_test_cancelled'] = 'Storage performance test cancelled; cleanup completed.';
$lang['storage_test_limited'] = 'Time budget reached. Results cover only the operations completed; some stages may be missing.';
$lang['storage_test_failed'] = 'The storage performance test failed. Available measurements are partial.';
$lang['storage_test_metric'] = 'Metric';
$lang['storage_test_result'] = 'Result';
$lang['storage_test_metric_write'] = 'Sequential write throughput';
$lang['storage_test_metric_read'] = 'Sequential read throughput';
$lang['storage_test_metric_small_create'] = 'Small-file creation';
$lang['storage_test_metric_small_read'] = 'Small-file opening and reading';
$lang['storage_test_metric_stat'] = 'File metadata lookups';
$lang['storage_test_metric_random_mean'] = 'Random read average latency (open, seek, read, close)';
$lang['storage_test_metric_random_p95'] = 'Random read p95 latency';
$lang['storage_test_metric_directories'] = 'Directory creation';
$lang['storage_test_metric_enumerate'] = 'Directory enumeration';
$lang['storage_test_metric_directory_remove'] = 'Directory removal';
$lang['storage_test_metric_file_delete'] = 'File deletion';
$lang['storage_test_metric_elapsed'] = 'Total elapsed time (including requests and cleanup)';
$lang['storage_test_method'] = 'Higher throughput indicates faster asset transfers; higher file operation rates and lower latency indicate more responsive preview access. Measurements include filesystem and network caches, storage contention and concurrent activity. Writes are buffered and flushed to the operating system, without forcing physical disk persistence; reads may be served entirely from cache. These are observations, not guaranteed storage performance or compatibility requirements.';
$lang['storage_test_slow'] = 'Advisory: at least one measured operation took one second or longer. Investigate storage contention or network latency if users also experience delays. This is not a compatibility failure.';
$lang['storage_test_copy'] = 'Copy summary';
$lang['storage_test_summary'] = 'Storage test summary for support';
$lang['storage_test_copied'] = 'Summary copied.';
$lang['storage_test_select_copy'] = 'Select and copy the summary below.';
$lang['storage_test_denied'] = 'Only signed-in administrators with Installation Check access can run this test.';
$lang['storage_test_invalid'] = 'Invalid or expired storage test request. Reload Installation Check.';
$lang['storage_test_busy'] = 'Another storage test request or test is active. Wait for it to finish or for abandoned cleanup (after two minutes).';
$lang['storage_test_root_error'] = 'The configured asset filestore could not be resolved to a writable local filesystem path. Temporary storage will not be used.';
$lang['storage_test_space'] = 'The asset filestore needs at least 138 MiB free for the test and its safety reserve.';
$lang['storage_test_io_error'] = 'A storage operation failed or was interrupted. Cleanup will be attempted; abandoned files are retried by scheduled tasks or the next test.';
$lang['storage_test_unsafe'] = 'Storage changed or an unsafe file was detected. The test stopped without following it.';
$lang['storage_test_cleanup_error'] = 'Cleanup could not finish safely. Scheduled tasks or the next test will retry. Check filestore permissions and storage availability; do not remove genuine assets.';
$lang['storage_test_connection'] = 'The storage test request failed. Cleanup will be attempted; abandoned tests are recovered by scheduled tasks or the next test.';
$lang['storage_test_recovering'] = 'Removing an abandoned storage test before starting...';

$lang['storage_test_operations'] = 'Completed workload operations';
$lang['storage_test_elapsed'] = 'Elapsed time';
$lang['storage_test_waiting'] = 'Waiting for the storage request to return (%seconds seconds). Counts show the last confirmed response.';
$lang['storage_test_last_operation'] = 'Last completed operation';
$lang['storage_test_last_file_written'] = 'Wrote file data';
$lang['storage_test_last_file_read'] = 'Read file data';
$lang['storage_test_last_directory_created'] = 'Created directory';
$lang['storage_test_last_directory_enumerated'] = 'Enumerated directory';
$lang['storage_test_last_metadata_read'] = 'Read file metadata';
$lang['storage_test_last_file_deleted'] = 'Deleted file';
$lang['storage_test_last_directory_removed'] = 'Removed directory';
$lang['storage_test_bytes'] = 'bytes';
$lang['storage_test_workload'] = 'The workload uses four 16 MiB assets streamed in 1 MiB chunks, 96 preview-sized files (4, 32 and 256 KiB), 20 nested directories, and up to 64 random 64 KiB reads. Rates use decimal MB. Random latency includes opening, seeking, reading and closing; p95 uses the nearest rank of the measured samples. Random writes are omitted because uploads and preview generation generally write complete files. Stage budgets may shorten this workload on slow storage.';
$lang['storage_test_display_error'] = 'The storage progress display could not update. Reload Installation Check. Abandoned cleanup will be retried safely.';
$lang['storage_test_results_heading'] = 'Measured performance';
$lang['storage_test_results_explanation'] = 'Bytes written and read above show test progress. The results below measure speed: higher MB/s and files or operations per second are faster; lower latency in milliseconds is faster. There is no pass/fail score.';
$lang['download_log_csv'] = 'Download CSV';
$lang['log_export_ready'] = 'Your log export is ready to download.';
$lang['log_export_access_changed'] = 'Log export [jobnumber] stopped because your account or log permissions changed. Request a new export if you still have access.';
$lang['log_export_worker_account'] = 'Log export [jobnumber] failed because the worker used a different account from the web server. Ask an administrator to run the worker as the web service account.';
$lang['log_export_file_unreadable'] = 'The CSV for log export [jobnumber] exists, but the web server cannot read it. Ask an administrator to check its ownership and permissions.';
$lang['log_export_storage_failed'] = 'Log export [jobnumber] failed because the worker could not create the CSV in the download directory. Ask an administrator to check write access and run the worker as the web service account.';
$lang['log_export_failed'] = 'The log export could not be prepared.';
$lang['log_export_limit'] = 'This export exceeds the immediate download limit. Select a shorter date range or ask an administrator to enable background jobs.';
$lang['log_export_dates'] = 'Enter a valid date range. The end date must be on or after the start date.';

$lang['edit_as_sheet'] = 'Edit as sheet';
$lang['systemconfig_collection_sheet_page_size'] = 'Edit as sheet page size (resources)';
$lang['systemconfig_collection_sheet_max_resources'] = 'Maximum collection size for Edit as sheet';
$lang['sheet_skipped'] = 'Resources omitted because they cannot be edited or displayed: [count].';
$lang['sheet_no_editable_resources'] = 'There are no resources you can edit in this collection.';
$lang['sheet_limit'] = 'This collection exceeds the Edit as sheet limit of [count]. Use Edit all resources when available.';
$lang['sheet_bulk_limit'] = 'Set for all supports collections of up to [count] resources. For larger collections, use Edit all resources when available.';
$lang['sheet_bulk_unavailable'] = 'Set for all requires edit access to every resource in the collection.';
$lang['sheet_bulk_no_targets'] = 'No other resources in this collection use this field.';
$lang['sheet_bulk_field_unavailable'] = 'This field cannot be edited on resource [resource].';
$lang['sheet_locked_resources'] = 'Resources locked by other users ([count]): [refs].';
$lang['sheet_more_locked'] = 'Additional locked resources: [count].';
$lang['sheet_bulk_saving'] = 'Updating the collection. Please wait for all resources to be processed.';
$lang['sheet_cell_unavailable'] = 'This field cannot be edited for this resource.';
$lang['sheet_resource_unavailable'] = 'This resource cannot be edited from this sheet.';
$lang['sheet_read_only'] = 'Editing is unavailable while the system is in read-only mode.';
$lang['sheet_finish_upload_review'] = 'Finish reviewing uploads';
$lang['sheet_review_one_at_a_time'] = 'Review one resource at a time';
$lang['sheet_edit_field'] = 'Edit [field] on resource [resource]';
$lang['sheet_edit_field_new_tab'] = 'Edit [field] on resource [resource] in a new tab';
$lang['sheet_saving'] = 'Saving…';
$lang['sheet_saved'] = 'Saved';
$lang['sheet_set_all'] = 'Set for all?';
$lang['sheet_set_all_confirm_single'] = 'Replace the existing value on 1 other resource that uses this field?';
$lang['sheet_set_all_confirm'] = 'Replace the existing value on [count] other resources that use this field,'
    . ' including any on other pages?';
$lang['sheet_bulk_count_changed'] = 'The number of matching resources has changed. Reload the sheet and confirm the new total.';
$lang['sheet_back_collection'] = 'Back to collection';
$lang['sheet_one_target'] = '1 other resource';
$lang['sheet_many_targets'] = '[count] other resources';
$lang['sheet_apply_title'] = 'Apply [field] to [targets]?';
$lang['sheet_replace_title'] = 'Replace [field] on [targets]?';
$lang['sheet_clear_title'] = 'Clear [field] on [targets]?';
$lang['sheet_bulk_scope'] = 'This affects matching resources in “[collection]”, including resources on other pages.';
$lang['sheet_replace_warning'] = 'Existing values will be overwritten.';
$lang['sheet_add_warning'] = 'Add keeps existing selections. Replace removes them first.';
$lang['sheet_clear_warning'] = 'The existing value will be removed. You cannot undo this from the sheet.';
$lang['sheet_replace_action'] = 'Replace on [targets]';
$lang['sheet_clear_action'] = 'Clear on [targets]';
$lang['sheet_add_existing'] = 'Add to existing';
$lang['sheet_replace_existing'] = 'Replace existing';
$lang['sheet_grid_help'] = 'Use arrow keys to move between cells and Enter to open a cell. Escape discards an edit. In multiline fields, Control+Enter or Command+Enter saves.';
$lang['sheet_set_all_complete'] = 'Field updated on all matching resources in the collection.';
$lang['sheet_failed'] = 'Not saved. Check the value and try again.';
$lang['mcp_consent_title'] = 'Connect to ResourceSpace';
$lang['mcp_client_identity'] = 'Client identity:';
$lang['mcp_redirect_host'] = 'Return to:';
$lang['mcp_consent_text'] = 'Allow %client to search, view metadata and download originals and alternatives using your ResourceSpace permissions?';

$lang['systemconfig_switch_use_system_default'] = 'Use system default';
$lang['systemconfig_switch_use_parent_default'] = 'Use parent group default';
$lang['systemconfig_switch_group_override'] = 'Enabled for one or more user groups. These settings apply to those groups even when the system default is off.';
$lang['group_config_inherit_overrides'] = 'This group inherits its configuration from its parent. You can override individual settings below.';
$lang['systemconfig_configure_feature'] = 'Configure %feature';
$lang['systemconfig_switch_conditional_terms'] = 'Conditional download terms';
$lang['systemconfig_switch_cookies_notification'] = 'Show a cookie notice';
$lang['systemconfig_switch_embeddocument'] = 'Allow embedding of images and documents';
$lang['systemconfig_switch_embedslideshow'] = 'Allow embedding of collection slideshows';
$lang['systemconfig_switch_embedvideo'] = 'Allow embedding of audio and video';
$lang['image_toolbar_allowed_extensions'] = 'Image toolbar file extensions (comma-separated)';
$lang['systemconfig_switch_propose_changes'] = 'Allow users to propose metadata changes';
$lang['systemconfig_switch_rse_search_notifications'] = 'Search notifications';
$lang['systemconfig_switch_rse_version'] = 'Version control';
$lang['manage_workflow_states_and_actions'] = 'Manage workflow states and actions';
$lang['systemconfig_switch_rse_workflow'] = 'Workflow';
$lang['systemconfig_switch_track_field_history'] = 'Show metadata field history to administrators';
$lang['systemconfig_switch_transform'] = 'Image tools';
$lang['systemconfig_switch_video_timestamp_links'] = 'Turn video timestamps into links';

$lang['resource_embed_code'] = 'Embed code';

$lang['conditional_terms_title'] = "Conditional terms - configuration";
$lang['conditional_terms_description'] = "Show the standard download terms when the selected field matches the value you enter. For example, choose “Licence” and enter “Editorial use only”. Capitalisation must match.";
$lang['conditional_terms_field'] = "Field to check";
$lang['conditional_terms_value'] = "Value to match";
$lang['conditional_terms_plugin_misconfigured'] = "Check the conditional terms configuration.";

$lang['cookies_notification_configuration'] = 'Cookies notifications configuration';
$lang['cookies_notification_use_cookies_message'] = 'This web application uses cookies and other tracking technologies to ensure you get the best experience.';
$lang['cookies_notification_accept'] = 'Accept';
$lang['cookies_notification_do_not_accept'] = 'Do not accept';
$lang['cookies_notification_allow_using_site_on_no_feedback_label'] = 'Allow users to continue without responding to the cookie notice';
$lang['cookies_notification_cookies_use_title'] = 'Cookies use';
$lang['cookies_notification_cookies_use_error_msg'] = 'You have decided to not allow Cookies to be used by ResourceSpace. We had to log you out as ResourceSpace requires cookies in order to work properly.';
$lang['cookies_notification_cookies_use_require_option_error_msg'] = 'You are required to accept the use of cookies before accessing the system.';
$lang["page-title_cookies_notification_cookies_user_feedback"]  = "Cookie Selection";

$lang["csv_upload_nav_link"] = "CSV upload";
$lang["csv_upload_intro"] = "Upload a CSV file to create or update resources.";
$lang["csv_upload_condition1"] = "Make sure the CSV file is encoded using <b>UTF-8</b>.";
$lang["csv_upload_condition2"] = "The CSV must have a header row";
$lang["csv_upload_condition3"] = "To be able to upload resource files later using batch replace functionality there should be a column named 'Original filename' and each file should have a unique filename";
$lang["csv_upload_condition4"] = "All mandatory fields for any newly created resources must be present in the CSV";
$lang["csv_upload_condition5"] = "For column(s) that have values containing <b>commas( , )</b>, make sure you format it as type \"text\" so you don't have to add quotes (\"\"). When saving as a csv file, make sure to check the option of quoting text type cells";
$lang["csv_upload_condition6"] = "You can download a CSV file example by clicking on <a href=\"../../documentation/csv_upload_example.csv\">csv-upload-example.csv</a>";
$lang["csv_upload_condition7"] = "To update existing resource data you can download a CSV with the existing metadata by clicking on the 'CSV export - metadata' option from the collection or search results actions menu";
$lang["csv_upload_condition8"] = "You can re-use a previously configured CSV mapping file by clicking on 'Upload CSV configuration file'";
$lang["csv_upload_condition9"] = "To update location, latitude and longitude values must be combined in a single column with a comma separator or in two different fields.";
$lang["csv_upload_error_no_permission"] = "You do not have the correct permissions to upload a CSV file";
$lang["check_line_count"] = "At least two rows found in CSV file";
$lang["csv_upload_file"] = "Select CSV file";
$lang["csv_upload_default"] = "Default";
$lang["csv_upload_error_no_header"]             = "No header row found in file";
$lang["csv_upload_create_new"]                  = "Create new resources";
$lang["csv_upload_update_existing"]             = "Update existing resources";
$lang["csv_upload_create_alternatives"]         = "Create alternative file records";
$lang["csv_upload_update_existing_collection"]  = "Only update resources in a specific collection?";
$lang["csv_upload_process"]                     = "Process";
$lang["csv_upload_add_to_collection"]           = "Add newly created resources to current collection?";
$lang["csv_upload_step1"]                       = "Step 1 - Select file";
$lang["csv_upload_step2"]                       = "Step 2 - Default resource options";
$lang["csv_upload_step3"]                       = "Step 3 - Map columns to metadata fields";
$lang["csv_upload_step4"]                       = "Step 4 - Checking CSV data";
$lang["csv_upload_step5"]                       = "Step 5 - Processing CSV";
$lang["csv_upload_update_existing_title"]       = "Update existing resources";
$lang["csv_upload_update_existing_notes"]       = "Select the options required to update existing resources";
$lang["csv_upload_create_new_title"]            = "Create new resources";
$lang["csv_upload_create_new_notes"]            = "Select the options required to create new resources";
$lang["csv_upload_create_alternatives_title"]   = "Create alternative file records";
$lang["csv_upload_create_alternatives_notes"]   = "Select the options required to create new alternative file records";
$lang["csv_upload_map_fields_notes"]            = "Match the columns in the CSV to the required metadata fields. Clicking 'Next' will check the CSV without actually changing data";
$lang["csv_upload_map_fields_auto_notes"]       = "Metadata fields have been pre-selected based on names or titles but please check that these are correct";
$lang["csv_upload_workflow_column"]             = "Select the column that contains the workflow state ID";
$lang["csv_upload_workflow_default"]            = "Default workflow state if no column selected or if no valid state found in column";
$lang["csv_upload_access_column"]               = "Select the column that contains the access level (0=Open, 1=Restricted, 2=Confidential)";
$lang["csv_upload_access_default"]              = "Default access level if no column is selected or if no valid access found in column";
$lang["csv_upload_resource_type_column"]        = "Select the column that contains the resource type identifier";
$lang["csv_upload_resource_type_default"]       = "Default resource type if no column selected or if no valid type is found in column";
$lang["csv_upload_resource_match_column"]       = "Select the column that contains the resource identifier";
$lang["csv_upload_match_type"]                  = "Match resource based on resource ID or metadata field value?";
$lang["csv_upload_multiple_match_action"]       = "Action to take if multiple matching resources are found";
$lang["csv_upload_multiple_match_all"]          = "Update all matching";
$lang["csv_upload_multiple_match_none"]         = "Update none";
$lang["csv_upload_location"]                    = "Select the column that contains the location for the resource, or Latitude if using separate columns";
$lang["csv_upload_longitude"]                   = "Select the column for Longitude if separate to the column above";
$lang["csv_upload_validation_notes"]            = "Check the validation messages below before proceeding. Click Process to commit the changes";
$lang["csv_upload_upload_another"]              = "Upload another CSV";
$lang["csv_upload_mapping config"]              = "CSV column mapping settings";
$lang["csv_upload_download_config"]             = "Download CSV mapping settings as file";
$lang["csv_upload_upload_config"]               = "Upload CSV mapping file";
$lang["csv_upload_upload_config_question"]      = "Upload CSV mapping file? Use this if you have uploaded a similar CSV before and have saved the configuration";
$lang["csv_upload_upload_config_set"]           = "CSV configuration set";
$lang["csv_upload_upload_config_clear"]         = "Clear CSV mapping configuration";
$lang["csv_upload_mapping_ignore"]              = "DO NOT USE";
$lang["csv_upload_mapping_unavailable"]         = "The saved field is unavailable. Review this column and choose another field or skip it.";
$lang["csv_upload_mapping_header"]              = "Column Header";
$lang["csv_upload_mapping_csv_data"]            = "Sample data from CSV";
$lang["csv_upload_using_config"]                = "Using existing CSV configuration";
$lang["csv_upload_process_offline"]             = "Process CSV file offline? This should be used for large CSV files. You will be notified via a ResourceSpace message once the processing is complete";
$lang["csv_upload_oj_created"]                  = "CSV upload job created with job ID # [jobref]. <br/>You will receive a ResourceSpace system message once the job has completed";
$lang["csv_upload_oj_complete"]                 = "CSV upload job complete. Click the link to view the full log file";
$lang["csv_upload_oj_failed"]                   = "CSV upload job failed. Click the link to view the full log file and check for errors";
$lang["csv_upload_processing_x_meta_columns"]   = "Processing %count metadata columns";
$lang["csv_upload_processing_complete"]         = "Processing completed at [time] ([hours] hours, [minutes] minutes, [seconds] seconds";
$lang["csv_upload_error_in_progress"]           = "Processing aborted - this CSV file is already being processed";
$lang["csv_upload_error_field_mapping"]         = "CSV import stopped. A mapped or linked metadata field is unavailable or you do not have permission to edit it.";
$lang["csv_upload_error_file_missing"]          = "Error - CSV file missing: [file]";
$lang["csv_upload_full_messages_link"]          = "Showing only the first 1000 lines, to download the full log file please click <a href='[log_url]' target='_blank'>here</a>";
$lang["csv_upload_ignore_errors"]               = "Ignore errors and process file anyway";
$lang["csv_upload_process_offline_quick"]       = "Skip validation and process CSV file offline? This should only be used for large CSV files when testing on smaller files has been completed. You will be notified via a ResourceSpace message once the upload is complete";
$lang["csv_upload_force_offline"]               = "This large CSV may take a long time to process so will be run offline. You will be notified via a ResourceSpace message once the processing is complete";
$lang["csv_upload_recommend_offline"]           = "This large CSV may take a very long time to process. It is recommended that offline jobs are enabled if you need to process large CSVs";
$lang["csv_upload_createdfromcsvupload"]        = "Created by CSV upload";
$lang["csv_upload_check_file_error"]            = "CSV file can't be opened or read";
$lang["csv_upload_check_utf_error"]             = "CSV file is not valid UTF-8. Invalid character on line ";
$lang["csv_upload_check_removebom"]             = "CSV file has BOM which was not able to be removed";
$lang['csv_upload_validating'] = 'Validating';
$lang['csv_upload_processing'] = 'Processing';
$lang['csv_upload_processing_row'] = 'row [row_number] of [rows_count]';
$lang["page-title_csv_upload_csv_upload"] = "Upload CSV";
$lang["csv_upload_alternative_file_filename_column"]    = "Select the column that contains the filename for the alternative file";
$lang["csv_upload_alternative_file_name_column"]        = "Select the column that contains the name to use for the alternative file record (optional)";
$lang["csv_upload_alternative_file_description_column"] = "Select the column that contains the description for the alternative file record (optional)";
$lang["latitude"] = "latitude";
$lang["longitude"] = "longitude";

$lang["embeddocument_embed"] = "Embed";
$lang["embeddocument_embed_share"] = "Embed document";
$lang["embeddocument_help"] = "Copy and paste the HTML below to embed this document on a remote website.";
$lang["embeddocument_allow_original_download"] = "Allow the PDF variant of the resource file to be downloaded?";
$lang["embeddocument_alreadyonpage"] = "Enter a page number into the box on the right to jump to a specific page.";
$lang["embeddocument_download_pdf"] = "download PDF";
$lang["embeddocument_minimise"] = "minimise";
$lang["embeddocument_maximise"] = "maximise";
$lang["embeddocument_heading"] = "Remote Document Viewer Configuration";
$lang["embeddocument_specify_resourcetype"] = "Please specify which resource type the 'embed' functionality should appear for.";
$lang["embeddocument_document_resourcetype"] = "Remote Document Viewer Resource Type:";
$lang["page-title_embeddocument_viewer"]    = "Embed Document Viewer";
$lang['embeddocument_embed_with_download'] = 'Embed code with PDF download';

$lang["embed"] = "Embed";
$lang["embedslideshow_minimise"] = "&minus; minimise slideshow";
$lang["embedslideshow_maximise"] = "+ maximise slideshow";
$lang["embedslideshow_size"] = "Slideshow size?";
$lang["sizename_pixels"] = "%name (%pixels pixels)";
$lang["embedslideshow_transitiontime"] = "Slide duration?";
$lang["embedslideshow"] = "Embed slideshow";
$lang["embedslideshow_action_description"] = "This will create an external share key and generate a corresponding block of HTML that can be inserted into an external website.";
$lang["generateslideshowhtml"] = "Generate slideshow HTML";
$lang["slideshow"] = "Slideshow";
$lang["slideshowhtml"] = "Slideshow HTML";
$lang["slideshowpreview"] = "Slideshow preview";
$lang["embedslideshow_notavailable"] = "Sorry, this slideshow is no longer available.";
$lang["embedslideshow_alreadyonpage"] = "Enter a page number into the box on the right to jump to a specific page.";
$lang["embedslideshowconfig"] = "Embed Slideshow Configuration";
$lang['embedslideshow_textfield'] = "Display Additional Caption Text?";
$lang['embedslideshow_resourcedatatextfield'] = "Metadata Field to store caption?";
$lang["embedslideshow_maximise_option"] = "Maximise option?";
$lang["embedslideshow_seconds"] = "? seconds";
$lang["embedslideshow_notransition"] = "No automatic transition";
$lang["embedslideshow_directlink"] = "Non-embedded direct URL";
$lang["embedslideshow_directlinkopen"] = "Open direct link (new page)";
$lang['embedslideshow_dynamic_size'] = 'Dynamic resize of preview based on player size?';
$lang["page-title_embedslideshow_viewer"]   = "Embed Slideshow";

$lang["embedvideo_share"] = "Embed video";
$lang["embed_help"] = "Copy and paste the HTML below to embed this video on your site:";
$lang["embed_video_configuration"] = "Embed Video Configuration";
$lang["specify_resourcetype"] = "Please specify which resource type the 'embed' functionality should appear for.";
$lang["video_resourcetype"] = "Video Resource Type";

$lang['propose_changes_configuration']="Configure proposed metadata changes";
$lang['propose_changes_notify_admin']="Notify resource administrators when proposed changes are submitted";
$lang['propose_changes_notify_contributor']="Notify resource contributor when proposed changes are submitted";
$lang['propose_changes_notify_addresses']="Other addresses to notify when proposed changes are submitted (comma separated)";
$lang['propose_changes_option']="Allow users without edit access to propose changes to metadata";
$lang['propose_changes_short']="Propose changes";
$lang['propose_changes_text']="On this page you can propose metadata changes for this resource";
$lang["propose_changes_buttontext"]="Propose change";
$lang["propose_changes_field_name"] ="Field";
$lang["propose_changes_proposed_changes"]="Proposed changes";
$lang["propose_changes_review_proposed_changes"]="Review proposed changes";
$lang["propose_changes_novalue"]="Not set";
$lang["propose_changes_view_user"]="View changes proposed by ";
$lang["propose_changes_current_value"]="Existing value";
$lang["propose_changes_proposed_value"]="Proposed value";
$lang["propose_changes_accept_change"]="Accept";
$lang["propose_changes_save_changes"]="Save changes";
$lang["propose_changes_summary_changes"]="Summary of changes:-";
$lang["propose_changes_proposed_changes_reviewed"]="Your proposed changes have been reviewed.";
$lang["propose_changes_proposed_changes_accepted"]="The following proposed changes have been accepted.";
$lang["propose_changes_proposed_changes_rejected"]="The following proposed changes have been rejected.";
$lang["propose_changes_proposed_changes_submitted"]="Proposed changes have been submitted.";
$lang["propose_changes_proposed_changes_submitted_text"]=" has proposed changes to resource id #";
$lang['propose_changes_always_allow'] = 'Allow users to propose changes to any resource they can view';
$lang['propose_changes_always_allow_help'] = 'If unticked, users can propose changes in collections shared with them where proposals are enabled. The next option also allows proposals on resources with open access.';
$lang['propose_changes_allow_open'] = 'Allow users to propose changes to resources with open access';
$lang["propose_changes_no_changes_to_review"] = '<h1 style="text-align: center;">There are no proposed changes to review.</h1>';
$lang["actions_type_proposed_change"] = "Proposed edit";
$lang["actions_propose_changes"] = "Show me user proposed changes in  my actions list";
$lang["propose_changes_emailreviewed"] = "[img_headerlogo]<br />Your proposed changes have been reviewed.<br/>[changesummary]<br/>Click below to review the changes<br/><a href='[url]'>[url]</a>";
$lang["propose_changes_emailproposedchanges"] = "[img_headerlogo]<br />Proposed changes have been submitted.<br/>[changesummary]<br/>Click below to review the changes<br/><a href='[url]'>[url]</a>";
$lang["page-title_propose_changes_propose_changes"] = "Propose Changes";

$lang['search_notifications_watch_this_search']="Watch this search";
$lang['search_notifications_watched_searches']="Watched searches";
$lang['watched_search_most_recent'] = 'Most recent resource';
$lang['watched_search_recent'] = 'Recent %d resources';
$lang['watched_search_map_area'] = 'Map area near %s';
$lang['watched_search_invalid_map_area'] = 'Invalid map area';
$lang['watched_search_select_area'] = 'Select a new map area, then save your changes.';
$lang['watched_search_view_map'] = 'View on map';
$lang['watched_search_edit_map'] = 'Select a new map area';
$lang['watched_search_more'] = '+%d more';
$lang['watched_search_unavailable_filter'] = 'Unavailable filter';
$lang['search_notifications_introtext']="Use this page to control your saved searches. Administrators can control watched searches for all users.";
$lang['search_notifications_no_watched_searches']="No watched searches found";
$lang['search_notifications_show_for_all_users']="Show watched searches for all users";
$lang['search_notifications_config_heading']="Search notifications setup";
$lang['search_notifications_config_thumbnail_count'] = 'Number of thumbnails in search notifications';
$lang['search_notifications_config_only_changes'] = 'Show only added or removed resources in search notifications';
$lang['search_notifications_new match_found']="new match found";
$lang['search_notifications_new matches_found']="new matches found";
$lang['search_notifications_resource_no_longer_matches']="resource no longer matches";
$lang['search_notifications_resources_no_longer_match']="resources no longer match";
$lang['search_notifications_for_watch_search']="for watched search";
$lang['search_notifications_notify_me']="Notify me when resources match this search";
$lang["and"]="and";
$lang["disable_all"]="Disable all";
$lang["enable_all"]="Enable all";
$lang["disable"]="Disable";
$lang["enable"]="Enable";
$lang["checknow"]="Check now";
$lang["columnheader-enabled"]="Enabled";
$lang["columnheader-last-found"]="Last found";
$lang["search_notifications_watched_searches-tooltip"] = "Control your saved searches";
$lang["page-title_watched_searches"]   = "Watched Searches";

$lang["logconfirmrevert"]           = "Are you sure you wish to revert this change?";
$lang["revertingwillapply"]         = "Reverting will apply the change:";
$lang["revertingwillreplace"]       = "Reverting will replace the current file with:";
$lang["revertingclicktoproceed"]    = "The following changes will be applied:";
$lang["revertingwilladd"]           = "These options will be added:";
$lang["revertingwillremove"]        = "These options will be removed:";
$lang["revertingwillignore"]        = "These obsolete options will be ignored:";
$lang["revert_log_note"]            = "(revert)";
$lang["revertmetadatatodatetime"]   = "Revert to state as of date/time (YYYY-MM-DD HH:MM)";
$lang["logdownloadearlierversion"]  = "Download this earlier version of the file";
$lang["rse_version_configuration"]  = "Resource Versioning (rse_version) configuration";
$lang['rse_version_override_groups'] = 'Allow these groups to bypass version control when replacing files via the API';
$lang["rse_version_log_not_found"]  = "Log entry not found";
$lang["rse_version_revert_state"]   = "Revert state";
$lang["rse_version_rstate_changes"] = "Reverting state for collection #%COLLECTION by replaying events up to, but not including selected record.";
$lang["rse_version_invalid_time"]   = "Reverting to a time prior to [date] is not supported";
$lang["page-title_rse_version_revert"]  = "Revert Resource Version";

$lang['rse_workflow_configuration']="Workflow configuration";
$lang['rse_workflow_summary'] = "<div>Create additional workflow states and define actions for moving resources between them.   <br><br></div>";
$lang['rse_workflow_introduction']="To amend workflow states and actions, use the 'Manage workflow actions' and 'Manage Workflow states' from Admin. Click [link_param] to go to Admin";
$lang['rse_workflow_user_info'] = "These actions will change the workflow status of this resource and may trigger actions for other users.";
$lang['rse_workflow_actions_heading']="Workflow actions";
$lang['rse_workflow_manage_workflow']="Workflow";
$lang['resource-workflow-current'] = 'Current status';
$lang['resource-workflow-attribution'] = 'Set by %user on %date';
$lang['resource-workflow-choices'] = 'Change status to';
$lang['resource-workflow-help'] = 'This changes the status of the resource and may notify other users.';
$lang['resource-workflow-destination'] = 'Moves the resource to %status.';
$lang['resource-workflow-note'] = 'Note (optional)';
$lang['resource-workflow-delete'] = 'Delete resource';
$lang['resource-workflow-unavailable'] = 'No workflow actions are available to you for this status.';
$lang['rse_workflow_manage_actions']="Workflow actions";
$lang['rse_workflow_manage_states']="Workflow states";
$lang['rse_workflow_status_heading']="Actions defined ";
$lang['rse_workflow_action_new']="Create new action";
$lang['rse_workflow_state_new']="Create new workflow state";
$lang['rse_workflow_action_reference']="Action reference (permission)";
$lang['rse_workflow_action_name']="Action name";
$lang['rse_workflow_action_filter'] = 'Filter by state';
$lang['rse_workflow_action_text']="Action text";
$lang['rse_workflow_button_text']="Button text";
$lang['rse_workflow_new_action']="Create new action";
$lang['rse_workflow_action_status_from']="From status";
$lang['rse_workflow_action_status_to']="Destination status";
$lang['rse_workflow_action_check_fields']="Invalid options for workflow action, please check your selected options";
$lang['rse_workflow_action_none_defined']="No workflow actions have been defined";
$lang['rse_workflow_action_edit_action']="Edit action";
$lang['rse_workflow_action_none_specified']="No action specified";
$lang['rse_workflow_action_deleted']="Action deleted";
$lang["rse_workflow_access"]="Access to workflow action";
$lang["rse_workflow_saved"]="Resource successfully moved to state:";
$lang['rse_workflow_edit_state']="Edit workflow state";
$lang['rse_workflow_state_reference']="Workflow state reference";
$lang['rse_workflow_state_name']="Workflow state name";
$lang['rse_workflow_state_fixed']="Fixed in config.php";
$lang["rse_workflow_state_not_editable"]="This archive state is not editable, it either is a required system state, has been set in config.php or does not exist";
$lang['rse_workflow_state_check_fields']="Invalid name or reference for workflow state, please check your entries";
$lang['rse_workflow_state_deleted']="Workflow state deleted";
$lang["rse_workflow_confirm_action_delete"]="Are you sure you want to delete this action?";
$lang["rse_workflow_confirm_state_delete"]="Are you sure you want to delete this workflow state?";
$lang["rse_workflow_state_need_target"]="Please specify a target state reference for any existing resources in this workflow state";
$lang["rse_workflow_confirm_batch_wf_change"] = "Confirm batch Workflow State change";
$lang["rse_workflow_confirm_to_state"] = "The following action will batch edit all of the affected resources and move them to workflow state '%wf_name'";
$lang["rse_workflow_err_invalid_action"] = "Invalid action";
$lang["rse_workflow_err_missing_wfstate"] = "Missing workflow state";
$lang["rse_workflow_affected_resources"] = "Affected resources: %count";
$lang["rse_workflow_confirm_resources_moved_to_state"] = "Successfully moved all affected resources to '%wf_name' workflow state.";
$lang['rse_workflow_skip_required_fields'] = 'When moving resources to this workflow state, exclude from required field checks?';
$lang['rse_workflow_state_change_failed_required_fields'] = 'Unable to change archive state to %%ARCHIVE%%. Missing metadata in required fields: %%FIELDS%%.';
$lang["rse_workflow_state_notify_group"]="When resources enter this state, create actions for this user group:";
$lang["rse_workflow_state_notify_help"]="Users will see resources in this state appearing as actions, rather than receiving simple notifications";
$lang["rse_workflow_state_notify_message"]="There are new resources in the workflow state: ";
$lang['rse_workflow_more_notes_label'] = 'Allow addition of extra notes when changing workflow?';
$lang['rse_workflow_notify_user_label'] = 'Should contributor be notified?';
$lang['rse_workflow_simple_search_label'] = "Include workflow state in default searches (certain special searches may ignore this)";
$lang['rse_workflow_link_open'] = 'More';
$lang['rse_workflow_link_close'] = 'Close';
$lang['rse_workflow_more_notes_title'] = 'Notes:';
$lang['rse_workflow_email_from'] = 'Email address to send notification from (will use %EMAILFROM% if blank):';
$lang['rse_workflow_bcc_admin'] = 'Notify system administrators when the contributor is notified';
$lang["rse_workflow_manage_workflow-tooltip"] = "Create and manage workflow states";
$lang["page-title_rse_workflow_batch_action"]           = "Batch Workflow Action";
$lang["page-title_rse_workflow_edit_action"]            = "Edit Workflow Action";
$lang["page-title_rse_workflow_edit_state"]             = "Edit Workflow State";
$lang["page-title_rse_workflow_edit_workflow_actions"]  = "Edit Workflow Actions";
$lang["page-title_rse_workflow_edit_workflow_states"]   = "Edit Workflow States";
$lang["page-title_rse_workflow_edit_workflow"]          = "Edit Workflow";
$lang["rse_workflow_state_change_failed_permissions"] = "Unable to change archive state to %%ARCHIVE%%. Missing access to empty required fields.";

$lang['track_fields'] = 'Fields to track';
$lang['track_field_history_field_history_page_title'] = '%fieldtitle% - History';
$lang['track_field_history_change'] = 'Change';
$lang['track_field_history_error_no_records'] = 'No edit history found for this field.';
$lang["page-title_track_field_history_field_history_log"]   = "Field History";

$lang['transform']="Transform";
$lang['transformimage']="Transform Image";
$lang['transformed']="Transform";
$lang['imagetools']="Image tools";
$lang['imagetoolstransform']="Image tools - Transform";
$lang['imagetoolstransformoriginal']="Image tools - Transform Original";
$lang['transform_tool_crop'] = 'Crop';
$lang['transform_tool_rotate'] = 'Rotate';
$lang['transform_tool_flip_horizontal'] = 'Flip horizontally';
$lang['transform_tool_flip_vertical'] = 'Flip vertically';
$lang['transform_tool_adjustments'] = 'Adjustments';
$lang['transformblurb']="Choose an action and use the toolbar to edit the image. To crop, select the crop tool and drag across the image. Move or resize the selection as needed. Leave width and height blank to keep the selected area at its original size.";
$lang['transformblurb-original']="To crop the image, drag your pointer across the image. You can move and resize the crop box once you have created it. When you are done, press transform original. Optionally, you can choose a width and/or height to rescale the cropped image.<br/><br/><strong>All the options below can be left blank.</strong> If you don't provide a width and height, the original height and width of the crop area will be used.";
$lang['width']="New width";
$lang['height']="New height";
$lang['px']="px";
$lang['noimagefound'] = "Error: No image found.";
$lang['scaled'] = "Scaled";
$lang['cropped'] = "Cropped";
$lang['tweaked'] = "Tweaked";
$lang['nonnumericcrop'] = "Error: Non-numeric crop requested.";
$lang['description_for_alternative_file'] = "Description (for alternative file)";
$lang['errorspecifiedbiggerthanoriginal'] = "Error: Specified width or height is greater than the original image.";
$lang['errormustchoosecropscale'] = "Error: You must choose a crop and/or enter scaling values.";
$lang['savealternative']="Save as alternative file";
$lang['rotation']="Rotation";
$lang['rotation0']="No Rotation";
$lang['rotation90']="90 degrees CW";
$lang['rotation180']="180 degrees";
$lang['rotation270']="90 degrees CCW";
$lang['fliphorizontal']="Flip horizontally?";
$lang['transform_original']="Transform original";
$lang['priorversion']="Prior version";
$lang['replaced']="Replaced";
$lang['replaceslideshowimage']="Replace slideshow image";
$lang['slideshowsequencenumber']="Sequence number (1, 2, 3 etc.)";
$lang['transformcrophelp']="Drag across the image to select a crop area.";
$lang['originalsize']="Original Size";
$lang['allow_upscale']="Allow upscale?";
$lang['batchtransform'] = "Batch transform";
$lang['batchtransform-introtext']="WARNING: This will permanently change the original resource files. Use caution!";
$lang['error-crop-imagemagick-not-configured']="Error: ImageMagick must be configured for crop functionality. Please contact your system administrator.";
$lang['error-dimension-zero'] = "Error: transform preview image has a calculated width/height of zero.";
$lang['no_resources_found']="no resources found";
$lang['batch_transforming_collection']="Batch transforming collection %col";
$lang['not-transformed']="was not transformed: Access Denied.";
$lang['error-unable-to-rename']="Error: unable to rename transformed file for resource %res.";
$lang['error-transform-failed']="Error: Transform of resource %res failed.";
$lang['transform_summary']="Summary";
$lang['resources_in_collection-1']="1 resource in collection.";
$lang['resources_in_collection-2']="%qty resources in collection.";
$lang['resources_transformed_successfully-0']="0 resources transformed successfully.";
$lang['resources_transformed_successfully-1']="1 resource transformed successfully.";
$lang['resources_transformed_successfully-2']="%qty resources transformed successfully.";
$lang['errors-1']="1 error.";
$lang['errors-2']="%qty errors.";
$lang["transform_preview_gen_error"] = "Error generating transform preview.";
$lang['transform_configuration']="Transform Configuration";
$lang['cropper_debug']="Cropper Debug";
$lang['systemconfig_add_format'] = 'New format';
$lang['output_formats']="Output Formats";
$lang['input_formats'] = 'Enable image tools for formats';
$lang['systemconfig_remove_format_confirm'] = 'Are you sure you want to remove %format from this list?';
$lang['custom_filename']="Custom Filename";
$lang['allow_rotation']="Allow Rotation";
$lang['allow_transform_original']="Allow Transform Original";
$lang['use_repage']="Use 'repage'";
$lang['enable_batch_transform']="Enable Batch Transform";
$lang['cropper_enable_alternative_files']='Enable storing alternative files';
$lang['slideshow_enable_image_tools'] = 'To add or replace slideshow images, select Enable replacing the slideshow in System Configuration under Image tools.';
$lang['enable_replace_slideshow']='Enable replacing the slideshow';
$lang['cropper_restricteduse_groups']='Restrict to rescale only (no rotate or crop options) for the selected groups';
$lang['transformblurbrestricted']="Choose a width and/or height to rescale the image. When you are done, choose a name and format for the new file and click download.<br/><br/>";
$lang['cropper_resolutions']="Preset resolution changes e.g 72,300. If set the values here will be available for users to select as the embedded file resolution";
$lang['cropper_resolution_select']="Select from the preset resolution (PPI).<br>Leave blank to use the original resolution value";
$lang['cropper_quality_select'] = "Allow user to select the quality of resultant file (JPG/PNG only)";
$lang['cropper_srgb_option'] = "Add option to force use of sRGB profile";
$lang['cropper_jpeg_rgb'] = "Force sRGB (overrides user option)";
$lang['cropper_use_srgb'] = "Use sRGB";
$lang['transform-recrop'] = "Re-crop image";
$lang['transform-slideshow-title'] = 'Crop slideshow image';
$lang['transform-slide-settings'] = 'Slide settings';
$lang['transform-slide-size'] = 'Target size';
$lang['transform-slide-position'] = 'Sequence number';
$lang['use_system_icc_profile_config'] = "Use system configuration setting for ICC profile processing. Will override sRGB options above.";
$lang['transform_update_preview']   = "Update preview";
$lang['transform_preset_sizes']     = "Select from predefined target size";
$lang['error_crop_invalid'] = "Please select a region of the image";
$lang['cropper_preset_sizes'] = "Predefined sizes";
$lang["page-title_transform_collection_transform"]  = "Transform Resource";
$lang["page-title_transform_crop"]                  = "Crop Resource";
$lang["use_filename_as_title"] = "Use filename as title";
$lang['error-resolution-zero'] = "Error: Original image has a calculated width/height of zero.";
$lang['error-preview-missing'] = "Error: Unable to find preview image";
$lang['systemconfig_switch_document_type'] = 'Resource type for embedding images and documents';
$lang['systemconfig_switch_media_type'] = 'Resource type for embedding audio and video';

$lang['systemconfig_switch_all_supported_types'] = 'All resource types with a supported file format';

$lang['featured-hierarchy'] = 'Featured Collections hierarchy';
$lang['featured-hierarchy-show'] = 'Show collection hierarchy';
$lang['featured-hierarchy-hide'] = 'Hide collection hierarchy';
$lang['featured-hierarchy-collapse'] = 'Collapse all';
$lang['featured-hierarchy-expand'] = 'Expand all';
$lang['featured-hierarchy-branch'] = 'Toggle branch for %name';
$lang['featured-hierarchy-empty'] = 'No collections are available in this hierarchy. Smart Featured Collections are shown separately.';
$lang['featured-hierarchy-error'] = 'The collection hierarchy could not be updated. Please try again.';

$lang['transform-edit-image'] = 'Edit Image';
$lang['transform-edit-image-action-hint'] = 'What do you want to do with your edited image?';
$lang['transform-crop'] = 'Crop';
$lang['transform-adjustments'] = 'Adjustments';
$lang['transform-gamma'] = 'Gamma';
$lang['transform-crop-original-dimension'] = 'Original: %s%s';
$lang['transform-alternative-name'] = 'Alternative file name';
$lang['transform-alternative-description'] = 'Alternative file description';
$lang["embedvideo_generate"] = "Generate embed code";
$lang["embedvideo_generate_help"] = "Generate HTML to embed this video on another website.";
$lang["embedvideo_code"] = "Embed code";
$lang["embedimage_share"] = "Embed image";
$lang["embedimage_generate_help"] = "Create a full-access external share to embed this image on another website.";
$lang["embedimage_help"] = "Copy and paste the HTML below to embed this image on a remote website.";
$lang["embeddocument_generate"] = "Generate embed code";
$lang["embeddocument_generate_help"] = "Create a full-access external share to embed this document on another website.";
$lang["embeddocument_code"] = "Embed code";
$lang["embeddocument_show_download"] = "Show the PDF download link in the viewer";
$lang["page-title_embeddocument_embed"] = "Embed document";

$lang['maintenance_cli_only'] = 'This maintenance operation is available from the command line only.';
