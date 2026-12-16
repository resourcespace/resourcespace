<?php
$lang['system_export_title'] = 'Sistemski izvoz';
$lang['system_export_intro'] = 'Izvezite datotečni spremnik kao TAR arhivu i bazu podataka kao zaseban SQL dump.';
$lang['system_export_filestore'] = 'Datotečni spremnik';
$lang['system_export_database'] = 'Baza podataka';
$lang['system_export_download_all'] = 'Preuzmite cijeli datotečni spremnik';
$lang['system_export_download_sql'] = 'Preuzmite SQL dump';
$lang['system_export_folder_downloads'] = 'Preuzimanje po vršnoj mapi';
$lang['system_export_root_files'] = 'Datoteke i poveznice u korijenu datotečnog spremnika';
$lang['system_export_estimate_sizes'] = 'Procjena veličina datotečnog spremnika';

$lang['system_export_estimate_starting'] = 'Procjena veličine spremišta datoteka. Skeniranje spremišta može potrajati.';
$lang['system_export_estimate_progress'] = 'Skeniranje [folder]. Dosad prebrojano [count] datoteka ([size]).';
$lang['system_export_size_note'] = 'Veličine su ukupni sadržaj datoteka prije TAR režijskih troškova. Njihovo izračunavanje zahtijeva skeniranje spremišta.';
$lang['system_export_retry_note'] = 'Ako je preuzimanje prekinuto, pokušajte ponovo s pogođenom arhivom. Izvucite sve arhive mapa i arhivu korijenskih datoteka u isti direktorij.';
$lang['system_export_filestore_note'] = 'Najviša tmp mapa je isključena. Simboličke veze arhiviraju se kao veze.';
$lang['system_export_snapshot_note'] = 'Preuzimanja spremišta i baze podataka su odvojena. Pauzirajte zapise i pozadinske zadatke radi konzistentne sigurnosne kopije.';
$lang['system_export_tar_unavailable'] = 'Izvoz spremišta zahtijeva izvršavanje PHP procesa, GNU tar ili bsdtar te čitljivo spremište.';
$lang['system_export_sql_unavailable'] = 'Provjera baze podataka nije uspjela. Provjerite izvršavanje PHP procesa, konfiguriranu mapu MySQL alata te vezu i dopuštenja baze podataka za izvoz.';
$lang['system_export_failed'] = 'Izvoz sustava nije uspio. Provjerite zapis aktivnosti i izvozna sredstva i dopuštenja na poslužitelju.';
$lang['system_export_incomplete'] = 'Izvoz sustava nije uspio nakon početka [filename]. Odbacite ovo preuzimanje i pokušajte ponovo. Provjerite zapis aktivnosti za detalje.';
$lang['system_export_failure_notice'] = 'Ako izvoz zakaže nakon početka preuzimanja, ResourceSpace će vam poslati poruku s informacijom o nepotpunoj datoteci.';
$lang['system_export_started'] = 'Izvoz sustava započeo';
$lang['plugin-system_export-title'] = 'Izvoz sustava';
$lang['plugin-system_export-desc'] = 'Strimira spremište kao TAR i bazu kao SQL bez privremenih datoteka.';
