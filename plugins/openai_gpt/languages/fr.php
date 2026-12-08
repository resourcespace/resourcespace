<?php


$lang["openai_gpt_temperature"]='Échantillonnage de température entre 0 et 1 (des valeurs plus élevées signifient que le modèle prendra plus de risques)';
$lang["openai_gpt_max_tokens"]='Nombre maximal de jetons';
$lang["openai_gpt_advanced"]='ATTENTION - Cette section est destinée uniquement à des fins de test et ne doit pas être modifiée sur des systèmes en direct. Tout changement apporté aux options du plugin ici affectera le comportement de tous les champs de métadonnées qui ont été configurés. Modifiez avec prudence !';
$lang["openai_gpt_system_message"]='Texte initial du message système. Les espaces réservés %%IN_TYPE%% et %%OUT_TYPE%% seront remplacés par \'texte\' ou \'json\' en fonction des types de champs source/cible';
$lang["openai_gpt_api_key"]='Clé API OpenAI. Obtenez votre clé API depuis <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>';
$lang["plugin-openai_gpt-title"]='Intégration de l\'API GPT d\'OpenAI';
$lang["plugin-openai_gpt-desc"]='Métadonnées générées par OpenAI. Transmet les données de champ configurées à l\'API OpenAI et stocke les informations retournées.';
$lang["openai_gpt_model_override"]='Le modèle a été verrouillé dans la configuration globale sur : [model]';
$lang["openai_gpt_processing_multiple_resources"]='Ressources multiples';
$lang["openai_gpt_processing_resource"]='Ressource [resource]';
$lang["openai_gpt_processing_field"]='Traitement IA pour le champ \'[field]\'';
$lang["openai_gpt_language"] = 'Langue de sortie';
$lang["openai_gpt_language_user"] = 'La langue de l\'utilisateur actuel';
$lang["openai_gpt_overwrite_data"] = 'Écraser les données existantes dans les champs configurés ?';
$lang["openai_gpt_title"] = 'Traitement des métadonnées OpenAI/Ollama';
$lang["openai_gpt_intro"] = 'Ajoute des métadonnées générées en passant des données existantes ou une image de prévisualisation de ressource à l\'API OpenAI (ou compatible, comme Ollama) avec un prompt personnalisable. Consultez la <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>documentation OpenAI</a> pour plus d\'informations détaillées.';
$lang["property-openai_gpt_prompt"] = 'Invite de traitement IA';
$lang["property-openai_gpt_input_field"] = 'Traitement de l\'entrée AI';
$lang["openai_gpt_model"] = 'Modèle OpenAI à utiliser (par exemple \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Source';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = 'Traiter les champs IA existants';
$lang["openai_gpt_process_existing_configure"] = 'Configurer le travail pour traiter les champs AI existants';
$lang["openai_gpt_process_existing_field_ref"] = 'Champ IA';
$lang["openai_gpt_process_existing_overwrite"] = 'Écraser';
$lang["openai_gpt_process_existing_field_ref_help"] = 'Ceci est le champ cible à mettre à jour.';
$lang["openai_gpt_process_existing_collection_refs_help"] = 'Le fait de définir cette option signifie que seules les ressources dans les collections listées seront traitées. Si aucune collection n\'est spécifiée, alors TOUTES les ressources appropriées seront traitées. Les collections peuvent être spécifiées à l\'aide d\'une liste séparée par des virgules ainsi que des plages, par exemple 100,105,110-115.';
$lang["openai_gpt_process_existing_overwrite_help"] = 'Le fait de définir cette option signifie que toutes les données existantes dans le champ cible seront écrasées. Veuillez noter que si l\'écrasement est activé et que le champ de saisie ne contient aucune donnée, alors le champ cible sera vidé.';
$lang["openai_gpt_limit_warning"] = 'AVERTISSEMENT - La limite de jetons a été dépassée, donc d\'autres appels à l\'API OpenAI ne fonctionneront pas. Les champs GPT ne seront pas traités.';
$lang["openai_gpt_limit_warning_short"] = 'AVERTISSEMENT - La limite de jetons a été dépassée, donc les champs GPT ne seront pas traités.';
$lang["openai_gpt_usage_days"] = 'Utilisation des jetons au cours des %%DAYS%% derniers jours';
$lang["openai_gpt_token_limit"] = 'Limite de jetons';
$lang["openai_gpt_no_token_limit"] = 'Aucune limite de jeton configurée';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% par %%DAYS%% jours';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% jetons';
$lang["openai_gpt_provider"] = 'Fournisseur d\'IA';
$lang["openai_gpt_provider_override"] = 'Le fournisseur a été verrouillé dans la configuration globale sur : [provider]';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Modèle Ollama à utiliser (par exemple \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Veuillez traduire : Point de terminaison Ollama à utiliser (par exemple http://[IP]:11434/v1/chat/completions';

$lang['openai_gpt_image_search'] = 'Utiliser la recherche d’images avancée OpenAI';
$lang['openai_gpt_image_search_help'] = 'Lorsque l’entrée de traitement IA est l’image d’aperçu, OpenAI recherche sur le web des images correspondantes. Ces correspondances fournissent un contexte qui aide à identifier plus précisément des lieux, des monuments et des produits spécifiques. Un travail hors ligne remplit ce champ après le téléchargement, donc les métadonnées n’apparaîtront pas immédiatement. Le traitement nécessite la file d’attente des travaux hors ligne et son travailleur planifié.';

$lang['openai_gpt_model_fallback_blank'] = 'Pour OpenAI, [model] sera utilisé car le modèle configuré est vide.';
$lang['openai_gpt_model_fallback_invalid'] = 'Le modèle OpenAI configuré doit être un texte. Pour OpenAI, [model] sera utilisé jusqu\'à correction.';
$lang['openai_gpt_model_fallback_deprecated'] = 'Pour OpenAI, [model] sera utilisé car le modèle configuré est obsolète.';
$lang['openai_gpt_model_invalid_override'] = 'La substitution du modèle OpenAI est invalide ou vide et a été ignorée. Pour OpenAI, [model] sera utilisé.';
