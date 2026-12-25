<?php


$lang["video_scene_title"] = 'Cảnh video';
$lang["video_scene_intro"] = 'Phát hiện cảnh cục bộ với transnetv2-pytorch sau khi tải lên hoặc tạo lại bản xem trước. Cài đặt gói Python trước khi xử lý; trọng số mô hình đã được bao gồm. Khóa API OpenAI tùy chọn cho phép mô tả cảnh; ảnh ghép và âm thanh cảnh sau đó được gửi đến OpenAI.';
$lang["video_scene_python"] = 'Thực thi Python (đường dẫn tuyệt đối)';
$lang["video_scene_threshold"] = 'Ngưỡng chuyển cảnh (giữa 0 và 1)';
$lang["video_scene_api_key"] = 'Khóa API OpenAI (tùy chọn)';
$lang["video_scene_model"] = 'Mô hình OpenAI Realtime hỗ trợ đầu vào hình ảnh và âm thanh';
$lang["video_scene_audio"] = 'Bao gồm âm thanh cảnh trong mô tả';
$lang["video_scene_audio_overlap"] = 'Ngữ cảnh âm thanh trước và sau mỗi cảnh (giây, từ 0 đến 30)';
$lang["video_scene_prompt"] = 'Lời nhắc mô tả cảnh';
$lang["video_scene_search_field"] = 'Trường mô tả cảnh có thể tìm kiếm (tùy chọn)';
$lang["video_scene_prompt_help"] = 'Hướng dẫn mô tả mỗi cảnh từ các khung hình và âm thanh của nó. Tối đa 8.000 byte.';
$lang["video_scene_timeout"] = 'Thời gian xử lý tối đa cho mỗi video (giây)';
$lang["video_scene_invalid_config"] = 'Kiểm tra đường dẫn Python, ngưỡng, mô hình, khóa và thời gian xử lý.';
$lang["video_scene_time"] = 'Dấu thời gian';
$lang["video_scene_thumbnail"] = 'Ảnh thu nhỏ';
$lang["video_scene_description"] = 'Mô tả';
$lang["video_scene_edit_description"] = 'Chỉnh sửa mô tả cảnh tại %time';
$lang["video_scene_description_missing"] = 'Cảnh này không còn tồn tại. Tải lại chế độ xem tài nguyên.';
$lang["video_scene_description_save_failed"] = 'Không thể lưu mô tả. Thử lại hoặc tải lại chế độ xem tài nguyên.';
$lang["video_scene_description_saved"] = 'Đã lưu mô tả cảnh.';
$lang["video_scene_no_description"] = 'Không có mô tả';
$lang["video_scene_play"] = 'Phát cảnh tại %time';
$lang["video_scene_play_unavailable"] = 'Cảnh này nằm ngoài phần xem trước video có sẵn.';
$lang["video_scene_job_success"] = 'Xử lý cảnh video hoàn tất';
$lang["video_scene_job_failure"] = 'Xử lý cảnh video thất bại. Xem nhật ký công việc để biết chi tiết.';
$lang['plugin-video_scenes-title'] = 'Cảnh video';
$lang['plugin-video_scenes-desc'] = 'Phát hiện cảnh video cục bộ bằng transnetv2-pytorch, với mô tả âm thanh hình ảnh tùy chọn của OpenAI.';

$lang['video_scene_partial'] = 'Hoàn thành một phần (%done trong tổng số %total mô tả đã lưu)';
$lang['video_scene_test'] = 'Kiểm tra kết nối OpenAI';
$lang['video_scene_connected'] = 'OpenAI đã chấp nhận khóa, mô hình và cài đặt phiên Thời gian thực.';
$lang['video_scene_test_failed'] = 'Kết nối OpenAI thất bại. Kiểm tra khóa, mô hình và các phụ thuộc Python.';
$lang['video_scene_field_failed'] = 'Kiểm tra quyền trường tìm kiếm và khóa tài nguyên.';
$lang['video_scene_require_field'] = 'Chọn trường văn bản được lập chỉ mục theo từ khóa mà không có lập chỉ mục giá trị toàn bộ.';
$lang['video_scene_require_key'] = 'Nhập khóa API OpenAI để kiểm tra kết nối.';

$lang['video_scene_invalid_description'] = 'Nhập mô tả hợp lệ dài tối đa 65.535 byte.';
$lang['video_scene_backfill'] = 'Một công việc ngoại tuyến sẽ ghi đè trường này bằng các mô tả cảnh đã được xác minh. Từ chối quyền truy cập trường cho các nhóm có giới hạn xem trước hoặc tải xuống.';
