<?php

$lang["emu_configuration"] = 'Cấu hình EMu';
$lang["emu_api_settings"] = 'Cài đặt máy chủ API';
$lang["emu_api_server"] = 'Địa chỉ máy chủ (ví dụ: http://[server.address])';
$lang["emu_api_server_port"] = 'Cổng máy chủ';
$lang["emu_resource_types"] = 'Chọn loại tài nguyên liên kết với EMu';
$lang["emu_email_notify"] = 'Địa chỉ E-mail mà kịch bản sẽ gửi thông báo đến. Để trống để mặc định sử dụng địa chỉ thông báo của hệ thống';
$lang["emu_script_failure_notify_days"] = 'Số ngày sau đó để hiển thị cảnh báo và gửi email nếu kịch bản chưa hoàn thành';
$lang["emu_script_header"] = 'Bật kịch bản sẽ tự động cập nhật dữ liệu EMu mỗi khi ResourceSpace thực hiện tác vụ theo lịch của nó (cron_copy_hitcount.php)';
$lang["emu_last_run_date"] = 'Kịch bản chạy lần cuối';
$lang["emu_script_mode"] = 'Chế độ kịch bản';
$lang["emu_script_mode_option_1"] = 'Nhập siêu dữ liệu từ EMu';
$lang["emu_script_mode_option_2"] = 'Kéo tất cả các bản ghi EMu và giữ cho RS và EMu đồng bộ';
$lang["emu_enable_script"] = 'Bật kịch bản EMu';
$lang["emu_test_mode"] = 'Chế độ thử nghiệm - Đặt thành đúng và kịch bản sẽ chạy nhưng không cập nhật tài nguyên';
$lang["emu_interval_run"] = 'Nhập khoảng thời gian giữa các lần chạy tập lệnh bằng tiếng Anh (ví dụ: +1 day, +2 weeks, +1 fortnight). Để trống để tập lệnh chạy mỗi khi cron_copy_hitcount.php chạy.';
$lang["emu_log_directory"] = 'Thư mục để lưu trữ nhật ký kịch bản. Nếu điều này để trống hoặc không hợp lệ thì sẽ không có nhật ký nào được ghi lại.';
$lang["emu_created_by_script_field"] = 'Trường siêu dữ liệu được sử dụng để lưu trữ xem một tài nguyên có được tạo ra bởi kịch bản EMu hay không';
$lang["emu_settings_header"] = 'Cài đặt EMu';
$lang["emu_irn_field"] = 'Trường siêu dữ liệu được sử dụng để lưu trữ định danh EMu (IRN)';
$lang["emu_search_criteria"] = 'Tiêu chí tìm kiếm để đồng bộ hóa EMu với ResourceSpace';
$lang["emu_rs_mappings_header"] = 'EMu - quy tắc ánh xạ ResourceSpace';
$lang["emu_module"] = 'EMu module';
$lang["emu_column_name"] = 'Cột mô-đun EMu';
$lang["emu_rs_field"] = 'Trường ResourceSpace';
$lang["emu_add_mapping"] = 'Thêm ánh xạ';
$lang["emu_confirm_upload_nodata"] = 'Vui lòng đánh dấu vào ô để xác nhận bạn muốn tiếp tục với việc tải lên';
$lang["emu_test_script_title"] = 'Kiểm tra/ Chạy kịch bản';
$lang["emu_run_script"] = 'Quy trình';
$lang["emu_script_problem"] = 'CẢNH BÁO - kịch bản EMu đã không hoàn thành thành công trong vòng %days% ngày qua. Thời gian chạy lần cuối:';
$lang["emu_no_resource"] = 'Không có ID tài nguyên nào được chỉ định!';
$lang["emu_upload_nodata"] = 'Không tìm thấy dữ liệu EMu cho IRN này:';
$lang["emu_nodata_returned"] = 'Không tìm thấy dữ liệu EMu cho IRN đã chỉ định.';
$lang["emu_createdfromemu"] = 'Được tạo từ plugin EMU';

$lang["page-title_emu_emu_object_details"] = 'Chi tiết đối tượng EMu';
$lang["page-title_emu_setup"] = 'Cài đặt Plugin';

$lang['plugin-emu-title'] = 'EMu';
$lang['plugin-emu-desc'] = 'Cho phép trích xuất siêu dữ liệu tài nguyên từ cơ sở dữ liệu EMu.';
