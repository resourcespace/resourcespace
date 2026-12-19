<?php


$lang["image_banks_configuration"]='Bănci de imagini';
$lang["image_banks_search_image_banks_label"]='Căutare în băncile de imagini externe';
$lang["image_banks_pixabay_api_key"]='Cheie API';
$lang["image_banks_image_bank"]='Bancă de imagini';
$lang["image_banks_create_new_resource"]='Creați o resursă nouă';
$lang["image_banks_provider_unmet_dependencies"]='Furnizorul \'%PROVIDER\' are dependențe neîndeplinite!';
$lang["image_banks_provider_id_required"]='Este necesar un ID furnizor pentru a finaliza căutarea';
$lang["image_banks_provider_not_found"]='Furnizorul nu a putut fi identificat folosind ID-ul';
$lang["image_banks_bad_request_title"]='Cerere incorectă';
$lang["image_banks_bad_request_detail"]='Cererea nu a putut fi procesată de \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Imposibil de creat un nou resursă!';
$lang["image_banks_unable_to_upload_file"]='Imposibil de încărcat fișierul din baza de imagini externe pentru resursa #%RESOURCE';
$lang["image_banks_try_again_later"]='Vă rugăm să încercați din nou mai târziu!';
$lang["image_banks_warning"]='ATENȚIE:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Furnizorul \'%PROVIDER\' va permite doar %RATE-LIMIT-REMAINING căutări suplimentare. Această limită se va reseta în %TIME';
$lang["image_banks_try_something_else"]='Încercați altceva.';
$lang["image_banks_error_detail_curl"]='Pachetul php-curl nu este instalat';
$lang["image_banks_local_download_attempt"]='Utilizatorul a încercat să descarce \'%FILE\' folosind plugin-ul ImageBank prin indicarea unui sistem care nu face parte din furnizorii permisi';
$lang["image_banks_bad_file_create_attempt"]='Utilizatorul a încercat să creeze un resurs cu fișierul \'%FILE\' folosind plugin-ul ImageBank prin indicarea unui sistem care nu face parte din furnizorii permisi';
$lang["image_banks_shutterstock_token"]='Token Shutterstock (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>generați</a>)';
$lang["image_banks_shutterstock_result_limit"]='Limită de rezultate (maxim 1000 pentru conturile gratuite)';
$lang["image_banks_shutterstock_id"]='Identificatorul imaginii Shutterstock';
$lang["image_banks_createdfromimagebanks"]='Creat cu ajutorul plugin-ului Bănci de imagini';
$lang["image_banks_image_bank_source"]='Sursă Bancă de Imagini';
$lang["image_banks_label_resourcespace_instances_cfg"]='Acces instanțe (format: i18n nume|URL de bază|nume utilizator|cheie|config)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace dimensiune %SIZE_CODE';
$lang["image_banks_label_select_providers"]='Selectați furnizorii activi';
$lang["image_banks_view_on_provider_system"]='Vizualizați pe sistemul %PROVIDER';
$lang["image_banks_system_unmet_dependencies"]='Pluginul ImageBanks are dependențe de sistem nesatisfăcute!';
$lang["image_banks_error_generic_parse"]='Nu se poate analiza configurația furnizorilor (pentru instanțe multiple)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Format de configurare nevalid pentru instanța \'%PROVIDER\' (provider)';
$lang["image_banks_error_bad_url_scheme"]='Schemă URL nevalidă găsită pentru instanța \'%PROVIDER\' (furnizor)';
$lang["image_banks_error_unexpected_response"]='Ne pare rău, am primit un răspuns neașteptat de la furnizor. Vă rugăm să contactați administratorul de sistem pentru investigații suplimentare (consultați jurnalul de depanare).';
$lang["plugin-image_banks-title"]='Bănci de imagini';
$lang["plugin-image_banks-desc"]='Permite utilizatorilor să selecteze o Bancă de Imagini externă pentru a căuta. Utilizatorii pot apoi descărca sau crea resurse noi pe baza rezultatelor returnate.';
$lang["page-title_image_banks_download"] = 'Descarcă resursa';
$lang["page-title_image_banks_search"] = 'Caută';
$lang["page-title_image_banks_setup"] = 'Configurare Plugin-ul Băncilor de Imagini';
$lang["page-title_image_banks_shutterstock_license"] = 'Vizualizați imaginea Shutterstock';
$lang["page-title_image_banks_view"] = 'Vizualizați Resursa';

$lang['image_banks_attribution'] = 'Fotografie de %AUTHOR pe %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash necesită o cheie de acces validă pe server.';
$lang['image_banks_unsplash_unavailable'] = 'Căutarea Unsplash nu este disponibilă momentan.';
$lang['image_banks_unsplash_key'] = 'Cheia de acces a aplicației Unsplash';
$lang['image_banks_unsplash_setup'] = 'Introduceți cheia de acces, apoi selectați Unsplash de mai sus. Lăsați câmpul gol pentru a păstra cheia salvată. Deschideți un rezultat pe Unsplash pentru a-l descărca.';
$lang['image_banks_openverse_unavailable'] = 'Căutarea Openverse nu este disponibilă momentan.';
$lang['image_banks_openverse_source'] = 'Sursa Openverse';
$lang['image_banks_openverse_all_sources'] = 'Toate sursele';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (suportă importul)';
$lang['image_banks_import_resource'] = 'Importă';
$lang['image_banks_openverse_setup'] = 'Selectați Openverse de mai sus pentru a căuta imagini cu licență deschisă. Fotografii suportate de Wikimedia Commons pot fi importate. Alte rezultate se deschid pe Openverse.';
$lang['image_banks_license_record_failed'] = 'Resursa a fost creată, dar licența sa nu a putut fi înregistrată.';

$lang['image_banks_openverse_licence'] = 'Licență Openverse';
$lang['image_banks_openverse_commercial'] = 'Utilizare comercială permisă';
$lang['image_banks_openverse_all_licences'] = 'Toate licențele';
$lang['image_banks_importing_resource'] = 'Se importă resursa';
$lang['image_banks_import_all'] = 'Importă tot pe această pagină';
$lang['image_banks_importing_page'] = 'Se importă imaginea %CURRENT% din %TOTAL%';
$lang['image_banks_import_summary'] = 'Importate: %IMPORTED%. Eșuate: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock necesită un token de acces valid.';
