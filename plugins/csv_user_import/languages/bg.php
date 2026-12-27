<?php


$lang["csv_user_import_batch_user_import"] = 'Импортиране на група потребители';
$lang["csv_user_import_import"] = 'Импортиране';
$lang["csv_user_import"] = 'CSV импортиране на потребители';
$lang["csv_user_import_intro"] = 'Използвайте тази функция, за да импортирате група потребители в ResourceSpace. Моля, обърнете особено внимание на формата на вашия CSV файл и следвайте посочените стандарти:';
$lang["csv_user_import_upload_file"] = 'Изберете файл';
$lang["csv_user_import_processing_file"] = 'Обработване на файла...';
$lang["csv_user_import_error_found"] = 'Намерени грешки - прекратяване';
$lang["csv_user_import_move_upload_file_failure"] = 'Възникна грешка при преместването на качения файл. Моля, опитайте отново или се свържете с администраторите.';
$lang["csv_user_import_condition1"] = 'Уверете се, че CSV файлът е кодирана с UTF-8';
$lang["csv_user_import_condition2"] = 'CSV файлът трябва да има ред с заглавия';
$lang["csv_user_import_condition3"] = 'Колоната(ите), които ще съдържат стойности с запетаи( , ), уверете се, че са форматирани като текст, за да не трябва да добавяте кавички (""). При запазване като .csv файл, уверете се, че е избрана опцията за цитиране на текстови клетки';
$lang["csv_user_import_condition4"] = 'Задължителни колони: username, email. Незадължителни колони: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Ако колоната lang липсва или е празна, се използва езикът, зададен в $defaultlanguage.';
$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Импортиране на потребители';

$lang['plugin-csv_user_import-title'] = 'Импорт на потребители от CSV';
$lang['plugin-csv_user_import-desc'] = 'Позволява импортиране на група потребители въз основа на предварително форматиран CSV файл';

$lang['csv_user_import_repeated_identity'] = 'Ред [line] повтаря [column] от ред [first].';

$lang['csv_user_import_unsupported_column'] = 'Неподдържана колона в CSV "[column]".';

$lang['csv_user_import_guide'] = 'Проверете формата на CSV и целевата група преди качване. Импортът може да създаде няколко акаунта.';
