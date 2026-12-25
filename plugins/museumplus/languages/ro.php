<?php


$lang["museumplus_configuration"]='Configurare MuseumPlus';
$lang["museumplus_top_menu_title"]='MuseumPlus: asocieri invalide';
$lang["museumplus_api_settings_header"]='Detalii API';
$lang["museumplus_host"]='Gazdă';
$lang["museumplus_host_api"]='Gazdă API (doar pentru apeluri API; de obicei aceeași cu cea de mai sus)';
$lang["museumplus_application"]='Numele aplicației (nu este necesar pentru adresele URL mai noi ale serverului M+)';
$lang["user"]='Utilizator';
$lang["password"]='Parolă';
$lang["museumplus_api_pass"]='Parolă';
$lang["museumplus_RS_settings_header"]='Setări ResourceSpace';
$lang["museumplus_mpid_field"]='Câmpul de metadate folosit pentru a stoca identificatorul MuseumPlus (MpID)';
$lang["museumplus_module_name_field"]='Câmpul de metadate utilizat pentru a stoca numele modulelor pentru care MpID este valabil. Dacă nu este setat, modulul va utiliza configurarea modulului "Obiect" ca alternativă.';
$lang["museumplus_secondary_links_field"]='Câmpul de metadate utilizat pentru a stoca legăturile secundare către alte module. ResourceSpace va genera un URL MuseumPlus pentru fiecare dintre legături. Legăturile vor avea un format de sintaxă special: nume_modul:ID (de exemplu, "Obiect:1234")';
$lang["museumplus_object_details_title"]='Detalii MuseumPlus';
$lang["museumplus_script_header"]='Setări script';
$lang["museumplus_last_run_date"]='Ultima rulare a scriptului';
$lang["museumplus_enable_script"]='Permiteți scriptul MuseumPlus';
$lang["museumplus_interval_run"]='Introduceți în engleză intervalul dintre rulările scriptului (de ex. +1 day, +2 weeks, +1 fortnight). Lăsați câmpul gol pentru a rula scriptul la fiecare executare a cron_copy_hitcount.php.';
$lang["museumplus_log_directory"]='Director pentru stocarea jurnalelor de scripturi. Dacă acest câmp este lăsat gol sau este invalid, atunci nu va avea loc nicio înregistrare a jurnalelor.';
$lang["museumplus_integrity_check_field"]='Verificare integritate câmp';
$lang["museumplus_modules_configuration_header"]='Configurarea modulelor';
$lang["museumplus_module"]='Modul';
$lang["museumplus_add_new_module"]='Adăugați un nou modul MuseumPlus';
$lang["museumplus_mplus_field_name"]='Numele câmpului MuseumPlus';
$lang["museumplus_rs_field"]='Câmp ResourceSpace';
$lang["museumplus_view_in_museumplus"]='Vizualizare în MuseumPlus';
$lang["museumplus_confirm_delete_module_config"]='Sunteți sigur că doriți să ștergeți această configurație de modul? Această acțiune nu poate fi anulată!';
$lang["museumplus_module_setup"]='Configurare modul';
$lang["museumplus_module_name"]='Numele modulului MuseumPlus';
$lang["museumplus_mplus_id_field"]='Numele câmpului ID MuseumPlus';
$lang["museumplus_mplus_id_field_helptxt"]='Lăsați gol pentru a utiliza ID-ul tehnic \'__id\' (implicit)';
$lang["museumplus_rs_uid_field"]='Câmpul UID din ResourceSpace';
$lang["museumplus_applicable_resource_types"]='Tip(uri) de resurse aplicabile';
$lang["museumplus_field_mappings"]='MuseumPlus - Asocierea câmpurilor ResourceSpace';
$lang["museumplus_add_mapping"]='Adăugați mapare';
$lang["museumplus_error_bad_conn_data"]='Datele de conexiune MuseumPlus sunt invalide';
$lang["museumplus_error_unexpected_response"]='Codul de răspuns MuseumPlus neașteptat a fost primit - %code';
$lang["museumplus_error_no_data_found"]='Nu s-au găsit date în MuseumPlus pentru acest MpID - %mpid';
$lang["museumplus_warning_script_not_completed"]='ATENȚIE: Scriptul MuseumPlus nu s-a finalizat încă din \'%script_last_ran\'.
Puteți ignora în siguranță această avertizare doar dacă ați primit ulterior o notificare de finalizare cu succes a scriptului.';
$lang["museumplus_error_script_failed"]='Scriptul MuseumPlus nu a reușit să ruleze din cauza unui blocare a procesului. Acest lucru indică faptul că rularea anterioară nu s-a finalizat
Dacă trebuie să eliminați blocarea după o rulare eșuată, rulați scriptul după cum urmează:
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='Opțiunea de configurare $php_path TREBUIE să fie setată pentru ca funcționalitatea cron să ruleze cu succes!';
$lang["museumplus_error_not_deleted_module_conf"]='Imposibil de șters configurația modulului solicitat.';
$lang["museumplus_error_unknown_type_saved_config"]='"museumplus_modules_saved_config" este de tip necunoscut!';
$lang["museumplus_error_invalid_association"]='Asociere modul(e) invalid(e). Vă rugăm să vă asigurați că ați introdus ID-ul corect de Modul și/sau Înregistrare!';
$lang["museumplus_id_returns_multiple_records"]='Au fost găsite mai multe înregistrări - vă rugăm să introduceți ID-ul tehnic în loc';
$lang["museumplus_error_module_no_field_maps"]='Imposibil de sincronizat datele din MuseumPlus. Motiv: modulul \'%name\' nu are configurate nicio mapare de câmpuri.';
$lang["museumplus_api_user"]='Utilizator';
$lang["plugin-museumplus-title"]='MuseumPlus';
$lang["plugin-museumplus-desc"]='Permite extragerea metadatelor resurselor din MuseumPlus folosind API-ul său REST (MpRIA).';
$lang["page-title_museumplus_museumplus_object_details"] = 'Detalii Obiect MuseumPlus';
$lang["page-title_museumplus_setup_module"] = 'Configurare modul MuseumPlus';
$lang["page-title_museumplus_setup"] = 'Configurare Plugin MuseumPlus';
