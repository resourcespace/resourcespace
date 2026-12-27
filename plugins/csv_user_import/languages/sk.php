<?php

$lang["csv_user_import_batch_user_import"] = 'Hromadný import používateľov';
$lang["csv_user_import_import"] = 'Importovanie';
$lang["csv_user_import"] = 'Import používateľov z CSV súboru';
$lang["csv_user_import_intro"] = 'Použite túto funkciu na importovanie skupiny používateľov do ResourceSpace. Dôkladne si všimnite formát vášho CSV súboru a dodržujte nasledujúce štandardy:';
$lang["csv_user_import_upload_file"] = 'Vybrať súbor';
$lang["csv_user_import_processing_file"] = 'SPRACOVÁVANIE SÚBORU...';
$lang["csv_user_import_error_found"] = 'Nájdené chyby - prerušujem';
$lang["csv_user_import_move_upload_file_failure"] = 'Pri presúvaní nahraného súboru sa vyskytla chyba. Skúste to znova alebo sa obráťte na správcov.';
$lang["csv_user_import_condition1"] = 'Uistite sa, že CSV súbor je zakódovaný pomocou UTF-8';
$lang["csv_user_import_condition2"] = 'CSV súbor musí obsahovať riadok s hlavičkou';
$lang["csv_user_import_condition3"] = 'Stĺpce s hodnotami obsahujúcimi čiarky (,) nastavte na formát textu, aby ste nemuseli pridávať úvodzovky ručne. Pri ukladaní súboru CSV zapnite možnosť uzavrieť textové bunky do úvodzoviek.';
$lang["csv_user_import_condition4"] = 'Povinné stĺpce: username, email. Voliteľné stĺpce: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Ak stĺpec lang chýba alebo je prázdny, použije sa jazyk nastavený v $defaultlanguage.';
$lang["plugin-csv_user_import-title"] = 'Import používateľov zo súboru CSV';
$lang["plugin-csv_user_import-desc"] = 'Umožňuje hromadný import používateľov zo súboru CSV s predpísaným formátom.';

$lang["page-title_csv_user_import_csv_user_import"] = 'Import používateľov z CSV';

$lang['csv_user_import_repeated_identity'] = 'Riadok [line] opakuje [column] z riadku [first].';

$lang['csv_user_import_unsupported_column'] = 'Nepodporovaný stĺpec CSV "[column]".';

$lang['csv_user_import_guide'] = 'Pred nahraním skontrolujte formát CSV a cieľovú skupinu. Import môže vytvoriť niekoľko účtov.';
