<?php


$lang["image_banks_configuration"]='Billedbanker';
$lang["image_banks_search_image_banks_label"]='Søg i eksterne billedbanker';
$lang["image_banks_pixabay_api_key"]='API nøgle';
$lang["image_banks_image_bank"]='Billedbank';
$lang["image_banks_create_new_resource"]='Opret nyt ressource';
$lang["image_banks_provider_unmet_dependencies"]='Udbyderen \'%PROVIDER\' har uopfyldte afhængigheder!';
$lang["image_banks_provider_id_required"]='Udbyder-ID kræves for at fuldføre søgning';
$lang["image_banks_provider_not_found"]='Udbyderen kunne ikke identificeres ved hjælp af ID\'en';
$lang["image_banks_bad_request_title"]='Dårlig anmodning';
$lang["image_banks_bad_request_detail"]='Anmodningen kunne ikke behandles af \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Kan ikke oprette en ny ressource!';
$lang["image_banks_unable_to_upload_file"]='Kan ikke uploade fil fra ekstern billedbank til ressource #%RESOURCE';
$lang["image_banks_try_again_later"]='Prøv igen senere, venligst!';
$lang["image_banks_warning"]='ADVARSEL:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Udbyderen \'%PROVIDER\' vil kun tillade %RATE-LIMIT-REMAINING flere søgninger. Dette begrænsning vil nulstille om %TIME';
$lang["image_banks_try_something_else"]='Prøv noget andet.';
$lang["image_banks_error_detail_curl"]='php-curl pakken er ikke installeret';
$lang["image_banks_local_download_attempt"]='Brugeren forsøgte at downloade \'%FILE\' ved hjælp af ImageBank-plugin\'et ved at pege på et system, som ikke er en del af de tilladte udbydere';
$lang["image_banks_bad_file_create_attempt"]='Brugeren forsøgte at oprette en ressource med \'%FILE\' fil ved hjælp af ImageBank-plugin\'et ved at pege på et system, der ikke er en del af tilladte udbydere';
$lang["image_banks_shutterstock_token"]='Shutterstock-token (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>generer</a>)';
$lang["image_banks_shutterstock_result_limit"]='Resultatgrænse (maks. 1000 for gratis konti)';
$lang["image_banks_shutterstock_id"]='Shutterstock billede-ID';
$lang["image_banks_createdfromimagebanks"]='Oprettet fra Image Banks-plugin';
$lang["image_banks_image_bank_source"]='Billedbank kilde';
$lang["image_banks_label_resourcespace_instances_cfg"]='Forekomster adgang (format: i18n navn|baseURL|brugernavn|nøgle|konfiguration)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE størrelse';
$lang["image_banks_label_select_providers"]='Vælg aktive udbydere';
$lang["image_banks_view_on_provider_system"]='Vis på %PROVIDER system';
$lang["image_banks_system_unmet_dependencies"]='ImageBanks plugin har uopfyldte systemafhængigheder!';
$lang["image_banks_error_generic_parse"]='Kan ikke analysere udbydernes konfiguration (for multi-instans)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Ugyldigt konfigurationsformat for \'%PROVIDER\' (udbyder) instance';
$lang["image_banks_error_bad_url_scheme"]='Ugyldig URL-skema fundet for \'%PROVIDER\' (udbyder) instance';
$lang["image_banks_error_unexpected_response"]='Beklager, modtog et uventet svar fra udbyderen. Kontakt venligst din systemadministrator for yderligere undersøgelse (se fejllog).';
$lang["plugin-image_banks-title"]='Billedbanker';
$lang["plugin-image_banks-desc"]='Giver brugerne mulighed for at vælge en ekstern billedbank at søge igennem. Brugerne kan derefter downloade eller oprette nye ressourcer baseret på de returnerede resultater.';
$lang["page-title_image_banks_download"] = 'Download ressource';
$lang["page-title_image_banks_search"] = 'Søg';
$lang["page-title_image_banks_setup"] = 'Opsætning af Image Banks-plugin';
$lang["page-title_image_banks_shutterstock_license"] = 'Se Shutterstock-billede';
$lang["page-title_image_banks_view"] = 'Se Ressource';

$lang['image_banks_attribution'] = 'Foto af %AUTHOR på %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash kræver en gyldig server-side adgangsnøgle.';
$lang['image_banks_unsplash_unavailable'] = 'Unsplash-søgning er i øjeblikket ikke tilgængelig.';
$lang['image_banks_unsplash_key'] = 'Unsplash applikations adgangsnøgle';

$lang['image_banks_unsplash_setup'] = 'Indtast adgangsnøglen, og vælg derefter Unsplash ovenfor. Lad feltet stå tomt for at bevare den gemte nøgle. Åbn et resultat på Unsplash for at downloade det.';
$lang['image_banks_openverse_unavailable'] = 'Openverse-søgning er i øjeblikket utilgængelig.';
$lang['image_banks_openverse_source'] = 'Openverse-kilde';
$lang['image_banks_openverse_all_sources'] = 'Alle kilder';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (understøtter import)';
$lang['image_banks_import_resource'] = 'Importer';
$lang['image_banks_openverse_setup'] = 'Vælg Openverse ovenfor for at søge efter åbent licenserede billeder. Understøttede fotos fra Wikimedia Commons kan importeres. Andre resultater åbnes på Openverse.';
$lang['image_banks_license_record_failed'] = 'Ressourcen blev oprettet, men dens licens kunne ikke registreres.';

$lang['image_banks_openverse_licence'] = 'Openverse-licens';
$lang['image_banks_openverse_commercial'] = 'Kommerciel brug tilladt';
$lang['image_banks_openverse_all_licences'] = 'Alle licenser';
$lang['image_banks_importing_resource'] = 'Importer ressource';
$lang['image_banks_import_all'] = 'Importer alle på denne side';
$lang['image_banks_importing_page'] = 'Importer billede %CURRENT% af %TOTAL%';
$lang['image_banks_import_summary'] = 'Importerede: %IMPORTED%. Mislykkedes: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock kræver et gyldigt adgangstoken.';
