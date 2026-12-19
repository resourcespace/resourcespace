<?php


$lang["image_banks_configuration"]='مصارف الصور';
$lang["image_banks_search_image_banks_label"]='البحث في بنوك الصور الخارجية';
$lang["image_banks_pixabay_api_key"]='مفتاح API';
$lang["image_banks_image_bank"]='مصرف الصور';
$lang["image_banks_create_new_resource"]='إنشاء مورد جديد';
$lang["image_banks_provider_unmet_dependencies"]='مزود \'%PROVIDER\' لديه تبعيات غير مستوفاة!';
$lang["image_banks_provider_id_required"]='معرف المزود مطلوب لإكمال البحث';
$lang["image_banks_provider_not_found"]='تعذر التعرف على المزود باستخدام المعرف المُعطى';
$lang["image_banks_bad_request_title"]='طلب خاطئ';
$lang["image_banks_bad_request_detail"]='تعذر معالجة الطلب بواسطة \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='غير قادر على إنشاء مورد جديد!';
$lang["image_banks_unable_to_upload_file"]='غير قادر على تحميل الملف من بنك الصور الخارجي للمورد #%RESOURCE';
$lang["image_banks_try_again_later"]='يرجى المحاولة مرة أخرى في وقت لاحق!';
$lang["image_banks_warning"]='تحذير:';
$lang["image_banks_warning_rate_limit_almost_reached"]='المزود \'%PROVIDER\' سيسمح فقط بـ %RATE-LIMIT-REMAINING عمليات بحث إضافية. سيتم إعادة تعيين هذا الحد في %TIME';
$lang["image_banks_try_something_else"]='جرب شيئًا آخر.';
$lang["image_banks_error_detail_curl"]='حزمة php-curl غير مثبتة';
$lang["image_banks_local_download_attempt"]='حاول المستخدم تنزيل \'%FILE\' باستخدام مكون إضافي ImageBank عن طريق الإشارة إلى نظام غير مسموح به كمزود';
$lang["image_banks_bad_file_create_attempt"]='حاول المستخدم إنشاء مورد باستخدام ملف \'%FILE\' باستخدام مكون ImageBank عن طريق الإشارة إلى نظام غير مسموح به كمزود';
$lang["image_banks_shutterstock_token"]='رمز Shutterstock (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>توليد</a>)';
$lang["image_banks_shutterstock_result_limit"]='الحد الأقصى للنتائج (1000 كحد أقصى للحسابات المجانية)';
$lang["image_banks_shutterstock_id"]='مُعرّف صورة شترستوك';
$lang["image_banks_createdfromimagebanks"]='تم إنشاؤها باستخدام مكون إضافي لمصارف الصور';
$lang["image_banks_image_bank_source"]='مصدر بنك الصور';
$lang["image_banks_label_resourcespace_instances_cfg"]='الوصول إلى الحالات (التنسيق: i18n name|baseURL|username|key|config)';
$lang["image_banks_resourcespace_file_information_description"]='حجم ResourceSpace %SIZE_CODE';
$lang["image_banks_label_select_providers"]='اختر المزودين النشطين';
$lang["image_banks_view_on_provider_system"]='عرض على نظام %PROVIDER';
$lang["image_banks_system_unmet_dependencies"]='الملحق ImageBanks لديه تبعيات نظام غير مستوفاة!';
$lang["image_banks_error_generic_parse"]='غير قادر على تحليل تكوين المزودين (للحالات المتعددة)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='تنسيق تكوين غير صالح لمثيل \'%PROVIDER\' (المزود)';
$lang["image_banks_error_bad_url_scheme"]='تم العثور على مخطط URL غير صالح لمزود \'%PROVIDER\' (المزود)';
$lang["image_banks_error_unexpected_response"]='عذرًا، تلقينا استجابة غير متوقعة من المزود. يرجى الاتصال بمسؤول النظام الخاص بك لمزيد من التحقيق (راجع سجل التصحيح).';
$lang["plugin-image_banks-title"]='بنوك الصور';
$lang["plugin-image_banks-desc"]='يسمح للمستخدمين باختيار بنك صور خارجي للبحث من خلاله. يمكن للمستخدمين بعد ذلك تنزيل أو إنشاء موارد جديدة بناءً على النتائج المسترجعة.';
$lang["page-title_image_banks_download"] = 'تحميل المورد';
$lang["page-title_image_banks_search"] = 'بحث';
$lang["page-title_image_banks_setup"] = 'إعداد مكون إضافي لبنوك الصور';
$lang["page-title_image_banks_shutterstock_license"] = 'عرض صورة Shutterstock';
$lang["page-title_image_banks_view"] = 'عرض المورد';

$lang['image_banks_attribution'] = 'صورة بواسطة %AUTHOR على %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'يتطلب Unsplash مفتاح وصول صالح على الخادم.';
$lang['image_banks_unsplash_unavailable'] = 'بحث Unsplash غير متوفر حالياً.';
$lang['image_banks_unsplash_key'] = 'مفتاح وصول تطبيق Unsplash';
$lang['image_banks_unsplash_setup'] = 'أدخل مفتاح الوصول، ثم اختر Unsplash أعلاه. اترك الحقل فارغاً للاحتفاظ بالمفتاح المحفوظ. افتح نتيجة على Unsplash لتنزيلها.';
$lang['image_banks_openverse_unavailable'] = 'بحث Openverse غير متوفر حالياً.';
$lang['image_banks_openverse_source'] = 'مصدر Openverse';
$lang['image_banks_openverse_all_sources'] = 'جميع المصادر';
$lang['image_banks_openverse_commons'] = 'ويكيميديا كومنز (يدعم الاستيراد)';
$lang['image_banks_import_resource'] = 'استيراد';
$lang['image_banks_openverse_setup'] = 'اختر Openverse أعلاه للبحث عن الصور المرخصة بشكل مفتوح. يمكن استيراد الصور المدعومة من ويكيميديا كومنز. تفتح النتائج الأخرى على Openverse.';
$lang['image_banks_license_record_failed'] = 'تم إنشاء المورد، لكن لم يتم تسجيل ترخيصه.';

$lang['image_banks_openverse_licence'] = 'ترخيص Openverse';
$lang['image_banks_openverse_commercial'] = 'مسموح بالاستخدام التجاري';
$lang['image_banks_openverse_all_licences'] = 'جميع التراخيص';
$lang['image_banks_importing_resource'] = 'جار استيراد المورد';
$lang['image_banks_import_all'] = 'استيراد الكل في هذه الصفحة';
$lang['image_banks_importing_page'] = 'جار استيراد الصورة %CURRENT% من %TOTAL%';
$lang['image_banks_import_summary'] = 'تم الاستيراد: %IMPORTED%. فشل: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'تتطلب Shutterstock رمز وصول صالح.';
