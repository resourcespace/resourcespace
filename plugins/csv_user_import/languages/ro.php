<?php

$lang["csv_user_import_batch_user_import"] = 'Import masiv de utilizatori';
$lang["csv_user_import_import"] = 'Importare';
$lang["csv_user_import"] = 'Import utilizatori CSV';
$lang["csv_user_import_intro"] = 'Folosiți această funcție pentru a importa un lot de utilizatori în ResourceSpace. Vă rugăm să acordați atenție formatului fișierului CSV și să urmați standardele de mai jos:';
$lang["csv_user_import_upload_file"] = 'Selectați fișierul';
$lang["csv_user_import_processing_file"] = 'PROCESARE FIȘIER...';
$lang["csv_user_import_error_found"] = 'Eroare(i) găsite - se întrerupe';
$lang["csv_user_import_move_upload_file_failure"] = 'A apărut o eroare la mutarea fișierului încărcat. Vă rugăm să încercați din nou sau să contactați administratorii.';
$lang["csv_user_import_condition1"] = 'Asigurați-vă că fișierul CSV este codificat folosind UTF-8';
$lang["csv_user_import_condition2"] = 'Fișierul CSV trebuie să aibă o linie antet';
$lang["csv_user_import_condition3"] = 'Coloanele care vor avea valori ce conțin virgule (,), asigurați-vă că le formatați ca tip text, astfel încât să nu fie necesar să adăugați ghilimele (""). La salvarea fișierului .csv, asigurați-vă că bifați opțiunea de citare a celulelor de tip text';
$lang["csv_user_import_condition4"] = 'Coloane obligatorii: username, email. Coloane opționale: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Dacă lipsește coloana lang sau nu are nicio valoare, se utilizează limba definită în $defaultlanguage.';
$lang["plugin-csv_user_import-title"] = 'Import utilizatori CSV';
$lang["plugin-csv_user_import-desc"] = 'Oferă posibilitatea de a importa un lot de utilizatori pe baza unui fișier CSV preformatat';

$lang["page-title_csv_user_import_csv_user_import"] = 'Import de utilizatori CSV';

$lang['csv_user_import_repeated_identity'] = 'Linia [line] repetă [column] de la linia [first].';

$lang['csv_user_import_unsupported_column'] = 'Coloană CSV nesuportată "[column]".';

$lang['csv_user_import_guide'] = 'Verificați formatul CSV și grupul țintă înainte de încărcare. O importare poate crea mai multe conturi.';
