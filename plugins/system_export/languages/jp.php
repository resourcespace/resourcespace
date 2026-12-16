<?php
$lang['system_export_filestore_note'] = '最上位のtmpフォルダーは除外されます。シンボリックリンクはリンクとしてアーカイブされます。';
$lang['system_export_snapshot_note'] = 'ファイルストアとデータベースのダウンロードは別々です。整合性のあるバックアップのために書き込みとバックグラウンドジョブを一時停止してください。';
$lang['system_export_tar_unavailable'] = 'ファイルストアのエクスポートにはPHPプロセスの実行、GNU tarまたはbsdtar、および読み取り可能なファイルストアが必要です。';
$lang['system_export_sql_unavailable'] = 'データベースの事前チェックに失敗しました。PHPプロセスの実行、設定されたMySQLユーティリティディレクトリ、データベース接続およびダンプ権限を確認してください。';
$lang['system_export_failed'] = 'システムエクスポートに失敗しました。アクティビティログとサーバーのエクスポートユーティリティおよび権限を確認してください。';
$lang['system_export_incomplete'] = '[filename]の開始後にシステムエクスポートが失敗しました。このダウンロードを破棄し、エクスポートを再試行してください。詳細はアクティビティログを確認してください。';
$lang['system_export_failure_notice'] = 'ダウンロード開始後にエクスポートが失敗した場合、ResourceSpaceは不完全なファイルを特定するメッセージを送信します。';
$lang['system_export_started'] = 'システムエクスポートを開始しました';
$lang['plugin-system_export-title'] = 'システムエクスポート';
$lang['plugin-system_export-desc'] = 'ファイルをステージングせずにファイルストアをTARとして、データベースをSQLとしてストリームします。';

$lang['system_export_title'] = 'システムエクスポート';
$lang['system_export_intro'] = 'ファイルストアをTARアーカイブとして、データベースを別のSQLダンプとしてエクスポートします。';
$lang['system_export_filestore'] = 'ファイルストア';
$lang['system_export_database'] = 'データベース';
$lang['system_export_download_all'] = 'ファイルストア全体をダウンロード';
$lang['system_export_download_sql'] = 'SQLダンプをダウンロード';
$lang['system_export_folder_downloads'] = 'トップレベルフォルダーごとにダウンロード';
$lang['system_export_root_files'] = 'ファイルストアのルートにあるファイルとリンク';
$lang['system_export_estimate_sizes'] = 'ファイルストアのサイズを推定';
$lang['system_export_estimate_starting'] = 'ファイルストアのサイズを推定中。ファイルストアのスキャンには時間がかかる場合があります。';
$lang['system_export_estimate_progress'] = '[folder]をスキャン中。これまでに[count]ファイルをカウントしました（[size]）。';
$lang['system_export_size_note'] = 'サイズはTARのオーバーヘッド前のファイル内容の合計です。計算にはファイルストアのスキャンが必要です。';
$lang['system_export_retry_note'] = 'ダウンロードが中断された場合は、影響を受けたアーカイブを再試行してください。すべてのフォルダーアーカイブとルートファイルのアーカイブを同じディレクトリに展開してください。';
