<?php


$lang["museumplus_configuration"]='MuseumPlus Konfiguration';
$lang["museumplus_top_menu_title"]='MuseumPlus: Ungültige Verknüpfungen';
$lang["museumplus_api_settings_header"]='API-Details';
$lang["museumplus_host"]='Host-Adresse';
$lang["museumplus_host_api"]='API-Host (nur für API-Aufrufe, in der Regel identisch mit dem oben angegebenen Host)';
$lang["museumplus_application"]='Anwendungsname (bei neueren M+-Host-URLs nicht erforderlich)';
$lang["user"]='Benutzer';
$lang["museumplus_api_user"]='Benutzer';
$lang["password"]='Passwort';
$lang["museumplus_RS_settings_header"]='ResourceSpace-Einstellungen';
$lang["museumplus_mpid_field"]='Metadatenfeld zur Speicherung der MuseumPlus-Identifikationsnummer (MpID) verwendet';
$lang["museumplus_module_name_field"]='Metadatenfeld, das den Namen der Module enthält, für die die MpID gültig ist. Wenn nicht festgelegt, greift das Plugin auf die Konfiguration des "Objekt"-Moduls zurück.';
$lang["museumplus_secondary_links_field"]='Metadatenfeld, das zur Speicherung von sekundären Links zu anderen Modulen verwendet wird. ResourceSpace generiert für jeden Link eine MuseumPlus-URL. Die Links haben ein spezielles Syntaxformat: Modulname:ID (z.B. "Object:1234")';
$lang["museumplus_object_details_title"]='MuseumPlus-Details';
$lang["museumplus_script_header"]='Skript-Einstellungen';
$lang["museumplus_last_run_date"]='Letzte Ausführung des Skripts';
$lang["museumplus_enable_script"]='Aktiviere das MuseumPlus-Skript';
$lang["museumplus_interval_run"]='Geben Sie das Ausführungsintervall auf Englisch an (z. B. +1 day, +2 weeks, +1 fortnight). Bei leerem Feld wird das Skript bei jedem Aufruf von cron_copy_hitcount.php ausgeführt.';
$lang["museumplus_log_directory"]='Verzeichnis zum Speichern von Skript-Logs. Wenn dies leer bleibt oder ungültig ist, werden keine Protokolle erstellt.';
$lang["museumplus_integrity_check_field"]='Integritätsprüffeld';
$lang["museumplus_module"]='Modul';
$lang["museumplus_add_new_module"]='Neues MuseumPlus-Modul hinzufügen';
$lang["museumplus_mplus_field_name"]='MuseumPlus Feldname';
$lang["museumplus_rs_field"]='ResourceSpace-Feld';
$lang["museumplus_view_in_museumplus"]='Ansicht in MuseumPlus';
$lang["museumplus_confirm_delete_module_config"]='Sind Sie sicher, dass Sie diese Modulkonfiguration löschen möchten? Diese Aktion kann nicht rückgängig gemacht werden!';
$lang["museumplus_module_setup"]='Modul-Einrichtung';
$lang["museumplus_module_name"]='Modulname von MuseumPlus';
$lang["museumplus_mplus_id_field"]='MuseumPlus ID Feldname';
$lang["museumplus_mplus_id_field_helptxt"]='Bitte lassen Sie das Feld leer, um die technische ID "__id" zu verwenden (Standard)';
$lang["museumplus_rs_uid_field"]='ResourceSpace UID-Feld';
$lang["museumplus_applicable_resource_types"]='Anwendbare Ressourcentypen';
$lang["museumplus_field_mappings"]='MuseumPlus - ResourceSpace Feldzuordnungen';
$lang["museumplus_add_mapping"]='Hinzufügen von Zuordnung';
$lang["museumplus_error_bad_conn_data"]='MuseumPlus Verbindungsdaten ungültig';
$lang["museumplus_error_unexpected_response"]='Unerwarteter MuseumPlus-Antwortcode empfangen - %code';
$lang["museumplus_error_no_data_found"]='Keine Daten gefunden in MuseumPlus für diese MpID - %mpid';
$lang["museumplus_warning_script_not_completed"]='WARNUNG: Das MuseumPlus-Skript wurde seit \'%script_last_ran\' nicht abgeschlossen.
Sie können diese Warnung nur dann sicher ignorieren, wenn Sie anschließend eine Benachrichtigung über einen erfolgreichen Skriptabschluss erhalten haben.';
$lang["museumplus_error_script_failed"]='Das MuseumPlus-Skript konnte nicht ausgeführt werden, da ein Prozess-Sperrung vorlag. Dies deutet darauf hin, dass der vorherige Lauf nicht abgeschlossen wurde
Wenn Sie die Sperre nach einem fehlgeschlagenen Lauf löschen müssen, führen Sie das Skript wie folgt aus:
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='Die Konfigurationsoption $php_path MUSS gesetzt werden, damit die Cron-Funktionalität erfolgreich ausgeführt werden kann!';
$lang["museumplus_error_not_deleted_module_conf"]='Konfiguration des angeforderten Moduls kann nicht gelöscht werden.';
$lang["museumplus_error_unknown_type_saved_config"]='Die \'museumplus_modules_saved_config\' ist eines unbekannten Typs!';
$lang["museumplus_error_invalid_association"]='Ungültige Modulverknüpfung(en). Bitte stellen Sie sicher, dass das richtige Modul und/oder die richtige Datensatz-ID eingegeben wurden!';
$lang["museumplus_id_returns_multiple_records"]='Mehrere Datensätze gefunden - bitte geben Sie stattdessen die technische ID ein';
$lang["museumplus_error_module_no_field_maps"]='Die Daten können nicht von MuseumPlus synchronisiert werden. Grund: Das Modul \'%name\' hat keine Feldzuordnungen konfiguriert.';
$lang["museumplus_api_pass"]='Passwort';
$lang["museumplus_modules_configuration_header"]='Konfiguration der Module';
$lang["plugin-museumplus-title"]='MuseumPlus';
$lang["plugin-museumplus-desc"]='Ermöglicht das Extrahieren von Ressourcen-Metadaten aus MuseumPlus mithilfe seiner REST-API (MpRIA).';
$lang["page-title_museumplus_museumplus_object_details"] = 'MuseumPlus Objekt Details';
$lang["page-title_museumplus_setup_module"] = 'MuseumPlus-Modul einrichten';
$lang["page-title_museumplus_setup"] = 'MuseumPlus-Plugin einrichten';
