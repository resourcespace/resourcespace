<?php


$lang["image_banks_configuration"]='Bazy obrazów';
$lang["image_banks_search_image_banks_label"]='Wyszukaj w zewnętrznych bankach obrazów';
$lang["image_banks_pixabay_api_key"]='Klucz API';
$lang["image_banks_image_bank"]='Bank obrazów';
$lang["image_banks_create_new_resource"]='Utwórz nowy zasób';
$lang["image_banks_provider_unmet_dependencies"]='Dostawca \'%PROVIDER\' ma niespełnione zależności!';
$lang["image_banks_provider_id_required"]='Wymagane jest ID dostawcy, aby ukończyć wyszukiwanie';
$lang["image_banks_provider_not_found"]='Nie można zidentyfikować dostawcy za pomocą identyfikatora';
$lang["image_banks_bad_request_title"]='Nieprawidłowe żądanie';
$lang["image_banks_bad_request_detail"]='Żądanie nie mogło zostać obsłużone przez \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Nie można utworzyć nowego zasobu!';
$lang["image_banks_unable_to_upload_file"]='Nie można przesłać pliku z zewnętrznego banku obrazów dla zasobu #%RESOURCE';
$lang["image_banks_try_again_later"]='Spróbuj ponownie później!';
$lang["image_banks_warning"]='OSTRZEŻENIE:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Dostawca \'%PROVIDER\' pozwoli tylko na %RATE-LIMIT-REMAINING więcej wyszukiwań. To ograniczenie zresetuje się za %TIME';
$lang["image_banks_try_something_else"]='Spróbuj czegoś innego.';
$lang["image_banks_error_detail_curl"]='Pakiet php-curl nie jest zainstalowany';
$lang["image_banks_local_download_attempt"]='Użytkownik próbował pobrać plik \'%FILE\' za pomocą wtyczki ImageBank, wskazując na system, który nie jest częścią dozwolonych dostawców';
$lang["image_banks_bad_file_create_attempt"]='Użytkownik próbował utworzyć zasób z plikiem \'%FILE\' za pomocą wtyczki ImageBank, wskazując na system, który nie jest częścią dozwolonych dostawców';
$lang["image_banks_shutterstock_token"]='Token Shutterstock (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>generuj</a>)';
$lang["image_banks_shutterstock_result_limit"]='Limit wyników (maks. 1000 dla darmowych kont)';
$lang["image_banks_shutterstock_id"]='Identyfikator obrazu Shutterstock';
$lang["image_banks_createdfromimagebanks"]='Utworzono za pomocą wtyczki Banków Obrazów';
$lang["image_banks_image_bank_source"]='Źródło Banku Obrazów';
$lang["image_banks_label_resourcespace_instances_cfg"]='Dostęp do instancji (format: i18n name|baseURL|nazwa użytkownika|klucz|konfiguracja)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace rozmiar %SIZE_CODE';
$lang["image_banks_label_select_providers"]='Wybierz aktywnych dostawców';
$lang["image_banks_view_on_provider_system"]='Zobacz w systemie %PROVIDER';
$lang["image_banks_system_unmet_dependencies"]='Wtyczka ImageBanks ma niespełnione zależności systemowe!';
$lang["image_banks_error_generic_parse"]='Nie można przetworzyć konfiguracji dostawców (dla wielu instancji)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Nieprawidłowy format konfiguracji dla instancji \'%PROVIDER\' (dostawca)';
$lang["image_banks_error_bad_url_scheme"]='Nieprawidłowy schemat URL znaleziony dla instancji \'%PROVIDER\' (dostawca)';
$lang["image_banks_error_unexpected_response"]='Przepraszamy, otrzymano nieoczekiwaną odpowiedź od dostawcy. Proszę skontaktować się z administratorem systemu w celu dalszego zbadania (zobacz dziennik debugowania).';
$lang["plugin-image_banks-title"]='Banki obrazów';
$lang["plugin-image_banks-desc"]='Pozwala użytkownikom wybrać zewnętrzny Bank Obrazów do przeszukiwania. Użytkownicy mogą następnie pobierać lub tworzyć nowe zasoby na podstawie zwróconych wyników.';
$lang["page-title_image_banks_download"] = 'Pobierz zasób';
$lang["page-title_image_banks_search"] = 'Szukaj';
$lang["page-title_image_banks_setup"] = 'Konfiguracja wtyczki banków obrazów';
$lang["page-title_image_banks_shutterstock_license"] = 'Zobacz obraz Shutterstock';
$lang["page-title_image_banks_view"] = 'Zobacz zasób';

$lang['image_banks_attribution'] = 'Zdjęcie autorstwa %AUTHOR na %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash wymaga ważnego klucza dostępu po stronie serwera.';
$lang['image_banks_unsplash_unavailable'] = 'Wyszukiwanie Unsplash jest obecnie niedostępne.';
$lang['image_banks_unsplash_key'] = 'Klucz dostępu aplikacji Unsplash';
$lang['image_banks_unsplash_setup'] = 'Wprowadź klucz dostępu, a następnie wybierz powyżej Unsplash. Pozostaw pole puste, aby zachować zapisany klucz. Otwórz wynik na Unsplash, aby go pobrać.';
$lang['image_banks_openverse_unavailable'] = 'Wyszukiwanie Openverse jest obecnie niedostępne.';
$lang['image_banks_openverse_source'] = 'Źródło Openverse';
$lang['image_banks_openverse_all_sources'] = 'Wszystkie źródła';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (obsługuje import)';
$lang['image_banks_import_resource'] = 'Importuj';
$lang['image_banks_openverse_setup'] = 'Wybierz powyżej Openverse, aby wyszukiwać obrazy na licencji otwartej. Obsługiwane zdjęcia z Wikimedia Commons można importować. Inne wyniki otwierają się w Openverse.';
$lang['image_banks_license_record_failed'] = 'Zasób został utworzony, ale nie udało się zarejestrować jego licencji.';

$lang['image_banks_import_all'] = 'Importuj wszystko na tej stronie';
$lang['image_banks_importing_page'] = 'Importowanie obrazu %CURRENT% z %TOTAL%';
$lang['image_banks_import_summary'] = 'Zaimportowano: %IMPORTED%. Niepowodzenia: %FAILED%.';

$lang['image_banks_openverse_licence'] = 'Licencja Openverse';
$lang['image_banks_openverse_commercial'] = 'Dozwolone użycie komercyjne';
$lang['image_banks_openverse_all_licences'] = 'Wszystkie licencje';
$lang['image_banks_importing_resource'] = 'Importowanie zasobu';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock wymaga ważnego tokenu dostępu.';
