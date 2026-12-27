<?php


$lang["csv_user_import_batch_user_import"] = 'Batch user import';
$lang["csv_user_import_import"] = 'I-import';
$lang["csv_user_import"] = 'CSV na pag-import ng gumagamit';
$lang["csv_user_import_intro"] = 'Gamitin ang tampok na ito upang mag-import ng isang batch ng mga gumagamit sa ResourceSpace. Mangyaring bigyang-pansin ang format ng iyong CSV file at sundin ang mga pamantayang nasa ibaba:';
$lang["csv_user_import_upload_file"] = 'Pumili ng file';
$lang["csv_user_import_processing_file"] = 'NAGPROPROSESO NG FILE...';
$lang["csv_user_import_error_found"] = 'Nahanap ang error(s) - itinatigil';
$lang["csv_user_import_move_upload_file_failure"] = 'Nagkaroon ng error sa paglipat ng na-upload na file. Pakisubukan muli o makipag-ugnayan sa mga administrador.';
$lang["csv_user_import_condition1"] = 'Siguraduhin na ang CSV file ay naka-encode gamit ang UTF-8';
$lang["csv_user_import_condition2"] = 'Ang CSV file ay dapat magkaroon ng header row';
$lang["csv_user_import_condition3"] = 'Mga Kolum na magkakaroon ng mga halaga na naglalaman ng mga kuwit ( , ), siguraduhing i-format ito bilang uri ng teksto upang hindi mo na kailangang magdagdag ng mga panipi (""). Kapag nagse-save bilang .csv na file, siguraduhing suriin ang opsyon ng pag-quote ng mga cell na uri ng teksto';
$lang["csv_user_import_condition4"] = 'Mga kinakailangang column: username, email. Mga opsyonal na column: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Kung wala o walang laman ang column na lang, gagamitin ang wikang itinakda sa $defaultlanguage.';
$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Pag-import ng Gumagamit';

$lang['plugin-csv_user_import-title'] = 'Pag-import ng User mula sa CSV';
$lang['plugin-csv_user_import-desc'] = 'Nagbibigay ng kakayahan na mag-import ng maramihang user gamit ang isang paunang naka-format na CSV na file';

$lang['csv_user_import_repeated_identity'] = 'Ang linya [line] ay inuulit ang [column] mula sa linya [first].';

$lang['csv_user_import_unsupported_column'] = 'Hindi suportadong haligi ng CSV "[column]".';

$lang['csv_user_import_guide'] = 'Suriin ang format ng CSV at target na grupo bago mag-upload. Ang pag-import ay maaaring lumikha ng maraming account.';
