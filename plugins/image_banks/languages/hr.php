<?php


$lang["image_banks_configuration"]='Baze slika';
$lang["image_banks_search_image_banks_label"]='Pretraživanje vanjskih banki slika';
$lang["image_banks_pixabay_api_key"]='Ključ API-ja';
$lang["image_banks_image_bank"]='Baza slika';
$lang["image_banks_create_new_resource"]='Stvorite novi resurs';
$lang["image_banks_provider_unmet_dependencies"]='Dobavljač \'%PROVIDER\' ima nepodmirene ovisnosti!';
$lang["image_banks_provider_id_required"]='Potreban je ID pružatelja usluga za dovršetak pretrage';
$lang["image_banks_provider_not_found"]='Davatelj usluge nije moguće identificirati pomoću ID-a';
$lang["image_banks_bad_request_title"]='Loš zahtjev';
$lang["image_banks_bad_request_detail"]='Zahtjev nije moguće obraditi putem \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Nije moguće stvoriti novi resurs!';
$lang["image_banks_unable_to_upload_file"]='Nije moguće prenijeti datoteku iz vanjske banke slika za resurs #%RESOURCE';
$lang["image_banks_try_again_later"]='Molimo pokušajte kasnije!';
$lang["image_banks_warning"]='UPOZORENJE:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Pružatelj \'%PROVIDER\' dopustit će samo još %RATE-LIMIT-REMAINING pretraga. Ovo ograničenje će se resetirati za %TIME';
$lang["image_banks_try_something_else"]='Pokušajte nešto drugo.';
$lang["image_banks_error_detail_curl"]='Paket php-curl nije instaliran';
$lang["image_banks_local_download_attempt"]='Korisnik je pokušao preuzeti \'%FILE\' koristeći ImageBank dodatak pokazujući na sustav koji nije dio dopuštenih pružatelja';
$lang["image_banks_bad_file_create_attempt"]='Korisnik je pokušao stvoriti resurs s datotekom \'%FILE\' koristeći ImageBank dodatak pokazujući na sustav koji nije dio dopuštenih pružatelja';
$lang["image_banks_shutterstock_token"]='Shutterstock token (generiraj <a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>ovdje</a>)';
$lang["image_banks_shutterstock_result_limit"]='Ograničenje rezultata (maks. 1000 za besplatne račune)';
$lang["image_banks_shutterstock_id"]='Identifikacija slike na Shutterstocku';
$lang["image_banks_createdfromimagebanks"]='Stvoreno pomoću dodatka za banke slika';
$lang["image_banks_image_bank_source"]='Izvor banke slika';
$lang["image_banks_label_resourcespace_instances_cfg"]='Pristup instancama (format: i18n ime|osnovniURL|korisničko ime|ključ|konfiguracija)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE veličina';
$lang["image_banks_label_select_providers"]='Odaberite aktivne pružatelje usluga';
$lang["image_banks_view_on_provider_system"]='Pogledaj na %PROVIDER sustavu';
$lang["image_banks_system_unmet_dependencies"]='ImageBanks dodatak ima neispunjene sistemske zavisnosti!';
$lang["image_banks_error_generic_parse"]='Nije moguće parsirati konfiguraciju pružatelja usluga (za više instanci)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Neispravan format konfiguracije za instancu \'%PROVIDER\' (pružatelj usluga)';
$lang["image_banks_error_bad_url_scheme"]='Pronađen nevažeći URL shema za instancu \'%PROVIDER\' (pružatelj usluga)';
$lang["image_banks_error_unexpected_response"]='Žao nam je, primili smo neočekivani odgovor od pružatelja usluge. Molimo kontaktirajte svog sistemskog administratora za daljnju istragu (pogledajte zapisnik za otklanjanje grešaka).';
$lang["plugin-image_banks-title"]='Banke slika';
$lang["plugin-image_banks-desc"]='Omogućuje korisnicima odabir vanjske banke slika za pretraživanje. Korisnici tada mogu preuzeti ili stvoriti nove resurse na temelju dobivenih rezultata.';
$lang["page-title_image_banks_download"] = 'Preuzmi resurs';
$lang["page-title_image_banks_search"] = 'Pretraži';
$lang["page-title_image_banks_setup"] = 'Postavljanje dodatka za banke slika';
$lang["page-title_image_banks_shutterstock_license"] = 'Pogledaj Shutterstock sliku';
$lang["page-title_image_banks_view"] = 'Pogledaj resurs';

$lang['image_banks_attribution'] = 'Fotografija autora %AUTHOR na %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash zahtijeva valjani pristupni ključ na strani poslužitelja.';
$lang['image_banks_unsplash_unavailable'] = 'Pretraživanje Unsplash trenutno nije dostupno.';
$lang['image_banks_unsplash_key'] = 'Pristupni ključ aplikacije Unsplash';
$lang['image_banks_unsplash_setup'] = 'Unesite pristupni ključ, zatim odaberite Unsplash gore. Ostavite polje prazno da biste zadržali spremljeni ključ. Otvorite rezultat na Unsplash za preuzimanje.';
$lang['image_banks_openverse_unavailable'] = 'Pretraživanje Openverse trenutno nije dostupno.';
$lang['image_banks_openverse_source'] = 'Izvor Openverse';
$lang['image_banks_openverse_all_sources'] = 'Svi izvori';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (podržava uvoz)';
$lang['image_banks_import_resource'] = 'Uvoz';
$lang['image_banks_openverse_setup'] = 'Odaberite Openverse iznad za pretraživanje slika s otvorenom licencom. Podržane fotografije s Wikimedia Commons mogu se uvesti. Ostali rezultati otvaraju se na Openverse.';
$lang['image_banks_license_record_failed'] = 'Resurs je kreiran, ali njegova licenca nije mogla biti zabilježena.';

$lang['image_banks_openverse_licence'] = 'Openverse licenca';
$lang['image_banks_openverse_commercial'] = 'Dozvoljena komercijalna upotreba';
$lang['image_banks_openverse_all_licences'] = 'Sve licence';
$lang['image_banks_importing_resource'] = 'Uvoz resursa';
$lang['image_banks_import_all'] = 'Uvezi sve na ovoj stranici';
$lang['image_banks_importing_page'] = 'Uvoz slike %CURRENT% od %TOTAL%';
$lang['image_banks_import_summary'] = 'Uvezeno: %IMPORTED%. Neuspjelo: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock zahtijeva važeći pristupni token.';
