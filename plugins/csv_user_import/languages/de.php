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
$lang["csv_user_import_condition4"] = 'Erlaubte Spalten: *Benutzername, *E-Mail, Passwort, vollständiger Name, Kontoablaufdatum, Kommentare, IP-Einschränkung, Sprache. Hinweis: Pflichtfelder sind mit * markiert';
$lang["csv_user_import_condition5"] = 'Die Sprache des Benutzers wird standardmäßig auf diejenige zurückgesetzt, die mit der "$defaultlanguage" Konfigurationsoption festgelegt wurde, wenn die Sprachspalte nicht gefunden wird oder keinen Wert hat';
$lang["plugin-csv_user_import-title"] = 'CSV-Benutzerimport';
$lang["plugin-csv_user_import-desc"] = 'Ermöglicht das Importieren einer Benutzergruppe basierend auf einer vorformatierten CSV-Datei';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Benutzerimport';

$lang['csv_user_import_repeated_identity'] = 'Zeile [line] wiederholt [column] aus Zeile [first].';

$lang['csv_user_import_unsupported_column'] = 'Nicht unterstützte CSV-Spalte „[column]“.';
