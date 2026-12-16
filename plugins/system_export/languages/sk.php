<?php
$lang['system_export_incomplete'] = 'Systémový export zlyhal po spustení [filename]. Zrušte toto stiahnutie a skúste export znova. Pre podrobnosti skontrolujte protokol aktivít.';
$lang['system_export_failure_notice'] = 'Ak export zlyhá po začatí sťahovania, ResourceSpace vám pošle správu s identifikáciou neúplného súboru.';
$lang['system_export_started'] = 'Systémový export spustený';
$lang['plugin-system_export-title'] = 'Systémový export';
$lang['plugin-system_export-desc'] = 'Prenáša úložisko súborov ako TAR a databázu ako SQL bez dočasných súborov.';

$lang['system_export_title'] = 'Systémový export';
$lang['system_export_intro'] = 'Exportujte súborové úložisko ako archív TAR a databázu ako samostatný SQL dump.';
$lang['system_export_filestore'] = 'Súborové úložisko';
$lang['system_export_database'] = 'Databáza';
$lang['system_export_download_all'] = 'Stiahnuť celé súborové úložisko';
$lang['system_export_download_sql'] = 'Stiahnuť SQL dump';
$lang['system_export_folder_downloads'] = 'Sťahovanie podľa najvyššej úrovne priečinka';
$lang['system_export_root_files'] = 'Súbory a odkazy v koreňovom adresári súborového úložiska';
$lang['system_export_estimate_sizes'] = 'Odhadnúť veľkosti súborového úložiska';
$lang['system_export_estimate_starting'] = 'Začína sa odhad veľkostí súborového úložiska. Prehľadávanie súborového úložiska môže chvíľu trvať.';
$lang['system_export_estimate_progress'] = 'Prehľadávam [folder]. Doposiaľ spočítané [count] súborov ([size]).';
$lang['system_export_size_note'] = 'Veľkosti sú celkový obsah súborov pred TAR režijnými nákladmi. Ich výpočet prehľadáva súborové úložisko.';
$lang['system_export_retry_note'] = 'Ak sa sťahovanie preruší, skúste znovu príslušný archív. Rozbaľte všetky archívy priečinkov a archív koreňových súborov do rovnakého adresára.';
$lang['system_export_filestore_note'] = 'Vrchný tmp priečinok je vylúčený. Symbolické odkazy sú archivované ako odkazy.';
$lang['system_export_snapshot_note'] = 'Sťahovanie súborového úložiska a databázy je oddelené. Pozastavte zápisy a pozadie úloh pre konzistentnú zálohu.';
$lang['system_export_tar_unavailable'] = 'Export súborového úložiska vyžaduje vykonávanie PHP procesu, GNU tar alebo bsdtar a čitateľné súborové úložisko.';
$lang['system_export_sql_unavailable'] = 'Predbežná kontrola databázy zlyhala. Skontrolujte vykonávanie PHP procesu, nakonfigurovaný adresár MySQL utilít a pripojenie k databáze a povolenia na dump.';
$lang['system_export_failed'] = 'Systémový export zlyhal. Skontrolujte protokol aktivít a exportné nástroje a povolenia servera.';
