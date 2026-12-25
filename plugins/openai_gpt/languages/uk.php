<?php


$lang["openai_gpt_api_key"]='Ключ API OpenAI. Отримайте свій ключ API з <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>';
$lang["openai_gpt_temperature"]='Вибірка температури між 0 і 1 (вищі значення означають, що модель буде приймати більше ризиків)';
$lang["openai_gpt_max_tokens"]='Максимальна кількість токенів';
$lang["openai_gpt_advanced"]='УВАГА - Цей розділ призначений лише для тестування і не повинен змінюватися на робочих системах. Зміна будь-яких параметрів плагіна тут вплине на поведінку всіх полів метаданих, які були налаштовані. Змінюйте з обережністю!';
$lang["openai_gpt_system_message"]='Початковий текст системного повідомлення. Заповнювачі %%IN_TYPE%% та %%OUT_TYPE%% будуть замінені на \'text\' або \'json\' залежно від типів полів джерела/цілі';
$lang["openai_gpt_model_override"]='Модель була заблокована в глобальній конфігурації на: [model]';
$lang["openai_gpt_processing_multiple_resources"]='Кілька ресурсів';
$lang["openai_gpt_processing_resource"]='Ресурс [resource]';
$lang["openai_gpt_processing_field"]='Генерація метаданих за допомогою ШІ для поля \'[field]\'';
$lang["openai_gpt_language"] = 'Мова виводу';
$lang["openai_gpt_language_user"] = 'Мова поточного користувача';
$lang["openai_gpt_overwrite_data"] = 'Перезаписати існуючі дані в налаштованих полях?';
$lang["openai_gpt_title"] = 'Обробка метаданих OpenAI/Ollama';
$lang["openai_gpt_intro"] = 'Додає метадані, згенеровані шляхом передачі існуючих даних або зображення попереднього перегляду ресурсу до OpenAI API (або сумісного, такого як Ollama) з налаштовуваним запитом. Зверніться до <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>документації OpenAI</a> для отримання більш детальної інформації.';
$lang["property-openai_gpt_prompt"] = 'Запит на обробку ШІ';
$lang["property-openai_gpt_input_field"] = 'Обробка вхідних даних ШІ';
$lang["openai_gpt_model"] = 'OpenAI модель для використання (наприклад, \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Source';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = 'Обробити існуючі поля ШІ';
$lang["openai_gpt_process_existing_configure"] = 'Налаштувати завдання для обробки існуючих полів ШІ';
$lang["openai_gpt_process_existing_field_ref"] = 'Поле ШІ';
$lang["openai_gpt_process_existing_overwrite"] = 'Перезаписати';
$lang["openai_gpt_process_existing_field_ref_help"] = 'Це поле, яке потрібно оновити.';
$lang["openai_gpt_process_existing_collection_refs_help"] = 'Встановлення цієї опції означатиме, що будуть оброблені лише ресурси в зазначених колекціях. Якщо колекції не вказані, тоді будуть оброблені ВСІ відповідні ресурси. Колекції можна вказати, використовуючи список, розділений комами, а також діапазони, наприклад 100,105,110-115';
$lang["openai_gpt_process_existing_overwrite_help"] = 'Встановлення цієї опції означатиме, що будь-які існуючі дані в цільовому полі будуть перезаписані. Зверніть увагу, що якщо перезапис увімкнено, а поле введення не містить даних, то цільове поле буде очищено.';
$lang["openai_gpt_limit_warning"] = 'ПОПЕРЕДЖЕННЯ - Ліміт токенів перевищено, тому подальші виклики API OpenAI не працюватимуть. Поля GPT не будуть оброблені.';
$lang["openai_gpt_limit_warning_short"] = 'ПОПЕРЕЖЕННЯ - Перевищено ліміт токенів, тому поля GPT не будуть оброблені';
$lang["openai_gpt_usage_days"] = 'Використання токенів за останні %%DAYS%% днів';
$lang["openai_gpt_token_limit"] = 'Ліміт токенів';
$lang["openai_gpt_no_token_limit"] = 'Не налаштовано обмеження токенів';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% за %%DAYS%% днів';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% токенів';
$lang["openai_gpt_provider"] = 'Постачальник ШІ';
$lang["openai_gpt_provider_override"] = 'Постачальник був заблокований у глобальній конфігурації на: [provider]';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Модель Ollama для використання (наприклад, \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Базова точка доступу Ollama для використання — наприклад, http://[IP]:11434/v1/chat/completions';

$lang['plugin-openai_gpt-title'] = 'Обробка метаданих OpenAI/Ollama';
$lang['plugin-openai_gpt-desc'] = 'Автоматизована обробка метаданих та зображень за допомогою ШІ.';

$lang['openai_gpt_image_search'] = 'Використовувати розширений пошук зображень OpenAI';
$lang['openai_gpt_image_search_help'] = 'Коли вхідними даними для AI є зображення попереднього перегляду, OpenAI шукає в Інтернеті відповідні зображення. Ці збіги надають контекст, який допомагає точніше ідентифікувати конкретні місця, пам’ятки та продукти. Після завантаження це поле заповнюється офлайн-завданням, тому метадані не з’являться одразу. Обробка вимагає черги офлайн-завдань та її запланованого виконавця.';

$lang['openai_gpt_model_fallback_blank'] = 'Для OpenAI буде використано [model], оскільки налаштована модель порожня.';
$lang['openai_gpt_model_fallback_invalid'] = 'Налаштована модель OpenAI має бути текстовою. Для OpenAI буде використано [model], доки це не буде виправлено.';
$lang['openai_gpt_model_fallback_deprecated'] = 'Для OpenAI буде використано [model], оскільки налаштована модель застаріла.';
$lang['openai_gpt_model_invalid_override'] = 'Перевизначення моделі OpenAI недійсне або порожнє і було проігнороване. Для OpenAI буде використано [model].';
