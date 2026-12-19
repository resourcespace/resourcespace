<?php


$lang["image_banks_configuration"]='Kuvapankit';
$lang["image_banks_search_image_banks_label"]='Etsi ulkoisia kuvapankkeja';
$lang["image_banks_pixabay_api_key"]='API-avain';
$lang["image_banks_image_bank"]='Kuvapankki';
$lang["image_banks_create_new_resource"]='Luo uusi resurssi';
$lang["image_banks_provider_unmet_dependencies"]='Palveluntarjoajalla \'%PROVIDER\' on täyttämättömiä riippuvuuksia!';
$lang["image_banks_provider_id_required"]='Palveluntarjoajan tunnus vaaditaan haun suorittamiseksi';
$lang["image_banks_provider_not_found"]='Palveluntarjoajaa ei voitu tunnistaa käyttäen tunnusta';
$lang["image_banks_bad_request_title"]='Pyyntö virheellinen';
$lang["image_banks_bad_request_detail"]='Pyyntöä ei voitu käsitellä tiedostossa \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Ei voi luoda uutta resurssia!';
$lang["image_banks_unable_to_upload_file"]='Ei voi ladata tiedostoa ulkoisesta kuvapankista resurssille #%RESOURCE';
$lang["image_banks_try_again_later"]='Yritä myöhemmin uudelleen!';
$lang["image_banks_warning"]='VAROITUS:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Palveluntarjoaja \'%PROVIDER\' sallii enää %RATE-LIMIT-REMAINING hakua. Tämä rajoitus nollautuu %TIME kuluttua';
$lang["image_banks_error_detail_curl"]='php-curl pakettia ei ole asennettu';
$lang["image_banks_local_download_attempt"]='Käyttäjä yritti ladata \'%FILE\' käyttäen ImageBank-liitännäistä osoittamalla järjestelmään, joka ei ole sallittujen tarjoajien joukossa';
$lang["image_banks_bad_file_create_attempt"]='Käyttäjä yritti luoda resurssia \'%FILE\' tiedostolla käyttäen ImageBank-liitännäistä osoittamalla järjestelmään, joka ei ole sallittujen tarjoajien joukossa';
$lang["image_banks_shutterstock_token"]='Shutterstock-tokeni (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>luo</a>)';
$lang["image_banks_shutterstock_result_limit"]='Tulosten rajoitus (enintään 1000 ilmaisille tileille)';
$lang["image_banks_shutterstock_id"]='Shutterstock-kuvan tunniste-ID';
$lang["image_banks_createdfromimagebanks"]='Luotu kuvapankki-liitännäisestä';
$lang["image_banks_try_something_else"]='Kokeile jotain muuta.';
$lang["image_banks_image_bank_source"]='Kuvapankin lähde';
$lang["image_banks_label_resourcespace_instances_cfg"]='Instanssien käyttö (muoto: i18n nimi|perusURL|käyttäjänimi|avain|kokoonpano)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE koko';
$lang["image_banks_label_select_providers"]='Valitse aktiiviset tarjoajat';
$lang["image_banks_view_on_provider_system"]='Näytä %PROVIDER järjestelmässä';
$lang["image_banks_system_unmet_dependencies"]='ImageBanks-laajennuksella on täyttämättömiä järjestelmäriippuvuuksia!';
$lang["image_banks_error_generic_parse"]='Ei voida jäsentää palveluntarjoajien asetuksia (moni-instanssi)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Virheellinen kokoonpanomuoto \'%PROVIDER\' (palveluntarjoaja) instanssille';
$lang["image_banks_error_bad_url_scheme"]='Virheellinen URL-järjestelmä löydetty \'%PROVIDER\' (palveluntarjoaja) instanssille';
$lang["image_banks_error_unexpected_response"]='Pahoittelut, saimme odottamattoman vastauksen palveluntarjoajalta. Ota yhteyttä järjestelmänvalvojaan lisätutkimuksia varten (katso virheloki).';
$lang["plugin-image_banks-title"]='Kuvapankit';
$lang["plugin-image_banks-desc"]='Sallii käyttäjien valita ulkoisen kuvapankin, jota voi hakea läpi. Käyttäjät voivat sitten ladata tai luoda uusia resursseja saatujen tulosten perusteella.';
$lang["page-title_image_banks_download"] = 'Lataa resurssi';
$lang["page-title_image_banks_search"] = 'Haku';
$lang["page-title_image_banks_setup"] = 'Aseta Kuvapankit Laajennus';
$lang["page-title_image_banks_shutterstock_license"] = 'Näytä Shutterstock-kuva';
$lang["page-title_image_banks_view"] = 'Näytä resurssi';

$lang['image_banks_attribution'] = 'Valokuva: %AUTHOR lähteestä %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash vaatii voimassa olevan palvelinpuolen käyttöavaimen.';
$lang['image_banks_unsplash_unavailable'] = 'Unsplash-haku ei ole tällä hetkellä käytettävissä.';
$lang['image_banks_unsplash_key'] = 'Unsplash-sovelluksen käyttöavain';
$lang['image_banks_unsplash_setup'] = 'Syötä käyttöavain ja valitse sitten Unsplash ylhäältä. Jätä kenttä tyhjäksi säilyttääksesi tallennetun avaimen. Avaa tulos Unsplashissa ladataksesi sen.';
$lang['image_banks_openverse_unavailable'] = 'Openverse-haku ei ole tällä hetkellä käytettävissä.';
$lang['image_banks_openverse_source'] = 'Openverse-lähde';
$lang['image_banks_openverse_all_sources'] = 'Kaikki lähteet';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (tukee tuontia)';
$lang['image_banks_import_resource'] = 'Tuo';
$lang['image_banks_openverse_setup'] = 'Valitse ylhäältä Openverse etsiäksesi avoimesti lisensoituja kuvia. Wikimedia Commonsin tuetut valokuvat voidaan tuoda. Muut tulokset avautuvat Openversessa.';
$lang['image_banks_license_record_failed'] = 'Resurssi luotiin, mutta sen lisenssiä ei voitu tallentaa.';

$lang['image_banks_openverse_licence'] = 'Openverse-lisenssi';
$lang['image_banks_openverse_commercial'] = 'Kaupallinen käyttö sallittu';
$lang['image_banks_openverse_all_licences'] = 'Kaikki lisenssit';
$lang['image_banks_importing_resource'] = 'Tuodaan resurssia';
$lang['image_banks_import_all'] = 'Tuo kaikki tällä sivulla';
$lang['image_banks_importing_page'] = 'Tuodaan kuvaa %CURRENT% / %TOTAL%';
$lang['image_banks_import_summary'] = 'Tuotu: %IMPORTED%. Epäonnistui: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock vaatii voimassa olevan käyttöoikeustunnuksen.';
