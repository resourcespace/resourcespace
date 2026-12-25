<?php


$lang["emu_configuration"] = 'Конфигурация на EMu';
$lang["emu_api_settings"] = 'Настройки на API сървъра';
$lang["emu_api_server"] = 'Адрес на сървъра (например http://[server.address])';
$lang["emu_api_server_port"] = 'Порт на сървъра';
$lang["emu_resource_types"] = 'Изберете типове ресурси, свързани с EMu';
$lang["emu_email_notify"] = 'Имейл адрес, на който скриптът ще изпраща известия. Оставете празно за използване на системния имейл за известия';
$lang["emu_script_failure_notify_days"] = 'Брой дни, след които да се показва предупреждение и да се изпраща имейл, ако скриптът не е завършил';
$lang["emu_script_header"] = 'Активирайте скрипт, който автоматично ще актуализира данните на EMu, когато ResourceSpace изпълни планираното си задание (cron_copy_hitcount.php)';
$lang["emu_last_run_date"] = 'Последен пуск на скрипта';
$lang["emu_script_mode"] = 'Режим на скрипта';
$lang["emu_script_mode_option_1"] = 'Импортиране на метаданни от EMu';
$lang["emu_script_mode_option_2"] = 'Изтегляне на всички записи от EMu и синхронизиране на RS и EMu';
$lang["emu_enable_script"] = 'Активирайте скрипта EMu';
$lang["emu_test_mode"] = 'Режим на тест - задайте на true и скриптът ще се изпълни, но няма да актуализира ресурсите';
$lang["emu_interval_run"] = 'Интервал за изпълнение на скрипта на английски (например +1 day, +2 weeks, +1 fortnight). Оставете полето празно, за да се изпълнява при всяко стартиране на cron_copy_hitcount.php.';
$lang["emu_log_directory"] = 'Директория за съхранение на логовете на скрипта. Ако е оставена празна или е невалидна, няма да се записват логове.';
$lang["emu_created_by_script_field"] = 'Мета данни поле, използвано за съхраняване дали ресурсът е създаден от скрипт EMu';
$lang["emu_settings_header"] = 'Настройки на EMu';
$lang["emu_irn_field"] = 'Мета данни поле, използвано за съхраняване на идентификатора EMu (IRN)';
$lang["emu_search_criteria"] = 'Критерии за търсене за синхронизиране на EMu с ResourceSpace';
$lang["emu_rs_mappings_header"] = 'Правила за съвпадение между EMu и ResourceSpace';
$lang["emu_module"] = 'Модул EMu';
$lang["emu_column_name"] = 'Име на колона в модула EMu';
$lang["emu_rs_field"] = 'Поле в ResourceSpace';
$lang["emu_add_mapping"] = 'Добави съвпадение';
$lang["emu_confirm_upload_nodata"] = 'Моля, отметнете кутията, за да потвърдите, че желаете да продължите с качването';
$lang["emu_test_script_title"] = 'Тест/Изпълнение на скрипт';
$lang["emu_run_script"] = 'Обработка';
$lang["emu_script_problem"] = 'ПРЕДУПРЕЖДЕНИЕ - скриптът EMu не е завършил успешно през последните %days% дни. Последно изпълнение: ';
$lang["emu_no_resource"] = 'Не е посочен ресурсен ID!';
$lang["emu_upload_nodata"] = 'Не са намерени данни от EMu за този IRN: ';
$lang["emu_nodata_returned"] = 'Не са намерени данни от EMu за посочения IRN.';
$lang["emu_createdfromemu"] = 'Създадено от EMU плъгин';
$lang["page-title_emu_emu_object_details"] = 'Детайли за EMu обекта';
$lang["page-title_emu_setup"] = 'Настройка на EMu плъгина';

$lang['plugin-emu-title'] = 'EMu';
$lang['plugin-emu-desc'] = 'Позволява извличане на метаданни за ресурси от базата данни EMu.';
