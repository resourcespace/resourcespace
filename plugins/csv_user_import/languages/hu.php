<?php


$lang["csv_user_import_batch_user_import"] = 'Tömeges felhasználói importálás';
$lang["csv_user_import_import"] = 'Importálás';
$lang["csv_user_import"] = 'CSV felhasználó importálás';
$lang["csv_user_import_intro"] = 'Használja ezt a funkciót, hogy egy felhasználói csoportot importáljon a ResourceSpace-be. Kérjük, figyeljen oda a CSV fájl formátumára, és kövesse az alábbi szabványokat:';
$lang["csv_user_import_upload_file"] = 'Fájl kiválasztása';
$lang["csv_user_import_processing_file"] = 'FÁJL FOLYAMATBAN...';
$lang["csv_user_import_error_found"] = 'Hiba(k) találva - megszakítás';
$lang["csv_user_import_move_upload_file_failure"] = 'Hiba történt a feltöltött fájl áthelyezésekor. Kérjük, próbálja meg újra, vagy lépjen kapcsolatba az adminisztrátorokkal.';
$lang["csv_user_import_condition1"] = 'Győződjön meg arról, hogy a CSV fájl UTF-8 kódolással készült';
$lang["csv_user_import_condition2"] = 'A CSV fájlnak tartalmaznia kell egy fejlécsort';
$lang["csv_user_import_condition3"] = 'Olyan oszlop(ok), amelyek értékei vesszőt (,) tartalmaznak, győződjön meg róla, hogy szöveg típusúra formázza, így nem kell idézőjeleket ("") hozzáadnia. .csv fájlba mentéskor győződjön meg róla, hogy ellenőrzi a szöveg típusú cellák idézőjelezésének lehetőségét';
$lang["csv_user_import_condition4"] = 'Kötelező oszlopok: username, email. Választható oszlopok: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Ha a lang oszlop hiányzik vagy üres, a rendszer a $defaultlanguage beállításban megadott nyelvet használja.';
$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Felhasználó Importálás';

$lang['plugin-csv_user_import-title'] = 'CSV felhasználóimportálás';
$lang['plugin-csv_user_import-desc'] = 'Lehetővé teszi felhasználók tömeges importálását előre formázott CSV fájl alapján';

$lang['csv_user_import_repeated_identity'] = 'A(z) [line] sor ismétli a(z) [column] értékét az elsőként előforduló [first] sorból.';

$lang['csv_user_import_unsupported_column'] = 'Nem támogatott CSV oszlop: "[column]".';

$lang['csv_user_import_guide'] = 'Ellenőrizze a CSV formátumot és a célcsoportot feltöltés előtt. Az import több fiókot is létrehozhat.';
