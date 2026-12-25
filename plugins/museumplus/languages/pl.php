<?php


$lang["museumplus_configuration"]='Konfiguracja MuseumPlus';
$lang["museumplus_top_menu_title"]='MuseumPlus: nieprawidłowe powiązania';
$lang["museumplus_api_settings_header"]='Szczegóły API';
$lang["museumplus_host"]='Serwer';
$lang["museumplus_host_api"]='Host API (tylko dla wywołań API; zwykle to samo co powyżej)';
$lang["museumplus_application"]='Nazwa aplikacji (niewymagana w przypadku nowszych adresów URL serwera M+)';
$lang["user"]='Użytkownik';
$lang["museumplus_api_user"]='Użytkownik';
$lang["password"]='Hasło';
$lang["museumplus_api_pass"]='Hasło';
$lang["museumplus_RS_settings_header"]='Ustawienia ResourceSpace';
$lang["museumplus_mpid_field"]='Pole metadanych używane do przechowywania identyfikatora MuseumPlus (MpID)';
$lang["museumplus_module_name_field"]='Pole metadanych używane do przechowywania nazwy modułów, dla których jest ważne MpID. Jeśli nie jest ustawione, wtyczka będzie korzystać z konfiguracji modułu "Object".';
$lang["museumplus_secondary_links_field"]='Pole metadanych używane do przechowywania drugorzędnych linków do innych modułów. ResourceSpace wygeneruje adres URL MuseumPlus dla każdego z linków. Linki będą miały specjalny format składni: nazwa_modułu:ID (np. "Obiekt:1234")';
$lang["museumplus_object_details_title"]='Szczegóły MuseumPlus';
$lang["museumplus_script_header"]='Ustawienia skryptu';
$lang["museumplus_last_run_date"]='Ostatnie uruchomienie skryptu';
$lang["museumplus_enable_script"]='Włącz skrypt MuseumPlus';
$lang["museumplus_interval_run"]='Podaj odstęp między uruchomieniami skryptu w języku angielskim (np. +1 day, +2 weeks, +1 fortnight). Pozostaw to pole puste, aby skrypt był wykonywany przy każdym uruchomieniu cron_copy_hitcount.php.';
$lang["museumplus_log_directory"]='Katalog do przechowywania logów skryptów. Jeśli zostanie to pozostawione puste lub będzie nieprawidłowe, to nie będzie prowadzone żadne logowanie.';
$lang["museumplus_integrity_check_field"]='Sprawdzenie integralności pola';
$lang["museumplus_modules_configuration_header"]='Konfiguracja modułów';
$lang["museumplus_module"]='Moduł';
$lang["museumplus_add_new_module"]='Dodaj nowy moduł MuseumPlus';
$lang["museumplus_mplus_field_name"]='Nazwa pola w MuseumPlus';
$lang["museumplus_rs_field"]='Pole ResourceSpace';
$lang["museumplus_view_in_museumplus"]='Wyświetl w MuseumPlus';
$lang["museumplus_confirm_delete_module_config"]='Czy na pewno chcesz usunąć konfigurację tego modułu? Ta czynność nie może zostać cofnięta!';
$lang["museumplus_module_setup"]='Konfiguracja modułu';
$lang["museumplus_module_name"]='Nazwa modułu MuseumPlus';
$lang["museumplus_mplus_id_field"]='Nazwa pola identyfikatora w MuseumPlus';
$lang["museumplus_mplus_id_field_helptxt"]='Pozostaw puste, aby użyć identyfikatora technicznego \'__id\' (domyślnie)';
$lang["museumplus_rs_uid_field"]='Pole UID w ResourceSpace';
$lang["museumplus_applicable_resource_types"]='Dotyczy typu(-ów) zasobu';
$lang["museumplus_field_mappings"]='MuseumPlus - mapowanie pól ResourceSpace';
$lang["museumplus_add_mapping"]='Dodaj mapowanie';
$lang["museumplus_error_bad_conn_data"]='Nieprawidłowe dane połączenia MuseumPlus';
$lang["museumplus_error_unexpected_response"]='Otrzymano nieoczekiwany kod odpowiedzi z MuseumPlus - %code';
$lang["museumplus_error_no_data_found"]='Nie znaleziono danych w MuseumPlus dla tego MpID - %mpid';
$lang["museumplus_warning_script_not_completed"]='OSTRZEŻENIE: Skrypt MuseumPlus nie został ukończony od \'%script_last_ran\'.
Możesz bezpiecznie zignorować to ostrzeżenie tylko wtedy, gdy otrzymałeś później powiadomienie o pomyślnym zakończeniu skryptu.';
$lang["museumplus_error_script_failed"]='Skrypt MuseumPlus nie został uruchomiony, ponieważ proces został zablokowany. Oznacza to, że poprzednie uruchomienie nie zostało ukończone
Jeśli musisz usunąć blokadę po nieudanym uruchomieniu, uruchom skrypt w następujący sposób:
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='Opcja konfiguracji $php_path MUSI być ustawiona, aby funkcjonalność cron działała poprawnie!';
$lang["museumplus_error_not_deleted_module_conf"]='Nie można usunąć żądanej konfiguracji modułu.';
$lang["museumplus_error_unknown_type_saved_config"]='"museumplus_modules_saved_config" jest nieznanego typu!';
$lang["museumplus_error_invalid_association"]='Nieprawidłowe powiązanie modułu(ów). Upewnij się, że poprawny moduł i/lub identyfikator rekordu został wprowadzony!';
$lang["museumplus_id_returns_multiple_records"]='Znaleziono wiele rekordów - proszę podać identyfikator techniczny zamiast tego';
$lang["museumplus_error_module_no_field_maps"]='Nie można zsynchronizować danych z MuseumPlus. Powód: moduł \'%name\' nie ma skonfigurowanych mapowanie pól.';
$lang["plugin-museumplus-title"]='MuseumPlus';
$lang["plugin-museumplus-desc"]='Umożliwia wyodrębnienie metadanych zasobów z MuseumPlus za pomocą jego REST API (MpRIA).';
$lang["page-title_museumplus_museumplus_object_details"] = 'MuseumPlus Szczegóły obiektu';
$lang["page-title_museumplus_setup_module"] = 'Konfiguracja modułu MuseumPlus';
$lang["page-title_museumplus_setup"] = 'Konfiguracja wtyczki MuseumPlus';
