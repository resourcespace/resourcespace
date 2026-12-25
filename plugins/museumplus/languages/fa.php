<?php


$lang["museumplus_configuration"]='پیکربندی MuseumPlus';
$lang["museumplus_top_menu_title"]='MuseumPlus: ارتباطات نامعتبر';
$lang["museumplus_api_settings_header"]='جزئیات API';
$lang["museumplus_host"]='میزبان';
$lang["museumplus_host_api"]='میزبان API (فقط برای تماس‌های API؛ معمولاً همانند بالا)';
$lang["museumplus_application"]='نام برنامه (برای نشانی‌های جدیدتر سرور M+ لازم نیست)';
$lang["user"]='کاربر';
$lang["museumplus_api_user"]='کاربر';
$lang["password"]='رمز عبور';
$lang["museumplus_api_pass"]='رمز عبور';
$lang["museumplus_RS_settings_header"]='تنظیمات ResourceSpace';
$lang["museumplus_mpid_field"]='فیلد فراداده برای ذخیره شناسه MuseumPlus (MpID) استفاده می‌شود';
$lang["museumplus_module_name_field"]='فیلد متادیتا برای نگهداری نام ماژول‌هایی که MpID برای آن‌ها معتبر است استفاده می‌شود. اگر تنظیم نشده باشد، افزونه به پیکربندی ماژول "Object" بازمی‌گردد.';
$lang["museumplus_secondary_links_field"]='فیلد فراداده‌ای که برای نگهداری لینک‌های ثانویه به ماژول‌های دیگر استفاده می‌شود. ResourceSpace برای هر یک از لینک‌ها یک URL MuseumPlus تولید خواهد کرد. لینک‌ها دارای یک قالب نحوی خاص خواهند بود: module_name:ID (مثلاً "Object:1234")';
$lang["museumplus_object_details_title"]='جزئیات MuseumPlus';
$lang["museumplus_script_header"]='تنظیمات اسکریپت';
$lang["museumplus_last_run_date"]='آخرین اجرای اسکریپت';
$lang["museumplus_enable_script"]='فعال کردن اسکریپت MuseumPlus';
$lang["museumplus_interval_run"]='فاصلهٔ بین اجراهای اسکریپت را به انگلیسی وارد کنید (برای مثال +1 day, +2 weeks, +1 fortnight). اگر این فیلد خالی باشد، اسکریپت با هر بار اجرای cron_copy_hitcount.php اجرا می‌شود.';
$lang["museumplus_log_directory"]='دایرکتوری برای ذخیره لاگ‌های اسکریپت. اگر این قسمت خالی بماند یا نامعتبر باشد، هیچ لاگی ذخیره نخواهد شد.';
$lang["museumplus_integrity_check_field"]='فیلد بررسی یکپارچگی';
$lang["museumplus_modules_configuration_header"]='پیکربندی ماژول‌ها';
$lang["museumplus_module"]='ماژول';
$lang["museumplus_add_new_module"]='افزودن ماژول جدید MuseumPlus';
$lang["museumplus_mplus_field_name"]='نام فیلد MuseumPlus';
$lang["museumplus_rs_field"]='فیلد ResourceSpace';
$lang["museumplus_view_in_museumplus"]='مشاهده در MuseumPlus';
$lang["museumplus_confirm_delete_module_config"]='آیا مطمئن هستید که می‌خواهید این پیکربندی ماژول را حذف کنید؟ این عمل قابل بازگشت نیست!';
$lang["museumplus_module_setup"]='راه‌اندازی ماژول';
$lang["museumplus_module_name"]='نام ماژول MuseumPlus';
$lang["museumplus_mplus_id_field"]='نام فیلد شناسه MuseumPlus';
$lang["museumplus_mplus_id_field_helptxt"]='خالی بگذارید تا از شناسه فنی \'__id\' (پیش‌فرض) استفاده شود';
$lang["museumplus_rs_uid_field"]='فیلد UID ResourceSpace';
$lang["museumplus_applicable_resource_types"]='نوع(های) منبع قابل اعمال';
$lang["museumplus_field_mappings"]='موزه‌پلاس - نگاشت فیلدهای ResourceSpace';
$lang["museumplus_add_mapping"]='افزودن نگاشت';
$lang["museumplus_error_bad_conn_data"]='داده‌های اتصال MuseumPlus نامعتبر است';
$lang["museumplus_error_unexpected_response"]='کد پاسخ غیرمنتظره MuseumPlus دریافت شد - %code';
$lang["museumplus_error_no_data_found"]='هیچ داده‌ای در MuseumPlus برای این MpID یافت نشد - %mpid';
$lang["museumplus_warning_script_not_completed"]='هشدار: اسکریپت MuseumPlus از زمان \'%script_last_ran\' تکمیل نشده است. شما می‌توانید این هشدار را تنها در صورتی نادیده بگیرید که پس از آن اعلان تکمیل موفقیت‌آمیز اسکریپت را دریافت کرده باشید.';
$lang["museumplus_error_script_failed"]='اسکریپت MuseumPlus به دلیل وجود قفل فرآیند اجرا نشد. این نشان می‌دهد که اجرای قبلی کامل نشده است.  
اگر نیاز دارید قفل را پس از یک اجرای ناموفق پاک کنید، اسکریپت را به صورت زیر اجرا کنید:  
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='گزینه پیکربندی $php_path باید تنظیم شود تا عملکرد کرون به‌طور موفقیت‌آمیز اجرا شود!';
$lang["museumplus_error_not_deleted_module_conf"]='قادر به حذف پیکربندی ماژول درخواست شده نیست.';
$lang["museumplus_error_unknown_type_saved_config"]='\'پیکربندی ذخیره شده \'museumplus_modules\' از نوع ناشناخته است!';
$lang["museumplus_error_invalid_association"]='ارتباط ماژول(های) نامعتبر. لطفاً مطمئن شوید که ماژول و/یا شناسه رکورد صحیح وارد شده‌اند!';
$lang["museumplus_id_returns_multiple_records"]='چندین رکورد یافت شد - لطفاً شناسه فنی را وارد کنید';
$lang["museumplus_error_module_no_field_maps"]='قادر به همگام‌سازی داده‌ها از MuseumPlus نیست. دلیل: ماژول \'%name\' هیچ نگاشت فیلدی پیکربندی نشده دارد.';
$lang["page-title_museumplus_museumplus_object_details"] = 'جزئیات شیء MuseumPlus';
$lang["page-title_museumplus_setup_module"] = 'تنظیم ماژول MuseumPlus';
$lang["page-title_museumplus_setup"] = 'نصب افزونه MuseumPlus';

$lang['plugin-museumplus-title'] = 'MuseumPlus';
$lang['plugin-museumplus-desc'] = 'امکان استخراج فراداده منابع از MuseumPlus با استفاده از REST API آن (MpRIA) را فراهم می‌کند.';
