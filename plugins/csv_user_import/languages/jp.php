<?php

$lang["csv_user_import_batch_user_import"] = 'ユーザー一括インポート';
$lang["csv_user_import_import"] = 'インポート';
$lang["csv_user_import"] = 'CSVユーザーインポート';
$lang["csv_user_import_intro"] = 'この機能を使用して、一括でユーザーをResourceSpaceにインポートできます。CSVファイルのフォーマットに注意し、以下の標準に従ってください。';
$lang["csv_user_import_upload_file"] = 'ファイルを選択してください。';
$lang["csv_user_import_processing_file"] = 'ファイルを処理中...';
$lang["csv_user_import_error_found"] = 'エラーが見つかりました - 中止します。';
$lang["csv_user_import_move_upload_file_failure"] = 'アップロードされたファイルを移動中にエラーが発生しました。再度お試しいただくか、管理者にお問い合わせください。';
$lang["csv_user_import_condition1"] = 'CSVファイルがUTF-8でエンコードされていることを確認してください。';
$lang["csv_user_import_condition2"] = 'CSVファイルにはヘッダー行が必要です。';
$lang["csv_user_import_condition3"] = 'コンマ( , )を含む値がある列については、タイプをテキストにフォーマットして、引用符(" ")を追加する必要がないようにしてください。.csvファイルとして保存する場合は、テキストタイプのセルを引用符で囲むオプションを確認してください。';
$lang["csv_user_import_condition4"] = '必須の列名：username, email。任意の列名：password, fullname, account_expires, comments, ip_restrict, lang。';
$lang["csv_user_import_condition5"] = 'lang 列がない場合や値が空の場合は、$defaultlanguage で設定した言語が使用されます。';
$lang["plugin-csv_user_import-title"] = 'CSVユーザーインポート';
$lang["plugin-csv_user_import-desc"] = '[高度] 事前にフォーマットされたCSVファイルに基づいてユーザーのバッチをインポートする機能を提供します';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSVユーザーインポート';

$lang['csv_user_import_repeated_identity'] = '行[line]は行[first]の[column]を繰り返しています。';

$lang['csv_user_import_unsupported_column'] = 'サポートされていないCSV列「[column]」です。';

$lang['csv_user_import_guide'] = 'アップロード前にCSV形式と対象グループを確認してください。インポートにより複数のアカウントが作成される場合があります。';
