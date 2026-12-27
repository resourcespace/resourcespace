<?php

$lang["csv_user_import_batch_user_import"] = 'Stapelbenutzerimport';
$lang["csv_user_import_import"] = 'Importieren';
$lang["csv_user_import"] = 'CSV-Benutzerimport';
$lang["csv_user_import_intro"] = 'Verwenden Sie diese Funktion, um eine Gruppe von Benutzern in ResourceSpace zu importieren. Achten Sie bitte genau auf das Format Ihrer CSV-Datei und befolgen Sie die unten stehenden Standards:';
$lang["csv_user_import_upload_file"] = 'Datei auswählen';
$lang["csv_user_import_processing_file"] = 'VERARBEITUNG DER DATEI...';
$lang["csv_user_import_error_found"] = 'Fehler gefunden - Abbruch';
$lang["csv_user_import_move_upload_file_failure"] = 'Es gab einen Fehler beim Verschieben der hochgeladenen Datei. Bitte versuchen Sie es erneut oder kontaktieren Sie die Administratoren.';
$lang["csv_user_import_condition1"] = 'Stellen Sie sicher, dass die CSV-Datei mit UTF-8 codiert ist';
$lang["csv_user_import_condition2"] = 'Die CSV-Datei muss eine Kopfzeile haben';
$lang["csv_user_import_condition3"] = 'Spalte(n), die Werte mit Kommas ( , ) enthalten werden, stellen Sie sicher, dass Sie sie als Typ Text formatieren, damit Sie keine Anführungszeichen ("") hinzufügen müssen. Beim Speichern als .csv-Datei stellen Sie sicher, dass Sie die Option zum Zitieren von Textzellen aktivieren';
$lang["csv_user_import_condition4"] = 'Pflichtspalten: username, email. Optionale Spalten: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Wenn die Spalte lang fehlt oder leer ist, wird die in $defaultlanguage festgelegte Sprache verwendet.';
$lang["plugin-csv_user_import-title"] = 'CSV-Benutzerimport';
$lang["plugin-csv_user_import-desc"] = 'Ermöglicht das Importieren einer Benutzergruppe basierend auf einer vorformatierten CSV-Datei';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Benutzerimport';

$lang['csv_user_import_repeated_identity'] = 'Zeile [line] wiederholt [column] aus Zeile [first].';

$lang['csv_user_import_unsupported_column'] = 'Nicht unterstützte CSV-Spalte „[column]“.';

$lang['csv_user_import_guide'] = 'Überprüfen Sie das CSV-Format und die Zielgruppe vor dem Hochladen. Ein Import kann mehrere Konten erstellen.';
