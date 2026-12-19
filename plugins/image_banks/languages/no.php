<?php


$lang["image_banks_configuration"]='Bildegalleri';
$lang["image_banks_search_image_banks_label"]='Søk i eksterne bildebanker';
$lang["image_banks_pixabay_api_key"]='API-nøkkel';
$lang["image_banks_image_bank"]='Bildepark';
$lang["image_banks_create_new_resource"]='Opprett ny ressurs';
$lang["image_banks_provider_unmet_dependencies"]='Tilbyderen \'%PROVIDER\' har uoppfylte avhengigheter!';
$lang["image_banks_provider_id_required"]='Leverandør-ID kreves for å fullføre søket';
$lang["image_banks_provider_not_found"]='Tilbyderen kunne ikke identifiseres ved hjelp av ID-en';
$lang["image_banks_bad_request_title"]='Feil forespørsel';
$lang["image_banks_bad_request_detail"]='Kan ikke behandle forespørselen for \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Kan ikke opprette en ny ressurs!';
$lang["image_banks_unable_to_upload_file"]='Kan ikke laste opp fil fra ekstern bildebank for ressurs #%RESOURCE';
$lang["image_banks_try_again_later"]='Vennligst prøv igjen senere!';
$lang["image_banks_warning"]='ADVARSEL:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Tilbyderen \'%PROVIDER\' vil kun tillate %RATE-LIMIT-REMAINING flere søk. Dette begrensede antallet vil tilbakestilles om %TIME';
$lang["image_banks_try_something_else"]='Prøv noe annet.';
$lang["image_banks_error_detail_curl"]='php-curl-pakken er ikke installert';
$lang["image_banks_local_download_attempt"]='Bruker prøvde å laste ned \'%FILE\' ved hjelp av ImageBank-tillegget ved å peke til et system som ikke er en del av tillatte leverandører';
$lang["image_banks_bad_file_create_attempt"]='Bruker prøvde å opprette en ressurs med \'%FILE\' fil ved hjelp av ImageBank-tillegget ved å peke på et system som ikke er en del av tillatte leverandører';
$lang["image_banks_shutterstock_token"]='Shutterstock-token (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>generer</a>)';
$lang["image_banks_shutterstock_result_limit"]='Resultatgrense (maks. 1000 for gratis kontoer)';
$lang["image_banks_shutterstock_id"]='Shutterstock bilde-ID';
$lang["image_banks_createdfromimagebanks"]='Opprettet fra Image Banks-tillegget';
$lang["image_banks_image_bank_source"]='Bildebank kilde';
$lang["image_banks_label_resourcespace_instances_cfg"]='Tilgang til instanser (format: i18n navn|baseURL|brukernavn|nøkkel|konfig)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE størrelse';
$lang["image_banks_label_select_providers"]='Velg aktive leverandører';
$lang["image_banks_view_on_provider_system"]='Vis på %PROVIDER-systemet';
$lang["image_banks_system_unmet_dependencies"]='ImageBanks-pluginen har uoppfylte systemavhengigheter!';
$lang["image_banks_error_generic_parse"]='Kan ikke analysere leverandørenes konfigurasjon (for flere instanser)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Ugyldig konfigurasjonsformat for \'%PROVIDER\' (leverandør) instans';
$lang["image_banks_error_bad_url_scheme"]='Ugyldig URL-skjema funnet for \'%PROVIDER\' (leverandør) instans';
$lang["image_banks_error_unexpected_response"]='Beklager, mottok et uventet svar fra leverandøren. Vennligst kontakt systemadministratoren din for videre undersøkelse (se feilsøkingslogg).';
$lang["plugin-image_banks-title"]='Bildebanker';
$lang["plugin-image_banks-desc"]='Lar brukere velge en ekstern bildebank å søke gjennom. Brukere kan deretter laste ned eller opprette nye ressurser basert på de returnerte resultatene.';
$lang["page-title_image_banks_download"] = 'Last ned ressurs';
$lang["page-title_image_banks_search"] = 'Søk';
$lang["page-title_image_banks_setup"] = 'Sett opp bildebank-plugin';
$lang["page-title_image_banks_shutterstock_license"] = 'Se Shutterstock-bilde';
$lang["page-title_image_banks_view"] = 'Vis ressurs';

$lang['image_banks_attribution'] = 'Foto av %AUTHOR på %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash krever en gyldig servernøkkel.';
$lang['image_banks_unsplash_unavailable'] = 'Unsplash-søk er for øyeblikket utilgjengelig.';
$lang['image_banks_unsplash_key'] = 'Unsplash applikasjonstilgangsnøkkel';
$lang['image_banks_unsplash_setup'] = 'Skriv inn tilgangsnøkkelen, og velg deretter Unsplash ovenfor. La feltet stå tomt for å beholde lagret nøkkel. Åpne et resultat på Unsplash for å laste det ned.';
$lang['image_banks_openverse_unavailable'] = 'Openverse-søk er for øyeblikket utilgjengelig.';
$lang['image_banks_openverse_source'] = 'Openverse-kilde';
$lang['image_banks_openverse_all_sources'] = 'Alle kilder';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (støtter import)';
$lang['image_banks_import_resource'] = 'Importer';
$lang['image_banks_openverse_setup'] = 'Velg Openverse ovenfor for å søke etter åpent lisensierte bilder. Støttede bilder fra Wikimedia Commons kan importeres. Andre resultater åpnes i Openverse.';
$lang['image_banks_license_record_failed'] = 'Ressursen ble opprettet, men lisensen kunne ikke registreres.';

$lang['image_banks_openverse_licence'] = 'Openverse-lisens';
$lang['image_banks_openverse_commercial'] = 'Kommersiell bruk tillatt';
$lang['image_banks_openverse_all_licences'] = 'Alle lisenser';
$lang['image_banks_importing_resource'] = 'Importerer ressurs';
$lang['image_banks_import_all'] = 'Importer alle på denne siden';
$lang['image_banks_importing_page'] = 'Importer bilde %CURRENT% av %TOTAL%';
$lang['image_banks_import_summary'] = 'Importert: %IMPORTED%. Mislyktes: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock krever en gyldig tilgangstoken.';
