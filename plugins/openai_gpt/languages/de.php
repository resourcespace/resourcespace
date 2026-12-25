<?php


$lang["openai_gpt_temperature"]='Temperatur der Stichprobenahme zwischen 0 und 1 (höhere Werte bedeuten, dass das Modell mehr Risiken eingeht)';
$lang["openai_gpt_max_tokens"]='Maximale Anzahl von Tokens';
$lang["openai_gpt_advanced"]='WARNUNG - Dieser Abschnitt dient nur zu Testzwecken und sollte auf Live-Systemen nicht geändert werden. Eine Änderung der Plugin-Optionen hier wird das Verhalten aller konfigurierten Metadatenfelder beeinflussen. Ändern Sie mit Vorsicht!';
$lang["openai_gpt_system_message"]='Anfängliche Systemnachrichtentext. Platzhalter %%IN_TYPE%% und %%OUT_TYPE%% werden durch \'text\' oder \'json\' ersetzt, je nach Quell-/Zielfeldtypen';
$lang["openai_gpt_api_key"]='OpenAI API-Schlüssel. Holen Sie sich Ihren API-Schlüssel von <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>';
$lang["plugin-openai_gpt-title"]='OpenAI API GPT-Integration';
$lang["plugin-openai_gpt-desc"]='OpenAI generierte Metadaten. Überträgt konfigurierte Felddaten an die OpenAI API und speichert die zurückgegebenen Informationen.';
$lang["openai_gpt_model_override"]='Das Modell wurde in der globalen Konfiguration gesperrt auf: [model]';
$lang["openai_gpt_processing_multiple_resources"]='Mehrere Ressourcen';
$lang["openai_gpt_processing_resource"]='Ressource [resource]';
$lang["openai_gpt_processing_field"]='KI-Verarbeitung für Feld \'[field]\'';
$lang["openai_gpt_language"] = 'Ausgabesprache';
$lang["openai_gpt_language_user"] = 'Die Sprache des aktuellen Benutzers';
$lang["openai_gpt_overwrite_data"] = 'Vorhandene Daten in konfigurierten Feldern überschreiben?';
$lang["openai_gpt_title"] = 'OpenAI/Ollama Metadatenverarbeitung';
$lang["openai_gpt_intro"] = 'Fügt Metadaten hinzu, die durch das Übergeben vorhandener Daten oder eines Vorschauimages einer Ressource an die OpenAI API (oder kompatible, wie Ollama) mit einem anpassbaren Prompt generiert werden. Weitere Informationen finden Sie in der <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>OpenAI-Dokumentation</a>.';
$lang["property-openai_gpt_prompt"] = 'AI-Verarbeitungsaufforderung';
$lang["property-openai_gpt_input_field"] = 'KI-Verarbeitung Eingabe';
$lang["openai_gpt_model"] = 'OpenAI-Modell zur Verwendung (z.B. \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Quelle';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = 'Verarbeiten Sie vorhandene KI-Felder';
$lang["openai_gpt_process_existing_configure"] = 'Konfigurieren Sie den Job zur Verarbeitung vorhandener KI-Felder';
$lang["openai_gpt_process_existing_field_ref"] = 'KI-Feld';
$lang["openai_gpt_process_existing_overwrite"] = 'Überschreiben';
$lang["openai_gpt_process_existing_field_ref_help"] = 'Dies ist das Ziel-Feld, das aktualisiert werden soll.';
$lang["openai_gpt_process_existing_collection_refs_help"] = 'Das Festlegen dieser Option bedeutet, dass nur Ressourcen in den aufgeführten Kollektionen verarbeitet werden. Wenn keine Kollektionen angegeben sind, werden ALLE geeigneten Ressourcen verarbeitet. Kollektionen können mit einer durch Kommas getrennten Liste sowie mit Bereichen angegeben werden, z.B. 100,105,110-115';
$lang["openai_gpt_process_existing_overwrite_help"] = 'Das Aktivieren dieser Option bedeutet, dass vorhandene Daten im Ziel-Feld überschrieben werden. Bitte beachten Sie, dass, wenn das Überschreiben aktiviert ist und das Eingabefeld keine Daten enthält, das Ziel-Feld geleert wird.';
$lang["openai_gpt_limit_warning"] = 'WARNUNG - Das Token-Limit wurde überschritten, daher funktionieren weitere OpenAI API-Aufrufe nicht. GPT-Felder werden nicht verarbeitet.';
$lang["openai_gpt_limit_warning_short"] = 'WARNUNG - Das Token-Limit wurde überschritten, daher werden die GPT-Felder nicht verarbeitet.';
$lang["openai_gpt_usage_days"] = 'Tokennutzung in den letzten %%DAYS%% Tagen';
$lang["openai_gpt_token_limit"] = 'Token-Limit';
$lang["openai_gpt_no_token_limit"] = 'Kein Token-Limit konfiguriert';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% pro %%DAYS%% Tagen';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% Token';
$lang["openai_gpt_provider"] = 'KI-Anbieter';
$lang["openai_gpt_provider_override"] = 'Der Anbieter wurde in der globalen Konfiguration auf: [provider] gesperrt';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Ollama-Modell zur Verwendung (z.B. \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Ollama-Endpunkt zur Verwendung — z.B. http://[IP]:11434/v1/chat/completions';

$lang['openai_gpt_image_search'] = 'Verwenden Sie die erweiterte OpenAI-Bildsuche';
$lang['openai_gpt_image_search_help'] = 'Wenn die KI-Verarbeitungseingabe das Vorschaubild ist, durchsucht OpenAI das Web nach passenden Bildern. Diese Übereinstimmungen liefern Kontext, der hilft, bestimmte Orte, Sehenswürdigkeiten und Produkte genauer zu identifizieren. Ein Offline-Job füllt dieses Feld nach dem Hochladen aus, sodass die Metadaten nicht sofort angezeigt werden. Die Verarbeitung erfordert die Offline-Job-Warteschlange und deren geplanten Arbeiter.';

$lang['openai_gpt_model_fallback_blank'] = 'Für OpenAI wird [model] verwendet, da das konfigurierte Modell leer ist.';
$lang['openai_gpt_model_fallback_invalid'] = 'Das konfigurierte OpenAI-Modell muss ein Textmodell sein. Für OpenAI wird [model] verwendet, bis es korrigiert wird.';
$lang['openai_gpt_model_fallback_deprecated'] = 'Für OpenAI wird [model] verwendet, da das konfigurierte Modell veraltet ist.';
$lang['openai_gpt_model_invalid_override'] = 'Die OpenAI-Modellüberschreibung ist ungültig oder leer und wurde ignoriert. Für OpenAI wird [model] verwendet.';
