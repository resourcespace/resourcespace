<?php


$lang["museumplus_configuration"]='Configurazione di MuseumPlus';
$lang["museumplus_top_menu_title"]='MuseumPlus: associazioni non valide';
$lang["museumplus_api_settings_header"]='Dettagli API';
$lang["museumplus_host"]='Indirizzo host';
$lang["museumplus_host_api"]='Host API (solo per chiamate API; di solito lo stesso di sopra)';
$lang["museumplus_application"]='Nome dell’applicazione (non richiesto per gli URL host di M+ più recenti)';
$lang["user"]='Utente';
$lang["museumplus_api_user"]='Utente';
$lang["password"]='Password';
$lang["museumplus_api_pass"]='Password';
$lang["museumplus_RS_settings_header"]='Impostazioni di ResourceSpace';
$lang["museumplus_mpid_field"]='Campo di metadati utilizzato per memorizzare l\'identificatore MuseumPlus (MpID)';
$lang["museumplus_module_name_field"]='Campo di metadati utilizzato per contenere il nome dei moduli per i quali l\'MpID è valido. Se non impostato, il plugin utilizzerà la configurazione del modulo "Oggetto".';
$lang["museumplus_secondary_links_field"]='Campo di metadati utilizzato per contenere i collegamenti secondari ad altri moduli. ResourceSpace genererà un URL di MuseumPlus per ciascuno dei collegamenti. I collegamenti avranno un formato di sintassi speciale: nome_modulo:ID (ad esempio "Oggetto:1234")';
$lang["museumplus_object_details_title"]='Dettagli di MuseumPlus';
$lang["museumplus_script_header"]='Impostazioni dello script';
$lang["museumplus_last_run_date"]='Ultima esecuzione dello script';
$lang["museumplus_enable_script"]='Abilita lo script di MuseumPlus';
$lang["museumplus_interval_run"]='Indica in inglese l’intervallo tra le esecuzioni dello script (ad es. +1 day, +2 weeks, +1 fortnight). Lascia il campo vuoto per avviare lo script a ogni esecuzione di cron_copy_hitcount.php.';
$lang["museumplus_log_directory"]='Cartella in cui archiviare i log degli script. Se questo campo viene lasciato vuoto o è invalido, non verrà effettuato alcun registro.';
$lang["museumplus_integrity_check_field"]='Controllo di integrità del campo';
$lang["museumplus_modules_configuration_header"]='Configurazione dei moduli';
$lang["museumplus_module"]='Modulo';
$lang["museumplus_add_new_module"]='Aggiungi nuovo modulo MuseumPlus';
$lang["museumplus_mplus_field_name"]='Nome del campo MuseumPlus';
$lang["museumplus_rs_field"]='Campo di ResourceSpace';
$lang["museumplus_view_in_museumplus"]='Visualizza in MuseumPlus';
$lang["museumplus_confirm_delete_module_config"]='Sei sicuro di voler eliminare questa configurazione del modulo? Questa azione non può essere annullata!';
$lang["museumplus_module_setup"]='Configurazione del modulo';
$lang["museumplus_module_name"]='Nome del modulo MuseumPlus';
$lang["museumplus_mplus_id_field"]='Nome del campo ID di MuseumPlus';
$lang["museumplus_mplus_id_field_helptxt"]='Lasciare vuoto per utilizzare l\'ID tecnico \'__id\' (predefinito)';
$lang["museumplus_rs_uid_field"]='Campo UID di ResourceSpace';
$lang["museumplus_applicable_resource_types"]='Tipi di risorse applicabili';
$lang["museumplus_field_mappings"]='MuseumPlus - Mappatura dei campi di ResourceSpace';
$lang["museumplus_add_mapping"]='Aggiungi mappatura';
$lang["museumplus_error_bad_conn_data"]='Dati di connessione di MuseumPlus non validi';
$lang["museumplus_error_unexpected_response"]='Codice di risposta inaspettato ricevuto da MuseumPlus - %code';
$lang["museumplus_error_no_data_found"]='Nessun dato trovato in MuseumPlus per questo MpID - %mpid';
$lang["museumplus_warning_script_not_completed"]='AVVISO: Lo script di MuseumPlus non è stato completato dal \'%script_last_ran\'.
Puoi ignorare questo avviso solo se successivamente hai ricevuto una notifica di completamento dello script con successo.';
$lang["museumplus_error_script_failed"]='Lo script di MuseumPlus non è riuscito ad eseguire perché era presente un blocco di processo. Ciò indica che l\'esecuzione precedente non è stata completata
Se è necessario eliminare il blocco dopo un\'esecuzione fallita, eseguire lo script come segue:
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='L\'opzione di configurazione $php_path DEVE essere impostata affinché la funzionalità cron possa essere eseguita correttamente!';
$lang["museumplus_error_not_deleted_module_conf"]='Impossibile eliminare la configurazione del modulo richiesto.';
$lang["museumplus_error_unknown_type_saved_config"]='Il \'museumplus_modules_saved_config\' è di un tipo sconosciuto!';
$lang["museumplus_error_invalid_association"]='Associazione modulo/i non valida. Assicurati di aver inserito il modulo corretto e/o l\'ID del record!';
$lang["museumplus_id_returns_multiple_records"]='Sono stati trovati record multipli - si prega di inserire l\'ID tecnico invece';
$lang["museumplus_error_module_no_field_maps"]='Impossibile sincronizzare i dati da MuseumPlus. Motivo: il modulo \'%name\' non ha alcuna configurazione di mappatura dei campi.';
$lang["plugin-museumplus-title"]='MuseumPlus';
$lang["plugin-museumplus-desc"]='Consente di estrarre i metadati delle risorse da MuseumPlus utilizzando la sua API REST (MpRIA).';
$lang["page-title_museumplus_museumplus_object_details"] = 'Dettagli dell\'oggetto MuseumPlus';
$lang["page-title_museumplus_setup_module"] = 'Imposta il modulo MuseumPlus';
$lang["page-title_museumplus_setup"] = 'Imposta il plugin MuseumPlus';
