<?php


$lang["image_banks_configuration"]='Banques d\'images';
$lang["image_banks_search_image_banks_label"]='Rechercher des banques d\'images externes';
$lang["image_banks_pixabay_api_key"]='Clé API';
$lang["image_banks_image_bank"]='Banque d\'images';
$lang["image_banks_create_new_resource"]='Créer une nouvelle ressource';
$lang["image_banks_provider_unmet_dependencies"]='Fournisseur \'%PROVIDER\' a des dépendances non satisfaites !';
$lang["image_banks_provider_id_required"]='Identifiant du fournisseur requis pour effectuer la recherche';
$lang["image_banks_provider_not_found"]='Le fournisseur n\'a pas pu être identifié en utilisant l\'identifiant';
$lang["image_banks_bad_request_title"]='Mauvaise requête';
$lang["image_banks_bad_request_detail"]='La demande n\'a pas pu être traitée par \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Impossible de créer une nouvelle ressource !';
$lang["image_banks_unable_to_upload_file"]='Impossible de télécharger le fichier depuis la banque d\'images externe pour la ressource #%RESOURCE';
$lang["image_banks_try_again_later"]='Veuillez réessayer plus tard !';
$lang["image_banks_warning"]='AVERTISSEMENT:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Fournisseur \'%PROVIDER\' n\'autorisera que %RATE-LIMIT-REMAINING recherches supplémentaires. Cette limite sera réinitialisée dans %TIME';
$lang["image_banks_try_something_else"]='Essayez autre chose.';
$lang["image_banks_error_detail_curl"]='Le paquet php-curl n\'est pas installé';
$lang["image_banks_local_download_attempt"]='L\'utilisateur a essayé de télécharger \'%FILE\' en utilisant le plugin ImageBank en pointant vers un système qui ne fait pas partie des fournisseurs autorisés';
$lang["image_banks_bad_file_create_attempt"]='L\'utilisateur a essayé de créer une ressource avec le fichier \'%FILE\' en utilisant le plugin ImageBank en pointant vers un système qui ne fait pas partie des fournisseurs autorisés';
$lang["image_banks_shutterstock_token"]='Jeton Shutterstock (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>générer</a>)';
$lang["image_banks_shutterstock_result_limit"]='Limite de résultats (max. 1000 pour les comptes gratuits)';
$lang["image_banks_shutterstock_id"]='Identifiant de l\'image Shutterstock';
$lang["image_banks_createdfromimagebanks"]='Créé à partir du plugin Banques d\'images';
$lang["image_banks_image_bank_source"]='Source de la Banque d\'Images';
$lang["image_banks_label_resourcespace_instances_cfg"]='Accès aux instances (format : nom i18n|baseURL|nom d\'utilisateur|clé|config)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace taille %SIZE_CODE';
$lang["image_banks_label_select_providers"]='Sélectionner les fournisseurs actifs';
$lang["image_banks_view_on_provider_system"]='Voir sur le système %PROVIDER';
$lang["image_banks_system_unmet_dependencies"]='Le plugin ImageBanks a des dépendances système non satisfaites!';
$lang["image_banks_error_generic_parse"]='Impossible d\'analyser la configuration des fournisseurs (pour multi-instance)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Format de configuration invalide pour l\'instance \'%PROVIDER\' (fournisseur)';
$lang["image_banks_error_bad_url_scheme"]='Schéma d\'URL invalide trouvé pour l\'instance \'%PROVIDER\' (fournisseur)';
$lang["image_banks_error_unexpected_response"]='Désolé, réponse inattendue reçue du fournisseur. Veuillez contacter votre administrateur système pour une enquête plus approfondie (voir le journal de débogage).';
$lang["plugin-image_banks-title"]='Banques d\'images';
$lang["plugin-image_banks-desc"]='Permet aux utilisateurs de sélectionner une banque d\'images externe pour effectuer des recherches. Les utilisateurs peuvent ensuite télécharger ou créer de nouvelles ressources en fonction des résultats obtenus.';
$lang["page-title_image_banks_download"] = 'Télécharger la ressource';
$lang["page-title_image_banks_search"] = 'Recherche';
$lang["page-title_image_banks_setup"] = 'Configurer le plugin de banques d\'images';
$lang["page-title_image_banks_shutterstock_license"] = 'Voir l\'image Shutterstock';
$lang["page-title_image_banks_view"] = 'Voir la ressource';

$lang['image_banks_attribution'] = 'Photo par %AUTHOR sur %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash nécessite une clé d\'accès côté serveur valide.';
$lang['image_banks_unsplash_unavailable'] = 'La recherche Unsplash est actuellement indisponible.';
$lang['image_banks_unsplash_key'] = 'Clé d\'accès à l\'application Unsplash';
$lang['image_banks_unsplash_setup'] = 'Entrez la clé d\'accès, puis sélectionnez Unsplash ci-dessus. Laissez le champ vide pour conserver la clé enregistrée. Ouvrez un résultat sur Unsplash pour le télécharger.';
$lang['image_banks_openverse_unavailable'] = 'La recherche Openverse est actuellement indisponible.';
$lang['image_banks_openverse_source'] = 'Source Openverse';
$lang['image_banks_openverse_all_sources'] = 'Toutes les sources';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (prise en charge de l\'importation)';
$lang['image_banks_import_resource'] = 'Importer';
$lang['image_banks_openverse_setup'] = 'Sélectionnez Openverse ci-dessus pour rechercher des images sous licence ouverte. Les photos prises en charge de Wikimedia Commons peuvent être importées. Les autres résultats s\'ouvrent sur Openverse.';
$lang['image_banks_license_record_failed'] = 'La ressource a été créée, mais sa licence n\'a pas pu être enregistrée.';

$lang['image_banks_openverse_licence'] = 'Licence Openverse';
$lang['image_banks_openverse_commercial'] = 'Usage commercial autorisé';

$lang['image_banks_openverse_all_licences'] = 'Toutes les licences';
$lang['image_banks_importing_resource'] = 'Importation de la ressource';
$lang['image_banks_import_all'] = 'Importer tout sur cette page';
$lang['image_banks_importing_page'] = 'Importation de l’image %CURRENT% sur %TOTAL%';
$lang['image_banks_import_summary'] = 'Importés : %IMPORTED%. Échecs : %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock requiert un jeton d\'accès valide.';
