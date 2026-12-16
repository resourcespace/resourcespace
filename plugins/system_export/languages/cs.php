<?php
$lang['system_export_title'] = 'Systémový export';
$lang['system_export_intro'] = 'Exportujte úložiště souborů jako archiv TAR a databázi jako samostatný SQL dump.';
$lang['system_export_filestore'] = 'Úložiště souborů';
$lang['system_export_database'] = 'Databáze';
$lang['system_export_download_all'] = 'Stáhnout celé úložiště souborů';
$lang['system_export_download_sql'] = 'Stáhnout SQL dump';
$lang['system_export_folder_downloads'] = 'Stahování podle složek nejvyšší úrovně';
$lang['system_export_root_files'] = 'Soubory a odkazy v kořenovém adresáři úložiště souborů';
$lang['system_export_estimate_sizes'] = 'Odhad velikostí úložiště souborů';
$lang['system_export_estimate_starting'] = 'Odhaduji velikosti úložiště souborů. Prohledávání úložiště může chvíli trvat.';
$lang['system_export_estimate_progress'] = 'Prohledávám [folder]. Dosud spočítáno [count] souborů ([size]).';
$lang['system_export_size_note'] = 'Velikosti jsou celkový obsah souborů před režijními náklady TAR. Jejich výpočet vyžaduje prohledání úložiště.';

$lang['system_export_retry_note'] = 'Pokud je stahování přerušeno, opakujte archiv, který byl ovlivněn. Rozbalte všechny archivy složek a archiv kořenových souborů do stejného adresáře.';
$lang['system_export_filestore_note'] = 'Složka tmp na nejvyšší úrovni je vyloučena. Symbolické odkazy jsou archivovány jako odkazy.';
$lang['system_export_snapshot_note'] = 'Stahování filestore a databáze jsou oddělené. Pozastavte zápisy a pozadí úloh pro konzistentní zálohu.';
$lang['system_export_tar_unavailable'] = 'Export filestore vyžaduje spuštění PHP procesu, GNU tar nebo bsdtar a čitelný filestore.';
$lang['system_export_sql_unavailable'] = 'Předběžná kontrola databáze selhala. Zkontrolujte spuštění PHP procesu, nakonfigurovaný adresář MySQL utilit a připojení k databázi a oprávnění pro dump.';
$lang['system_export_failed'] = 'Systémový export selhal. Zkontrolujte protokol aktivit a exportní nástroje a oprávnění serveru.';
$lang['system_export_incomplete'] = 'Systémový export selhal po spuštění [filename]. Zahodťe tento soubor ke stažení a zkuste export znovu. Podrobnosti najdete v protokolu aktivit.';
$lang['system_export_failure_notice'] = 'Pokud export selže po zahájení stahování, ResourceSpace vám zašle zprávu s identifikací neúplného souboru.';
$lang['system_export_started'] = 'Systémový export spuštěn';
$lang['plugin-system_export-title'] = 'Systémový export';
$lang['plugin-system_export-desc'] = 'Přímý přenos filestore jako TAR a databáze jako SQL bez dočasných souborů.';
