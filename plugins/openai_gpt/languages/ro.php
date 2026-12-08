<?php


$lang["openai_gpt_temperature"]='Temperatura de eșantionare între 0 și 1 (valori mai mari înseamnă că modelul va lua mai multe riscuri)';
$lang["openai_gpt_max_tokens"]='Număr maxim de etichete (Maxim de etichete permise)';
$lang["openai_gpt_advanced"]='ATENȚIE - Această secțiune este destinată doar pentru teste și nu ar trebui să fie modificată în sistemele live. Schimbarea oricăror opțiuni ale plugin-ului aici va afecta comportamentul tuturor câmpurilor de metadate care au fost configurate. Modificați cu prudență!';
$lang["openai_gpt_system_message"]='Textul inițial al mesajului sistemului. Locurile rezervate %%IN_TYPE%% și %%OUT_TYPE%% vor fi înlocuite cu \'text\' sau \'json\' în funcție de tipurile de câmp sursă/țintă';
$lang["openai_gpt_api_key"]='Cheie API OpenAI. Obțineți cheia API de la <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>';
$lang["plugin-openai_gpt-title"]='Integrare API GPT OpenAI';
$lang["plugin-openai_gpt-desc"]='Metadate generate de OpenAI. Transmite datele câmpului configurat către API-ul OpenAI și stochează informațiile returnate.';
$lang["openai_gpt_model_override"]='Modelul a fost blocat în configurația globală la: [model]';
$lang["openai_gpt_processing_multiple_resources"]='Resurse multiple';
$lang["openai_gpt_processing_resource"]='Resursă [resource]';
$lang["openai_gpt_processing_field"]='Procesare AI pentru câmpul \'[field]\'';
$lang["openai_gpt_language"] = 'Limba de ieșire';
$lang["openai_gpt_language_user"] = 'Limba utilizatorului curent';
$lang["openai_gpt_overwrite_data"] = 'Suprascrieți datele existente în câmpurile configurate?';
$lang["openai_gpt_title"] = 'Procesarea metadatelor OpenAI/Ollama';
$lang["openai_gpt_intro"] = 'Adaugă metadate generate prin transmiterea datelor existente sau a unei imagini de previzualizare a resursei către API-ul OpenAI (sau compatibil, cum ar fi Ollama) cu un prompt personalizabil. Consultă <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>documentația OpenAI</a> pentru informații mai detaliate.';
$lang["property-openai_gpt_prompt"] = 'Solicitare procesare AI';
$lang["property-openai_gpt_input_field"] = 'Procesare AI Input';
$lang["openai_gpt_model"] = 'Model OpenAI de utilizat (de ex. \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Source';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = 'Procesează câmpurile AI existente';
$lang["openai_gpt_process_existing_configure"] = 'Configurează sarcina pentru a procesa câmpurile AI existente';
$lang["openai_gpt_process_existing_field_ref"] = 'Câmp AI';
$lang["openai_gpt_process_existing_overwrite"] = 'Suprascrie';
$lang["openai_gpt_process_existing_field_ref_help"] = 'Acesta este câmpul țintă care trebuie actualizat.';
$lang["openai_gpt_process_existing_collection_refs_help"] = 'Activarea acestei opțiuni va însemna că doar resursele din colecțiile listate vor fi procesate. Dacă nu sunt specificate colecții, atunci TOATE resursele potrivite vor fi procesate. Colecțiile pot fi specificate folosind o listă separată prin virgulă, precum și intervale, de exemplu 100,105,110-115';
$lang["openai_gpt_process_existing_overwrite_help"] = 'Activarea acestei opțiuni va însemna că orice date existente în câmpul țintă vor fi suprascrise. Vă rugăm să rețineți că, dacă suprascrierea este activată și câmpul de introducere nu conține date, atunci câmpul țintă va fi golit.';
$lang["openai_gpt_limit_warning"] = 'AVERTISMENT - Limita de token a fost depășită, așa că apelurile suplimentare la API-ul OpenAI nu vor funcționa. Câmpurile GPT nu vor fi procesate.';
$lang["openai_gpt_limit_warning_short"] = 'AVERTISMENT - Limita de token a fost depășită, așa că câmpurile GPT nu vor fi procesate.';
$lang["openai_gpt_usage_days"] = 'Utilizarea token-ului în ultimele %%DAYS%% zile';
$lang["openai_gpt_token_limit"] = 'Limit de token';
$lang["openai_gpt_no_token_limit"] = 'Nu este configurat un limită de tokenuri';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% pe %%DAYS%% zile';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% tokeni';
$lang["openai_gpt_provider"] = 'Furnizor AI';
$lang["openai_gpt_provider_override"] = 'Furnizorul a fost blocat în configurația globală la: [provider]';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Model Ollama de utilizat (de exemplu, \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Vă rugăm să traduceți: Endpointul Ollama de utilizat (de exemplu http://[IP]:11434/v1/chat/completions';

$lang['openai_gpt_image_search'] = 'Folosește căutarea avansată de imagini OpenAI';
$lang['openai_gpt_image_search_help'] = 'Când intrarea pentru procesarea AI este imaginea de previzualizare, OpenAI caută pe web imagini potrivite. Aceste potriviri oferă context care ajută la identificarea mai precisă a locurilor, reperelor și produselor specifice. Un proces offline completează acest câmp după încărcare, astfel metadatele nu vor apărea imediat. Procesarea necesită coada de sarcini offline și lucrătorul programat al acesteia.';

$lang['openai_gpt_model_fallback_blank'] = 'Pentru OpenAI, [model] va fi utilizat deoarece modelul configurat este gol.';
$lang['openai_gpt_model_fallback_invalid'] = 'Modelul OpenAI configurat trebuie să fie text. Pentru OpenAI, [model] va fi utilizat până la corectare.';
$lang['openai_gpt_model_fallback_deprecated'] = 'Pentru OpenAI, [model] va fi utilizat deoarece modelul configurat este învechit.';
$lang['openai_gpt_model_invalid_override'] = 'Suprascrierea modelului OpenAI este invalidă sau goală și a fost ignorată. Pentru OpenAI, [model] va fi utilizat.';
