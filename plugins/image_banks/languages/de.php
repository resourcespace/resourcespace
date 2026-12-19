<?php


$lang["image_banks_configuration"]='Bildbanken';
$lang["image_banks_search_image_banks_label"]='Externe Bildbanken durchsuchen';
$lang["image_banks_pixabay_api_key"]='API-Schlüssel';
$lang["image_banks_image_bank"]='Bildarchiv';
$lang["image_banks_create_new_resource"]='Neue Ressource erstellen';
$lang["image_banks_provider_unmet_dependencies"]='Anbieter \'%PROVIDER\' hat unerfüllte Abhängigkeiten!';
$lang["image_banks_provider_id_required"]='Anbieter-ID erforderlich, um die Suche abzuschließen';
$lang["image_banks_provider_not_found"]='Anbieter konnte nicht anhand der ID identifiziert werden';
$lang["image_banks_bad_request_title"]='Fehlerhafte Anfrage';
$lang["image_banks_bad_request_detail"]='Anfrage konnte nicht von \'%FILE\' verarbeitet werden';
$lang["image_banks_unable_to_create_resource"]='Kann keine neue Ressource erstellen!';
$lang["image_banks_unable_to_upload_file"]='Nicht möglich, Datei aus externer Bildbank für Ressource #%RESOURCE hochzuladen';
$lang["image_banks_try_again_later"]='Bitte versuchen Sie es später erneut!';
$lang["image_banks_warning"]='WARNUNG:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Anbieter \'%PROVIDER\' erlaubt nur noch %RATE-LIMIT-REMAINING weitere Suchanfragen. Diese Grenze wird in %TIME zurückgesetzt';
$lang["image_banks_try_something_else"]='Bitte versuchen Sie etwas anderes.';
$lang["image_banks_error_detail_curl"]='Das PHP-cURL-Paket ist nicht installiert';
$lang["image_banks_local_download_attempt"]='Benutzer hat versucht, \'%FILE\' mit dem ImageBank-Plugin herunterzuladen, indem er auf ein System verwies, das nicht zu den zugelassenen Anbietern gehört';
$lang["image_banks_bad_file_create_attempt"]='Benutzer hat versucht, eine Ressource mit der Datei \'%FILE\' unter Verwendung des ImageBank-Plugins zu erstellen, indem er auf ein System verwies, das nicht Teil der zugelassenen Anbieter ist';
$lang["image_banks_shutterstock_token"]='Shutterstock-Token (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>generieren</a>)';
$lang["image_banks_shutterstock_result_limit"]='Ergebnislimit (max. 1000 für kostenlose Konten)';
$lang["image_banks_shutterstock_id"]='Shutterstock-Bild-ID';
$lang["image_banks_createdfromimagebanks"]='Erstellt mit dem Image Banks-Plugin';
$lang["image_banks_image_bank_source"]='Bilddatenbankquelle';
$lang["image_banks_label_resourcespace_instances_cfg"]='Instanzenzugriff (Format: i18n Name|Basis-URL|Benutzername|Schlüssel|Konfiguration)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE Größe';
$lang["image_banks_label_select_providers"]='Wählen Sie aktive Anbieter';
$lang["image_banks_view_on_provider_system"]='Ansehen im %PROVIDER System';
$lang["image_banks_system_unmet_dependencies"]='ImageBanks-Plugin hat nicht erfüllte Systemabhängigkeiten!';
$lang["image_banks_error_generic_parse"]='Konfiguration der Anbieter (für Multi-Instanz) konnte nicht geparst werden';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Ungültiges Konfigurationsformat für \'%PROVIDER\' (Anbieter) Instanz';
$lang["image_banks_error_bad_url_scheme"]='Ungültiges URL-Schema für \'%PROVIDER\' (Anbieter) Instanz gefunden';
$lang["image_banks_error_unexpected_response"]='Entschuldigung, eine unerwartete Antwort vom Anbieter erhalten. Bitte wenden Sie sich an Ihren Systemadministrator für weitere Untersuchungen (siehe Debug-Log).';
$lang["plugin-image_banks-title"]='Bildbanken';
$lang["plugin-image_banks-desc"]='Ermöglicht Benutzern, eine externe Bilddatenbank zur Durchsuchung auszuwählen. Benutzer können dann basierend auf den zurückgegebenen Ergebnissen neue Ressourcen herunterladen oder erstellen.';
$lang["page-title_image_banks_download"] = 'Ressource herunterladen';
$lang["page-title_image_banks_search"] = 'Suche';
$lang["page-title_image_banks_setup"] = 'Bildbanken-Plugin einrichten';
$lang["page-title_image_banks_shutterstock_license"] = 'Shutterstock-Bild anzeigen';
$lang["page-title_image_banks_view"] = 'Ressource anzeigen';

$lang['image_banks_attribution'] = 'Foto von %AUTHOR auf %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash erfordert einen gültigen serverseitigen Zugriffsschlüssel.';
$lang['image_banks_unsplash_unavailable'] = 'Unsplash-Suche ist derzeit nicht verfügbar.';
$lang['image_banks_unsplash_key'] = 'Unsplash-Anwendungszugriffsschlüssel';
$lang['image_banks_unsplash_setup'] = 'Geben Sie den Zugriffsschlüssel ein und wählen Sie dann oben Unsplash aus. Lassen Sie das Feld leer, um den gespeicherten Schlüssel beizubehalten. Öffnen Sie ein Ergebnis auf Unsplash, um es herunterzuladen.';
$lang['image_banks_openverse_unavailable'] = 'Openverse-Suche ist derzeit nicht verfügbar.';
$lang['image_banks_openverse_source'] = 'Openverse-Quelle';
$lang['image_banks_openverse_all_sources'] = 'Alle Quellen';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (unterstützt Import)';
$lang['image_banks_import_resource'] = 'Importieren';
$lang['image_banks_openverse_setup'] = 'Wählen Sie oben Openverse, um nach offen lizenzierten Bildern zu suchen. Unterstützte Fotos von Wikimedia Commons können importiert werden. Andere Ergebnisse öffnen sich auf Openverse.';
$lang['image_banks_license_record_failed'] = 'Die Ressource wurde erstellt, aber ihre Lizenz konnte nicht erfasst werden.';

$lang['image_banks_openverse_licence'] = 'Openverse-Lizenz';
$lang['image_banks_openverse_commercial'] = 'Kommerzielle Nutzung erlaubt';
$lang['image_banks_openverse_all_licences'] = 'Alle Lizenzen';
$lang['image_banks_importing_resource'] = 'Importiere Ressource';
$lang['image_banks_import_all'] = 'Alle auf dieser Seite importieren';
$lang['image_banks_importing_page'] = 'Importiere Bild %CURRENT% von %TOTAL%';
$lang['image_banks_import_summary'] = 'Importiert: %IMPORTED%. Fehlgeschlagen: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock benötigt ein gültiges Zugriffstoken.';
