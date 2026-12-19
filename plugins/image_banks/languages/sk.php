<?php


$lang["image_banks_configuration"]='Obrazové banky';
$lang["image_banks_search_image_banks_label"]='Hľadať v externých bankách obrázkov';
$lang["image_banks_pixabay_api_key"]='API kľúč';
$lang["image_banks_image_bank"]='Obrazová banka';
$lang["image_banks_create_new_resource"]='Vytvoriť nový zdroj';
$lang["image_banks_provider_unmet_dependencies"]='Poskytovateľ \'%PROVIDER\' má nesplnené závislosti!';
$lang["image_banks_provider_id_required"]='Vyžaduje sa identifikátor poskytovateľa na dokončenie vyhľadávania';
$lang["image_banks_provider_not_found"]='Poskytovateľa nie je možné identifikovať pomocou ID';
$lang["image_banks_bad_request_title"]='Zlá požiadavka';
$lang["image_banks_bad_request_detail"]='Žiadosť nemohla byť spracovaná súborom \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Nemožno vytvoriť nový zdroj!';
$lang["image_banks_unable_to_upload_file"]='Nemožno nahrať súbor z externého obrázkového banku pre zdroj #%RESOURCE';
$lang["image_banks_try_again_later"]='Prosím, skúste to neskôr znova!';
$lang["image_banks_warning"]='UPOZORENIE:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Poskytovateľ \'%PROVIDER\' povolí iba %RATE-LIMIT-REMAINING ďalších vyhľadávaní. Toto obmedzenie sa zresetuje o %TIME';
$lang["image_banks_try_something_else"]='Skúste niečo iné.';
$lang["image_banks_error_detail_curl"]='Balík php-curl nie je nainštalovaný';
$lang["image_banks_local_download_attempt"]='Používateľ sa pokúsil stiahnuť \'%FILE\' pomocou pluginu ImageBank ukazovaním na systém, ktorý nie je súčasťou povolených poskytovateľov';
$lang["image_banks_shutterstock_token"]='Shutterstock token (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>vygenerovať</a>)';
$lang["image_banks_shutterstock_result_limit"]='Limit výsledkov (max. 1000 pre bezplatné účty)';
$lang["image_banks_shutterstock_id"]='Identifikácia obrázka zo služby Shutterstock';
$lang["image_banks_createdfromimagebanks"]='Vytvorené pomocou pluginu Image Banks';
$lang["image_banks_bad_file_create_attempt"]='Používateľ sa pokúsil vytvoriť zdroj súboru \'%FILE\' pomocou pluginu ImageBank tým, že ukázal na systém, ktorý nie je súčasťou povolených poskytovateľov';
$lang["image_banks_image_bank_source"]='Vir slike';
$lang["image_banks_label_resourcespace_instances_cfg"]='Dostop do primerkov (oblika: i18n ime|osnovniURL|uporabniško ime|ključ|konfiguracija)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace velikost %SIZE_CODE';
$lang["image_banks_label_select_providers"]='Vyberte aktívnych poskytovateľov';
$lang["image_banks_view_on_provider_system"]='Pogled na sistemu %PROVIDER';
$lang["image_banks_system_unmet_dependencies"]='Vtičnik ImageBanks ima neizpolnjene sistemske odvisnosti!';
$lang["image_banks_error_generic_parse"]='Ni mogoče razčleniti konfiguracije ponudnikov (za več primerkov)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Neveljaven format konfiguracije za instanco \'%PROVIDER\' (ponudnik)';
$lang["image_banks_error_bad_url_scheme"]='Najdena neveljavna shema URL za instanco \'%PROVIDER\' (ponudnik)';
$lang["image_banks_error_unexpected_response"]='Oprostite, prejeli smo nepričakovan odgovor od ponudnika. Prosimo, obrnite se na svojega sistemskega administratorja za nadaljnjo preiskavo (glejte dnevnik odpravljanja napak).';
$lang["plugin-image_banks-title"]='Banka slik';
$lang["plugin-image_banks-desc"]='Omogoča uporabnikom izbiro zunanje banke slik za iskanje. Uporabniki lahko nato prenesejo ali ustvarijo nove vire na podlagi vrnjenih rezultatov.';
$lang["page-title_image_banks_download"] = 'Stiahnuť zdroj';
$lang["page-title_image_banks_search"] = 'Hľadať';
$lang["page-title_image_banks_setup"] = 'Nastavenie pluginu pre obrazové banky';
$lang["page-title_image_banks_shutterstock_license"] = 'Zobraziť obrázok Shutterstock';
$lang["page-title_image_banks_view"] = 'Zobraziť zdroj';

$lang['image_banks_attribution'] = 'Fotografia od %AUTHOR na %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash vyžaduje platný prístupový kľúč na strane servera.';
$lang['image_banks_unsplash_unavailable'] = 'Vyhľadávanie Unsplash momentálne nie je k dispozícii.';
$lang['image_banks_unsplash_key'] = 'Prístupový kľúč aplikácie Unsplash';
$lang['image_banks_unsplash_setup'] = 'Zadajte prístupový kľúč a potom vyberte Unsplash vyššie. Pole nechajte prázdne, ak chcete zachovať uložený kľúč. Otvorte výsledok na Unsplash, aby ste ho stiahli.';
$lang['image_banks_openverse_unavailable'] = 'Vyhľadávanie Openverse momentálne nie je k dispozícii.';
$lang['image_banks_openverse_source'] = 'Zdroj Openverse';
$lang['image_banks_openverse_all_sources'] = 'Všetky zdroje';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (podporuje import)';
$lang['image_banks_import_resource'] = 'Importovať';
$lang['image_banks_openverse_setup'] = 'Vyberte vyššie Openverse na vyhľadávanie obrázkov s otvorenou licenciou. Podporované fotografie z Wikimedia Commons je možné importovať. Ostatné výsledky sa otvárajú v Openverse.';
$lang['image_banks_license_record_failed'] = 'Zdroj bol vytvorený, ale jeho licencia nemohla byť zaznamenaná.';

$lang['image_banks_openverse_licence'] = 'Licencia Openverse';
$lang['image_banks_openverse_commercial'] = 'Povolené komerčné použitie';
$lang['image_banks_openverse_all_licences'] = 'Všetky licencie';
$lang['image_banks_importing_resource'] = 'Importuje sa zdroj';
$lang['image_banks_import_all'] = 'Importovať všetko na tejto stránke';
$lang['image_banks_importing_page'] = 'Importuje sa obrázok %CURRENT% z %TOTAL%';
$lang['image_banks_import_summary'] = 'Importované: %IMPORTED%. Neúspešné: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock vyžaduje platný prístupový token.';
