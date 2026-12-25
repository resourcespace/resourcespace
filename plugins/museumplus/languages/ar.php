<?php


$lang["museumplus_configuration"]='تهيئة MuseumPlus';
$lang["museumplus_top_menu_title"]='MuseumPlus: ارتباطات غير صالحة';
$lang["museumplus_api_settings_header"]='تفاصيل واجهة برمجة التطبيقات (API)';
$lang["museumplus_host"]='المضيف';
$lang["museumplus_host_api"]='مضيف واجهة برمجة التطبيقات (للمكالمات البرمجية فقط؛ عادة ما يكون نفسه كما هو مذكور أعلاه)';
$lang["museumplus_application"]='اسم التطبيق (غير مطلوب لعناوين URL الأحدث لخادم M+)';
$lang["user"]='المستخدم';
$lang["museumplus_api_user"]='المستخدم';
$lang["password"]='كلمة المرور';
$lang["museumplus_api_pass"]='كلمة المرور';
$lang["museumplus_RS_settings_header"]='إعدادات ResourceSpace';
$lang["museumplus_mpid_field"]='حقل البيانات الوصفية المستخدم لتخزين معرف MuseumPlus (MpID)';
$lang["museumplus_module_name_field"]='حقل البيانات الوصفية المستخدم لاحتواء اسم الوحدات التي يكون فيها MpID صالحًا. إذا لم يتم تعيينه، سيعود المكون الإضافي إلى تكوين وحدة "Object".';
$lang["museumplus_secondary_links_field"]='حقل البيانات الوصفية المستخدم لاحتواء الروابط الثانوية إلى وحدات أخرى. سيقوم ResourceSpace بإنشاء عنوان URL لـ MuseumPlus لكل من الروابط. ستحتوي الروابط على تنسيق بناء جملة خاص: اسم الوحدة: المعرف (على سبيل المثال "Object:1234")';
$lang["museumplus_object_details_title"]='تفاصيل MuseumPlus';
$lang["museumplus_script_header"]='إعدادات النص البرمجي';
$lang["museumplus_last_run_date"]='تم تشغيل النص الأخير';
$lang["museumplus_enable_script"]='تمكين نص MuseumPlus';
$lang["museumplus_interval_run"]='حدّد الفاصل الزمني بين مرات تشغيل البرنامج النصي بصيغة إنجليزية، مثل +1 day, +2 weeks, +1 fortnight. اترك الحقل فارغًا لتشغيله في كل مرة يعمل فيها cron_copy_hitcount.php.';
$lang["museumplus_log_directory"]='الدليل الذي يتم فيه تخزين سجلات النصوص البرمجية. إذا ترك هذا الحقل فارغًا أو كان غير صالح، فلن يتم تسجيل أي سجلات.';
$lang["museumplus_integrity_check_field"]='حقل فحص النزاهة';
$lang["museumplus_modules_configuration_header"]='تكوين الوحدات النمطية';
$lang["museumplus_module"]='الوحدة';
$lang["museumplus_add_new_module"]='إضافة وحدة جديدة لـMuseumPlus';
$lang["museumplus_mplus_field_name"]='اسم حقل MuseumPlus';
$lang["museumplus_rs_field"]='حقل ResourceSpace';
$lang["museumplus_view_in_museumplus"]='عرض في متحف بلس';
$lang["museumplus_confirm_delete_module_config"]='هل أنت متأكد أنك تريد حذف تكوين هذه الوحدة؟ لا يمكن التراجع عن هذا الإجراء!';
$lang["museumplus_module_setup"]='إعداد الوحدة النمطية';
$lang["museumplus_module_name"]='اسم وحدة MuseumPlus';
$lang["museumplus_mplus_id_field"]='اسم حقل معرف MuseumPlus';
$lang["museumplus_mplus_id_field_helptxt"]='اتركه فارغًا لاستخدام المعرف الفني \'__id\' (الافتراضي)';
$lang["museumplus_rs_uid_field"]='حقل معرف المورد في ResourceSpace';
$lang["museumplus_applicable_resource_types"]='أنواع الموارد المعمول بها';
$lang["museumplus_field_mappings"]='تعيينات حقول MuseumPlus - ResourceSpace';
$lang["museumplus_add_mapping"]='إضافة تعيين الخرائط';
$lang["museumplus_error_bad_conn_data"]='بيانات اتصال MuseumPlus غير صالحة';
$lang["museumplus_error_unexpected_response"]='تم استلام رمز استجابة غير متوقع من MuseumPlus - %code';
$lang["museumplus_error_no_data_found"]='لم يتم العثور على أي بيانات في MuseumPlus لهذا المعرف MpID - %mpid';
$lang["museumplus_warning_script_not_completed"]='تحذير: لم يتم الانتهاء من سكريبت MuseumPlus منذ \'%script_last_ran\'.
يمكنك تجاهل هذا التحذير بأمان فقط إذا تلقيت إشعارًا لاحقًا بانتهاء السكريبت بنجاح.';
$lang["museumplus_error_script_failed"]='فشل تشغيل برنامج MuseumPlus script لأن قفل العملية موجود. وهذا يشير إلى أن العملية السابقة لم تكتمل
إذا كنت بحاجة إلى إزالة القفل بعد فشل التشغيل، قم بتشغيل البرنامج كالتالي:
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='يجب تعيين خيار التكوين $php_path لتشغيل وظيفة الجدول الزمني بنجاح!';
$lang["museumplus_error_not_deleted_module_conf"]='غير قادر على حذف تكوين الوحدة النمطية المطلوبة.';
$lang["museumplus_error_unknown_type_saved_config"]='نوع \'museumplus_modules_saved_config\' غير معروف!';
$lang["museumplus_error_invalid_association"]='ارتباط وحدة غير صالحة. يرجى التأكد من إدخال معرف الوحدة و / أو السجل الصحيح!';
$lang["museumplus_id_returns_multiple_records"]='تم العثور على سجلات متعددة - يرجى إدخال معرف التقني بدلاً من ذلك';
$lang["museumplus_error_module_no_field_maps"]='غير قادر على مزامنة البيانات من MuseumPlus. السبب: الوحدة \'%name\' ليس لديها تعيينات حقول مُكوَّنة.';
$lang["plugin-museumplus-title"]='MuseumPlus';
$lang["plugin-museumplus-desc"]='[متقدم] يسمح باستخراج بيانات الموارد الوصفية من MuseumPlus باستخدام واجهة برمجة التطبيقات REST الخاصة به (MpRIA).';
$lang["page-title_museumplus_museumplus_object_details"] = 'تفاصيل كائن MuseumPlus';
$lang["page-title_museumplus_setup_module"] = 'إعداد وحدة MuseumPlus';
$lang["page-title_museumplus_setup"] = 'إعداد مكون MuseumPlus';
