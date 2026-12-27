<?php

$lang["csv_user_import_batch_user_import"] = 'Importació massiva d\'usuaris';
$lang["csv_user_import_import"] = 'Importar';
$lang["csv_user_import"] = 'Importació d\'usuaris CSV';
$lang["csv_user_import_intro"] = 'Utilitzeu aquesta funció per importar un lot d\'usuaris a ResourceSpace. Si us plau, presteu molta atenció al format del fitxer CSV i seguiu les normes següents:';
$lang["csv_user_import_upload_file"] = 'Selecciona fitxer';
$lang["csv_user_import_processing_file"] = 'PROCESSANT FITXER...';
$lang["csv_user_import_error_found"] = 'S\'han trobat error(s) - avortant';
$lang["csv_user_import_move_upload_file_failure"] = 'Hi ha hagut un error en moure el fitxer pujat. Si us plau, intenta-ho de nou o contacta amb els administradors.';
$lang["csv_user_import_condition1"] = 'Assegureu-vos que el fitxer CSV estigui codificat utilitzant UTF-8';
$lang["csv_user_import_condition2"] = 'El fitxer CSV ha de tenir una fila d\'encapçalament';
$lang["csv_user_import_condition3"] = 'Columnes que contindran valors amb comes (,), assegureu-vos de formatar-les com a tipus text perquè no hàgiu d\'afegir cometes (""). En desar com a fitxer .csv, assegureu-vos de marcar l\'opció de posar entre cometes les cel·les de tipus text';
$lang["csv_user_import_condition4"] = 'Columnes obligatòries: username, email. Columnes opcionals: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Si la columna lang no existeix o és buida, s’utilitza l’idioma definit a $defaultlanguage.';
$lang["plugin-csv_user_import-title"] = 'Importació d\'usuaris CSV';
$lang["plugin-csv_user_import-desc"] = '[Avançat] Proporciona la capacitat d\'importar un lot d\'usuaris basat en un fitxer CSV preformatat';

$lang["page-title_csv_user_import_csv_user_import"] = 'Importació d\'Usuaris CSV';

$lang['csv_user_import_repeated_identity'] = 'La línia [line] repeteix el [column] de la línia [first].';

$lang['csv_user_import_unsupported_column'] = 'Columna CSV no compatible "[column]".';

$lang['csv_user_import_guide'] = 'Comproveu el format CSV i el grup destinatari abans de pujar. Una importació pot crear diversos comptes.';
