<?php

$lang["csv_user_import_batch_user_import"] = 'Grupni uvoz korisnika';
$lang["csv_user_import_import"] = 'Uvoz';
$lang["csv_user_import"] = 'Uvoz korisnika putem CSV-a';
$lang["csv_user_import_intro"] = 'Koristite ovu značajku za uvoz grupe korisnika u ResourceSpace. Molimo obratite pažnju na format vaše CSV datoteke i slijedite sljedeće standarde:';
$lang["csv_user_import_upload_file"] = 'Odaberi datoteku';
$lang["csv_user_import_processing_file"] = 'OBRADA DATOTEKE...';
$lang["csv_user_import_error_found"] = 'Pronađene su greške - prekidam';
$lang["csv_user_import_move_upload_file_failure"] = 'Došlo je do pogreške prilikom premještanja prenesene datoteke. Molimo pokušajte ponovno ili kontaktirajte administratora.';
$lang["csv_user_import_condition1"] = 'Provjerite je li CSV datoteka kodirana pomoću UTF-8';
$lang["csv_user_import_condition2"] = 'CSV datoteka mora imati zaglavljeni redak';
$lang["csv_user_import_condition3"] = 'Stupci koji će sadržavati vrijednosti s zarezima (,), formatirajte kao tip tekst kako ne biste morali dodavati navodnike (""). Prilikom spremanja kao .csv datoteku, provjerite opciju navođenja ćelija tipa teksta';
$lang["csv_user_import_condition4"] = 'Dopušteni stupci: *korisničko ime, *e-pošta, lozinka, puno ime, istek računa, komentari, ograničenje IP adrese, jezik. Napomena: obvezna polja su označena s *';
$lang["csv_user_import_condition5"] = 'Jezik korisnika će se automatski vratiti na onaj koji je postavljen korištenjem opcije konfiguracije "$defaultlanguage" ako stupac "lang" nije pronađen ili nema vrijednost';
$lang["plugin-csv_user_import-title"] = 'CSV uvoz korisnika';
$lang["plugin-csv_user_import-desc"] = 'Omogućuje uvoz serije korisnika na temelju unaprijed formatirane CSV datoteke';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Uvoz Korisnika';

$lang['csv_user_import_repeated_identity'] = 'Redak [line] ponavlja [column] iz reda [first].';

$lang['csv_user_import_unsupported_column'] = 'Nepodržani CSV stupac "[column]".';
