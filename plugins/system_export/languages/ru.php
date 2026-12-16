<?php
$lang['system_export_title'] = 'System Export';
$lang['system_export_intro'] = 'Export the filestore as a TAR archive and the database as a separate SQL dump.';
$lang['system_export_filestore'] = 'Filestore';
$lang['system_export_database'] = 'Database';
$lang['system_export_download_all'] = 'Download entire filestore';
$lang['system_export_download_sql'] = 'Download SQL dump';
$lang['system_export_folder_downloads'] = 'Download by top-level folder';
$lang['system_export_root_files'] = 'Files and links at the filestore root';
$lang['system_export_estimate_sizes'] = 'Estimate filestore sizes';
$lang['system_export_estimate_starting'] = 'Estimating filestore sizes. Scanning the filestore can take a while.';
$lang['system_export_estimate_progress'] = 'Scanning [folder]. Counted [count] files so far ([size]).';
$lang['system_export_size_note'] = 'Sizes are the total file contents before TAR overhead. Calculating them scans the filestore.';
$lang['system_export_retry_note'] = 'If a download is interrupted, retry the affected archive. Extract all folder archives and the root files archive into the same directory.';
$lang['system_export_filestore_note'] = 'The top-level tmp folder is excluded. Symbolic links are archived as links.';

$lang['system_export_snapshot_note'] = 'Загрузки файлового хранилища и базы данных выполняются отдельно. Приостановите запись и фоновые задачи для создания согласованной резервной копии.';
$lang['system_export_tar_unavailable'] = 'Экспорт файлового хранилища требует выполнения PHP-процесса, GNU tar или bsdtar, а также доступного для чтения файлового хранилища.';
$lang['system_export_sql_unavailable'] = 'Проверка базы данных не удалась. Проверьте выполнение PHP-процесса, настроенный каталог утилит MySQL, а также подключение к базе данных и права на дамп.';
$lang['system_export_failed'] = 'Экспорт системы не удался. Проверьте журнал активности и утилиты экспорта сервера, а также права доступа.';
$lang['system_export_incomplete'] = 'Экспорт системы не удался после начала загрузки [filename]. Отмените эту загрузку и повторите экспорт. Проверьте журнал активности для подробностей.';
$lang['system_export_failure_notice'] = 'Если экспорт не удался после начала загрузки, ResourceSpace отправит вам сообщение с указанием неполного файла.';
$lang['system_export_started'] = 'Экспорт системы запущен';
$lang['plugin-system_export-title'] = 'Системный экспорт';
$lang['plugin-system_export-desc'] = 'Передаёт файловое хранилище в формате TAR и базу данных в формате SQL без промежуточных файлов.';
