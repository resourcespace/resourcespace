<?php

$lang["csv_user_import_batch_user_import"] = 'Batch gebruikersimport';
$lang["csv_user_import_import"] = 'Importeren';
$lang["csv_user_import"] = 'CSV gebruikersimport';
$lang["csv_user_import_intro"] = 'Gebruik deze functie om een batch van gebruikers naar ResourceSpace te importeren. Let goed op het formaat van je CSV-bestand en volg de onderstaande standaarden:';
$lang["csv_user_import_upload_file"] = 'Selecteer bestand';
$lang["csv_user_import_processing_file"] = 'VERWERKEN BESTAND...';
$lang["csv_user_import_error_found"] = 'Fout(en) gevonden - afbreken';
$lang["csv_user_import_move_upload_file_failure"] = 'Er is een fout opgetreden bij het verplaatsen van het geüploade bestand. Probeer het opnieuw of neem contact op met de beheerders.';
$lang["csv_user_import_condition1"] = 'Zorg ervoor dat het CSV-bestand is gecodeerd met UTF-8';
$lang["csv_user_import_condition2"] = 'Het CSV-bestand moet een kopregel hebben';
$lang["csv_user_import_condition3"] = 'Kolom(men) die waarden bevatten met komma\'s ( , ), dienen te worden opgemaakt als het type tekst, zodat u geen aanhalingstekens ("") hoeft toe te voegen. Bij het opslaan als een .csv-bestand, dient u ervoor te zorgen dat u de optie selecteert om tekstcellen tussen aanhalingstekens te plaatsen';
$lang["csv_user_import_condition4"] = 'Verplichte kolommen: username, email. Optionele kolommen: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Als de kolom lang ontbreekt of leeg is, wordt de taal uit de instelling $defaultlanguage gebruikt.';
$lang["plugin-csv_user_import-title"] = 'CSV-gebruikersimport';
$lang["plugin-csv_user_import-desc"] = 'Biedt de mogelijkheid om een batch gebruikers te importeren op basis van een vooraf geformatteerd CSV-bestand';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Gebruikersimport';

$lang['csv_user_import_repeated_identity'] = 'Regel [line] herhaalt de [column] van regel [first].';

$lang['csv_user_import_unsupported_column'] = 'Niet-ondersteunde CSV-kolom "[column]".';

$lang['csv_user_import_guide'] = 'Controleer het CSV-formaat en de doelgroep voordat u uploadt. Een import kan meerdere accounts aanmaken.';
