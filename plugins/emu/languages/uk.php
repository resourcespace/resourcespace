<?php

$lang["emu_configuration"] = 'Конфігурація EMu';
$lang["emu_api_settings"] = 'Налаштування сервера API';
$lang["emu_api_server"] = 'Адреса сервера (наприклад, http://[server.address])';
$lang["emu_api_server_port"] = 'Порт сервера';
$lang["emu_resource_types"] = 'Виберіть типи ресурсів, пов\'язані з EMu';
$lang["emu_email_notify"] = 'Адреса електронної пошти, на яку скрипт надсилатиме сповіщення. Залиште порожнім, щоб використовувати адресу системних сповіщень за замовчуванням';
$lang["emu_script_failure_notify_days"] = 'Кількість днів, після яких відображається попередження та надсилається електронний лист, якщо скрипт не завершено';
$lang["emu_script_header"] = 'Увімкнути скрипт, який автоматично оновлюватиме дані EMu щоразу, коли ResourceSpace виконує заплановане завдання (cron_copy_hitcount.php)';
$lang["emu_last_run_date"] = 'Скрипт останній раз запущений';
$lang["emu_script_mode"] = 'Режим скрипта';
$lang["emu_script_mode_option_1"] = 'Імпортувати метадані з EMu';
$lang["emu_script_mode_option_2"] = 'Отримати всі записи EMu та підтримувати синхронізацію RS і EMu';
$lang["emu_enable_script"] = 'Увімкнути скрипт EMu';
$lang["emu_test_mode"] = 'Тестовий режим - Встановіть значення true, і скрипт буде виконуватися, але не оновлювати ресурси';
$lang["emu_interval_run"] = 'Укажіть інтервал запуску скрипту англійською мовою (наприклад, +1 day, +2 weeks, +1 fortnight). Якщо залишити поле порожнім, скрипт виконуватиметься під час кожного запуску cron_copy_hitcount.php.';
$lang["emu_log_directory"] = 'Каталог для зберігання журналів скриптів. Якщо залишити це поле порожнім або вказати недійсний каталог, то журналювання не відбуватиметься.';
$lang["emu_created_by_script_field"] = 'Поле метаданих, яке використовується для зберігання інформації про те, чи був ресурс створений за допомогою скрипту EMu';
$lang["emu_settings_header"] = 'Налаштування EMu';
$lang["emu_irn_field"] = 'Поле метаданих, яке використовується для зберігання ідентифікатора EMu (IRN)';
$lang["emu_search_criteria"] = 'Критерії пошуку для синхронізації EMu з ResourceSpace';
$lang["emu_rs_mappings_header"] = 'Правила відповідності EMu - ResourceSpace';
$lang["emu_module"] = 'Модуль EMu';
$lang["emu_column_name"] = 'Стовпець модуля EMu';
$lang["emu_rs_field"] = 'Поле ResourceSpace';
$lang["emu_add_mapping"] = 'Додати відображення';
$lang["emu_confirm_upload_nodata"] = 'Будь ласка, поставте галочку, щоб підтвердити, що ви бажаєте продовжити завантаження';
$lang["emu_test_script_title"] = 'Тест/ Запустити скрипт';
$lang["emu_run_script"] = 'Процес';
$lang["emu_script_problem"] = 'ПОПЕРЕДЖЕННЯ - скрипт EMu не був успішно завершений протягом останніх %days% днів. Останній час запуску:';
$lang["emu_no_resource"] = 'Не вказано ID ресурсу!';
$lang["emu_upload_nodata"] = 'Не знайдено даних EMu для цього IRN:';
$lang["emu_nodata_returned"] = 'Не знайдено даних EMu для вказаного IRN.';
$lang["emu_createdfromemu"] = 'Створено за допомогою плагіна EMU';

$lang["page-title_emu_emu_object_details"] = 'Деталі об\'єкта EMu';
$lang["page-title_emu_setup"] = 'Налаштування плагіна';

$lang['plugin-emu-title'] = 'EMu';
$lang['plugin-emu-desc'] = 'Дозволяє витягувати метадані ресурсів із бази даних EMu.';
