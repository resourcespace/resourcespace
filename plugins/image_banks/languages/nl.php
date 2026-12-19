<?php


$lang["image_banks_configuration"]='Afbeeldingenbanken';
$lang["image_banks_search_image_banks_label"]='Zoek in externe beeldbanken';
$lang["image_banks_pixabay_api_key"]='API-sleutel';
$lang["image_banks_image_bank"]='Beeldbank';
$lang["image_banks_create_new_resource"]='Maak nieuwe bron aan';
$lang["image_banks_provider_unmet_dependencies"]='Aanbieder \'%PROVIDER\' heeft onvervulde afhankelijkheden!';
$lang["image_banks_provider_id_required"]='Leverancier-ID vereist om de zoekopdracht te voltooien';
$lang["image_banks_provider_not_found"]='Aanbieder kon niet worden geïdentificeerd met behulp van ID';
$lang["image_banks_bad_request_title"]='Foutief verzoek';
$lang["image_banks_bad_request_detail"]='Verzoek kon niet worden verwerkt door \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Kan geen nieuwe bron maken!';
$lang["image_banks_unable_to_upload_file"]='Niet in staat om bestand te uploaden vanuit externe beeldbank voor resource #%RESOURCE';
$lang["image_banks_try_again_later"]='Probeer het later opnieuw!';
$lang["image_banks_warning"]='WAARSCHUWING:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Aanbieder \'%PROVIDER\' staat slechts %RATE-LIMIT-REMAINING extra zoekopdrachten toe. Dit limiet wordt opnieuw ingesteld in %TIME';
$lang["image_banks_try_something_else"]='Probeer iets anders.';
$lang["image_banks_error_detail_curl"]='Het php-curl pakket is niet geïnstalleerd';
$lang["image_banks_local_download_attempt"]='Gebruiker heeft geprobeerd om \'%FILE\' te downloaden met behulp van de ImageBank plugin door te verwijzen naar een systeem dat geen deel uitmaakt van de toegestane providers';
$lang["image_banks_bad_file_create_attempt"]='Gebruiker heeft geprobeerd een bron te maken met het bestand \'%FILE\' door gebruik te maken van de ImageBank plugin, door te verwijzen naar een systeem dat geen deel uitmaakt van de toegestane providers';
$lang["image_banks_shutterstock_token"]='Shutterstock-token (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>genereren</a>)';
$lang["image_banks_shutterstock_result_limit"]='Limiet resultaten (max. 1000 voor gratis accounts)';
$lang["image_banks_shutterstock_id"]='Shutterstock afbeeldings-ID';
$lang["image_banks_createdfromimagebanks"]='Gemaakt met de Image Banks plugin';
$lang["image_banks_image_bank_source"]='Beeldbank bron';
$lang["image_banks_label_resourcespace_instances_cfg"]='Instanties toegang (formaat: i18n naam|basisURL|gebruikersnaam|sleutel|configuratie)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE grootte';
$lang["image_banks_label_select_providers"]='Selecteer actieve aanbieders';
$lang["image_banks_view_on_provider_system"]='Bekijk op %PROVIDER systeem';
$lang["image_banks_system_unmet_dependencies"]='ImageBanks plugin heeft niet-voldane systeemafhankelijkheden!';
$lang["image_banks_error_generic_parse"]='Kan de configuratie van providers (voor multi-instance) niet verwerken';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Ongeldig configuratieformaat voor \'%PROVIDER\' (provider) instantie';
$lang["image_banks_error_bad_url_scheme"]='Ongeldig URL-schema gevonden voor \'%PROVIDER\' (provider) instantie';
$lang["image_banks_error_unexpected_response"]='Sorry, een onverwachte reactie ontvangen van de provider. Neem contact op met uw systeembeheerder voor verder onderzoek (zie debuglog).';
$lang["plugin-image_banks-title"]='Beeldbanken';
$lang["plugin-image_banks-desc"]='Stelt gebruikers in staat om een externe Beeldbank te selecteren om door te zoeken. Gebruikers kunnen vervolgens nieuwe bronnen downloaden of aanmaken op basis van de teruggegeven resultaten.';
$lang["page-title_image_banks_download"] = 'Download Resource';
$lang["page-title_image_banks_search"] = 'Zoeken';
$lang["page-title_image_banks_setup"] = 'Instellen van de Afbeeldingenbanken Plugin';
$lang["page-title_image_banks_shutterstock_license"] = 'Bekijk Shutterstock-afbeelding';
$lang["page-title_image_banks_view"] = 'Bekijk Resource';

$lang['image_banks_attribution'] = 'Foto door %AUTHOR op %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash vereist een geldige server-side toegangssleutel.';
$lang['image_banks_unsplash_unavailable'] = 'Unsplash-zoekfunctie is momenteel niet beschikbaar.';
$lang['image_banks_unsplash_key'] = 'Toegangssleutel voor Unsplash-applicatie';
$lang['image_banks_unsplash_setup'] = 'Voer de toegangssleutel in en selecteer vervolgens Unsplash hierboven. Laat het veld leeg om de opgeslagen sleutel te behouden. Open een resultaat op Unsplash om het te downloaden.';
$lang['image_banks_openverse_unavailable'] = 'Openverse-zoekfunctie is momenteel niet beschikbaar.';
$lang['image_banks_openverse_source'] = 'Openverse-bron';
$lang['image_banks_openverse_all_sources'] = 'Alle bronnen';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (ondersteunt import)';
$lang['image_banks_import_resource'] = 'Importeren';
$lang['image_banks_openverse_setup'] = 'Selecteer hierboven Openverse om vrij gelicentieerde afbeeldingen te zoeken. Ondersteunde foto\'s van Wikimedia Commons kunnen worden geïmporteerd. Andere resultaten worden geopend in Openverse.';
$lang['image_banks_license_record_failed'] = 'De bron is aangemaakt, maar de licentie kon niet worden geregistreerd.';

$lang['image_banks_openverse_licence'] = 'Openverse-licentie';
$lang['image_banks_openverse_commercial'] = 'Commercieel gebruik toegestaan';
$lang['image_banks_openverse_all_licences'] = 'Alle licenties';
$lang['image_banks_importing_resource'] = 'Bron aan het importeren';
$lang['image_banks_import_all'] = 'Alles op deze pagina importeren';
$lang['image_banks_importing_page'] = 'Afbeelding %CURRENT% van %TOTAL% aan het importeren';
$lang['image_banks_import_summary'] = 'Geïmporteerd: %IMPORTED%. Mislukt: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock vereist een geldige toegangstoken.';
