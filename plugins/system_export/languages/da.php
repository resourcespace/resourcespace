<?php
$lang['system_export_sql_unavailable'] = 'Databaseforberedelse mislykkedes. Kontroller PHP-processens udførelse, den konfigurerede MySQL-værktøjsmappe samt databaseforbindelse og dump-tilladelser.';
$lang['system_export_failed'] = 'Systemeksporten mislykkedes. Kontroller aktivitetsloggen samt serverens eksportværktøjer og tilladelser.';
$lang['system_export_incomplete'] = 'Systemeksporten mislykkedes efter start af [filename]. Kassér denne download og prøv eksporten igen. Se aktivitetsloggen for detaljer.';
$lang['system_export_failure_notice'] = 'Hvis en eksport mislykkes efter downloadstart, sender ResourceSpace dig en besked med oplysninger om den ufuldstændige fil.';
$lang['system_export_started'] = 'Systemeksport startet';
$lang['plugin-system_export-title'] = 'Systemeksport';
$lang['plugin-system_export-desc'] = 'Streamer filarkivet som TAR og databasen som SQL uden midlertidige filer.';

$lang['system_export_title'] = 'Systemeksport';
$lang['system_export_intro'] = 'Eksporter filestore som en TAR-arkiv og databasen som en separat SQL-dump.';
$lang['system_export_filestore'] = 'Filestore';
$lang['system_export_database'] = 'Database';
$lang['system_export_download_all'] = 'Download hele filestore';
$lang['system_export_download_sql'] = 'Download SQL-dump';
$lang['system_export_folder_downloads'] = 'Download efter øverste mappe';
$lang['system_export_root_files'] = 'Filer og links i filestore-roden';
$lang['system_export_estimate_sizes'] = 'Estimer filestore-størrelser';
$lang['system_export_estimate_starting'] = 'Estimerer filestore-størrelser. Scanning af filestore kan tage lidt tid.';
$lang['system_export_estimate_progress'] = 'Scanner [folder]. Talt [count] filer indtil videre ([size]).';
$lang['system_export_size_note'] = 'Størrelser er det samlede filindhold før TAR-overhead. Beregning af dem scanner filestore.';
$lang['system_export_retry_note'] = 'Hvis en download afbrydes, prøv igen med det berørte arkiv. Udpak alle mappearkiver og rod-filarkivet i samme mappe.';
$lang['system_export_filestore_note'] = 'Den øverste tmp-mappe er udelukket. Symbolske links arkiveres som links.';
$lang['system_export_snapshot_note'] = 'Filestore- og database-downloads er separate. Sæt skrivninger og baggrundsjob på pause for en konsistent backup.';
$lang['system_export_tar_unavailable'] = 'Filestore-eksport kræver PHP-proceskørsel, GNU tar eller bsdtar og en læsbar filestore.';
