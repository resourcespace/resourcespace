<?php
$lang['system_export_title'] = 'System Export';
$lang['system_export_intro'] = 'Файловое хранилище экспортируется в архив TAR, а база данных — в отдельный дамп SQL.';
$lang['system_export_filestore'] = 'Filestore';
$lang['system_export_database'] = 'Database';
$lang['system_export_download_all'] = 'Download entire filestore';
$lang['system_export_download_sql'] = 'Download SQL dump';
$lang['system_export_folder_downloads'] = 'Скачать по папкам верхнего уровня';
$lang['system_export_root_files'] = 'Файлы и ссылки в корне файлового хранилища';
$lang['system_export_estimate_sizes'] = 'Estimate filestore sizes';
$lang['system_export_estimate_starting'] = 'Оценивается размер файлового хранилища. Сканирование может занять некоторое время.';
$lang['system_export_estimate_progress'] = 'Сканируется папка [folder]. Файлов подсчитано: [count] ([size]).';
$lang['system_export_size_note'] = 'Указан суммарный размер содержимого файлов без учёта служебных данных TAR. Для расчёта сканируется файловое хранилище.';
$lang['system_export_retry_note'] = 'Если загрузка прервалась, скачайте соответствующий архив заново. Распакуйте все архивы папок и архив файлов корневой папки в один каталог.';
$lang['system_export_filestore_note'] = 'Папка tmp верхнего уровня исключена. Символические ссылки сохраняются в архиве как ссылки.';

$lang['system_export_snapshot_note'] = 'Загрузки файлового хранилища и базы данных выполняются отдельно. Приостановите запись и фоновые задачи для создания согласованной резервной копии.';
$lang['system_export_tar_unavailable'] = 'Экспорт файлового хранилища требует выполнения PHP-процесса, GNU tar или bsdtar, а также доступного для чтения файлового хранилища.';
$lang['system_export_sql_unavailable'] = 'Проверка базы данных не удалась. Проверьте выполнение PHP-процесса, настроенный каталог утилит MySQL, а также подключение к базе данных и права на дамп.';
$lang['system_export_failed'] = 'Экспорт системы не удался. Проверьте журнал активности и утилиты экспорта сервера, а также права доступа.';
$lang['system_export_incomplete'] = 'Экспорт системы не удался после начала загрузки [filename]. Отмените эту загрузку и повторите экспорт. Проверьте журнал активности для подробностей.';
$lang['system_export_failure_notice'] = 'Если экспорт не удался после начала загрузки, ResourceSpace отправит вам сообщение с указанием неполного файла.';
$lang['system_export_started'] = 'Экспорт системы запущен';
$lang['plugin-system_export-title'] = 'Системный экспорт';
$lang['plugin-system_export-desc'] = 'Передаёт файловое хранилище в формате TAR и базу данных в формате SQL без промежуточных файлов.';
