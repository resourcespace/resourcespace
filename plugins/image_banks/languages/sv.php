<?php


$lang["image_banks_configuration"]='Bildbanker';
$lang["image_banks_search_image_banks_label"]='Sök externa bildbanker';
$lang["image_banks_pixabay_api_key"]='API-nyckel';
$lang["image_banks_image_bank"]='Bildbank';
$lang["image_banks_create_new_resource"]='Skapa ny resurs';
$lang["image_banks_provider_unmet_dependencies"]='Tillhandahållaren \'%PROVIDER\' har outredda beroenden!';
$lang["image_banks_provider_id_required"]='Leverantörs-ID krävs för att slutföra sökningen';
$lang["image_banks_provider_not_found"]='Tjänsteleverantören kunde inte identifieras med hjälp av ID';
$lang["image_banks_bad_request_title"]='Felaktig begäran';
$lang["image_banks_bad_request_detail"]='Begäran kunde inte hanteras av \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Kan inte skapa en ny resurs!';
$lang["image_banks_unable_to_upload_file"]='Kan inte ladda upp fil från extern bildbank för resurs #%RESOURCE';
$lang["image_banks_try_again_later"]='Vänligen försök igen senare!';
$lang["image_banks_warning"]='VARNING:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Tjänsteleverantören \'%PROVIDER\' kommer endast att tillåta %RATE-LIMIT-REMAINING fler sökningar. Denna gräns återställs om %TIME';
$lang["image_banks_try_something_else"]='Försök med något annat.';
$lang["image_banks_error_detail_curl"]='Paketet php-curl är inte installerat';
$lang["image_banks_local_download_attempt"]='Användaren försökte ladda ner \'%FILE\' med hjälp av ImageBank-tillägget genom att peka på en system som inte är en tillåten leverantör';
$lang["image_banks_bad_file_create_attempt"]='Användaren försökte skapa en resurs med filen \'%FILE\' genom att använda ImageBank-tillägget genom att peka på ett system som inte är en tillåten leverantör';
$lang["image_banks_shutterstock_token"]='Shutterstock-token (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>generera</a>)';
$lang["image_banks_shutterstock_result_limit"]='Resultatgräns (max. 1000 för gratis konton)';
$lang["image_banks_shutterstock_id"]='Shutterstock bild-ID';
$lang["image_banks_createdfromimagebanks"]='Skapad från Image Banks tillägg';
$lang["image_banks_image_bank_source"]='Bildbank källa';
$lang["image_banks_label_resourcespace_instances_cfg"]='Instanser åtkomst (format: i18n namn|basURL|användarnamn|nyckel|konfiguration)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE storlek';
$lang["image_banks_label_select_providers"]='Välj aktiva leverantörer';
$lang["image_banks_view_on_provider_system"]='Visa på %PROVIDER system';
$lang["image_banks_system_unmet_dependencies"]='ImageBanks-plugin har ouppfyllda systemberoenden!';
$lang["image_banks_error_generic_parse"]='Kan inte tolka leverantörers konfiguration (för flera instanser)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Ogiltigt konfigurationsformat för \'%PROVIDER\' (leverantör) instans';
$lang["image_banks_error_bad_url_scheme"]='Ogiltigt URL-schema hittades för \'%PROVIDER\' (leverantör) instans';
$lang["image_banks_error_unexpected_response"]='Tyvärr, fick ett oväntat svar från leverantören. Vänligen kontakta din systemadministratör för vidare undersökning (se felsökningslogg).';
$lang["plugin-image_banks-title"]='Bildbanker';
$lang["plugin-image_banks-desc"]='Tillåter användare att välja en extern Bildbank att söka igenom. Användare kan sedan ladda ner eller skapa nya resurser baserat på de returnerade resultaten.';
$lang["page-title_image_banks_download"] = 'Ladda ner resurs';
$lang["page-title_image_banks_search"] = 'Sök';
$lang["page-title_image_banks_setup"] = 'Installera bildbankstillägget';
$lang["page-title_image_banks_shutterstock_license"] = 'Visa Shutterstock-bild';
$lang["page-title_image_banks_view"] = 'Visa resurs';

$lang['image_banks_attribution'] = 'Foto av %AUTHOR på %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash kräver en giltig åtkomstnyckel på serversidan.';
$lang['image_banks_unsplash_unavailable'] = 'Unsplash-sökning är för närvarande otillgänglig.';
$lang['image_banks_unsplash_key'] = 'Åtkomstnyckel för Unsplash-applikation';
$lang['image_banks_unsplash_setup'] = 'Ange åtkomstnyckeln och välj sedan Unsplash ovan. Lämna fältet tomt för att behålla den sparade nyckeln. Öppna ett resultat på Unsplash för att ladda ner det.';
$lang['image_banks_openverse_unavailable'] = 'Openverse-sökning är för närvarande otillgänglig.';
$lang['image_banks_openverse_source'] = 'Openverse-källa';
$lang['image_banks_openverse_all_sources'] = 'Alla källor';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (stöder import)';
$lang['image_banks_import_resource'] = 'Importera';
$lang['image_banks_openverse_setup'] = 'Välj Openverse ovan för att söka efter bilder med öppen licens. Stödda foton från Wikimedia Commons kan importeras. Andra resultat öppnas i Openverse.';
$lang['image_banks_license_record_failed'] = 'Resursen skapades, men dess licens kunde inte registreras.';

$lang['image_banks_openverse_licence'] = 'Openverse-licens';
$lang['image_banks_openverse_commercial'] = 'Kommersiellt bruk tillåtet';
$lang['image_banks_openverse_all_licences'] = 'Alla licenser';
$lang['image_banks_importing_resource'] = 'Importerar resurs';
$lang['image_banks_import_all'] = 'Importera allt på denna sida';

$lang['image_banks_importing_page'] = 'Importerar bild %CURRENT% av %TOTAL%';
$lang['image_banks_import_summary'] = 'Importerade: %IMPORTED%. Misslyckade: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock kräver en giltig åtkomsttoken.';
