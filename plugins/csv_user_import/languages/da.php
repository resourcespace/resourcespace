<?php

$lang["csv_user_import_batch_user_import"] = 'Batch-brugerimport';
$lang["csv_user_import_import"] = 'Importere';
$lang["csv_user_import"] = 'CSV-brugerimport';
$lang["csv_user_import_intro"] = 'Brug denne funktion til at importere en gruppe af brugere til ResourceSpace. Vær venligst opmærksom på formatet af din CSV-fil og følg nedenstående standarder:';
$lang["csv_user_import_upload_file"] = 'Vælg fil';
$lang["csv_user_import_processing_file"] = 'BEHANDLER FIL...';
$lang["csv_user_import_move_upload_file_failure"] = 'Der opstod en fejl under flytning af den uploadede fil. Prøv igen eller kontakt administratorer.';
$lang["csv_user_import_condition1"] = 'Sørg for, at CSV-filen er kodet ved hjælp af UTF-8';
$lang["csv_user_import_condition2"] = 'CSV-filen skal have en overskriftsrække';
$lang["csv_user_import_condition3"] = 'Kolonner, der vil have værdier indeholdende kommaer (,), skal formateres som type tekst, så du ikke behøver at tilføje anførselstegn (""). Når du gemmer som en .csv-fil, skal du sørge for at markere muligheden for at citere celler af teksttypen';
$lang["csv_user_import_condition4"] = 'Obligatoriske kolonner: username, email. Valgfrie kolonner: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Hvis kolonnen lang mangler eller er tom, bruges det sprog, der er angivet i $defaultlanguage.';
$lang["csv_user_import_error_found"] = 'Fejl fundet - afbryder';
$lang["plugin-csv_user_import-title"] = 'CSV-brugerimport';
$lang["plugin-csv_user_import-desc"] = 'Giver mulighed for at importere en batch af brugere baseret på en forudformateret CSV-fil';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Brugerimport';

$lang['csv_user_import_repeated_identity'] = 'Linje [line] gentager [column] fra linje [first].';

$lang['csv_user_import_unsupported_column'] = 'CSV-kolonne "[column]" understøttes ikke.';

$lang['csv_user_import_guide'] = 'Tjek CSV-formatet og målgruppen, inden du uploader. En import kan oprette flere konti.';
