<?php

declare(strict_types=1);

$lang['resourcebot_source'] = 'Knowledge Base';
$lang['resourcebot_new_tab'] = 'Opens in a new tab';
$lang['resourcebot_inherited'] = 'This group inherits permissions. Review the parent group before making changes.';
$lang['resourcebot_title'] = 'ResourceBot';
$lang['resourcebot_key'] = 'OpenAI API key';
$lang['resourcebot_saved'] = 'A key is saved. Leave blank to keep it, enter a replacement or type REMOVE to clear it.';
$lang['resourcebot_model'] = 'Responses API model';
$lang['resourcebot_user_limit'] = 'Daily turns per user (0 for unlimited)';
$lang['resourcebot_site_limit'] = 'Daily turns across this system (0 for unlimited)';
$lang['resourcebot_rounds'] = 'Maximum model requests per turn (2–6)';
$lang['resourcebot_tokens'] = 'Maximum output tokens per request (500–4000)';
$lang['resourcebot_about'] = 'Only requests sent to the model count towards these limits. OpenAI charges '
    . 'apply. Use a dedicated project key.';
$lang['resourcebot_setup'] = 'Add an OpenAI API key in the ResourceBot plugin settings to start using guided help.';
$lang['resourcebot_privacy'] = 'OpenAI receives your questions, recent conversation and a simplified map'
    . ' of your screen with data removed. Leave out personal information, filenames and secrets. '
    . 'AI can make mistakes.';
$lang['resourcebot_welcome'] = 'What would you like to do?';
$lang['resourcebot_start'] = 'Help me get started';
$lang['resourcebot_goal'] = 'What will you use your library for? What do you want to organise and who needs to use it?';
$lang['resourcebot_example'] = 'How do collections work?';
$lang['resourcebot_upload'] = 'How do I upload my first files?';
$lang['resourcebot_admin'] = 'How do I set up resource types?';
$lang['resourcebot_branding'] = 'How do I add our logo at the top?';
$lang['resourcebot_field_found'] = 'I’ve highlighted the matching field for you.';
$lang['resourcebot_ask'] = 'Ask ResourceBot';
$lang['resourcebot_send'] = 'Send';
$lang['resourcebot_show'] = 'Show me';
$lang['resourcebot_stop'] = 'Stop';
$lang['resourcebot_complete'] = 'Guide complete!';
$lang['resourcebot_resume'] = 'Resume guide';
$lang['resourcebot_unavailable'] = 'Tell me which part you’d like help with next.';
$lang['resourcebot_reset'] = 'New chat';
$lang['resourcebot_close'] = 'Close';
$lang['resourcebot_busy'] = 'Loading';
$lang['resourcebot_failure'] = 'I could not complete that request. Please try again.';
$lang['resourcebot_limit'] = 'The daily ResourceBot limit has been reached. Try again tomorrow.';
$lang['resourcebot_authentication'] = 'OpenAI rejected the API key. Ask an administrator to check '
    . 'ResourceBot settings.';
$lang['resourcebot_model_access'] = 'This model is unavailable. Ask an administrator to change the ResourceBot model.';
$lang['resourcebot_forbidden'] = 'OpenAI denied access. Ask an administrator to check the project permissions.';
$lang['resourcebot_quota'] = 'OpenAI quota exhausted. Ask an administrator to check the project budget.';
$lang['resourcebot_rate'] = 'OpenAI is receiving too many requests. Please try again shortly.';
$lang['resourcebot_request'] = 'OpenAI rejected the request. Ask an administrator to check the model settings.';
$lang['resourcebot_response_limit'] = 'The answer was too long. Start a new chat or ask a shorter question.';
$lang['resourcebot_provider'] = 'OpenAI is temporarily unavailable. Please try again later.';
$lang['resourcebot_timeout'] = 'The request timed out. Please try again.';
$lang['resourcebot_connection'] = 'ResourceSpace could not connect to OpenAI. Please tell an administrator.';
$lang['resourcebot_end'] = 'Guide paused at the step limit. Ask a new question to continue.';
$lang['resourcebot_expired'] = 'This conversation expired. Ask a new question to start again.';
$lang['resourcebot_go_menu'] = 'Open the highlighted menu.';
$lang['resourcebot_go_myaccount'] = 'Click your profile picture or the person icon at the top to open your '
    . 'account menu.';
$lang['resourcebot_go_teamcentre'] = 'Click the cog at the top of the page to open Admin.';
$lang['resourcebot_go_systemsetup'] = 'Select the System tab.';
$lang['resourcebot_go_systemconfig'] = 'Select the Configuration tab.';
$lang['resourcebot_reveal_api_key'] = 'When your screen is private, select Show hidden property next to API key.';
$lang['resourcebot_protect_api_key'] = 'Keep this key private. Never paste it into a chat or share it with anyone.';
$lang['resourcebot_go_profile'] = 'Choose Profile.';
$lang['resourcebot_go_userpreferences'] = 'Choose Preferences.';
$lang['resourcebot_go_pluginssetup'] = 'Choose Plugins.';
$lang['resourcebot_go_metadatafields'] = 'Choose Metadata fields.';
$lang['resourcebot_go_resourcetypes'] = 'Choose Resource types.';
$lang['resourcebot_go_managecollectionslink'] = 'Choose Your collections.';
$lang['resourcebot_go_featuredcollections'] = 'Open Featured collections.';
$lang['resourcebot_go_advancedsearch'] = 'Open Advanced search.';
$lang['resourcebot_pick_image'] = 'Under Profile image, choose a JPG or JPEG file from your device.';
$lang['resourcebot_save_profile'] = 'Select Save when you’re ready to update your profile.';
$lang['resourcebot_edit_bio'] = 'Enter the text you want people to see on your profile.';
$lang['resourcebot_check_profile'] = 'Check that your profile looks the way you want it to.';
$lang['resourcebot_preferences'] = 'Choose the category you want to personalise. Changes here apply to your account.';
$lang['resourcebot_choose_plugin'] = 'Find a plugin under Available plugins or use the search box above. '
    . 'Select Install next to the one you want. This enables it immediately.';
$lang['resourcebot_field_name'] = 'Enter the field name.';
$lang['resourcebot_field_create'] = 'Choose a field type beside the name, then select Create to add the field.';
$lang['resourcebot_field_settings'] = 'Review the field settings, including which resource types should use it.';
$lang['resourcebot_type_name'] = 'Enter a name for the new resource type.';
$lang['resourcebot_type_create'] = 'Select Create to add this resource type.';
$lang['resourcebot_type_settings'] = 'Review the new resource type’s settings and choose its metadata fields.';
$lang['resourcebot_collections'] = 'Find a collection by name. You can open an existing collection or start '
    . 'a new one here.';
$lang['resourcebot_collection_name'] = 'Manage collections here. Enter a name for your new collection.';
$lang['resourcebot_collection_create'] = 'Create saves the new collection. Select it when you’re ready.';
$lang['resourcebot_collection_settings'] = 'Review the collection settings here. Choose who can see it before sharing.';
$lang['resourcebot_browse_featured'] = 'Choose a collection to see its resources or open a folder to explore '
    . 'its contents.';
$lang['resourcebot_featured_new'] = 'This is the Featured collections page. Select Create new collection.';
$lang['resourcebot_featured_name'] = 'This form lets you name the new featured collection. Enter a name.';
$lang['resourcebot_featured_create'] = 'Check who can see this part of Featured collections, then select Create.';
$lang['resourcebot_check_featured'] = 'Check the collection’s access before adding resources.';
$lang['resourcebot_advanced'] = 'Combine criteria to narrow your search. Leave fields blank to include all '
    . 'their values.';
$lang['resourcebot_search_for'] = 'Enter a keyword or resource ID in the search box.';
$lang['resourcebot_search_first'] = 'Enter your keywords in the search box and press Enter.';
$lang['resourcebot_run_search'] = 'Select the magnifying glass or press Enter to search.';
$lang['resourcebot_results'] = 'Choose a result to view its details. Try fewer keywords to broaden your search.';
$lang['resourcebot_open_filters'] = 'Click the sliders beside the search box to open the filters.';
$lang['resourcebot_go_geographicsearch'] = 'Choose Geographic search.';
$lang['resourcebot_geographic'] = 'Choose an area on the map to find resources with location information.';
$lang['resourcebot_filters'] = 'Choose your filters, then search to see the matching resources.';
$lang['resourcebot_open_upload'] = 'Select Upload. You’ll choose the files and enter their details yourself.';
$lang['resourcebot_upload_help'] = 'Choose your files and add their details. Check the required fields '
    . 'before continuing.';
$lang['resourcebot_open_editor'] = 'Choose Edit metadata for this resource.';
$lang['resourcebot_editor'] = 'Review the fields before editing. Changes may save automatically.';
$lang['resourcebot_open_share'] = 'Open the sharing options for this resource.';
$lang['resourcebot_sharing'] = 'Choose how to share. Check access and expiry before creating or sending a link.';
$lang['resourcebot_download_options'] = 'Open the arrow beside Download to see the available files and sizes.';
$lang['resourcebot_download_check'] = 'Choose the size you need. Selecting it may start the download.';
$lang['resourcebot_about_change_password'] = 'Enter your current password and choose a new one. Keep both '
    . 'passwords out of the chat.';
$lang['resourcebot_choose_language'] = 'Choose your preferred language from the list.';
$lang['resourcebot_save_language'] = 'Select Save to use the new language.';
$lang['resourcebot_about_change_language'] = 'You can return to Language selection to change it again.';
$lang['resourcebot_about_my_contributions'] = 'Open a contribution to review its details and workflow status.';
$lang['resourcebot_about_my_actions'] = 'Choose an action to see what needs your attention.';
$lang['resourcebot_about_my_dashboard'] = 'Choose a tile to edit it or change the order of your personal '
    . 'dashboard tiles.';
$lang['resourcebot_about_my_jobs'] = 'Check the progress of your queued jobs here.';
$lang['resourcebot_about_my_shares'] = 'Review the links you’ve shared. Check the recipients before changing access.';
$lang['resourcebot_about_watched_searches'] = 'Select a saved search to review its notification settings.';
$lang['resourcebot_about_public_collections'] = 'Search by name to find a public collection and open it to '
    . 'see its resources.';
$lang['resourcebot_about_my_requests'] = 'Find your request to check its status.';
$lang['resourcebot_about_research_request'] = 'Describe what you need and check the request before sending it.';
$lang['resourcebot_about_manage_resources'] = 'Choose the group of resources you want to review, such as '
    . 'pending contributions.';
$lang['resourcebot_about_manage_requests'] = 'Open a request to review the resources and intended use before '
    . 'making a decision.';
$lang['resourcebot_about_manage_research'] = 'Choose a research request to review the brief.';
$lang['resourcebot_about_manage_users'] = 'Search for a user, then choose their account to review its '
    . 'details and group.';
$lang['resourcebot_about_manage_dash_tiles'] = 'Choose the audience for the dashboard before adding or editing a tile.';
$lang['resourcebot_about_manage_external_shares'] = 'Find a share to review its resources, recipients and '
    . 'expiry before making changes.';
$lang['resourcebot_about_analytics'] = 'Choose a saved chart or create one to explore usage over time.';
$lang['resourcebot_about_view_reports'] = 'Choose the report and the period you want to review.';
$lang['resourcebot_about_metadatafields'] = 'Find a field by name, then open it to review its type and settings.';
$lang['resourcebot_about_resourcetypes'] = 'Choose the resource type you want to review or edit.';
$lang['resourcebot_about_manage_filters'] = 'Choose a filter to review its conditions before changing who '
    . 'can see resources.';
$lang['resourcebot_about_manage_reports'] = 'Choose a report definition to review its settings.';
$lang['resourcebot_about_manage_sizes'] = 'Choose a size to review its dimensions and download settings.';
$lang['resourcebot_about_manage_content'] = 'Find the page or text you want to edit, then check its language.';
$lang['resourcebot_about_slideshow'] = 'Review the images used in the slideshow before adding or removing one.';
$lang['resourcebot_about_manage_jobs'] = 'Review queued and failed jobs here. Check the job details before '
    . 'retrying or cancelling.';
$lang['resourcebot_about_export_data'] = 'Review what will be included and where the export will be stored '
    . 'before starting.';
$lang['resourcebot_about_api_test'] = 'Choose the API function to inspect its parameters. Running a function '
    . 'can change data.';
$lang['resourcebot_about_metadata_tabs'] = 'Manage the tabs used to group metadata fields.';
$lang['resourcebot_about_installation_check'] = 'Review the results for warnings and missing server components.';
$lang['resourcebot_about_system_log'] = 'Filter by date or search for the activity you want to investigate.';
$lang['resourcebot_about_workflow'] = 'Review the workflow states and the actions that move resources between them.';
$lang['resourcebot_name_user'] = 'Enter a username for the new account.';
$lang['resourcebot_check_user'] = 'Check the user group and approval status before granting access.';
$lang['resourcebot_name_user_group'] = 'Enter the new group name.';
$lang['resourcebot_check_user_group'] = 'Review permissions before adding users to this group.';
$lang['resourcebot_name_filter'] = 'Enter a name for your new filter.';
$lang['resourcebot_check_filter'] = 'Set the filter conditions and check who will be affected.';
$lang['resourcebot_name_report'] = 'Name the report.';
$lang['resourcebot_check_report'] = 'Review the report settings and who can run it.';
$lang['resourcebot_name_download_size'] = 'Enter a short ID for the new size.';
$lang['resourcebot_check_download_size'] = 'Set the dimensions and review the file format.';
$lang['resourcebot_name_metadata_tab'] = 'Enter a name for the new tab.';
$lang['resourcebot_check_metadata_tab'] = 'You can assign metadata fields to the tab in the field settings.';

$lang['resourcebot_confirm_create'] = 'Check the details, then select Create to add it.';
$lang['resourcebot_select_page'] = 'Choose %page.';
$lang['resourcebot_configure'] = 'Review the %page settings. Changes here can affect everyone and may save '
    . 'immediately.';
$lang['resourcebot_personalise'] = 'Adjust your %page settings here. These changes apply to your account.';
$lang['resourcebot_add_resource'] = 'Check the active collection, then select the plus to add this resource.';
$lang['resourcebot_remove_resource'] = 'Select the minus to remove the resource from this collection. The '
    . 'resource stays in the library.';
$lang['resourcebot_check_bar'] = 'Open the collection bar to check its contents.';
$lang['resourcebot_open_bar'] = 'Select the collection tab to see your current collection.';
$lang['resourcebot_bar_help'] = 'Use the collection bar to switch collections or choose an action for the current one.';
$lang['resourcebot_open_comments'] = 'Open the comments for this resource.';
$lang['resourcebot_comments'] = 'Read the discussion here. Check who can see your comment before posting.';
$lang['resourcebot_go_admin_tab'] = 'Choose the Admin tab.';

$lang['resourcebot_new_tile'] = 'Choose Create text only dash tile.';
$lang['resourcebot_special_tiles'] = 'Choose Special dash tiles.';
$lang['resourcebot_choose_tile'] = 'Pick the type of tile you want. Review the preview and who will see it '
    . 'before you create it.';
$lang['resourcebot_search_tile'] = 'Open Actions above the results and choose Save to dash tile.';
$lang['resourcebot_collection_tile'] = 'In the collection bar, open Actions and choose Create new dash tile.';
$lang['resourcebot_tile_title'] = 'Check the tile’s target link and enter a title.';
$lang['resourcebot_tile_text'] = 'Enter the text you want on your tile.';
$lang['resourcebot_create_tile'] = 'Check the preview and audience, then select Create to add your tile.';
$lang['resourcebot_view_tile'] = 'Look for your tile on the dashboard. You can manage it under Your dashboard tiles.';
$lang['resourcebot_tile_details'] = 'Give your tile a title and choose how it should look. Check its '
    . 'audience before selecting Create.';

$lang['resourcebot_enter_query'] = 'Enter your SQL in Query. I can draft a query if you tell me what you '
    . 'want the report to show.';
$lang['resourcebot_save_report'] = 'Check the query and who can see the results before selecting Save.';
$lang['resourcebot_go_mymessages'] = 'Click the envelope at the top of the page to open your messages.';
$lang['resourcebot_go_read_messages'] = 'Choose Messages to open the full list.';
$lang['resourcebot_go_send_message'] = 'Choose New message.';
$lang['resourcebot_read_messages'] = 'Choose a message to read it. Use Reply to continue a conversation.';
$lang['resourcebot_choose_recipient'] = 'Start typing the recipient’s name and select the right person from '
    . 'the suggestions.';
$lang['resourcebot_write_message'] = 'Check the recipient, then write your message in the Message box.';
$lang['resourcebot_send_message'] = 'Select Send when you’re ready to send the message to the listed recipients.';
$lang['resourcebot_message_check'] = 'Check the conversation for your message.';
$lang['resourcebot_clarify'] = 'What would you like to change? I can walk you through the next action.';

$lang['resourcebot_review'] = 'Review this draft before using it. Totals can include records that report viewers '
    . 'cannot normally access.';

$lang['resourcebot_collection_action'] = 'Open Actions on the same row as the collection and choose %page.';
$lang['resourcebot_choose_action'] = 'Open the highlighted Actions menu and choose %page when you’re ready.';
$lang['resourcebot_smart_collection'] = 'Check the collection bar. A smart collection updates as matching '
    . 'resources change.';
$lang['resourcebot_disk_usage'] = 'Use the total to estimate the space needed for these files.';
$lang['resourcebot_edit_batch'] = 'Check which resources are included. Changes here can affect several '
    . 'resources at once.';
$lang['resourcebot_batch_search'] = 'Search for the resources you want to edit. Enter your keywords and press Enter.';
$lang['resourcebot_batch_all'] = 'To edit every result, open Actions and choose Edit all resources. '
    . 'For just some of the results, tick the ones you want instead.';
$lang['resourcebot_batch_selected'] = 'Tick any other resources you want to include, then click Edit selected.';
$lang['resourcebot_pick_batch_items'] = 'Tick the resources you want to change. Choose resources you can edit.';
$lang['resourcebot_batch_collection'] = 'Open Actions above the collection and choose Edit all resources.';
$lang['resourcebot_pick_batch_field'] = 'Check the number of resources, then tick the field you want to change. '
    . 'Fields you leave unticked will stay as they are.';
$lang['resourcebot_batch_mode'] = 'Check the edit mode before entering your changes below. '
    . 'Replace overwrites existing values. To keep them, choose Append if available.';
$lang['resourcebot_batch_save'] = 'Review the fields and edit modes. When you’re ready, choose Save and confirm '
    . 'to apply your changes to all the resources in this batch.';
$lang['resourcebot_batch_check'] = 'Check a few of the edited resources to make sure the changes look right.';
$lang['resourcebot_export_csv'] = 'Check which metadata fields the export includes before sharing the CSV.';
$lang['resourcebot_share_upload'] = 'Review who can upload and when the upload link expires before sharing it.';
$lang['resourcebot_download_group'] = 'Check the file sizes and usage terms before downloading the collection.';
$lang['resourcebot_contact_sheet'] = 'Choose a layout and check the preview before creating the PDF.';
$lang['resourcebot_collection_log'] = 'Review the dates and changes in the collection log.';
$lang['resourcebot_request_all'] = 'Check the resources and describe how you plan to use them before sending '
    . 'the request.';

$lang['resourcebot_choose_featured'] = 'Click the three dots on the tile for the collection you want to move.';
$lang['resourcebot_edit_featured'] = 'Choose Edit from the tile’s menu.';
$lang['resourcebot_move_featured'] = 'In Featured collection category, choose the destination or (top level). '
    . 'The change takes effect as soon as you select it.';
$lang['resourcebot_check_move'] = 'Use the next category list for a deeper location, then check the hierarchy.';

$lang['resourcebot_pick_user'] = 'Use Find to locate the account, then click the username. I’ll wait while you choose.';
$lang['resourcebot_assign_group'] = 'Choose the new group in the Group list. This can change what the user can access.';
$lang['resourcebot_set_approval'] = 'Choose the account status. Check any email options before saving.';
$lang['resourcebot_account_expiry'] = 'Set the date when this account should expire.';
$lang['resourcebot_account_email'] = 'Enter the new email address for this account.';
$lang['resourcebot_account_name'] = 'Update the full name shown for this user.';
$lang['resourcebot_account_username'] = 'Change the username. This may change how the user signs in.';
$lang['resourcebot_account_filter'] = 'Choose the search filter to apply to this account.';
$lang['resourcebot_save_account'] = 'Check the account and access changes, then select Save when you’re ready.';
$lang['resourcebot_pick_resource'] = 'Search or browse, then open the resource you want. I’ll wait while you choose.';
$lang['resourcebot_pick_collection'] = 'Find your collection. From its Actions menu choose Edit collection.';
$lang['resourcebot_pick_action_collection'] = 'Find the collection you want. Open Actions on the same row '
    . 'and choose %page. You can use the search box to narrow the list.';
$lang['resourcebot_choose_share_method'] = 'Choose E-mail collection to send an invitation or Generate URL '
    . 'for a link you can share yourself.';
$lang['resourcebot_collection_email_link'] = 'Choose E-mail collection to write your invitation.';
$lang['resourcebot_collection_url_link'] = 'Choose Generate URL to review the link settings.';
$lang['resourcebot_share_access'] = 'Choose what recipients can access. Then set an expiry date below.';
$lang['resourcebot_share_expiry'] = 'Choose when the link should expire. Review the group and password settings too.';
$lang['resourcebot_share_generate'] = 'Check who can use the link and for how long. '
    . 'Choose Generate external URL when you’re ready to create it.';
$lang['resourcebot_collection_message'] = 'Write your message, then choose the recipients below.';
$lang['resourcebot_collection_recipients'] = 'Choose the recipients for this collection. Check each one '
    . 'before sending.';
$lang['resourcebot_collection_send'] = 'Review recipients, access and expiry. Choose E-mail collection to send it.';
$lang['resourcebot_share_check'] = 'Check the sharing details. You can review external links under Your shares.';
$lang['resourcebot_edit_sheet'] = 'Select a cell to edit the resource. Some fields save automatically. '
    . 'Use Save where it appears.';
$lang['resourcebot_copy_resources'] = 'Review the source and destination before copying. '
    . 'The same resources can belong to both collections.';
$lang['resourcebot_edit_previews'] = 'Choose the resources to use as previews for the collection.';
$lang['resourcebot_publish_collection'] = 'Choose a featured collection category. '
    . 'Check who will have access before publishing.';
$lang['resourcebot_rename_collection'] = 'Enter the new collection name.';
$lang['resourcebot_describe_collection'] = 'Describe what this collection contains.';
$lang['resourcebot_collection_keywords'] = 'Enter keywords to help people find the collection.';
$lang['resourcebot_public_collection'] = 'Changing Access applies immediately. Resource permissions still apply.';
$lang['resourcebot_save_collection'] = 'Review who can access the collection, then select Save.';
$lang['resourcebot_pick_group'] = 'Choose the group you want to edit. I’ll wait for its settings to open.';
$lang['resourcebot_group_permissions'] = 'Open the permissions manager for this group.';
$lang['resourcebot_group_parent'] = 'Choose the parent group. Check which settings will be inherited.';
$lang['resourcebot_group_search'] = 'Select a filter to limit what the group can find.';
$lang['resourcebot_group_edit'] = 'Select a filter to limit which resources this group can edit.';
$lang['resourcebot_group_limit'] = 'Enter the download limit and check the time period it covers.';
$lang['resourcebot_rename_group'] = 'Enter the new name for this group.';
$lang['resourcebot_save_group'] = 'Check how this will affect members and child groups before selecting Save.';
$lang['resourcebot_review_permissions'] = 'Review the permissions carefully. Changes can affect everyone in the group.';
$lang['resourcebot_pick_report'] = 'Choose Edit for the report you want to change.';
$lang['resourcebot_pick_type'] = 'Choose Edit for the resource type you want to change.';
$lang['resourcebot_rename_type'] = 'Enter the new resource type name.';
$lang['resourcebot_extensions'] = 'Review the allowed extensions for this type before changing the list.';
$lang['resourcebot_pick_field'] = 'Choose Edit for the fixed list field whose options you want to manage.';
$lang['resourcebot_field_options'] = 'Open the list of options for this field.';
$lang['resourcebot_review_options'] = 'Review the existing options before adding or changing one.';
$lang['resourcebot_pick_filter'] = 'Choose Edit for the filter you want to change.';
$lang['resourcebot_filter_condition'] = 'Choose how the filter combines its rules.';
$lang['resourcebot_add_filter_rule'] = 'Choose the option to add a rule.';
$lang['resourcebot_review_rule'] = 'Choose the criteria for your new rule and review the effect on access.';
$lang['resourcebot_pick_size'] = 'Choose Edit beside the download size you want to change.';
$lang['resourcebot_size_width'] = 'Enter the width in pixels.';
$lang['resourcebot_size_height'] = 'Enter the height in pixels.';
$lang['resourcebot_pick_content'] = 'Find the text you want to change, then open it for editing.';
$lang['resourcebot_edit_text'] = 'Update the text for the selected language and group.';
$lang['resourcebot_review_text'] = 'Check your changes and choose Save or Save and return to list.';
$lang['resourcebot_pick_request'] = 'Open the request you want to assign.';
$lang['resourcebot_request_assignee'] = 'Choose the person who should handle this request.';
$lang['resourcebot_pick_tile'] = 'Choose Edit for the tile you want to change.';
$lang['resourcebot_save_changes'] = 'Check your changes, then select Save when you’re ready.';
$lang['resourcebot_check_changes'] = 'Check that the changes appear as expected.';
$lang['resourcebot_tab_files'] = 'Open Files for this resource.';
$lang['resourcebot_files_help'] = 'Review the available sizes and formats. Choose the file you need before '
    . 'downloading.';
$lang['resourcebot_manage_alternatives'] = 'Choose Manage alternative files.';
$lang['resourcebot_alternatives_help'] = 'Use the controls beside a file to manage it or upload a new alternative.';
$lang['resourcebot_upload_alternative'] = 'Choose the option to upload alternative files.';
$lang['resourcebot_alternative_help'] = 'Choose files to add as alternatives to this resource. Check their '
    . 'names and types.';
$lang['resourcebot_tab_relations'] = 'Open the Relations tab.';
$lang['resourcebot_relations_help'] = 'Open a related resource to see its details.';
$lang['resourcebot_create_related'] = 'Choose the option to create a related resource.';
$lang['resourcebot_related_help'] = 'Check the new resource’s type and metadata before uploading.';
$lang['resourcebot_tab_log'] = 'Open Log to check the history of this resource.';
$lang['resourcebot_log_help'] = 'Use the log filters to narrow down the changes or downloads you want to review.';
$lang['resourcebot_tab_analytics'] = 'Open Analytics for this resource.';
$lang['resourcebot_analytics_help'] = 'Review activity for this resource, including its downloads.';
$lang['resourcebot_tab_workflow'] = 'Open Workflow to see how you can move this resource to a different state.';
$lang['resourcebot_choose_state'] = 'Choose the workflow action you want. Review the destination carefully '
    . 'before applying it.';
$lang['resourcebot_workflow_apply'] = 'Add a note if needed. Check the new state and who can access the resource '
    . 'before you confirm the action.';
$lang['resourcebot_state_help'] = 'Check the current state shown for this resource.';
$lang['resourcebot_resource_lock'] = 'Click the open padlock to lock the resource and prevent others from editing it.';
$lang['resourcebot_resource_unlock'] = 'Click the closed padlock to release the lock.';
$lang['resourcebot_lock_help'] = 'Check the padlock. Release the lock when you finish editing.';
$lang['resourcebot_unlock_help'] = 'Users with edit permission can edit an unlocked resource.';
$lang['resourcebot_resource_rating'] = 'Choose a star to give this resource a rating. The rating is saved immediately.';
$lang['resourcebot_rating_help'] = 'Check the rating shown for this resource.';
$lang['resourcebot_comments'] = 'Click the speech bubble to open comments.';
$lang['resourcebot_comment_body'] = 'Type your comment here.';
$lang['resourcebot_post_comment'] = 'Check the message, then submit your comment when you’re ready.';
$lang['resourcebot_comment_help'] = 'Review the conversation in the comments panel.';
$lang['resourcebot_resource_editor'] = 'Click the pencil and ruler beside the preview to open the editing tools.';
$lang['resourcebot_image_help'] = 'Choose the tool you need. Check the preview and output options before saving.';
$lang['resourcebot_resource_zoom'] = 'Click the magnifying glass beside the preview.';
$lang['resourcebot_zoom_help'] = 'Zoom in and drag the image to inspect the area you need.';
$lang['resourcebot_resource_replace'] = 'Open the file replacement panel. Check the resource before choosing '
    . 'a new file.';
$lang['resourcebot_replace_help'] = 'Replacing a file changes the original for this resource. Review the file first.';
$lang['resourcebot_resource_upload'] = 'Choose Upload preview beside the resource.';
$lang['resourcebot_preview_help'] = 'Choose a preview image to represent the resource.';
$lang['resourcebot_resource_annotations'] = 'Open Annotations beside the preview.';
$lang['resourcebot_annotation_help'] = 'Mark the area of the image you want to describe and add your annotation.';
