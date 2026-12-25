<?php

$lang["emu_configuration"] = 'Configuration EMu';
$lang["emu_api_settings"] = 'Paramètres du serveur API';
$lang["emu_api_server"] = 'Adresse du serveur (par exemple http://[server.address])';
$lang["emu_api_server_port"] = 'Port du serveur';
$lang["emu_resource_types"] = 'Sélectionnez les types de ressources liés à EMu';
$lang["emu_email_notify"] = 'Adresse e-mail à laquelle le script enverra les notifications. Laissez vide pour utiliser l\'adresse de notification système par défaut';
$lang["emu_script_failure_notify_days"] = 'Nombre de jours après lesquels afficher une alerte et envoyer un e-mail si le script n\'a pas été complété';
$lang["emu_script_header"] = 'Activer le script qui mettra automatiquement à jour les données EMu chaque fois que ResourceSpace exécute sa tâche planifiée (cron_copy_hitcount.php)';
$lang["emu_last_run_date"] = 'Dernière exécution du script';
$lang["emu_script_mode"] = 'Mode script';
$lang["emu_script_mode_option_1"] = 'Importer les métadonnées depuis EMu';
$lang["emu_script_mode_option_2"] = 'Extraire tous les enregistrements EMu et maintenir la synchronisation entre RS et EMu';
$lang["emu_enable_script"] = 'Activer le script EMu';
$lang["emu_test_mode"] = 'Mode de test - Si défini sur vrai, le script s\'exécutera mais ne mettra pas à jour les ressources';
$lang["emu_interval_run"] = 'Indiquez en anglais l’intervalle entre les exécutions du script (par exemple +1 day, +2 weeks, +1 fortnight). Laissez le champ vide pour lancer le script à chaque exécution de cron_copy_hitcount.php.';
$lang["emu_log_directory"] = 'Répertoire pour stocker les journaux de script. Si cela est laissé vide ou est invalide, aucun enregistrement ne sera effectué.';
$lang["emu_created_by_script_field"] = 'Champ de métadonnées utilisé pour stocker si une ressource a été créée par un script EMu';
$lang["emu_settings_header"] = 'Paramètres EMu';
$lang["emu_irn_field"] = 'Champ de métadonnées utilisé pour stocker l\'identifiant EMu (IRN)';
$lang["emu_search_criteria"] = 'Critères de recherche pour synchroniser EMu avec ResourceSpace';
$lang["emu_rs_mappings_header"] = 'Règles de mappage EMu - ResourceSpace';
$lang["emu_module"] = 'Module EMu';
$lang["emu_column_name"] = 'Colonne du module EMu';
$lang["emu_rs_field"] = 'Champ ResourceSpace';
$lang["emu_add_mapping"] = 'Ajouter une correspondance';
$lang["emu_confirm_upload_nodata"] = 'Veuillez cocher la case pour confirmer que vous souhaitez poursuivre le dépôt';
$lang["emu_test_script_title"] = 'Tester/Exécuter le script';
$lang["emu_run_script"] = 'Processus';
$lang["emu_no_resource"] = 'Identifiant de ressource non spécifié !';
$lang["emu_upload_nodata"] = 'Aucune donnée EMu trouvée pour cet IRN :';
$lang["emu_nodata_returned"] = 'Aucune donnée EMu trouvée pour l\'IRN spécifié.';
$lang["emu_createdfromemu"] = 'Créé à partir du plugin EMU';
$lang["emu_upload_emu_field_label"] = 'EMu IRN';
$lang["plugin-emu-desc"] = '[Avancé] Permet d\'extraire les métadonnées des ressources depuis la base de données EMu.';

$lang["page-title_emu_emu_object_details"] = 'Détails de l\'objet EMu';
$lang["page-title_emu_setup"] = 'Configurer le plugin';

$lang['emu_script_problem'] = 'AVERTISSEMENT - le script EMu ne s\'est pas exécuté avec succès depuis plus de %days% jours. Dernière exécution : ';
$lang['plugin-emu-title'] = 'EMu';
