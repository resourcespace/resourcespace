<?php
$lang['system_export_title'] = 'Sistem Dışa Aktarımı';
$lang['system_export_intro'] = 'Filestore\'u TAR arşivi olarak ve veritabanını ayrı bir SQL dökümü olarak dışa aktarın.';
$lang['system_export_filestore'] = 'Filestore';
$lang['system_export_database'] = 'Veritabanı';
$lang['system_export_download_all'] = 'Tüm filestore\'u indir';
$lang['system_export_download_sql'] = 'SQL dökümünü indir';
$lang['system_export_folder_downloads'] = 'Üst düzey klasöre göre indir';

$lang['system_export_root_files'] = 'Dosya deposu kökündeki dosyalar ve bağlantılar';
$lang['system_export_estimate_sizes'] = 'Dosya deposu boyutlarını tahmin et';
$lang['system_export_estimate_starting'] = 'Dosya deposu boyutları tahmin ediliyor. Dosya deposunu taramak biraz zaman alabilir.';
$lang['system_export_estimate_progress'] = '[folder] taranıyor. Şimdiye kadar [count] dosya sayıldı ([size]).';
$lang['system_export_size_note'] = 'Boyutlar, TAR ek yükü öncesi toplam dosya içeriğidir. Bunları hesaplamak dosya deposunu tarar.';
$lang['system_export_retry_note'] = 'Bir indirme kesilirse, etkilenen arşivi yeniden deneyin. Tüm klasör arşivlerini ve kök dosyalar arşivini aynı dizine çıkarın.';
$lang['system_export_filestore_note'] = 'En üst düzey tmp klasörü hariç tutulur. Sembolik bağlantılar bağlantı olarak arşivlenir.';
$lang['system_export_snapshot_note'] = 'Dosya deposu ve veritabanı indirmeleri ayrıdır. Tutarlı bir yedek için yazmaları ve arka plan işleri duraklatın.';
$lang['system_export_tar_unavailable'] = 'Dosya deposu dışa aktarımı PHP işlem yürütme, GNU tar veya bsdtar ve okunabilir bir dosya deposu gerektirir.';
$lang['system_export_sql_unavailable'] = 'Veritabanı ön kontrolü başarısız oldu. PHP işlem yürütmesini, yapılandırılmış MySQL yardımcı programları dizinini ve veritabanı bağlantısı ile döküm izinlerini kontrol edin.';
$lang['system_export_failed'] = 'Sistem dışa aktarımı başarısız oldu. Etkinlik günlüğünü ve sunucunun dışa aktarma yardımcı programları ile izinlerini kontrol edin.';
$lang['system_export_incomplete'] = 'Sistem dışa aktarımı [filename] başladıktan sonra başarısız oldu. Bu indirmeyi iptal edin ve dışa aktarmayı yeniden deneyin. Ayrıntılar için etkinlik günlüğünü kontrol edin.';
$lang['system_export_failure_notice'] = 'İndirme başladıktan sonra dışa aktarma başarısız olursa, ResourceSpace tamamlanmamış dosyayı belirten bir mesaj gönderecektir.';
$lang['system_export_started'] = 'Sistem dışa aktarımı başladı';
$lang['plugin-system_export-title'] = 'Sistem Dışa Aktarımı';
$lang['plugin-system_export-desc'] = 'Dosya deposunu TAR olarak ve veritabanını SQL olarak dosya hazırlamadan aktarır.';
