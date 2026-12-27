<?php

$lang["csv_user_import_batch_user_import"] = 'การนำเข้าผู้ใช้แบบกลุ่ม';
$lang["csv_user_import_import"] = 'นำเข้า';
$lang["csv_user_import"] = 'การนำเข้าผู้ใช้จาก CSV';
$lang["csv_user_import_intro"] = 'ใช้ฟีเจอร์นี้เพื่อนำเข้าผู้ใช้จำนวนมากไปยัง ResourceSpace กรุณาใส่ใจในรูปแบบของไฟล์ CSV ของคุณและปฏิบัติตามมาตรฐานด้านล่าง:';
$lang["csv_user_import_upload_file"] = 'เลือกไฟล์';
$lang["csv_user_import_processing_file"] = 'กำลังประมวลผลไฟล์...';
$lang["csv_user_import_error_found"] = 'พบข้อผิดพลาด - ยกเลิก';
$lang["csv_user_import_move_upload_file_failure"] = 'เกิดข้อผิดพลาดในการย้ายไฟล์ที่อัปโหลด กรุณาลองอีกครั้งหรือ ติดต่อผู้ดูแลระบบ';
$lang["csv_user_import_condition1"] = 'โปรดตรวจสอบว่าไฟล์ CSV ถูกเข้ารหัสด้วย UTF-8';
$lang["csv_user_import_condition2"] = 'ไฟล์ CSV ต้องมีแถวหัวข้อ';
$lang["csv_user_import_condition3"] = 'คอลัมน์ที่มีค่าที่มีเครื่องหมายจุลภาค ( , ) ให้แน่ใจว่าคุณจัดรูปแบบเป็นประเภทข้อความเพื่อไม่ให้ต้องเพิ่มเครื่องหมายคำพูด ("") เมื่อบันทึกเป็นไฟล์ .csv ให้ตรวจสอบตัวเลือกการใส่เครื่องหมายคำพูดในเซลล์ประเภทข้อความ';
$lang["csv_user_import_condition4"] = 'คอลัมน์ที่ต้องมี: username, email คอลัมน์ที่ระบุเพิ่มได้: password, fullname, account_expires, comments, ip_restrict, lang';
$lang["csv_user_import_condition5"] = 'หากไม่มีคอลัมน์ lang หรือไม่ได้ระบุค่า ระบบจะใช้ภาษาที่ตั้งไว้ใน $defaultlanguage';

$lang["page-title_csv_user_import_csv_user_import"] = 'การนำเข้าผู้ใช้ CSV';

$lang['plugin-csv_user_import-title'] = 'นำเข้าผู้ใช้ CSV';
$lang['plugin-csv_user_import-desc'] = 'ให้ความสามารถในการนำเข้าผู้ใช้จำนวนมากโดยใช้ไฟล์ CSV ที่จัดรูปแบบไว้ล่วงหน้า';

$lang['csv_user_import_repeated_identity'] = 'บรรทัดที่ [line] ซ้ำกับ [column] จากบรรทัดที่ [first]';

$lang['csv_user_import_unsupported_column'] = 'คอลัมน์ CSV "[column]" ไม่ได้รับการสนับสนุน.';

$lang['csv_user_import_guide'] = 'ตรวจสอบรูปแบบ CSV และกลุ่มเป้าหมายก่อนอัปโหลด การนำเข้าสามารถสร้างบัญชีได้หลายบัญชี';
