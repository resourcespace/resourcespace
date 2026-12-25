<?php

$lang["totp_set_up"] = '다단계 인증(MFA) 설정';
$lang["totp_set_up_details"] = '아래의 QR 코드를 모바일 기기에서 TOTP 애플리케이션으로 스캔하세요.<br><br> 예를 들어, 앱 스토어에서 사용할 수 있는 Google Authenticator가 있습니다. 코드를 성공적으로 스캔한 후, 설치를 확인하기 위해 앱에서 표시된 여섯 자리 숫자를 입력하세요. 이후 로그인 시 앱에서 코드를 입력하라는 요청을 받게 됩니다.';
$lang["totp_code"] = '인증 코드';
$lang["totp_confirm"] = '확인';
$lang["totp_skip"] = '오늘 건너뛰기 (관리자 전용)';
$lang["totp_tries_exceeded"] = '최대 시도 횟수를 초과했습니다. 관리자에게 문의하십시오.';
$lang["totp_tries_left"] = '남은 시도 횟수';
$lang["totp_code_details"] = '인증기 앱에서 코드를 입력해 주세요.';
$lang["totp_reset"] = '이 사용자의 TOTP/MFA 상태를 재설정합니다; 사용자는 TOTP를 다시 설정하라는 메시지를 받게 됩니다.';

$lang["totp_date_binding"] = '사용자는 ...의 종료 후 TOTP 코드를 다시 입력하라는 요청을 받게 됩니다.';
$lang["totp_date_binding_d"] = '현재 날짜';
$lang["totp_date_binding_w"] = '현재 주(월요일부터 시작)';
$lang["totp_date_binding_m"] = '현재 월';
$lang["totp_date_binding_y"] = '현재 연도';
$lang["page-title_totp_setup"] = 'TOTP 플러그인 설정';
$lang["page-title_totp_totp"] = 'TOTP';
$lang["totp_saml"] = 'SAML을 통해 이미 인증된 사용자에 대해 TOTP 비활성화 (SAML 플러그인 필요)';

$lang['plugin-totp-title'] = 'TOTP';
$lang['plugin-totp-desc'] = 'Google Authenticator를 통한 TFA/MFA 지원';
