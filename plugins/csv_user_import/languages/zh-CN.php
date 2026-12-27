<?php

$lang["csv_user_import_batch_user_import"] = '批量用户导入';
$lang["csv_user_import_import"] = '导入 (Dǎo rù)';
$lang["csv_user_import"] = 'CSV用户导入';
$lang["csv_user_import_intro"] = '使用此功能将一批用户导入到ResourceSpace。请注意您的CSV文件格式并遵循以下标准：';
$lang["csv_user_import_upload_file"] = '请选择文件。';
$lang["csv_user_import_processing_file"] = '处理文件中...';
$lang["csv_user_import_error_found"] = '发现错误 - 中止操作';
$lang["csv_user_import_move_upload_file_failure"] = '上传文件时出现错误。请重试或联系管理员。';
$lang["csv_user_import_condition1"] = '请确保CSV文件使用UTF-8编码。';
$lang["csv_user_import_condition2"] = 'CSV文件必须有标题行。';
$lang["csv_user_import_condition3"] = '包含逗号（，）的值的列，请确保将其格式化为文本类型，以便无需添加引号（""）。保存为 .csv 文件时，请确保选中引用文本类型单元格的选项。';
$lang["csv_user_import_condition4"] = '必填列名：username, email。可选列名：password, fullname, account_expires, comments, ip_restrict, lang。';
$lang["csv_user_import_condition5"] = '如果没有 lang 列或该列的值为空，则使用 $defaultlanguage 设置的语言。';
$lang["plugin-csv_user_import-title"] = 'CSV用户导入';
$lang["plugin-csv_user_import-desc"] = '[高级] 提供基于预格式化的CSV文件批量导入用户的功能';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV 用户导入';

$lang['csv_user_import_repeated_identity'] = '第 [line] 行重复了第 [first] 行的 [column]。';

$lang['csv_user_import_unsupported_column'] = '不支持的 CSV 列 "[column]"。';

$lang['csv_user_import_guide'] = '上传前请检查CSV格式和目标组。导入可能会创建多个账户。';
