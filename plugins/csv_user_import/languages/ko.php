<?php

$lang["csv_user_import_batch_user_import"] = '일괄 사용자 가져오기';
$lang["csv_user_import_import"] = '가져오기';
$lang["csv_user_import"] = 'CSV 사용자 가져오기';
$lang["csv_user_import_intro"] = '이 기능을 사용하여 ResourceSpace에 사용자 일괄 가져오기를 수행하십시오. CSV 파일의 형식에 주의하고 아래 표준을 따르십시오:';
$lang["csv_user_import_upload_file"] = '파일 선택';
$lang["csv_user_import_processing_file"] = '파일 처리 중...';
$lang["csv_user_import_error_found"] = '오류가 발견되었습니다 - 중단합니다';
$lang["csv_user_import_move_upload_file_failure"] = '업로드된 파일을 이동하는 중 오류가 발생했습니다. 다시 시도하거나 관리자에게 문의하십시오.';
$lang["csv_user_import_condition1"] = 'CSV 파일이 UTF-8로 인코딩되었는지 확인하세요';
$lang["csv_user_import_condition2"] = 'CSV 파일에는 헤더 행이 있어야 합니다';
$lang["csv_user_import_condition3"] = '값에 쉼표( , )가 포함될 열은 텍스트 형식으로 설정하여 따옴표("")를 추가할 필요가 없도록 하십시오. .csv 파일로 저장할 때 텍스트 형식 셀에 따옴표를 추가하는 옵션을 선택했는지 확인하십시오';
$lang["csv_user_import_condition4"] = '필수 열: username, email. 선택 열: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'lang 열이 없거나 비어 있으면 $defaultlanguage에 설정된 언어를 사용합니다.';
$lang["plugin-csv_user_import-title"] = 'CSV 사용자 가져오기';
$lang["plugin-csv_user_import-desc"] = '[고급] 사전 형식화된 CSV 파일을 기반으로 사용자 일괄 가져오기 기능 제공';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV 사용자 가져오기';

$lang['csv_user_import_repeated_identity'] = '[line]행이 [first]행의 [column]을(를) 반복합니다.';

$lang['csv_user_import_unsupported_column'] = '지원되지 않는 CSV 열 "[column]"입니다.';

$lang['csv_user_import_guide'] = '업로드 전에 CSV 형식과 대상 그룹을 확인하세요. 가져오기는 여러 계정을 생성할 수 있습니다.';
