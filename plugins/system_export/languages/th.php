<?php
$lang['system_export_database'] = 'ฐานข้อมูล';
$lang['system_export_download_all'] = 'ดาวน์โหลดไฟล์สโตร์ทั้งหมด';
$lang['system_export_download_sql'] = 'ดาวน์โหลด SQL ดัมพ์';
$lang['system_export_folder_downloads'] = 'ดาวน์โหลดตามโฟลเดอร์ระดับบนสุด';
$lang['system_export_root_files'] = 'ไฟล์และลิงก์ที่รูทของไฟล์สโตร์';
$lang['system_export_estimate_sizes'] = 'ประมาณขนาดไฟล์สโตร์';
$lang['system_export_estimate_starting'] = 'กำลังประมาณขนาดไฟล์สโตร์ การสแกนไฟล์สโตร์อาจใช้เวลาสักครู่';
$lang['system_export_estimate_progress'] = 'กำลังสแกน [folder] นับไฟล์แล้ว [count] ไฟล์ (ขนาด [size])';
$lang['system_export_size_note'] = 'ขนาดเป็นเนื้อหาไฟล์รวมก่อนค่าใช้จ่าย TAR การคำนวณจะสแกนไฟล์สโตร์';
$lang['system_export_retry_note'] = 'หากการดาวน์โหลดถูกขัดจังหวะ ให้ลองดาวน์โหลดไฟล์เก็บถาวรที่ได้รับผลกระทบใหม่ แตกไฟล์เก็บถาวรของทุกโฟลเดอร์และไฟล์รูทในไดเรกทอรีเดียวกัน';
$lang['system_export_filestore_note'] = 'โฟลเดอร์ tmp ระดับบนสุดถูกยกเว้น ลิงก์สัญลักษณ์จะถูกเก็บเป็นลิงก์';
$lang['system_export_snapshot_note'] = 'การดาวน์โหลดไฟล์สโตร์และฐานข้อมูลแยกกัน หยุดการเขียนและงานพื้นหลังเพื่อสำรองข้อมูลที่สอดคล้องกัน';
$lang['system_export_tar_unavailable'] = 'การส่งออกไฟล์สโตร์ต้องใช้การรันกระบวนการ PHP, GNU tar หรือ bsdtar และไฟล์สโตร์ที่อ่านได้';
$lang['system_export_sql_unavailable'] = 'การตรวจสอบฐานข้อมูลล้มเหลว ตรวจสอบการรันกระบวนการ PHP, ไดเรกทอรียูทิลิตี้ MySQL ที่ตั้งค่าไว้ และการเชื่อมต่อฐานข้อมูลกับสิทธิ์ดัมพ์';
$lang['system_export_failed'] = 'การส่งออกระบบล้มเหลว ตรวจสอบบันทึกกิจกรรมและยูทิลิตี้การส่งออกและสิทธิ์ของเซิร์ฟเวอร์';
$lang['system_export_incomplete'] = 'การส่งออกระบบล้มเหลวหลังจากเริ่ม [filename] ทิ้งการดาวน์โหลดนี้และลองส่งออกใหม่ ตรวจสอบบันทึกกิจกรรมสำหรับรายละเอียด';
$lang['system_export_failure_notice'] = 'หากการส่งออกล้มเหลวหลังจากเริ่มดาวน์โหลด ResourceSpace จะส่งข้อความแจ้งไฟล์ที่ไม่สมบูรณ์ให้คุณ';
$lang['system_export_started'] = 'เริ่มการส่งออกระบบแล้ว';
$lang['plugin-system_export-title'] = 'การส่งออกระบบ';
$lang['plugin-system_export-desc'] = 'สตรีมไฟล์สโตร์เป็น TAR และฐานข้อมูลเป็น SQL โดยไม่ต้องจัดเตรียมไฟล์';

$lang['system_export_title'] = 'ส่งออกระบบ';
$lang['system_export_intro'] = 'ส่งออกไฟล์สโตร์เป็นไฟล์เก็บถาวร TAR และฐานข้อมูลเป็นไฟล์ SQL แยกต่างหาก';
$lang['system_export_filestore'] = 'ไฟล์สโตร์';
