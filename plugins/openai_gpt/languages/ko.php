<?php


$lang["openai_gpt_api_key"]='OpenAI API 키. API 키를 <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>에서 받으세요';
$lang["openai_gpt_temperature"]='0과 1 사이의 샘플링 온도 (값이 높을수록 모델이 더 많은 위험을 감수함)';
$lang["openai_gpt_max_tokens"]='최대 토큰';
$lang["openai_gpt_advanced"]='경고 - 이 섹션은 테스트 목적으로만 사용되며 실제 시스템에서는 변경하지 마십시오. 여기서 플러그인 옵션을 변경하면 구성된 모든 메타데이터 필드의 동작에 영향을 미칩니다. 신중하게 변경하십시오!';
$lang["openai_gpt_system_message"]='초기 시스템 메시지 텍스트. 자리 표시자 %%IN_TYPE%% 및 %%OUT_TYPE%%는 소스/대상 필드 유형에 따라 \'text\' 또는 \'json\'으로 대체됩니다';
$lang["plugin-openai_gpt-title"]='OpenAI API GPT 통합';
$lang["plugin-openai_gpt-desc"]='OpenAI 생성 메타데이터. 구성된 필드 데이터를 OpenAI API에 전달하고 반환된 정보를 저장합니다.';
$lang["openai_gpt_model_override"]='모델이 글로벌 구성에서 다음으로 잠겼습니다: [model]';
$lang["openai_gpt_processing_multiple_resources"]='다중 리소스';
$lang["openai_gpt_processing_resource"]='리소스 [resource]';
$lang["openai_gpt_processing_field"]='필드 \'[field]\'에 대한 AI 처리';
$lang["openai_gpt_language"] = '출력 언어';
$lang["openai_gpt_language_user"] = '현재 사용자의 언어';
$lang["openai_gpt_overwrite_data"] = '구성된 필드의 기존 데이터를 덮어쓸까요?';
$lang["openai_gpt_title"] = 'OpenAI/Ollama 메타데이터 처리';
$lang["openai_gpt_intro"] = '기존 데이터 또는 리소스 미리보기 이미지를 OpenAI API(또는 Ollama와 같은 호환 가능한 API)에 전달하여 생성된 메타데이터를 사용자 정의 가능한 프롬프트와 함께 추가합니다. 자세한 정보는 <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>OpenAI 문서</a>를 참조하세요.';
$lang["property-openai_gpt_prompt"] = 'AI 처리 프롬프트';
$lang["property-openai_gpt_input_field"] = 'AI 처리 입력';
$lang["openai_gpt_model"] = 'OpenAI 모델 사용 (예: \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Source';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = '기존 AI 필드 처리';
$lang["openai_gpt_process_existing_configure"] = '기존 AI 필드를 처리하도록 작업 구성';
$lang["openai_gpt_process_existing_field_ref"] = 'AI 필드';
$lang["openai_gpt_process_existing_overwrite"] = '덮어쓰기';
$lang["openai_gpt_process_existing_field_ref_help"] = '이것은 업데이트할 대상 필드입니다.';
$lang["openai_gpt_process_existing_collection_refs_help"] = '이 옵션을 설정하면 나열된 컬렉션의 리소스만 처리됩니다. 컬렉션이 지정되지 않으면 모든 적합한 리소스가 처리됩니다. 컬렉션은 쉼표로 구분된 목록과 범위를 사용하여 지정할 수 있습니다. 예: 100,105,110-115';
$lang["openai_gpt_process_existing_overwrite_help"] = '이 옵션을 설정하면 대상 필드의 기존 데이터가 덮어쓰여집니다. 덮어쓰기가 활성화되고 입력 필드에 데이터가 없으면 대상 필드가 지워진다는 점에 유의하십시오.';
$lang["openai_gpt_limit_warning"] = '경고 - 토큰 한도를 초과했으므로 추가 OpenAI API 호출이 작동하지 않습니다. GPT 필드는 처리되지 않습니다.';
$lang["openai_gpt_limit_warning_short"] = '경고 - 토큰 한도를 초과했으므로 GPT 필드는 처리되지 않습니다.';
$lang["openai_gpt_usage_days"] = '지난 %%DAYS%%일 동안의 토큰 사용량';
$lang["openai_gpt_token_limit"] = '토큰 한도';
$lang["openai_gpt_no_token_limit"] = '토큰 제한이 구성되지 않음';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% 매 %%DAYS%% 일 동안';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% 토큰';
$lang["openai_gpt_provider"] = 'AI 제공자';
$lang["openai_gpt_provider_override"] = '제공자가 전역 구성에서 잠겼습니다: [provider]';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Ollama 모델 사용 (예: \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Ollama 엔드포인트 사용 (예: http://[IP]:11434/v1/chat/completions)';

$lang['openai_gpt_image_search'] = '고급 OpenAI 이미지 검색 사용';
$lang['openai_gpt_image_search_help'] = 'AI 처리 입력이 미리보기 이미지일 때 OpenAI는 웹에서 일치하는 이미지를 검색합니다. 이러한 일치는 특정 장소, 랜드마크 및 제품을 보다 정확하게 식별하는 데 도움이 되는 컨텍스트를 제공합니다. 업로드 후 오프라인 작업이 이 필드를 채우므로 메타데이터가 즉시 표시되지 않습니다. 처리는 오프라인 작업 대기열과 예약된 작업자가 필요합니다.';

$lang['openai_gpt_model_fallback_blank'] = 'OpenAI의 경우 구성된 모델이 비어 있으므로 [model]이 사용됩니다.';
$lang['openai_gpt_model_fallback_invalid'] = '구성된 OpenAI 모델은 텍스트여야 합니다. 수정될 때까지 OpenAI에는 [model]이 사용됩니다.';
$lang['openai_gpt_model_fallback_deprecated'] = 'OpenAI의 경우 구성된 모델이 더 이상 사용되지 않으므로 [model]이 사용됩니다.';
$lang['openai_gpt_model_invalid_override'] = 'OpenAI 모델 재정의가 잘못되었거나 비어 있어 무시되었습니다. OpenAI에는 [model]이 사용됩니다.';
