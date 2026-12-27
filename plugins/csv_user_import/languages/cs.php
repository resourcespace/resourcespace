<?php

$lang["csv_user_import_batch_user_import"] = 'Hromadný import uživatelů';
$lang["csv_user_import_import"] = 'Importovat';
$lang["csv_user_import"] = 'Import uživatelů z CSV';
$lang["csv_user_import_intro"] = 'Použijte tuto funkci k importu dávky uživatelů do ResourceSpace. Věnujte prosím zvláštní pozornost formátu vašeho CSV souboru a dodržujte níže uvedené standardy:';
$lang["csv_user_import_upload_file"] = 'Vyberte soubor';
$lang["csv_user_import_processing_file"] = 'ZPRACOVÁVÁNÍ SOUBORU...';
$lang["csv_user_import_error_found"] = 'Nalezeny chyby - přerušení';
$lang["csv_user_import_move_upload_file_failure"] = 'Došlo k chybě při přesunu nahraného souboru. Zkuste to prosím znovu nebo kontaktujte administrátory.';
$lang["csv_user_import_condition1"] = 'Ujistěte se, že soubor CSV je kódován pomocí UTF-8';
$lang["csv_user_import_condition2"] = 'Soubor CSV musí mít řádek záhlaví';
$lang["csv_user_import_condition3"] = 'Sloupce, které budou obsahovat hodnoty s čárkami( , ), ujistěte se, že je formátujete jako typ text, abyste nemuseli přidávat uvozovky (""). Při ukládání jako .csv soubor se ujistěte, že máte zaškrtnutou možnost citování buněk typu text';
$lang["csv_user_import_condition4"] = 'Povinné sloupce: username, email. Volitelné sloupce: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Pokud sloupec lang chybí nebo je prázdný, použije se jazyk nastavený v $defaultlanguage.';
$lang["plugin-csv_user_import-title"] = 'Import uživatelů CSV';
$lang["plugin-csv_user_import-desc"] = '[Pokročilé] Poskytuje možnost importovat dávku uživatelů na základě předem naformátovaného souboru CSV';

$lang["page-title_csv_user_import_csv_user_import"] = 'Import uživatelů CSV';

$lang['csv_user_import_repeated_identity'] = 'Řádek [line] opakuje [column] z řádku [first].';

$lang['csv_user_import_unsupported_column'] = 'Nepodporovaný sloupec CSV „[column]“.';

$lang['csv_user_import_guide'] = 'Před nahráním zkontrolujte formát CSV a cílovou skupinu. Import může vytvořit několik účtů.';
