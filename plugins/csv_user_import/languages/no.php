<?php

$lang["csv_user_import_batch_user_import"] = 'Batch import av brukere';
$lang["csv_user_import_import"] = 'Importere';
$lang["csv_user_import"] = 'CSV-brukerimport';
$lang["csv_user_import_intro"] = 'Bruk denne funksjonen for å importere en gruppe med brukere til ResourceSpace. Vennligst vær oppmerksom på formatet til CSV-filen din og følg standardene nedenfor:';
$lang["csv_user_import_upload_file"] = 'Velg fil';
$lang["csv_user_import_processing_file"] = 'BEHANDLER FIL...';
$lang["csv_user_import_error_found"] = 'Feil(er) funnet - avbryter';
$lang["csv_user_import_move_upload_file_failure"] = 'Det oppstod en feil ved flytting av den opplastede filen. Vennligst prøv igjen eller kontakt administratorer.';
$lang["csv_user_import_condition1"] = 'Sørg for at CSV-filen er kodet med UTF-8';
$lang["csv_user_import_condition2"] = 'CSV-filen må ha en overskriftsrad';
$lang["csv_user_import_condition3"] = 'Kolonner som vil inneholde verdier med kommategn (,), må formateres som type tekst slik at du ikke trenger å legge til anførselstegn (""). Når du lagrer som en .csv-fil, må du sørge for å sjekke alternativet for å sitere celler med teksttype';
$lang["csv_user_import_condition4"] = 'Obligatoriske kolonner: username, email. Valgfrie kolonner: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Hvis kolonnen lang mangler eller er tom, brukes språket som er angitt i $defaultlanguage.';
$lang["plugin-csv_user_import-title"] = 'CSV-brukerimport';
$lang["plugin-csv_user_import-desc"] = 'Gir mulighet til å importere en gruppe brukere basert på en forhåndsformatert CSV-fil';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Brukerimport';

$lang['csv_user_import_repeated_identity'] = 'Linje [line] gjentar [column] fra linje [first].';

$lang['csv_user_import_unsupported_column'] = 'Ustøttet CSV-kolonne "[column]".';

$lang['csv_user_import_guide'] = 'Sjekk CSV-formatet og målgruppen før opplasting. En import kan opprette flere kontoer.';
