<?php

$lang['system_export_title'] = 'System Export';
$lang['system_export_intro'] = 'Export the filestore as a TAR archive and the database as a separate SQL dump.';
$lang['system_export_filestore'] = 'Filestore';
$lang['system_export_database'] = 'Database';
$lang['system_export_download_all'] = 'Download entire filestore';
$lang['system_export_download_sql'] = 'Download SQL dump';
$lang['system_export_folder_downloads'] = 'Download by top-level folder';
$lang['system_export_root_files'] = 'Files and links at the filestore root';
$lang['system_export_estimate_sizes'] = 'Estimate filestore sizes';
$lang['system_export_estimate_starting'] = 'Estimating filestore sizes. Scanning the filestore can take a while.';
$lang['system_export_estimate_progress'] = 'Scanning [folder]. Counted [count] files so far ([size]).';
$lang['system_export_size_note'] = 'Sizes are the total file contents before TAR overhead. Calculating them scans the filestore.';
$lang['system_export_retry_note'] = 'If a download is interrupted, retry the affected archive. Extract all folder archives and the root files archive into the same directory.';
$lang['system_export_filestore_note'] = 'The top-level tmp folder is excluded. Symbolic links are archived as links.';
$lang['system_export_snapshot_note'] = 'The filestore and database downloads are separate. Pause writes and background jobs for a consistent backup.';
$lang['system_export_tar_unavailable'] = 'Filestore export requires PHP process execution, GNU tar or bsdtar, and a readable filestore.';
$lang['system_export_sql_unavailable'] = 'Database preflight failed. Check PHP process execution, the configured MySQL utilities directory, and the database connection and dump permissions.';
$lang['system_export_failed'] = 'The system export failed. Check the activity log and the server’s export utilities and permissions.';
$lang['system_export_incomplete'] = 'System export failed after starting [filename]. Discard this download and retry the export. Check the activity log for details.';
$lang['system_export_failure_notice'] = 'If an export fails after the download starts, ResourceSpace will send you a message identifying the incomplete file.';
$lang['system_export_started'] = 'System export started';
