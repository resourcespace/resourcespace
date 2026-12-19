<?php


$lang["image_banks_configuration"]='Банки зображень';
$lang["image_banks_search_image_banks_label"]='Пошук зовнішніх банків зображень';
$lang["image_banks_pixabay_api_key"]='Ключ API';
$lang["image_banks_image_bank"]='Банк зображень';
$lang["image_banks_image_bank_source"]='Джерело банку зображень';
$lang["image_banks_create_new_resource"]='Створити новий ресурс';
$lang["image_banks_shutterstock_token"]='Токен Shutterstock (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>створити</a>)';
$lang["image_banks_shutterstock_result_limit"]='Обмеження результатів (макс. 1000 для безкоштовних акаунтів)';
$lang["image_banks_shutterstock_id"]='ID зображення Shutterstock';
$lang["image_banks_label_resourcespace_instances_cfg"]='Доступ до екземплярів (формат: i18n name|baseURL|username|key|config)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace розмір %SIZE_CODE';
$lang["image_banks_label_select_providers"]='Виберіть активних постачальників';
$lang["image_banks_view_on_provider_system"]='Переглянути на системі %PROVIDER';
$lang["image_banks_system_unmet_dependencies"]='Плагін ImageBanks має невиконані системні залежності!';
$lang["image_banks_provider_unmet_dependencies"]='Постачальник \'%PROVIDER\' має невиконані залежності!';
$lang["image_banks_provider_id_required"]='Потрібен ідентифікатор постачальника для завершення пошуку';
$lang["image_banks_provider_not_found"]='Постачальника не вдалося ідентифікувати за допомогою ID';
$lang["image_banks_bad_request_title"]='Неправильний запит';
$lang["image_banks_bad_request_detail"]='Запит не може бути оброблений \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='Не вдалося створити новий ресурс!';
$lang["image_banks_unable_to_upload_file"]='Не вдалося завантажити файл з зовнішнього Image Bank для ресурсу #%RESOURCE';
$lang["image_banks_try_again_later"]='Будь ласка, спробуйте пізніше!';
$lang["image_banks_warning"]='УВАГА:';
$lang["image_banks_warning_rate_limit_almost_reached"]='Постачальник \'%PROVIDER\' дозволить ще %RATE-LIMIT-REMAINING пошуків. Це обмеження буде скинуто через %TIME';
$lang["image_banks_try_something_else"]='Спробуйте щось інше.';
$lang["image_banks_error_detail_curl"]='Пакет php-curl не встановлено';
$lang["image_banks_error_generic_parse"]='Неможливо розібрати конфігурацію провайдерів (для багатоінстанційного використання)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='Неправильний формат конфігурації для екземпляра \'%PROVIDER\' (постачальник)';
$lang["image_banks_error_bad_url_scheme"]='Знайдено недійсну схему URL для екземпляра \'%PROVIDER\' (постачальник)';
$lang["image_banks_error_unexpected_response"]='Вибачте, отримано несподівану відповідь від постачальника. Будь ласка, зверніться до системного адміністратора для подальшого розслідування (див. журнал налагодження).';
$lang["image_banks_local_download_attempt"]='Користувач спробував завантажити \'%FILE\' за допомогою плагіна ImageBank, вказуючи на систему, яка не є частиною дозволених постачальників';
$lang["image_banks_bad_file_create_attempt"]='Користувач спробував створити ресурс з файлом \'%FILE\' за допомогою плагіна ImageBank, вказуючи на систему, яка не є частиною дозволених постачальників';
$lang["image_banks_createdfromimagebanks"]='Створено за допомогою плагіна Image Banks';
$lang["page-title_image_banks_download"] = 'Завантажити ресурс';
$lang["page-title_image_banks_search"] = 'Пошук';
$lang["page-title_image_banks_setup"] = 'Налаштування плагіна банків зображень';
$lang["page-title_image_banks_shutterstock_license"] = 'Переглянути зображення Shutterstock';
$lang["page-title_image_banks_view"] = 'Переглянути ресурс';

$lang['plugin-image_banks-title'] = 'Банки зображень';
$lang['plugin-image_banks-desc'] = 'Шукайте безкоштовні/комерційні бібліотеки зображень безпосередньо в ResourceSpace.';

$lang['image_banks_attribution'] = 'Фото %AUTHOR на %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash вимагає дійсний серверний ключ доступу.';
$lang['image_banks_unsplash_unavailable'] = 'Пошук Unsplash наразі недоступний.';
$lang['image_banks_unsplash_key'] = 'Ключ доступу до додатку Unsplash';
$lang['image_banks_unsplash_setup'] = 'Введіть ключ доступу, потім виберіть Unsplash вище. Залиште поле порожнім, щоб зберегти збережений ключ. Відкрийте результат на Unsplash для завантаження.';
$lang['image_banks_openverse_unavailable'] = 'Пошук Openverse наразі недоступний.';
$lang['image_banks_openverse_source'] = 'Джерело Openverse';
$lang['image_banks_openverse_all_sources'] = 'Усі джерела';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (підтримує імпорт)';
$lang['image_banks_import_resource'] = 'Імпорт';
$lang['image_banks_openverse_setup'] = 'Виберіть Openverse вище, щоб шукати зображення з відкритою ліцензією. Підтримувані фотографії з Wikimedia Commons можна імпортувати. Інші результати відкриваються в Openverse.';
$lang['image_banks_license_record_failed'] = 'Ресурс створено, але його ліцензію не вдалося зафіксувати.';

$lang['image_banks_import_summary'] = 'Імпортовано: %IMPORTED%. Не вдалося: %FAILED%.';

$lang['image_banks_openverse_licence'] = 'Ліцензія Openverse';
$lang['image_banks_openverse_commercial'] = 'Дозволено комерційне використання';
$lang['image_banks_openverse_all_licences'] = 'Всі ліцензії';
$lang['image_banks_importing_resource'] = 'Імпорт ресурсу';
$lang['image_banks_import_all'] = 'Імпортувати все на цій сторінці';
$lang['image_banks_importing_page'] = 'Імпорт зображення %CURRENT% з %TOTAL%';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock вимагає дійсний токен доступу.';
