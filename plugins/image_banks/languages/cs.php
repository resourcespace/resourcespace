<?php


$lang["image_banks_configuration"]='Obrazové banky';
$lang["image_banks_search_image_banks_label"]='Vyhledat externí obrazové banky';
$lang["image_banks_pixabay_api_key"]='API klíč';
$lang["image_banks_image_bank"]='Banka obrázků';
$lang["image_banks_image_bank_source"]='Zdroj Image Bank';
$lang["image_banks_create_new_resource"]='Vytvořit nový zdroj';
$lang["image_banks_shutterstock_token"]='Shutterstock token (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>vygenerovat</a>)';
$lang["image_banks_shutterstock_result_limit"]='Limit výsledků (max. 1000 pro bezplatné účty)';
$lang["image_banks_shutterstock_id"]='ID obrázku Shutterstock';
$lang["image_banks_label_resourcespace_instances_cfg"]='Přístup k instancím (formát: i18n název|baseURL|uživatelské jméno|klíč|konfigurace)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace velikost %SIZE_CODE';
$lang["image_banks_label_select_providers"]='Vyberte aktivní poskytovatele';
$lang["image_banks_view_on_provider_system"]='Zobrazit v systému %PROVIDER';
$lang["image_banks_system_unmet_dependencies"]='Plugin ImageBanks má nesplněné systémové závislosti!';
$lang["image_banks_provider_unmet_dependencies"]='Poskytovatel \'%PROVIDER\' má nesplněné závislosti!';
$lang["image_banks_provider_id_required"]='Je vyžadováno ID poskytovatele k dokončení vyhledávání';
$lang["image_banks_provider_not_found"]='Poskytovatele nelze identifikovat pomocí ID';
$lang["image_banks_bad_request_title"]='Špatný požadavek';
$lang["image_banks_bad_request_detail"]='Požadavek nemohl být zpracován \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Nelze vytvořit nový zdroj!';
$lang["image_banks_unable_to_upload_file"]='Nelze nahrát soubor z externí Image Bank pro zdroj #%RESOURCE';
$lang["image_banks_try_again_later"]='Zkuste to prosím později znovu!';
$lang["image_banks_warning"]='UPOZORNĚNÍ:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Poskytovatel \'%PROVIDER\' povolí pouze %RATE-LIMIT-REMAINING dalších vyhledávání. Tento limit se obnoví za %TIME';
$lang["image_banks_try_something_else"]='Zkuste něco jiného.';
$lang["image_banks_error_detail_curl"]='Balíček php-curl není nainstalován';
$lang["image_banks_error_generic_parse"]='Nelze analyzovat konfiguraci poskytovatelů (pro více instancí)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Neplatný formát konfigurace pro instanci \'%PROVIDER\' (poskytovatel)';
$lang["image_banks_error_bad_url_scheme"]='Neplatné schéma URL nalezeno pro instanci \'%PROVIDER\' (poskytovatel)';
$lang["image_banks_error_unexpected_response"]='Omlouváme se, obdrželi jsme neočekávanou odpověď od poskytovatele. Kontaktujte prosím svého správce systému pro další šetření (viz ladicí protokol).';
$lang["image_banks_local_download_attempt"]='Uživatel se pokusil stáhnout \'%FILE\' pomocí pluginu ImageBank tím, že ukázal na systém, který není součástí povolených poskytovatelů';
$lang["image_banks_bad_file_create_attempt"]='Uživatel se pokusil vytvořit zdroj s \'%FILE\' souborem pomocí pluginu ImageBank tím, že ukázal na systém, který není součástí povolených poskytovatelů';
$lang["image_banks_createdfromimagebanks"]='Vytvořeno z pluginu Image Banks';
$lang["plugin-image_banks-title"]='Obrazové banky';
$lang["plugin-image_banks-desc"]='Umožňuje uživatelům vybrat externí Image Bank pro prohledávání. Uživatelé pak mohou stahovat nebo vytvářet nové zdroje na základě vrácených výsledků.';
$lang["page-title_image_banks_download"] = 'Stáhnout zdroj';
$lang["page-title_image_banks_search"] = 'Hledat';
$lang["page-title_image_banks_setup"] = 'Nastavení pluginu pro obrazové banky';
$lang["page-title_image_banks_shutterstock_license"] = 'Zobrazit obrázek Shutterstock';
$lang["page-title_image_banks_view"] = 'Zobrazit zdroj';

$lang['image_banks_attribution'] = 'Foto od %AUTHOR na %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash vyžaduje platný přístupový klíč na straně serveru.';
$lang['image_banks_unsplash_unavailable'] = 'Vyhledávání na Unsplash není momentálně dostupné.';
$lang['image_banks_unsplash_key'] = 'Přístupový klíč aplikace Unsplash';
$lang['image_banks_unsplash_setup'] = 'Zadejte přístupový klíč a poté vyberte nahoře Unsplash. Pole nechte prázdné, chcete-li zachovat uložený klíč. Pro stažení otevřete výsledek na Unsplash.';
$lang['image_banks_openverse_unavailable'] = 'Vyhledávání v Openverse není momentálně dostupné.';
$lang['image_banks_openverse_source'] = 'Zdroj Openverse';
$lang['image_banks_openverse_all_sources'] = 'Všechny zdroje';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (podporuje import)';
$lang['image_banks_import_resource'] = 'Importovat';
$lang['image_banks_openverse_setup'] = 'Vyberte nahoře Openverse pro vyhledávání obrázků s otevřenou licencí. Podporované fotografie z Wikimedia Commons lze importovat. Ostatní výsledky se otevřou v Openverse.';
$lang['image_banks_license_record_failed'] = 'Zdroj byl vytvořen, ale jeho licence nemohla být zaznamenána.';

$lang['image_banks_openverse_licence'] = 'Licence Openverse';
$lang['image_banks_openverse_commercial'] = 'Povolené komerční použití';
$lang['image_banks_openverse_all_licences'] = 'Všechny licence';
$lang['image_banks_importing_resource'] = 'Importuji zdroj';
$lang['image_banks_import_all'] = 'Importovat vše na této stránce';
$lang['image_banks_importing_page'] = 'Importuji obrázek %CURRENT% z %TOTAL%';
$lang['image_banks_import_summary'] = 'Importováno: %IMPORTED%. Selhalo: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock vyžaduje platný přístupový token.';
