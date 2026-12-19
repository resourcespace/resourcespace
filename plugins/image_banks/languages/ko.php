<?php


$lang["image_banks_configuration"]='이미지 뱅크';
$lang["image_banks_search_image_banks_label"]='외부 이미지 뱅크 검색';
$lang["image_banks_pixabay_api_key"]='API 키';
$lang["image_banks_image_bank"]='이미지 뱅크';
$lang["image_banks_image_bank_source"]='이미지 뱅크 소스';
$lang["image_banks_create_new_resource"]='새 리소스 생성';
$lang["image_banks_shutterstock_token"]='셔터스톡 토큰 (<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>생성</a>)';
$lang["image_banks_shutterstock_result_limit"]='결과 제한 (무료 계정의 경우 최대 1000)';
$lang["image_banks_shutterstock_id"]='Shutterstock 이미지 ID';
$lang["image_banks_label_resourcespace_instances_cfg"]='인스턴스 접근 (형식: i18n 이름|기본 URL|사용자 이름|키|구성)';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE 크기';
$lang["image_banks_label_select_providers"]='활성 제공자 선택';
$lang["image_banks_view_on_provider_system"]='%PROVIDER 시스템에서 보기';
$lang["image_banks_system_unmet_dependencies"]='ImageBanks 플러그인에 충족되지 않은 시스템 종속성이 있습니다!';
$lang["image_banks_provider_unmet_dependencies"]='\'%PROVIDER\' 제공자는 충족되지 않은 종속성이 있습니다!';
$lang["image_banks_provider_id_required"]='검색을 완료하려면 제공자 ID가 필요합니다';
$lang["image_banks_provider_not_found"]='ID를 사용하여 제공자를 식별할 수 없습니다';
$lang["image_banks_bad_request_title"]='잘못된 요청';
$lang["image_banks_bad_request_detail"]='\'%FILE\'에서 요청을 처리할 수 없습니다';
$lang["image_banks_unable_to_create_resource"]='새 리소스를 생성할 수 없습니다!';
$lang["image_banks_unable_to_upload_file"]='외부 이미지 뱅크에서 리소스 #%RESOURCE에 파일을 업로드할 수 없습니다';
$lang["image_banks_try_again_later"]='나중에 다시 시도해 주세요!';
$lang["image_banks_warning"]='경고:';
$lang["image_banks_warning_rate_limit_almost_reached"]='제공자 \'%PROVIDER\'는 %RATE-LIMIT-REMAINING번 더 검색을 허용합니다. 이 제한은 %TIME 후에 초기화됩니다';
$lang["image_banks_try_something_else"]='다른 것을 시도해 보세요.';
$lang["image_banks_error_detail_curl"]='php-curl 패키지가 설치되지 않았습니다';
$lang["image_banks_error_generic_parse"]='다중 인스턴스를 위한 제공자 구성 구문 분석 불가';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='\'%PROVIDER\' (provider) 인스턴스에 대한 잘못된 구성 형식';
$lang["image_banks_error_bad_url_scheme"]='\'%PROVIDER\' (provider) 인스턴스에 잘못된 URL 스킴이 발견되었습니다';
$lang["image_banks_error_unexpected_response"]='죄송합니다, 제공자로부터 예상치 못한 응답을 받았습니다. 추가 조사를 위해 시스템 관리자에게 문의하십시오 (디버그 로그를 참조하십시오).';
$lang["image_banks_local_download_attempt"]='사용자가 허용된 제공자가 아닌 시스템을 가리켜 ImageBank 플러그인을 사용하여 \'%FILE\'을(를) 다운로드하려고 시도했습니다';
$lang["image_banks_bad_file_create_attempt"]='사용자가 허용된 제공자가 아닌 시스템을 가리켜 ImageBank 플러그인을 사용하여 \'%FILE\' 파일로 리소스를 생성하려고 시도했습니다';
$lang["image_banks_createdfromimagebanks"]='이미지 뱅크 플러그인에서 생성됨';
$lang["plugin-image_banks-title"]='이미지 뱅크';
$lang["plugin-image_banks-desc"]='사용자가 외부 이미지 뱅크를 선택하여 검색할 수 있도록 허용합니다. 사용자는 반환된 결과를 기반으로 새 리소스를 다운로드하거나 생성할 수 있습니다.';
$lang["page-title_image_banks_download"] = '리소스 다운로드';
$lang["page-title_image_banks_search"] = '검색';
$lang["page-title_image_banks_setup"] = '이미지 뱅크 플러그인 설정';
$lang["page-title_image_banks_shutterstock_license"] = 'Shutterstock 이미지 보기';
$lang["page-title_image_banks_view"] = '리소스 보기';

$lang['image_banks_attribution'] = '%SOURCE의 %AUTHOR 사진';
$lang['image_banks_unsplash_key_required'] = 'Unsplash는 유효한 서버 측 액세스 키가 필요합니다.';
$lang['image_banks_unsplash_unavailable'] = 'Unsplash 검색을 현재 사용할 수 없습니다.';
$lang['image_banks_unsplash_key'] = 'Unsplash 애플리케이션 액세스 키';
$lang['image_banks_unsplash_setup'] = '액세스 키를 입력한 후 위에서 Unsplash를 선택하세요. 저장된 키를 유지하려면 필드를 비워 두세요. 다운로드하려면 Unsplash에서 결과를 여세요.';
$lang['image_banks_openverse_unavailable'] = 'Openverse 검색을 현재 사용할 수 없습니다.';
$lang['image_banks_openverse_source'] = 'Openverse 소스';
$lang['image_banks_openverse_all_sources'] = '모든 소스';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons (가져오기 지원)';
$lang['image_banks_import_resource'] = '가져오기';

$lang['image_banks_openverse_setup'] = '위에서 Openverse를 선택하여 공개 라이선스 이미지를 검색하세요. Wikimedia Commons의 지원되는 사진을 가져올 수 있습니다. 다른 결과는 Openverse에서 열립니다.';
$lang['image_banks_license_record_failed'] = '리소스는 생성되었으나 라이선스를 기록할 수 없습니다.';

$lang['image_banks_openverse_licence'] = 'Openverse 라이선스';
$lang['image_banks_openverse_commercial'] = '상업적 사용 허용';
$lang['image_banks_openverse_all_licences'] = '모든 라이선스';
$lang['image_banks_importing_resource'] = '리소스 가져오는 중';
$lang['image_banks_import_all'] = '이 페이지의 모든 항목 가져오기';
$lang['image_banks_importing_page'] = '이미지 %CURRENT% / %TOTAL% 가져오는 중';
$lang['image_banks_import_summary'] = '가져온 항목: %IMPORTED%. 실패한 항목: %FAILED%.';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock는 유효한 액세스 토큰이 필요합니다.';
