<?php


$lang["museumplus_configuration"]='MuseumPlusの設定';
$lang["museumplus_top_menu_title"]='MuseumPlus：無効な関連付け。';
$lang["museumplus_api_settings_header"]='APIの詳細';
$lang["museumplus_host"]='ホスト';
$lang["museumplus_host_api"]='APIホスト（API呼び出し専用。通常、上記と同じ）';
$lang["museumplus_application"]='アプリケーション名（新しい形式の M+ ホスト URL では不要）';
$lang["user"]='ユーザー';
$lang["museumplus_api_user"]='ユーザー';
$lang["password"]='パスワード';
$lang["museumplus_api_pass"]='パスワード';
$lang["museumplus_RS_settings_header"]='ResourceSpaceの設定';
$lang["museumplus_mpid_field"]='MuseumPlus識別子（MpID）を保存するために使用されるメタデータフィールド。';
$lang["museumplus_module_name_field"]='MpIDが有効なモジュールの名前を保持するために使用されるメタデータフィールド。設定されていない場合、プラグインは「オブジェクト」モジュールの設定にフォールバックします。';
$lang["museumplus_secondary_links_field"]='他のモジュールへのセカンダリリンクを保持するために使用されるメタデータフィールド。ResourceSpaceは、各リンクに対してMuseumPlus URLを生成します。リンクには特別な構文形式があります：module_name:ID（例：「Object:1234」）。';
$lang["museumplus_object_details_title"]='MuseumPlusの詳細';
$lang["museumplus_script_header"]='スクリプト設定';
$lang["museumplus_last_run_date"]='スクリプトの最終実行';
$lang["museumplus_enable_script"]='MuseumPlusスクリプトを有効にする。';
$lang["museumplus_interval_run"]='スクリプトの実行間隔を英語で入力します（例：+1 day, +2 weeks, +1 fortnight）。空欄にすると、cron_copy_hitcount.php の実行時に毎回スクリプトが実行されます。';
$lang["museumplus_log_directory"]='スクリプトログを保存するディレクトリ。もし空欄であるか無効な場合、ログは記録されません。';
$lang["museumplus_integrity_check_field"]='整合性チェックフィールド';
$lang["museumplus_modules_configuration_header"]='モジュールの設定';
$lang["museumplus_module"]='モジュール';
$lang["museumplus_add_new_module"]='新しいMuseumPlusモジュールを追加する。';
$lang["museumplus_mplus_field_name"]='MuseumPlusのフィールド名';
$lang["museumplus_rs_field"]='ResourceSpaceのフィールド';
$lang["museumplus_view_in_museumplus"]='MuseumPlusで表示';
$lang["museumplus_confirm_delete_module_config"]='このモジュールの設定を削除してもよろしいですか？この操作は元に戻すことができません！';
$lang["museumplus_module_setup"]='モジュールのセットアップ';
$lang["museumplus_module_name"]='MuseumPlus モジュール名';
$lang["museumplus_mplus_id_field"]='MuseumPlus ID フィールド名';
$lang["museumplus_mplus_id_field_helptxt"]='空白のままにしておくと、テクニカルID \'__id\' (デフォルト) を使用します。';
$lang["museumplus_rs_uid_field"]='ResourceSpaceのUIDフィールド';
$lang["museumplus_applicable_resource_types"]='適用可能なリソースタイプ';
$lang["museumplus_field_mappings"]='MuseumPlus - ResourceSpace フィールドマッピング';
$lang["museumplus_add_mapping"]='マッピングを追加する';
$lang["museumplus_error_bad_conn_data"]='MuseumPlusの接続データが無効です。';
$lang["museumplus_error_unexpected_response"]='予期しない MuseumPlus の応答コードが受信されました - %code';
$lang["museumplus_error_no_data_found"]='このMpIDに対応するMuseumPlusのデータが見つかりませんでした - %mpid';
$lang["museumplus_warning_script_not_completed"]='警告：MuseumPlusスクリプトは、\'%script_last_ran\'以降完了していません。
後にスクリプトが正常に完了したことを通知された場合を除き、この警告を安全に無視できます。';
$lang["museumplus_error_script_failed"]='MuseumPlusスクリプトは、プロセスロックが設定されていたため実行に失敗しました。これは、前回の実行が完了しなかったことを示しています。
失敗した実行の後にロックを解除する必要がある場合は、以下のようにスクリプトを実行してください：
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='$cron機能を正常に実行するためには、$php_path構成オプションを設定する必要があります！';
$lang["museumplus_error_not_deleted_module_conf"]='要求されたモジュール構成を削除できません。';
$lang["museumplus_error_unknown_type_saved_config"]='\'museumplus_modules_saved_config\'は不明なタイプです！';
$lang["museumplus_error_invalid_association"]='モジュールの関連付けが無効です。正しいモジュールおよび/またはレコードIDが入力されていることを確認してください！';
$lang["museumplus_id_returns_multiple_records"]='複数のレコードが見つかりました - 代わりに技術IDを入力してください。';
$lang["museumplus_error_module_no_field_maps"]='MuseumPlusからデータを同期できません。理由：モジュール「%name」にフィールドマッピングが設定されていません。';
$lang["plugin-museumplus-title"]='MuseumPlus';
$lang["plugin-museumplus-desc"]='[高度] MuseumPlusのREST API (MpRIA)を使用してリソースメタデータを抽出することを許可します。';
$lang["page-title_museumplus_museumplus_object_details"] = 'MuseumPlus オブジェクト詳細';
$lang["page-title_museumplus_setup_module"] = 'MuseumPlusモジュールの設定';
$lang["page-title_museumplus_setup"] = 'MuseumPlusプラグインの設定';
