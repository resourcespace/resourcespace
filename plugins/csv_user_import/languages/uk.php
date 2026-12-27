<?php

$lang["csv_user_import_batch_user_import"] = 'Пакетне імпортування користувачів';
$lang["csv_user_import_import"] = 'Імпорт';
$lang["csv_user_import"] = 'Імпорт користувачів CSV';
$lang["csv_user_import_intro"] = 'Використовуйте цю функцію для імпорту партії користувачів до ResourceSpace. Будь ласка, зверніть особливу увагу на формат вашого CSV-файлу та дотримуйтесь наведених нижче стандартів:';
$lang["csv_user_import_upload_file"] = 'Виберіть файл';
$lang["csv_user_import_processing_file"] = 'ОБРОБКА ФАЙЛУ...';
$lang["csv_user_import_error_found"] = 'Знайдено помилку(и) - скасування';
$lang["csv_user_import_move_upload_file_failure"] = 'Сталася помилка під час переміщення завантаженого файлу. Будь ласка, спробуйте ще раз або зверніться до адміністраторів.';
$lang["csv_user_import_condition1"] = 'Переконайтеся, що файл CSV закодовано за допомогою UTF-8';
$lang["csv_user_import_condition2"] = 'CSV файл повинен мати рядок заголовка';
$lang["csv_user_import_condition3"] = 'Стовпці, які міститимуть значення з комами( , ), переконайтеся, що ви форматували їх як тип текст, щоб вам не довелося додавати лапки (""). Під час збереження у форматі .csv, переконайтеся, що ви вибрали опцію цитування текстових комірок.';
$lang["csv_user_import_condition4"] = 'Обов’язкові стовпці: username, email. Необов’язкові стовпці: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Якщо стовпець lang відсутній або порожній, використовується мова з налаштування $defaultlanguage.';

$lang["page-title_csv_user_import_csv_user_import"] = 'Імпорт користувачів з CSV';

$lang['plugin-csv_user_import-title'] = 'Імпорт користувачів CSV';
$lang['plugin-csv_user_import-desc'] = 'Надає можливість імпортувати пакет користувачів на основі заздалегідь відформатованого CSV-файлу';

$lang['csv_user_import_repeated_identity'] = 'Рядок [line] повторює [column] з рядка [first].';

$lang['csv_user_import_unsupported_column'] = 'Непідтримуваний стовпець CSV "[column]".';

$lang['csv_user_import_guide'] = 'Перевірте формат CSV та цільову групу перед завантаженням. Імпорт може створити кілька облікових записів.';
