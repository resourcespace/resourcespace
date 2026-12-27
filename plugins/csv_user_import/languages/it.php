<?php

$lang["csv_user_import_batch_user_import"] = 'Importazione in blocco di utenti';
$lang["csv_user_import_import"] = 'Importazione';
$lang["csv_user_import"] = 'Importazione utenti CSV';
$lang["csv_user_import_intro"] = 'Usa questa funzione per importare un gruppo di utenti in ResourceSpace. Presta attenzione al formato del tuo file CSV e segui gli standard riportati di seguito:';
$lang["csv_user_import_upload_file"] = 'Seleziona file';
$lang["csv_user_import_processing_file"] = 'ELABORAZIONE DEL FILE...';
$lang["csv_user_import_error_found"] = 'Error(i) trovato(i) - abortendo';
$lang["csv_user_import_move_upload_file_failure"] = 'Si è verificato un errore durante lo spostamento del file caricato. Riprova o contatta gli amministratori.';
$lang["csv_user_import_condition1"] = 'Assicurati che il file CSV sia codificato utilizzando UTF-8';
$lang["csv_user_import_condition2"] = 'Il file CSV deve avere una riga di intestazione';
$lang["csv_user_import_condition3"] = 'Colonna(e) che conterranno valori contenenti virgole (,), assicurati di formattarle come tipo testo in modo da non dover aggiungere virgolette (""). Quando salvi come file .csv, assicurati di selezionare l\'opzione di citazione delle celle di tipo testo';
$lang["csv_user_import_condition4"] = 'Colonne obbligatorie: username, email. Colonne facoltative: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Se la colonna lang è assente o vuota, viene usata la lingua indicata in $defaultlanguage.';
$lang["plugin-csv_user_import-title"] = 'Importazione Utenti CSV';
$lang["plugin-csv_user_import-desc"] = 'Fornisce la possibilità di importare un batch di utenti basato su un file CSV preformattato';

$lang["page-title_csv_user_import_csv_user_import"] = 'Importazione Utenti CSV';

$lang['csv_user_import_repeated_identity'] = 'La riga [line] ripete il valore di [column] dalla riga [first].';

$lang['csv_user_import_unsupported_column'] = 'Colonna CSV non supportata "[column]".';

$lang['csv_user_import_guide'] = 'Verificare il formato CSV e il gruppo di destinazione prima del caricamento. L\'importazione può creare diversi account.';
