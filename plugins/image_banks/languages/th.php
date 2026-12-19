<?php


$lang["image_banks_configuration"]='ธนาคารภาพ';
$lang["image_banks_search_image_banks_label"]='ค้นหาธนาคารภาพภายนอก';
$lang["image_banks_pixabay_api_key"]='กุญแจ API';
$lang["image_banks_image_bank"]='ธนาคารภาพ';
$lang["image_banks_image_bank_source"]='แหล่งข้อมูลธนาคารภาพ';
$lang["image_banks_create_new_resource"]='สร้างทรัพยากรใหม่';
$lang["image_banks_shutterstock_result_limit"]='ขีดจำกัดผลลัพธ์ (สูงสุด 1000 สำหรับบัญชีฟรี)';
$lang["image_banks_shutterstock_id"]='รหัสภาพ Shutterstock';
$lang["image_banks_label_resourcespace_instances_cfg"]='การเข้าถึงอินสแตนซ์ (รูปแบบ: i18n name|baseURL|username|key|config)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE ขนาด';
$lang["image_banks_label_select_providers"]='เลือกผู้ให้บริการที่ใช้งานอยู่';
$lang["image_banks_view_on_provider_system"]='ดูบนระบบ %PROVIDER';
$lang["image_banks_system_unmet_dependencies"]='ปลั๊กอิน ImageBanks มีความต้องการระบบที่ยังไม่ได้รับการตอบสนอง!';
$lang["image_banks_provider_unmet_dependencies"]='ผู้ให้บริการ \'%PROVIDER\' มีความต้องการที่ยังไม่ได้รับการตอบสนอง!';
$lang["image_banks_provider_id_required"]='ต้องระบุรหัสผู้ให้บริการเพื่อทำการค้นหาให้เสร็จสมบูรณ์';
$lang["image_banks_provider_not_found"]='ไม่สามารถระบุผู้ให้บริการได้โดยใช้ ID';
$lang["image_banks_bad_request_title"]='คำขอไม่ถูกต้อง';
$lang["image_banks_bad_request_detail"]='ไม่สามารถจัดการคำขอได้โดย \'%FILE\'';
$lang["image_banks_unable_to_create_resource"]='ไม่สามารถสร้างทรัพยากรใหม่ได้!';
$lang["image_banks_unable_to_upload_file"]='ไม่สามารถอัปโหลดไฟล์จากธนาคารภาพภายนอกสำหรับทรัพยากร #%RESOURCE';
$lang["image_banks_try_again_later"]='กรุณาลองอีกครั้งในภายหลัง!';
$lang["image_banks_warning"]='คำเตือน:';
$lang["image_banks_warning_rate_limit_almost_reached"]='ผู้ให้บริการ \'%PROVIDER\' จะอนุญาตให้ค้นหาได้เพียง %RATE-LIMIT-REMAINING ครั้งเท่านั้น ขีดจำกัดนี้จะรีเซ็ตใน %TIME';
$lang["image_banks_try_something_else"]='ลองอย่างอื่น';
$lang["image_banks_error_detail_curl"]='แพ็คเกจ php-curl ยังไม่ได้ติดตั้ง';
$lang["image_banks_error_generic_parse"]='ไม่สามารถวิเคราะห์การกำหนดค่าของผู้ให้บริการ (สำหรับหลายอินสแตนซ์)';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='รูปแบบการกำหนดค่าที่ไม่ถูกต้องสำหรับ \'%PROVIDER\' (ผู้ให้บริการ) อินสแตนซ์';
$lang["image_banks_error_bad_url_scheme"]='พบสคีม URL ที่ไม่ถูกต้องสำหรับ \'%PROVIDER\' (ผู้ให้บริการ) อินสแตนซ์';
$lang["image_banks_error_unexpected_response"]='ขออภัย, ได้รับการตอบสนองที่ไม่คาดคิดจากผู้ให้บริการ กรุณาติดต่อผู้ดูแลระบบของคุณเพื่อทำการตรวจสอบเพิ่มเติม (ดูบันทึกการดีบัก)';
$lang["image_banks_local_download_attempt"]='ผู้ใช้พยายามดาวน์โหลด \'%FILE\' โดยใช้ปลั๊กอิน ImageBank โดยชี้ไปที่ระบบที่ไม่ใช่ผู้ให้บริการที่อนุญาต';
$lang["image_banks_bad_file_create_attempt"]='ผู้ใช้พยายามสร้างทรัพยากรด้วยไฟล์ \'%FILE\' โดยใช้ปลั๊กอิน ImageBank โดยชี้ไปที่ระบบที่ไม่ใช่ผู้ให้บริการที่อนุญาต';
$lang["image_banks_createdfromimagebanks"]='สร้างจากปลั๊กอิน Image Banks';
$lang["image_banks_shutterstock_token"]='Shutterstock token (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>สร้าง</a>)';
$lang["page-title_image_banks_download"] = 'ดาวน์โหลดทรัพยากร';
$lang["page-title_image_banks_search"] = 'ค้นหา';
$lang["page-title_image_banks_setup"] = 'ตั้งค่าปลั๊กอินธนาคารภาพ';
$lang["page-title_image_banks_shutterstock_license"] = 'ดูภาพ Shutterstock';
$lang["page-title_image_banks_view"] = 'ดูทรัพยากร';

$lang['plugin-image_banks-title'] = 'คลังภาพ';
$lang['plugin-image_banks-desc'] = 'ค้นหาห้องสมุดภาพฟรี/เชิงพาณิชย์จากภายใน ResourceSpace.';

$lang['image_banks_attribution'] = 'ภาพโดย %AUTHOR บน %SOURCE';
$lang['image_banks_unsplash_key_required'] = 'Unsplash ต้องการคีย์การเข้าถึงฝั่งเซิร์ฟเวอร์ที่ถูกต้อง';
$lang['image_banks_unsplash_unavailable'] = 'การค้นหา Unsplash ไม่พร้อมใช้งานในขณะนี้';
$lang['image_banks_unsplash_key'] = 'คีย์การเข้าถึงแอปพลิเคชัน Unsplash';
$lang['image_banks_unsplash_setup'] = 'ป้อนคีย์การเข้าถึง จากนั้นเลือก Unsplash ข้างบน ปล่อยช่องว่างไว้เพื่อเก็บคีย์ที่บันทึกไว้ เปิดผลลัพธ์บน Unsplash เพื่อดาวน์โหลด';
$lang['image_banks_openverse_unavailable'] = 'การค้นหา Openverse ไม่พร้อมใช้งานในขณะนี้';
$lang['image_banks_openverse_source'] = 'แหล่งที่มา Openverse';
$lang['image_banks_openverse_all_sources'] = 'แหล่งที่มาทั้งหมด';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (รองรับการนำเข้า)';
$lang['image_banks_import_resource'] = 'นำเข้า';
$lang['image_banks_openverse_setup'] = 'เลือก Openverse ข้างบนเพื่อค้นหารูปภาพที่ได้รับอนุญาตแบบเปิด ภาพถ่ายที่รองรับจาก Wikimedia Commons สามารถนำเข้าได้ ผลลัพธ์อื่นๆ จะเปิดใน Openverse';
$lang['image_banks_license_record_failed'] = 'ทรัพยากรถูกสร้างขึ้นแล้ว แต่ไม่สามารถบันทึกใบอนุญาตได้';

$lang['image_banks_openverse_licence'] = 'ใบอนุญาต Openverse';
$lang['image_banks_openverse_commercial'] = 'อนุญาตให้ใช้เชิงพาณิชย์';
$lang['image_banks_openverse_all_licences'] = 'ใบอนุญาตทั้งหมด';
$lang['image_banks_importing_resource'] = 'กำลังนำเข้าทรัพยากร';
$lang['image_banks_import_all'] = 'นำเข้าทั้งหมดในหน้านี้';
$lang['image_banks_importing_page'] = 'กำลังนำเข้ารูปภาพที่ %CURRENT% จาก %TOTAL%';
$lang['image_banks_import_summary'] = 'นำเข้าแล้ว: %IMPORTED%. ล้มเหลว: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock ต้องการโทเค็นการเข้าถึงที่ถูกต้อง.';
