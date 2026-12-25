<?php


$lang["museumplus_configuration"]='Configuració del MuseumPlus';
$lang["museumplus_top_menu_title"]='MuseumPlus: associacions no vàlides';
$lang["museumplus_api_settings_header"]='Detalls de l\'API';
$lang["museumplus_host"]='Servidor';
$lang["museumplus_host_api"]='Servidor de l’API (només per a crides a l’API, normalment el mateix que l’anterior)';
$lang["museumplus_application"]='Nom de l’aplicació (no cal per als URL de servidor més recents de M+)';
$lang["user"]='Usuari';
$lang["museumplus_api_user"]='Usuari';
$lang["password"]='Contrasenya';
$lang["museumplus_api_pass"]='Contrasenya';
$lang["museumplus_RS_settings_header"]='Configuració de ResourceSpace';
$lang["museumplus_mpid_field"]='Camp de metadades utilitzat per emmagatzemar l\'identificador de MuseumPlus (MpID)';
$lang["museumplus_module_name_field"]='Camp de metadades utilitzat per emmagatzemar el nom dels mòduls per als quals el MpID és vàlid. Si no s\'estableix, el connector utilitzarà la configuració del mòdul "Objecte" per defecte.';
$lang["museumplus_secondary_links_field"]='Camp de metadades utilitzat per contenir els enllaços secundaris a altres mòduls. ResourceSpace generarà una URL de MuseumPlus per a cada un dels enllaços. Els enllaços tindran un format de sintaxi especial: nom_del_mòdul:ID (per exemple, "Objecte:1234")';
$lang["museumplus_object_details_title"]='Detalls de MuseumPlus';
$lang["museumplus_script_header"]='Configuració de l\'script';
$lang["museumplus_last_run_date"]='Última execució del script';
$lang["museumplus_enable_script"]='Habilitar l\'script de MuseumPlus';
$lang["museumplus_interval_run"]='Escriviu en anglès l’interval d’execució de l’script (p. ex. +1 day, +2 weeks, +1 fortnight). Deixeu el camp en blanc per executar-lo cada vegada que s’executi cron_copy_hitcount.php.';
$lang["museumplus_log_directory"]='Directori per emmagatzemar els registres dels scripts. Si això es deixa en blanc o és invàlid, no es produirà cap registre.';
$lang["museumplus_integrity_check_field"]='Comprovació d\'integritat del camp';
$lang["museumplus_modules_configuration_header"]='Configuració de mòduls';
$lang["museumplus_module"]='Mòdul';
$lang["museumplus_add_new_module"]='Afegir un nou mòdul de MuseumPlus';
$lang["museumplus_mplus_field_name"]='Nom del camp de MuseumPlus';
$lang["museumplus_rs_field"]='Camp de ResourceSpace';
$lang["museumplus_view_in_museumplus"]='Veure a MuseumPlus';
$lang["museumplus_confirm_delete_module_config"]='Esteu segur que voleu eliminar la configuració d\'aquest mòdul? Aquesta acció no es pot desfer!';
$lang["museumplus_module_setup"]='Configuració del mòdul';
$lang["museumplus_module_name"]='Nom del mòdul MuseumPlus';
$lang["museumplus_mplus_id_field"]='Nom del camp d\'identificació de MuseumPlus';
$lang["museumplus_mplus_id_field_helptxt"]='Deixeu-ho buit per utilitzar la ID tècnica \'__id\' (per defecte)';
$lang["museumplus_rs_uid_field"]='Camp UID de ResourceSpace';
$lang["museumplus_applicable_resource_types"]='Tipus(es) de recurs aplicable(s)';
$lang["museumplus_add_mapping"]='Afegir mapeig';
$lang["museumplus_error_bad_conn_data"]='Dades de connexió del MuseumPlus no vàlides';
$lang["museumplus_error_unexpected_response"]='Resposta inesperada del codi de MuseumPlus rebut - %code';
$lang["museumplus_error_no_data_found"]='No s\'han trobat dades a MuseumPlus per a aquest MpID - %mpid';
$lang["museumplus_warning_script_not_completed"]='ATENCIÓ: El script del MuseumPlus no s\'ha completat des de \'%script_last_ran\'.
Només podeu ignorar aquesta advertència si posteriorment heu rebut una notificació d\'èxit en la finalització del script.';
$lang["museumplus_error_script_failed"]='El script de MuseumPlus no s\'ha pogut executar perquè hi havia un bloqueig de procés. Això indica que l\'execució anterior no s\'ha completat
Si necessiteu desbloquejar després d\'una execució fallida, executeu el script de la següent manera:
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='L\'opció de configuració $php_path HA de ser establerta perquè la funcionalitat de cron pugui funcionar correctament!';
$lang["museumplus_error_not_deleted_module_conf"]='No es pot eliminar la configuració del mòdul sol·licitat.';
$lang["museumplus_error_unknown_type_saved_config"]='"El \'museumplus_modules_saved_config\' és d\'un tipus desconegut!"';
$lang["museumplus_error_invalid_association"]='Associació de mòduls no vàlida. Assegureu-vos que s\'han introduït el mòdul i/o l\'ID de registre correctes';
$lang["museumplus_id_returns_multiple_records"]='S\'han trobat diversos registres - si us plau, introdueixi l\'ID tècnic en lloc d\'això';
$lang["museumplus_error_module_no_field_maps"]='No es possible sincronitzar les dades de MuseumPlus. Raó: el mòdul \'%name\' no té cap configuració de mapeig de camps.';
$lang["museumplus_field_mappings"]='MuseumPlus - Assignacions de camps de ResourceSpace';
$lang["plugin-museumplus-title"]='MuseumPlus';
$lang["plugin-museumplus-desc"]='[Avançat] Permet extreure les metadades dels recursos de MuseumPlus utilitzant la seva API REST (MpRIA).';
$lang["page-title_museumplus_museumplus_object_details"] = 'Detalls de l\'objecte MuseumPlus';
$lang["page-title_museumplus_setup_module"] = 'Configuració del mòdul MuseumPlus';
$lang["page-title_museumplus_setup"] = 'Configura el complement MuseumPlus';
