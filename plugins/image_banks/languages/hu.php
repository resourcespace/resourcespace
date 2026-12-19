<?php


$lang["image_banks_configuration"] = 'Képbankok';
$lang["image_banks_search_image_banks_label"] = 'Külső képtárak keresése';
$lang["image_banks_pixabay_api_key"] = 'API kulcs';
$lang["image_banks_image_bank"] = 'Képbank';
$lang["image_banks_image_bank_source"] = 'Képbank forrás';
$lang["image_banks_create_new_resource"] = 'Új erőforrás létrehozása';
$lang["image_banks_shutterstock_token"] = 'Shutterstock token (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>generálás</a>)';
$lang["image_banks_shutterstock_result_limit"] = 'Eredménykorlát (max. 1000 ingyenes fiókok esetén)';
$lang["image_banks_shutterstock_id"] = 'Shutterstock képazonosító';
$lang["image_banks_label_resourcespace_instances_cfg"] = 'Példányok hozzáférés (formátum: i18n név|alapURL|felhasználónév|kulcs|beállítás)';
$lang["image_banks_resourcespace_file_information_description"] = 'ResourceSpace %SIZE_CODE méret';
$lang["image_banks_label_select_providers"] = 'Válassza ki az aktív szolgáltatókat';
$lang["image_banks_view_on_provider_system"] = 'Nézet a %PROVIDER rendszeren';
$lang["image_banks_system_unmet_dependencies"] = 'Az ImageBanks bővítménynek nem teljesült a rendszerfüggősége!';
$lang["image_banks_provider_unmet_dependencies"] = '\'%PROVIDER\' szolgáltatónak nem teljesült a függősége!';
$lang["image_banks_provider_id_required"] = 'Szolgáltató azonosító szükséges a keresés befejezéséhez';
$lang["image_banks_provider_not_found"] = 'A szolgáltató nem azonosítható az ID alapján';
$lang["image_banks_bad_request_title"] = 'Hibás kérés';
$lang["image_banks_bad_request_detail"] = 'A kérést nem tudta kezelni a \'%FILE\'';
$lang["image_banks_unable_to_create_resource"] = 'Nem sikerült új erőforrást létrehozni!';
$lang["image_banks_unable_to_upload_file"] = 'Nem sikerült feltölteni a fájlt a külső Képbankból a(z) #%RESOURCE erőforráshoz';
$lang["image_banks_try_again_later"] = 'Kérjük, próbálja meg később!';
$lang["image_banks_warning"] = 'FIGYELEM:';
$lang["image_banks_warning_rate_limit_almost_reached"] = 'A \'%PROVIDER\' szolgáltató csak %RATE-LIMIT-REMAINING további keresést engedélyez. Ez a korlát %TIME múlva visszaáll.';
$lang["image_banks_try_something_else"] = 'Próbálj ki valami mást.';
$lang["image_banks_error_detail_curl"] = 'A php-curl csomag nincs telepítve';
$lang["image_banks_error_generic_parse"] = 'Nem sikerült elemezni a szolgáltatók konfigurációját (több példány esetén)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"] = 'Érvénytelen konfigurációs formátum a \'%PROVIDER\' (szolgáltató) példányhoz';
$lang["image_banks_error_bad_url_scheme"] = 'Érvénytelen URL séma található a \'%PROVIDER\' (szolgáltató) példányhoz';
$lang["image_banks_error_unexpected_response"] = 'Sajnálom, váratlan választ kaptunk a szolgáltatótól. Kérjük, lépjen kapcsolatba a rendszeradminisztrátorával a további vizsgálat érdekében (lásd a hibakeresési naplót).';
$lang["image_banks_local_download_attempt"] = 'A felhasználó megpróbálta letölteni a \'%FILE\' fájlt az ImageBank bővítmény használatával, egy olyan rendszerre mutatva, amely nem része az engedélyezett szolgáltatóknak.';
$lang["image_banks_bad_file_create_attempt"] = 'A felhasználó megpróbált létrehozni egy erőforrást a \'%FILE\' fájl használatával az ImageBank bővítménnyel, úgy, hogy egy olyan rendszerre mutatott, amely nem része az engedélyezett szolgáltatóknak';
$lang["image_banks_createdfromimagebanks"] = 'Készítve az Image Banks bővítményből';
$lang["page-title_image_banks_download"] = 'Erőforrás letöltése';
$lang["page-title_image_banks_search"] = 'Keresés';
$lang["page-title_image_banks_setup"] = 'Képbankok bővítmény beállítása';
$lang["page-title_image_banks_shutterstock_license"] = 'Nézd meg a Shutterstock képet';
$lang["page-title_image_banks_view"] = 'Erőforrás megtekintése';

$lang['plugin-image_banks-title'] = 'Képtárak';
$lang['plugin-image_banks-desc'] = 'Keressen ingyenes/kereskedelmi képtárakat közvetlenül a ResourceSpace-ben.';

$lang['image_banks_attribution'] = 'Fotó: %AUTHOR a(z) %SOURCE oldalról';
$lang['image_banks_unsplash_key_required'] = 'Az Unsplash érvényes szerveroldali hozzáférési kulcsot igényel.';
$lang['image_banks_unsplash_unavailable'] = 'Az Unsplash keresés jelenleg nem elérhető.';
$lang['image_banks_unsplash_key'] = 'Unsplash alkalmazás-hozzáférési kulcs';
$lang['image_banks_unsplash_setup'] = 'Adja meg a hozzáférési kulcsot, majd válassza felül az Unsplash-t. Hagyja üresen a mezőt a mentett kulcs megtartásához. Az eredmény letöltéséhez nyissa meg az Unsplash-en.';
$lang['image_banks_openverse_unavailable'] = 'Az Openverse keresés jelenleg nem elérhető.';
$lang['image_banks_openverse_source'] = 'Openverse forrás';
$lang['image_banks_openverse_all_sources'] = 'Összes forrás';

$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (támogatja a importálást)';
$lang['image_banks_import_resource'] = 'Importálás';
$lang['image_banks_openverse_setup'] = 'Válassza fent az Openverse-t, hogy nyílt licencű képeket keressen. A Wikimedia Commons támogatott fényképei importálhatók. Más találatok az Openverse-ben nyílnak meg.';
$lang['image_banks_license_record_failed'] = 'Az erőforrás létrejött, de a licencét nem sikerült rögzíteni.';

$lang['image_banks_openverse_licence'] = 'Openverse licenc';
$lang['image_banks_openverse_commercial'] = 'Kereskedelmi használat engedélyezett';
$lang['image_banks_openverse_all_licences'] = 'Minden licenc';
$lang['image_banks_importing_resource'] = 'Erőforrás importálása';
$lang['image_banks_import_all'] = 'Az összes importálása ezen az oldalon';
$lang['image_banks_importing_page'] = '%TOTAL% közül %CURRENT% kép importálása';
$lang['image_banks_import_summary'] = 'Importálva: %IMPORTED%. Sikertelen: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'A Shutterstock érvényes hozzáférési tokent igényel.';
