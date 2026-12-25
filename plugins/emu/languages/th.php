<?php

$lang["emu_configuration"] = 'การกำหนดค่า EMu';
$lang["emu_api_settings"] = 'การตั้งค่าเซิร์ฟเวอร์ API';
$lang["emu_api_server"] = 'ที่อยู่เซิร์ฟเวอร์ (เช่น http://[server.address])';
$lang["emu_api_server_port"] = 'พอร์ตเซิร์ฟเวอร์';
$lang["emu_resource_types"] = 'เลือกประเภททรัพยากรที่เชื่อมโยงกับ EMu';
$lang["emu_email_notify"] = 'ที่อยู่อีเมลที่สคริปต์จะส่งการแจ้งเตือนไปยัง ทิ้งไว้ให้ว่างเพื่อใช้ที่อยู่การแจ้งเตือนของระบบเป็นค่าเริ่มต้น';
$lang["emu_script_failure_notify_days"] = 'จำนวนวันที่จะแสดงการแจ้งเตือนและส่งอีเมลหากสคริปต์ยังไม่เสร็จสิ้น';
$lang["emu_script_header"] = 'เปิดใช้งานสคริปต์ที่จะอัปเดตข้อมูล EMu โดยอัตโนมัติเมื่อ ResourceSpace ทำงานตามตารางที่กำหนด (cron_copy_hitcount.php)';
$lang["emu_last_run_date"] = 'สคริปต์รันล่าสุด';
$lang["emu_script_mode"] = 'โหมดสคริปต์';
$lang["emu_script_mode_option_1"] = 'นำเข้าข้อมูลเมตาจาก EMu';
$lang["emu_script_mode_option_2"] = 'ดึงข้อมูล EMu ทั้งหมดและทำให้ RS และ EMu ซิงค์กัน';
$lang["emu_enable_script"] = 'เปิดใช้งานสคริปต์ EMu';
$lang["emu_test_mode"] = 'โหมดทดสอบ - ตั้งค่าเป็นจริงและสคริปต์จะทำงานแต่จะไม่อัปเดตทรัพยากร';
$lang["emu_interval_run"] = 'ระบุช่วงเวลาในการเรียกใช้สคริปต์เป็นภาษาอังกฤษ (เช่น +1 day, +2 weeks, +1 fortnight) หากเว้นว่างไว้ สคริปต์จะทำงานทุกครั้งที่เรียกใช้ cron_copy_hitcount.php';
$lang["emu_log_directory"] = 'ไดเรกทอรีสำหรับเก็บบันทึกสคริปต์ หากปล่อยว่างหรือไม่ถูกต้อง จะไม่มีการบันทึกเกิดขึ้น';
$lang["emu_created_by_script_field"] = 'ฟิลด์เมตาดาต้าที่ใช้ในการเก็บข้อมูลว่าแหล่งข้อมูลถูกสร้างขึ้นโดยสคริปต์ EMu หรือไม่';
$lang["emu_settings_header"] = 'การตั้งค่า EMu';
$lang["emu_irn_field"] = 'ฟิลด์เมตาดาต้าที่ใช้ในการเก็บรหัสประจำตัว EMu (IRN)';
$lang["emu_search_criteria"] = 'เกณฑ์การค้นหาสำหรับการซิงค์ EMu กับ ResourceSpace';
$lang["emu_rs_mappings_header"] = 'EMu - กฎการแมพของ ResourceSpace';
$lang["emu_module"] = 'EMu module';
$lang["emu_column_name"] = 'คอลัมน์โมดูล EMu';
$lang["emu_rs_field"] = 'ฟิลด์ ResourceSpace';
$lang["emu_add_mapping"] = 'เพิ่มการแมพปิ้ง';
$lang["emu_confirm_upload_nodata"] = 'กรุณาเลือกช่องเพื่อยืนยันว่าคุณต้องการดำเนินการอัปโหลดต่อไป';
$lang["emu_test_script_title"] = 'ทดสอบ/ รันสคริปต์';
$lang["emu_run_script"] = 'กระบวนการ';
$lang["emu_script_problem"] = 'คำเตือน - สคริปต์ EMu ไม่ได้ทำงานสำเร็จภายใน %days% วันที่ผ่านมา เวลาที่ทำงานล่าสุด:';
$lang["emu_no_resource"] = 'ไม่มีรหัสทรัพยากรที่ระบุ!';
$lang["emu_upload_nodata"] = 'ไม่พบข้อมูล EMu สำหรับ IRN นี้:';
$lang["emu_nodata_returned"] = 'ไม่พบข้อมูล EMu สำหรับ IRN ที่ระบุ';
$lang["emu_createdfromemu"] = 'สร้างจากปลั๊กอิน EMU';

$lang["page-title_emu_emu_object_details"] = 'รายละเอียดวัตถุ EMu';
$lang["page-title_emu_setup"] = 'ตั้งค่า Plugin';

$lang['plugin-emu-title'] = 'EMu';
$lang['plugin-emu-desc'] = 'อนุญาตให้ดึงข้อมูลเมตาของทรัพยากรจากฐานข้อมูล EMu ได้';
