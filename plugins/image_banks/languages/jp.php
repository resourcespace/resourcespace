<?php


$lang["image_banks_configuration"]='画像バンク';
$lang["image_banks_search_image_banks_label"]='外部画像バンクを検索する';
$lang["image_banks_pixabay_api_key"]='APIキー';
$lang["image_banks_image_bank"]='画像バンク';
$lang["image_banks_create_new_resource"]='新しいリソースを作成する';
$lang["image_banks_provider_unmet_dependencies"]='プロバイダー \'%PROVIDER\' には未解決の依存関係があります！';
$lang["image_banks_provider_id_required"]='検索を完了するには、プロバイダーIDが必要です。';
$lang["image_banks_provider_not_found"]='IDを使用してプロバイダを特定できませんでした。';
$lang["image_banks_bad_request_title"]='不正なリクエスト';
$lang["image_banks_bad_request_detail"]='リクエストは \'%FILE\' で処理できませんでした。';
$lang["image_banks_unable_to_create_resource"]='新しいリソースを作成できません！';
$lang["image_banks_unable_to_upload_file"]='リソース＃%RESOURCEの外部画像バンクからファイルをアップロードできません。';
$lang["image_banks_try_again_later"]='後でもう一度お試しください。';
$lang["image_banks_warning"]='警告：';
$lang["image_banks_warning_rate_limit_almost_reached"]='プロバイダー \'%PROVIDER\' は、残り%RATE-LIMIT-REMAINING回の検索のみ許可します。この制限は%TIMEでリセットされます。';
$lang["image_banks_try_something_else"]='別のものを試してみてください。';
$lang["image_banks_error_detail_curl"]='php-curlパッケージがインストールされていません。';
$lang["image_banks_local_download_attempt"]='ユーザーは、許可されたプロバイダーの一部ではないシステムを指定して、ImageBankプラグインを使用して\'%FILE\'をダウンロードしようとしました。';
$lang["image_banks_bad_file_create_attempt"]='ユーザーは、許可されたプロバイダーの一部ではないシステムを指定して、ImageBankプラグインを使用して\'%FILE\'ファイルを使用したリソースを作成しようとしました。';
$lang["image_banks_shutterstock_token"]='Shutterstockトークン (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>生成</a>)';
$lang["image_banks_shutterstock_result_limit"]='結果の制限（無料アカウントの場合、最大1000件）';
$lang["image_banks_shutterstock_id"]='Shutterstockの画像ID';
$lang["image_banks_createdfromimagebanks"]='画像バンクプラグインから作成されました。';
$lang["image_banks_image_bank_source"]='画像バンクソース';
$lang["image_banks_label_resourcespace_instances_cfg"]='インスタンスアクセス (形式: i18n名|ベースURL|ユーザー名|キー|設定)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE サイズ';
$lang["image_banks_label_select_providers"]='アクティブなプロバイダーを選択';
$lang["image_banks_view_on_provider_system"]='%PROVIDER システムで表示';
$lang["image_banks_system_unmet_dependencies"]='ImageBanksプラグインには未解決のシステム依存関係があります！';
$lang["image_banks_error_generic_parse"]='プロバイダーの設定を解析できません（マルチインスタンス用）';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='\'%PROVIDER\'（プロバイダー）インスタンスの無効な構成形式';
$lang["image_banks_error_bad_url_scheme"]='\'%PROVIDER\' (プロバイダー) インスタンスに無効なURLスキームが見つかりました';
$lang["image_banks_error_unexpected_response"]='申し訳ありませんが、プロバイダーから予期しない応答がありました。詳細な調査についてはシステム管理者に連絡してください（デバッグログを参照）。';
$lang["plugin-image_banks-title"]='画像バンク';
$lang["plugin-image_banks-desc"]='ユーザーが外部のイメージバンクを選択して検索できるようにします。ユーザーは、返された結果に基づいて新しいリソースをダウンロードまたは作成できます。';
$lang["page-title_image_banks_download"] = 'リソースをダウンロード';
$lang["page-title_image_banks_search"] = '検索';
$lang["page-title_image_banks_setup"] = '画像バンクプラグインの設定';
$lang["page-title_image_banks_shutterstock_license"] = 'Shutterstock画像を表示';
$lang["page-title_image_banks_view"] = 'リソースを表示';

$lang['image_banks_attribution'] = '%SOURCE の %AUTHOR による写真';
$lang['image_banks_unsplash_key_required'] = 'Unsplash には有効なサーバー側アクセスキーが必要です。';
$lang['image_banks_unsplash_unavailable'] = 'Unsplash の検索は現在利用できません。';
$lang['image_banks_unsplash_key'] = 'Unsplash アプリケーションアクセスキー';
$lang['image_banks_unsplash_setup'] = 'アクセスキーを入力し、上部で Unsplash を選択します。保存されたキーを保持するにはフィールドを空白のままにしてください。ダウンロードするには Unsplash で結果を開きます。';
$lang['image_banks_openverse_unavailable'] = 'Openverse の検索は現在利用できません。';
$lang['image_banks_openverse_source'] = 'Openverse ソース';
$lang['image_banks_openverse_all_sources'] = 'すべてのソース';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons（インポート対応）';
$lang['image_banks_import_resource'] = 'インポート';
$lang['image_banks_openverse_setup'] = '上部で Openverse を選択して、オープンライセンスの画像を検索します。Wikimedia Commons の対応写真はインポート可能です。他の結果は Openverse で開きます。';
$lang['image_banks_license_record_failed'] = 'リソースは作成されましたが、そのライセンスを記録できませんでした。';

$lang['image_banks_openverse_licence'] = 'Openverse ライセンス';
$lang['image_banks_openverse_commercial'] = '商用利用可能';
$lang['image_banks_openverse_all_licences'] = 'すべてのライセンス';
$lang['image_banks_importing_resource'] = 'リソースをインポート中';
$lang['image_banks_import_all'] = 'このページのすべてをインポート';
$lang['image_banks_importing_page'] = '画像 %CURRENT% / %TOTAL% をインポート中';
$lang['image_banks_import_summary'] = 'インポート済み: %IMPORTED%。失敗: %FAILED%。';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstockには有効なアクセストークンが必要です。';
