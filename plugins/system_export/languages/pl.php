<?php
$lang['system_export_folder_downloads'] = 'Pobierz według folderu najwyższego poziomu';
$lang['system_export_root_files'] = 'Pliki i linki w katalogu głównym filestore';
$lang['system_export_estimate_sizes'] = 'Szacuj rozmiary filestore';
$lang['system_export_estimate_starting'] = 'Szacowanie rozmiarów filestore. Skanowanie filestore może potrwać.';
$lang['system_export_estimate_progress'] = 'Skanowanie [folder]. Policzone dotąd [count] plików ([size]).';
$lang['system_export_size_note'] = 'Rozmiary to całkowita zawartość plików przed narzutem TAR. Ich obliczenie wymaga skanowania filestore.';
$lang['system_export_retry_note'] = 'Jeśli pobieranie zostanie przerwane, ponów próbę pobrania uszkodzonego archiwum. Wypakuj wszystkie archiwa folderów oraz archiwum plików głównych do tego samego katalogu.';
$lang['system_export_filestore_note'] = 'Folder tymczasowy najwyższego poziomu jest wykluczony. Dowiązania symboliczne są archiwizowane jako linki.';
$lang['system_export_snapshot_note'] = 'Pobrania filestore i bazy danych są oddzielne. Wstrzymaj zapisy i zadania w tle, aby uzyskać spójną kopię zapasową.';
$lang['system_export_tar_unavailable'] = 'Eksport filestore wymaga wykonania procesu PHP, GNU tar lub bsdtar oraz czytelnego filestore.';
$lang['system_export_sql_unavailable'] = 'Wstępna kontrola bazy danych nie powiodła się. Sprawdź wykonanie procesu PHP, skonfigurowany katalog narzędzi MySQL oraz połączenie i uprawnienia do zrzutu bazy danych.';
$lang['system_export_failed'] = 'Eksport systemu nie powiódł się. Sprawdź dziennik aktywności oraz narzędzia i uprawnienia eksportu na serwerze.';
$lang['system_export_incomplete'] = 'Eksport systemu nie powiódł się po rozpoczęciu [filename]. Odrzuć to pobranie i spróbuj ponownie. Sprawdź dziennik aktywności, aby uzyskać szczegóły.';
$lang['system_export_failure_notice'] = 'Jeśli eksport nie powiedzie się po rozpoczęciu pobierania, ResourceSpace wyśle wiadomość z informacją o niekompletnym pliku.';
$lang['system_export_started'] = 'Eksport systemu rozpoczęty';
$lang['plugin-system_export-title'] = 'Eksport systemu';
$lang['plugin-system_export-desc'] = 'Strumieniuje filestore jako TAR i bazę danych jako SQL bez etapów pośrednich.';

$lang['system_export_title'] = 'Eksport systemu';
$lang['system_export_intro'] = 'Eksportuj filestore jako archiwum TAR oraz bazę danych jako osobny zrzut SQL.';
$lang['system_export_filestore'] = 'Filestore';
$lang['system_export_database'] = 'Baza danych';
$lang['system_export_download_all'] = 'Pobierz cały filestore';
$lang['system_export_download_sql'] = 'Pobierz zrzut SQL';
