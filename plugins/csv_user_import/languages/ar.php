<?php

$lang["csv_user_import_batch_user_import"] = 'استيراد مستخدمين دفعة واحدة';
$lang["csv_user_import_import"] = 'استيراد';
$lang["csv_user_import"] = 'استيراد مستخدمي CSV';
$lang["csv_user_import_intro"] = 'استخدم هذه الميزة لاستيراد دفعة من المستخدمين إلى ResourceSpace. يرجى إيلاء اهتمام كبير لتنسيق ملف CSV الخاص بك واتباع المعايير التالية:';
$lang["csv_user_import_upload_file"] = 'اختر ملف';
$lang["csv_user_import_processing_file"] = 'معالجة الملف...';
$lang["csv_user_import_error_found"] = 'تم العثور على خطأ (أخطاء) - إحباط';
$lang["csv_user_import_move_upload_file_failure"] = 'حدث خطأ أثناء نقل الملف المرفوع. يرجى المحاولة مرة أخرى أو الاتصال بالمسؤولين.';
$lang["csv_user_import_condition1"] = 'تأكد من ترميز ملف CSV باستخدام UTF-8';
$lang["csv_user_import_condition2"] = 'يجب أن يحتوي ملف CSV على صف رأس';
$lang["csv_user_import_condition3"] = 'الأعمدة التي ستحتوي على قيم تحتوي على فواصل (,)، تأكد من تنسيقها كنوع نص حتى لا تضطر إلى إضافة علامات اقتباس (""). عند حفظ الملف كملف .csv، تأكد من التحقق من خيار وضع علامات اقتباس على خلايا النص';
$lang["csv_user_import_condition4"] = 'الأعمدة المسموح بها: *اسم المستخدم، *البريد الإلكتروني، كلمة المرور، الاسم الكامل، تاريخ انتهاء الحساب، التعليقات، القيود على الآي بي، اللغة. ملاحظة: الحقول الإلزامية مميزة بعلامة *';
$lang["csv_user_import_condition5"] = 'سيتم إعادة لغة المستخدم إلى اللغة الافتراضية التي تم تعيينها باستخدام خيار التكوين "$defaultlanguage" إذا لم يتم العثور على عمود اللغة أو لا يحتوي على قيمة';
$lang["plugin-csv_user_import-title"] = 'استيراد المستخدمين بصيغة CSV';
$lang["plugin-csv_user_import-desc"] = '[متقدم] يوفر القدرة على استيراد دفعة من المستخدمين بناءً على ملف CSV مُنسق مسبقًا';

$lang["page-title_csv_user_import_csv_user_import"] = 'استيراد مستخدم CSV';

$lang['csv_user_import_repeated_identity'] = 'السطر [line] يكرر [column] من السطر [first].';

$lang['csv_user_import_unsupported_column'] = 'عمود CSV غير مدعوم "[column]".';
