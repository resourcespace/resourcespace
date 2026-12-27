<?php


$lang["csv_user_import_batch_user_import"] = 'Nhập khẩu người dùng theo lô';
$lang["csv_user_import_import"] = 'Nhập khẩu';
$lang["csv_user_import"] = 'Nhập người dùng từ CSV';
$lang["csv_user_import_intro"] = 'Sử dụng tính năng này để nhập một lô người dùng vào ResourceSpace. Vui lòng chú ý đến định dạng của tệp CSV của bạn và tuân theo các tiêu chuẩn dưới đây:';
$lang["csv_user_import_upload_file"] = 'Chọn tệp';
$lang["csv_user_import_processing_file"] = 'ĐANG XỬ LÝ TẬP TIN...';
$lang["csv_user_import_error_found"] = 'Lỗi được phát hiện - hủy bỏ';
$lang["csv_user_import_move_upload_file_failure"] = 'Đã xảy ra lỗi khi di chuyển tệp đã tải lên. Vui lòng thử lại hoặc liên hệ với quản trị viên.';
$lang["csv_user_import_condition1"] = 'Hãy chắc chắn rằng tệp CSV được mã hóa bằng UTF-8';
$lang["csv_user_import_condition2"] = 'Tệp CSV phải có một hàng tiêu đề';
$lang["csv_user_import_condition3"] = 'Cột (các cột) sẽ có giá trị chứa dấu phẩy ( , ), hãy đảm bảo bạn định dạng nó dưới dạng văn bản để không phải thêm dấu ngoặc kép (""). Khi lưu dưới dạng tệp .csv, hãy đảm bảo kiểm tra tùy chọn trích dẫn các ô kiểu văn bản';
$lang["csv_user_import_condition4"] = 'Các cột bắt buộc: username, email. Các cột không bắt buộc: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Nếu cột lang không tồn tại hoặc để trống, hệ thống sẽ dùng ngôn ngữ được đặt trong $defaultlanguage.';
$lang["page-title_csv_user_import_csv_user_import"] = 'Nhập người dùng từ CSV';

$lang['plugin-csv_user_import-title'] = 'Nhập người dùng CSV';
$lang['plugin-csv_user_import-desc'] = 'Cung cấp khả năng nhập một nhóm người dùng dựa trên tệp CSV đã được định dạng sẵn';

$lang['csv_user_import_repeated_identity'] = 'Dòng [line] lặp lại [column] từ dòng [first].';

$lang['csv_user_import_unsupported_column'] = 'Cột CSV không được hỗ trợ "[column]".';

$lang['csv_user_import_guide'] = 'Kiểm tra định dạng CSV và nhóm mục tiêu trước khi tải lên. Việc nhập có thể tạo nhiều tài khoản.';
