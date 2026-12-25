<?php


$lang["museumplus_configuration"] = 'MuseumPlus 設定';
$lang["museumplus_top_menu_title"] = 'MuseumPlus：無效的關聯';
$lang["museumplus_api_settings_header"] = 'API 詳細資料';
$lang["museumplus_host"] = '主機';
$lang["museumplus_host_api"] = 'API 主機（僅用於 API 呼叫；通常與上述相同）';
$lang["museumplus_application"] = '應用程式名稱（較新的 M+ Host URL 不需要）';
$lang["user"] = '使用者';
$lang["museumplus_api_user"] = '使用者';
$lang["password"] = '密碼';
$lang["museumplus_api_pass"] = '密碼';
$lang["museumplus_RS_settings_header"] = 'ResourceSpace 設定';
$lang["museumplus_mpid_field"] = '用於儲存 MuseumPlus 識別碼（MpID）的元資料欄位';
$lang["museumplus_module_name_field"] = '用於儲存模組名稱的元資料欄位，該名稱對應 MpID 的有效性。如果未設定，插件將回退到 "Object" 模組設定。';
$lang["museumplus_secondary_links_field"] = '用於儲存其他模組的次要連結的元資料欄位。ResourceSpace 將為每個連結產生一個 MuseumPlus URL。連結將具有特殊語法格式：module_name:ID（例如 "Object:1234"）';
$lang["museumplus_object_details_title"] = 'MuseumPlus 詳細資料';
$lang["museumplus_script_header"] = '腳本設定';
$lang["museumplus_last_run_date"] = '腳本上次執行';
$lang["museumplus_enable_script"] = '啟用 MuseumPlus 腳本';
$lang["museumplus_interval_run"] = '請用英文輸入指令碼的執行間隔（例如 +1 day, +2 weeks, +1 fortnight）。若留空，每次執行 cron_copy_hitcount.php 時都會執行此指令碼。';
$lang["museumplus_log_directory"] = '存放腳本日誌的目錄。如果留空或無效，則不會記錄日誌。';
$lang["museumplus_integrity_check_field"] = '完整性檢查欄位';
$lang["museumplus_modules_configuration_header"] = '模組設定';
$lang["museumplus_module"] = '模組';
$lang["museumplus_add_new_module"] = '新增 MuseumPlus 模組';
$lang["museumplus_mplus_field_name"] = 'MuseumPlus 欄位名稱';
$lang["museumplus_rs_field"] = 'ResourceSpace 欄位';
$lang["museumplus_view_in_museumplus"] = '在 MuseumPlus 中查看';
$lang["museumplus_confirm_delete_module_config"] = '確定要刪除此模組設定嗎？此操作無法還原！';
$lang["museumplus_module_setup"] = '模組設定';
$lang["museumplus_module_name"] = 'MuseumPlus 模組名稱';
$lang["museumplus_mplus_id_field"] = 'MuseumPlus ID 欄位名稱';
$lang["museumplus_mplus_id_field_helptxt"] = '留空以使用技術ID \'__id\'（預設）';
$lang["museumplus_rs_uid_field"] = 'ResourceSpace UID 欄位';
$lang["museumplus_applicable_resource_types"] = '適用的資源類型';
$lang["museumplus_field_mappings"] = 'MuseumPlus - ResourceSpace 欄位映射';
$lang["museumplus_add_mapping"] = '新增映射';
$lang["museumplus_error_bad_conn_data"] = 'MuseumPlus 連線資料無效';
$lang["museumplus_error_unexpected_response"] = '收到意外的 MuseumPlus 回應碼 - %code';
$lang["museumplus_error_no_data_found"] = '在 MuseumPlus 中未找到此 MpID 的資料 - %mpid';
$lang["museumplus_warning_script_not_completed"] = '警告：自「%script_last_ran」以來，MuseumPlus 指令碼一直未執行完畢。
只有在之後收到指令碼成功執行完畢的通知時，才可安心忽略此警告。';
$lang["museumplus_error_script_failed"] = '由於程序鎖仍存在，MuseumPlus 指令碼無法執行。這表示上一次執行尚未完成。
若上一次執行失敗且需要清除鎖定，請執行以下指令：
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"] = '$php_path 配置選項必須設定，才能成功運行排程！';
$lang["museumplus_error_not_deleted_module_conf"] = '無法刪除請求的模組配置。';
$lang["museumplus_error_unknown_type_saved_config"] = '\'museumplus_modules_saved_config\' 的類型未知！';
$lang["museumplus_error_invalid_association"] = '模組關聯無效。請確保已輸入正確的模組和／或記錄ID！';
$lang["museumplus_id_returns_multiple_records"] = '找到多個記錄 - 請輸入技術ID';
$lang["museumplus_error_module_no_field_maps"] = '無法同步MuseumPlus的資料。原因：模組 \'%name\' 未配置欄位映射。';
$lang["page-title_museumplus_museumplus_object_details"] = 'MuseumPlus 物件詳情';
$lang["page-title_museumplus_setup_module"] = '設定MuseumPlus模組';
$lang["page-title_museumplus_setup"] = '設定MuseumPlus外掛';

$lang['plugin-museumplus-title'] = 'MuseumPlus';
$lang['plugin-museumplus-desc'] = '允許使用其 REST API (MpRIA) 從 MuseumPlus 擷取資源的元資料。';
