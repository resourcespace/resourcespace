<?php
$lang['system_export_tar_unavailable'] = '文件存储导出需要 PHP 进程执行、GNU tar 或 bsdtar 以及可读的文件存储。';
$lang['system_export_sql_unavailable'] = '数据库预检失败。请检查 PHP 进程执行、配置的 MySQL 工具目录以及数据库连接和导出权限。';
$lang['system_export_failed'] = '系统导出失败。请检查活动日志及服务器的导出工具和权限。';
$lang['system_export_incomplete'] = '系统导出在开始 [filename] 后失败。请丢弃此下载并重试导出。详情请查看活动日志。';
$lang['system_export_failure_notice'] = '如果导出在下载开始后失败，ResourceSpace 会发送消息通知您不完整的文件。';
$lang['system_export_started'] = '系统导出已启动';
$lang['plugin-system_export-title'] = '系统导出';
$lang['plugin-system_export-desc'] = '以 TAR 格式流式传输文件存储，以 SQL 格式流式传输数据库，无需暂存文件。';

$lang['system_export_title'] = '系统导出';
$lang['system_export_intro'] = '将文件存储导出为 TAR 归档，将数据库导出为单独的 SQL 转储。';
$lang['system_export_filestore'] = '文件存储';
$lang['system_export_database'] = '数据库';
$lang['system_export_download_all'] = '下载整个文件存储';
$lang['system_export_download_sql'] = '下载 SQL 转储';
$lang['system_export_folder_downloads'] = '按顶级文件夹下载';
$lang['system_export_root_files'] = '文件存储根目录的文件和链接';
$lang['system_export_estimate_sizes'] = '估算文件存储大小';
$lang['system_export_estimate_starting'] = '正在估算文件存储大小。扫描文件存储可能需要一些时间。';
$lang['system_export_estimate_progress'] = '正在扫描 [folder]。目前已计数 [count] 个文件（[size]）。';
$lang['system_export_size_note'] = '大小为 TAR 开销之前的文件内容总量。计算时会扫描文件存储。';
$lang['system_export_retry_note'] = '如果下载中断，请重试受影响的归档。将所有文件夹归档和根文件归档解压到同一目录。';
$lang['system_export_filestore_note'] = '顶层 tmp 文件夹被排除。符号链接作为链接归档。';
$lang['system_export_snapshot_note'] = '文件存储和数据库下载是分开的。暂停写入和后台任务以确保备份一致性。';
