<?php

$lang["csv_user_import_batch_user_import"] = 'Batchanvändarimport';
$lang["csv_user_import_import"] = 'Importera';
$lang["csv_user_import"] = 'CSV-användarimport';
$lang["csv_user_import_intro"] = 'Använd den här funktionen för att importera en grupp av användare till ResourceSpace. Var noga med att följa formatet för din CSV-fil och följ nedanstående standarder:';
$lang["csv_user_import_upload_file"] = 'Välj fil';
$lang["csv_user_import_processing_file"] = 'BEHANDLAR FIL...';
$lang["csv_user_import_error_found"] = 'Fel hittades - avbryter';
$lang["csv_user_import_move_upload_file_failure"] = 'Det uppstod ett fel vid flyttning av den uppladdade filen. Försök igen eller kontakta administratörerna.';
$lang["csv_user_import_condition1"] = 'Se till att CSV-filen är kodad med UTF-8';
$lang["csv_user_import_condition2"] = 'CSV-filen måste ha en rubrikrad';
$lang["csv_user_import_condition3"] = 'Kolumn(er) som kommer att ha värden som innehåller kommor (,), se till att formatera det som typen text så att du inte behöver lägga till citattecken (""). När du sparar som en .csv-fil, se till att markera alternativet att citera celler av typen text';
$lang["csv_user_import_condition4"] = 'Obligatoriska kolumner: username, email. Valfria kolumner: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Om kolumnen lang saknas eller är tom används språket som anges i $defaultlanguage.';
$lang["plugin-csv_user_import-title"] = 'CSV-användarimport';
$lang["plugin-csv_user_import-desc"] = 'Ger möjlighet att importera en batch av användare baserat på en förformaterad CSV-fil';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Användarimport';

$lang['csv_user_import_repeated_identity'] = 'Rad [line] upprepar [column] från rad [first].';

$lang['csv_user_import_unsupported_column'] = 'CSV-kolumnen "[column]" stöds inte.';

$lang['csv_user_import_guide'] = 'Kontrollera CSV-formatet och målgruppen innan du laddar upp. En import kan skapa flera konton.';
