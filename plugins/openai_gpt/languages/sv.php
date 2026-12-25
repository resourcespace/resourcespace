<?php


$lang["openai_gpt_temperature"]='Provtagningstemperatur mellan 0 och 1 (högre värden innebär att modellen tar större risker)';
$lang["openai_gpt_max_tokens"]='Maximala tokens';
$lang["openai_gpt_advanced"]='VARNING - Denna sektion är endast för teständamål och bör inte ändras på live-system. Att ändra några av plugin-alternativen här kommer att påverka beteendet hos alla metadatafält som har konfigurerats. Ändra med försiktighet!';
$lang["openai_gpt_system_message"]='Ursprungligt systemmeddelande. Platshållare %%IN_TYPE%% och %%OUT_TYPE%% kommer att ersättas med \'text\' eller \'json\' beroende på käll-/måltypfält.';
$lang["openai_gpt_api_key"]='OpenAI API-nyckel. Få din API-nyckel från <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>';
$lang["plugin-openai_gpt-title"]='OpenAI API GPT-integration';
$lang["plugin-openai_gpt-desc"]='OpenAI genererade metadata. Skickar konfigurerad fältdata till OpenAI API och lagrar den returnerade informationen.';
$lang["openai_gpt_model_override"]='Modellen har låsts i den globala konfigurationen till: [model]';
$lang["openai_gpt_processing_multiple_resources"]='Flera resurser';
$lang["openai_gpt_processing_resource"]='Resurs [resource]';
$lang["openai_gpt_processing_field"]='AI-bearbetning för fältet \'[field]\'';
$lang["openai_gpt_language"] = 'Utmatningsspråk';
$lang["openai_gpt_language_user"] = 'Den aktuella användarens språk';
$lang["openai_gpt_overwrite_data"] = 'Överskriv befintliga data i konfigurerade fält?';
$lang["openai_gpt_title"] = 'OpenAI/Ollama metadata behandling';
$lang["openai_gpt_intro"] = 'Lägger till metadata som genereras genom att skicka befintliga data eller en resursförhandsgranskningsbild till OpenAI API (eller kompatibelt, såsom Ollama) med en anpassningsbar prompt. Se <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>OpenAI-dokumentationen</a> för mer detaljerad information.';
$lang["property-openai_gpt_prompt"] = 'AI Bearbetningsprompt';
$lang["property-openai_gpt_input_field"] = 'AI Bearbetning Inmatning';
$lang["openai_gpt_model"] = 'OpenAI-modell att använda (t.ex. \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Source';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = 'Bearbeta befintliga AI-fält';
$lang["openai_gpt_process_existing_configure"] = 'Konfigurera jobb för att bearbeta befintliga AI-fält';
$lang["openai_gpt_process_existing_field_ref"] = 'AI-fält';
$lang["openai_gpt_process_existing_overwrite"] = 'Överskriv';
$lang["openai_gpt_process_existing_field_ref_help"] = 'Detta är det målområde som ska uppdateras.';
$lang["openai_gpt_process_existing_collection_refs_help"] = 'Att ställa in det här alternativet innebär att endast resurser i de angivna samlingarna kommer att behandlas. Om inga samlingar anges kommer ALLA lämpliga resurser att behandlas. Samlingar kan anges med en kommaseparerad lista samt intervall, t.ex. 100,105,110-115';
$lang["openai_gpt_process_existing_overwrite_help"] = 'Att ställa in det här alternativet innebär att eventuell befintlig data i målområdet kommer att skrivas över. Observera att om överskrivning är aktiverad och inmatningsfältet inte innehåller någon data, kommer målområdet att rensas.';
$lang["openai_gpt_limit_warning"] = 'VARNING - Tokengränsen har överskridits så ytterligare OpenAI API-anrop kommer inte att fungera. GPT-fält kommer inte att bearbetas.';
$lang["openai_gpt_limit_warning_short"] = 'VARNING - Tokengränsen har överskridits så GPT-fälten kommer inte att behandlas.';
$lang["openai_gpt_usage_days"] = 'Tokenanvändning de senaste %%DAYS%% dagarna';
$lang["openai_gpt_token_limit"] = 'Tokengräns';
$lang["openai_gpt_no_token_limit"] = 'Ingen tokenbegränsning konfigurerad';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% per %%DAYS%% dagar';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% tokens';
$lang["openai_gpt_provider"] = 'AI-leverantör';
$lang["openai_gpt_provider_override"] = 'Leverantören har låsts i global konfiguration till: [provider]';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Ollama-modell att använda (t.ex. \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Ollama slutpunkt att använda — t.ex. http://[IP]:11434/v1/chat/completions';

$lang['openai_gpt_image_search'] = 'Använd avancerad OpenAI-bildsökning';
$lang['openai_gpt_image_search_help'] = 'När AI bearbetar förhandsgranskningsbilden söker OpenAI på webben efter matchande bilder. Dessa träffar ger kontext som hjälper till att identifiera specifika platser, landmärken och produkter mer exakt. Ett offlinejobb fyller i detta fält efter uppladdning, så metadata visas inte omedelbart. Bearbetning kräver offlinejobbkö och dess schemalagda arbetare.';

$lang['openai_gpt_model_fallback_blank'] = 'För OpenAI kommer [model] att användas eftersom den konfigurerade modellen är tom.';
$lang['openai_gpt_model_fallback_invalid'] = 'Den konfigurerade OpenAI-modellen måste vara text. För OpenAI kommer [model] att användas tills det är korrigerat.';
$lang['openai_gpt_model_fallback_deprecated'] = 'För OpenAI kommer [model] att användas eftersom den konfigurerade modellen är föråldrad.';
$lang['openai_gpt_model_invalid_override'] = 'Överskrivningen av OpenAI-modellen är ogiltig eller tom och har ignorerats. För OpenAI kommer [model] att användas.';
