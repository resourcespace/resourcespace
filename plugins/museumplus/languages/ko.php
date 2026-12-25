<?php


$lang["museumplus_configuration"]='MuseumPlus 구성';
$lang["museumplus_top_menu_title"]='MuseumPlus: 잘못된 연관성';
$lang["museumplus_api_settings_header"]='API 세부 정보';
$lang["museumplus_host"]='호스트';
$lang["museumplus_host_api"]='API 호스트 (API 호출 전용; 보통 위와 동일)';
$lang["museumplus_application"]='애플리케이션 이름(최신 형식의 M+ 호스트 URL에는 필요하지 않음)';
$lang["user"]='사용자';
$lang["museumplus_api_user"]='사용자';
$lang["password"]='비밀번호';
$lang["museumplus_api_pass"]='비밀번호';
$lang["museumplus_RS_settings_header"]='ResourceSpace 설정';
$lang["museumplus_mpid_field"]='뮤지엄플러스 식별자(MpID)를 저장하는 메타데이터 필드';
$lang["museumplus_module_name_field"]='MpID가 유효한 모듈 이름을 저장하는 메타데이터 필드입니다. 설정되지 않은 경우, 플러그인은 "Object" 모듈 구성으로 되돌아갑니다.';
$lang["museumplus_secondary_links_field"]='다른 모듈에 대한 보조 링크를 보유하는 데 사용되는 메타데이터 필드입니다. ResourceSpace는 각 링크에 대해 MuseumPlus URL을 생성합니다. 링크는 특별한 구문 형식을 가집니다: module_name:ID (예: "Object:1234")';
$lang["museumplus_object_details_title"]='MuseumPlus 세부사항';
$lang["museumplus_script_header"]='스크립트 설정';
$lang["museumplus_last_run_date"]='마지막 스크립트 실행';
$lang["museumplus_enable_script"]='MuseumPlus 스크립트 활성화';
$lang["museumplus_interval_run"]='스크립트 실행 간격을 영어로 입력하세요(예: +1 day, +2 weeks, +1 fortnight). 비워 두면 cron_copy_hitcount.php가 실행될 때마다 스크립트가 실행됩니다.';
$lang["museumplus_log_directory"]='스크립트 로그를 저장할 디렉토리입니다. 이 항목을 비워두거나 유효하지 않은 경우 로그가 기록되지 않습니다.';
$lang["museumplus_integrity_check_field"]='무결성 검사 필드';
$lang["museumplus_modules_configuration_header"]='모듈 구성';
$lang["museumplus_module"]='모듈';
$lang["museumplus_add_new_module"]='새 MuseumPlus 모듈 추가';
$lang["museumplus_mplus_field_name"]='MuseumPlus 필드 이름';
$lang["museumplus_rs_field"]='ResourceSpace 필드';
$lang["museumplus_view_in_museumplus"]='MuseumPlus에서 보기';
$lang["museumplus_confirm_delete_module_config"]='이 모듈 구성을 삭제하시겠습니까? 이 작업은 되돌릴 수 없습니다!';
$lang["museumplus_module_setup"]='모듈 설정';
$lang["museumplus_module_name"]='MuseumPlus 모듈 이름';
$lang["museumplus_mplus_id_field"]='MuseumPlus ID 필드 이름';
$lang["museumplus_mplus_id_field_helptxt"]='비워 두면 기술 ID \'__id\' (기본값)을 사용합니다';
$lang["museumplus_rs_uid_field"]='ResourceSpace UID 필드';
$lang["museumplus_applicable_resource_types"]='적용 가능한 리소스 유형(들)';
$lang["museumplus_field_mappings"]='MuseumPlus - ResourceSpace 필드 매핑';
$lang["museumplus_add_mapping"]='매핑 추가';
$lang["museumplus_error_bad_conn_data"]='MuseumPlus 연결 데이터가 유효하지 않음';
$lang["museumplus_error_unexpected_response"]='예상치 못한 MuseumPlus 응답 코드 수신 - %code';
$lang["museumplus_error_no_data_found"]='MuseumPlus에서 이 MpID - %mpid에 대한 데이터를 찾을 수 없습니다';
$lang["museumplus_warning_script_not_completed"]='경고: MuseumPlus 스크립트가 \'%script_last_ran\' 이후로 완료되지 않았습니다.
성공적인 스크립트 완료 알림을 받은 경우에만 이 경고를 무시해도 됩니다.';
$lang["museumplus_error_script_failed"]='MuseumPlus 스크립트가 실행되지 않았습니다. 프로세스 잠금이 설정되어 있습니다. 이는 이전 실행이 완료되지 않았음을 나타냅니다.
실패한 실행 후 잠금을 해제해야 하는 경우, 다음과 같이 스크립트를 실행하십시오:
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='cron 기능이 성공적으로 실행되려면 $php_path 구성 옵션을 설정해야 합니다!';
$lang["museumplus_error_not_deleted_module_conf"]='요청된 모듈 구성을 삭제할 수 없습니다.';
$lang["museumplus_error_unknown_type_saved_config"]='\'museumplus_modules_saved_config\'의 유형이 알 수 없습니다!';
$lang["museumplus_error_invalid_association"]='잘못된 모듈 연결입니다. 올바른 모듈 및/또는 레코드 ID가 입력되었는지 확인하세요!';
$lang["museumplus_id_returns_multiple_records"]='여러 개의 레코드가 발견되었습니다 - 대신 기술 ID를 입력해 주세요';
$lang["museumplus_error_module_no_field_maps"]='MuseumPlus에서 데이터를 동기화할 수 없습니다. 이유: 모듈 \'%name\'에 필드 매핑이 구성되어 있지 않습니다.';
$lang["plugin-museumplus-title"]='MuseumPlus';
$lang["plugin-museumplus-desc"]='[고급] MuseumPlus의 REST API (MpRIA)를 사용하여 리소스 메타데이터를 추출할 수 있습니다.';
$lang["page-title_museumplus_museumplus_object_details"] = 'MuseumPlus 객체 세부정보';
$lang["page-title_museumplus_setup_module"] = 'MuseumPlus 모듈 설정';
$lang["page-title_museumplus_setup"] = 'MuseumPlus 플러그인 설정';
