<?php


$lang["csv_user_import_batch_user_import"] = '批次用戶匯入';
$lang["csv_user_import_import"] = '匯入';
$lang["csv_user_import"] = 'CSV 用戶匯入';
$lang["csv_user_import_intro"] = '使用此功能來批次匯入用戶到 ResourceSpace。請密切注意您的 CSV 檔案格式，並遵循以下標準：';
$lang["csv_user_import_upload_file"] = '選擇檔案';
$lang["csv_user_import_processing_file"] = '處理中...';
$lang["csv_user_import_error_found"] = '發現錯誤 - 中止';
$lang["csv_user_import_move_upload_file_failure"] = '移動上傳檔案時發生錯誤。請再試一次或聯絡管理員。';
$lang["csv_user_import_condition1"] = '確保 CSV 檔案使用 UTF-8 編碼';
$lang["csv_user_import_condition2"] = 'CSV 檔案必須有標題列';
$lang["csv_user_import_condition3"] = '包含逗號( , )的欄位，請確保格式為文字類型，這樣就不需要加引號("")。儲存為 .csv 檔案時，請確保勾選引號包住文字的選項';
$lang["csv_user_import_condition4"] = '必填欄名：username, email。選填欄名：password, fullname, account_expires, comments, ip_restrict, lang。';
$lang["csv_user_import_condition5"] = '若沒有 lang 欄或該欄的值為空白，系統會使用 $defaultlanguage 設定的語言。';
$lang["page-title_csv_user_import_csv_user_import"] = 'CSV 用戶匯入';

$lang['plugin-csv_user_import-title'] = 'CSV 使用者匯入';
$lang['plugin-csv_user_import-desc'] = '提供根據預先格式化的 CSV 檔案批次匯入使用者的功能';

$lang['csv_user_import_repeated_identity'] = '第 [line] 行重複了第 [first] 行的 [column]。';

$lang['csv_user_import_unsupported_column'] = '不支援的 CSV 欄位 "[column]"。';

$lang['csv_user_import_guide'] = '上傳前請檢查CSV格式及目標群組。匯入可能會建立多個帳號。';
