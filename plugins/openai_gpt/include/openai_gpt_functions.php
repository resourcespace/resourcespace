<?php

/**
 * Send the new field value or image to the OpenAI API in order to update the linked field 
 *
 * @param int|array $resources          Resource ID or array of resource IDS
 * @param array     $target_field       Target metadata field array from get_resource_type_field()
 * @param array     $values             Array of strings from the field currently being processed
 * @param string    $file               Path to image file. If provided will use this file instead of metadata values
 * @param bool $run_image_search Whether to execute the search in this offline process.
 *
 * @return bool|array                    Array indicating success/failure 
 *                                      True for a successful update or queued update, false on failure.
 * 
 */
function openai_gpt_update_field(
    $resources,
    array $target_field,
    array $values,
    string $file = "",
    bool $run_image_search = false
) {
    global $valid_ai_field_types, $FIXED_LIST_FIELD_TYPES,$language, $defaultlanguage, $openai_gpt_message_input_JSON, 
    $openai_gpt_message_output_json, $openai_gpt_message_text, $openai_gpt_processed, $openai_gpt_api_key,
    $openai_gpt_temperature,$openai_gpt_example_json_user,$openai_gpt_example_json_assistant,$openai_gpt_example_text_user,
    $openai_gpt_example_text_assistant,$openai_gpt_max_tokens, $openai_gpt_max_data_length, $openai_gpt_system_message,
    $openai_gpt_message_output_text, $lang, $language, $languages, $openai_gpt_language, $openai_gpt_token_limit, 
    $openai_gpt_token_limit_days, $openai_gpt_endpoint, $ollama_endpoint, $ollama_hide_endpoint, $ollama_model, 
    $ollama_model_override;

    // Don't update if not a valid field type
    if (!in_array($target_field["type"],$valid_ai_field_types)) {
        return false;
    }

    $provider = openai_gpt_get_provider();
    
    // Check usage limits if set before any processing starts
    if ($provider == "openai" && $openai_gpt_token_limit !== 0 && $openai_gpt_token_limit_days !== 0) {
        $tokens_used = openai_gpt_get_tokens_used($openai_gpt_token_limit_days);

        if ($tokens_used > $openai_gpt_token_limit) {
            debug("openai_gpt_update_field - token limit $openai_gpt_token_limit exceeded - used $tokens_used in last $openai_gpt_token_limit_days days");
            return false;
        }
    }

    if(!is_array($resources)) {
        $resources = [$resources];
    }

    set_processing_message(((count($resources) > 1) ? $lang["openai_gpt_processing_multiple_resources"] : str_replace("[resource]", $resources[0], $lang["openai_gpt_processing_resource"])) . ": " . str_replace("[field]",$target_field["name"],$lang["openai_gpt_processing_field"]));

    // Define a language instruction based on the language of the current user.
    $output_language = $openai_gpt_language;
    if ($output_language == "") {
         // Empty string = use the language of the current user.
        $output_language = $language;
    }

    $language_instruction = " The response should be in language: " . $languages[$output_language];

    $resources = array_filter($resources, "is_int_loose");

    $results = [];
    // Only get data for resources in resource types which have access to the target field.
    // No need to get openai_gpt data for resources that update_field() can't update.
    if ($target_field['global'] === 0 && isset($target_field['resource_types'])) {
        $valid_resource_types = explode(',', $target_field['resource_types']);

        if (count($valid_resource_types) > 0) {
            $filtered_resources = array();
            foreach ($resources as $resource_ref) {
                $resource_ref_resource_type = get_resource_data($resource_ref)['resource_type'];
                if (in_array($resource_ref_resource_type, $valid_resource_types)) {
                    $filtered_resources[] = $resource_ref;
                } else {
                    debug("openai_gpt - skipping resource $resource_ref - target field unavailable for resource type $resource_ref_resource_type");
                    $results[$resource_ref] = false;
                }
            }

            $resources = $filtered_resources;
            if (count($resources) === 0) {
                // All resources filtered out, nothing to process.
                return $results;
            }
        }
    }

    $image_search = $file !== '' && openai_gpt_image_search_enabled($target_field);
    if ($image_search && !$run_image_search) {
        foreach ($resources as $resource) {
            $owner = $GLOBALS['userref'] ?? 0;
            if ($owner <= 0) {
                $owner = get_resource_data($resource)['created_by'] ?? 0;
            }
            $job = $owner > 0
                ? job_queue_add('openai_image_search', [
                    'resource' => (int) $resource,
                    'field' => (int) $target_field['ref'],
                ], $owner)
                : false;
            $results[$resource] = is_positive_int_loose($job) || $job === $lang['job_queue_duplicate_message'];
        }
        return $results;
    }

    $valid_response = false;
    if (trim($file) != "") {
        $file_data = file_get_contents($file);
        if ($file_data === false) {
            return false;
        }
        $file_data_base64 = base64_encode($file_data);
                               
        
        $return_json = in_array($target_field["type"],$FIXED_LIST_FIELD_TYPES);
        $outtype = $return_json ? $openai_gpt_message_output_json : $openai_gpt_message_output_text;
        $system_message = str_replace(["%%IN_TYPE%%","%%OUT_TYPE%%"],["image",$outtype],$openai_gpt_system_message) . $language_instruction;
       
        $messages = [];
        $messages[] = ["role" => "system", "content" => $system_message];

        if ($image_search) {
            $response = openai_gpt_search_image($file_data_base64, $system_message, $target_field, $return_json);
        } elseif ($provider == "ollama") {
            $messages[] = [
                "role" => "user",
                "content" => [
                    ["type" => "text", "text" => $target_field["openai_gpt_prompt"]],
                    ["type" => "image_url", "image_url" => "data:image/jpeg;base64," . $file_data_base64]
                ]
            ];
        } else {
            $messages[] = [
                "role" => "user",
                "content" => [
                    ["type" => "text", "text" => $target_field["openai_gpt_prompt"]],
                    ["type" => "image_url",
                        "image_url" => [
                        "url" => "data:image/jpeg;base64, " . $file_data_base64,
                        "detail" => "low"
                        ]
                    ]
                ]
            ];
        }

        debug("openai_gpt - sending request prompt for image");
    } else {
        // Get data to use
        // Remove any i18n variants and use default system language
        $prompt_values  = [];
        $saved_language = $language;
        $language       = $defaultlanguage;
        
        foreach ($values as $value) {
            if (substr($value, 0, 1) == "~") {
                $prompt_values[] = mb_strcut(i18n_get_translated($value), 0, $openai_gpt_max_data_length);
            } elseif (trim($value) != "") {
                $prompt_values[] = mb_strcut($value, 0, $openai_gpt_max_data_length);
            }
        }

        $language = $saved_language;
    
        // Generate prompt (only if there are any strings)
        if (count($prompt_values) == 0) {
            // No nodes present, fake a valid response to clear target field
            $newvalue = '';
            $valid_response = true;
            $messages = [];
        } else {
            $send_as_json = count($prompt_values) > 1;
            $return_json = in_array($target_field["type"], $FIXED_LIST_FIELD_TYPES);

            $intype = $send_as_json ? $openai_gpt_message_input_JSON : $openai_gpt_message_text; 
            $outtype = $return_json ? $openai_gpt_message_output_json : $openai_gpt_message_output_text;

            $system_message = str_replace(["%%IN_TYPE%%", "%%OUT_TYPE%%"], [$intype, $outtype], $openai_gpt_system_message) . $language_instruction;

            $messages = [];
            $messages[] = ["role" => "system", "content" => $system_message];

            // Give a sample 
            if (in_array($target_field["type"], $FIXED_LIST_FIELD_TYPES)) {
                $messages[] = ["role" => "user", "content" => $openai_gpt_example_json_user];
                $messages[] = ["role" => "assistant", "content" => $openai_gpt_example_json_assistant];
            } else {
                $messages[] = ["role" => "user", "content" => $openai_gpt_example_text_user];
                $messages[] = ["role" => "assistant", "content" => $openai_gpt_example_text_assistant];
            }

            $messages[] = ["role" => "user", "content" => $target_field["openai_gpt_prompt"] . ": " . ($send_as_json ? json_encode($prompt_values) : $prompt_values[0])];
        }
    }
   
    

    if (!$image_search) {
        // Determine endpoint, api key and model to use
        if ($provider == "ollama") {
            $endpoint = isset($ollama_hide_endpoint) ? $ollama_hide_endpoint : $ollama_endpoint;
            // No API key required for Ollama at the moment
            $api_key = "";
            $model = isset($ollama_model_override) ? $ollama_model_override : $ollama_model;
        } else {
            // OpenAI
            $endpoint = $openai_gpt_endpoint;
            $api_key = $openai_gpt_api_key;

            if (trim($api_key) == "") {
                debug("openai_gpt error - missing API key for OpenAI");
            }

            $model_config = openai_gpt_resolve_model();
            $model = $model_config['model'];

        }

        debug("openai_gpt - sending $provider request prompt " . json_encode($messages));

        $response = openai_gpt_generate_completions($endpoint, $api_key, $model, $messages, $openai_gpt_temperature, $openai_gpt_max_tokens);
    }

    if (trim($response) != "") {
        debug("response from openai_gpt_generate_completions() : " . $response);
        if (in_array($target_field["type"], $FIXED_LIST_FIELD_TYPES)) {
            // Clean up response
            if (substr($response, 0, 7) == "```json") {
                debug("openai_gpt - extracting JSON text");
                $response = substr(trim($response, " `\""), 4);
            } else {
                $response = trim($response, " \"");
            }

            $apivalues = json_decode(trim($response), true);

            if (json_last_error() !== JSON_ERROR_NONE || !is_array($apivalues)) {
                debug("openai_gpt error - invalid JSON text response received from API: " . json_last_error_msg() . " " . trim($response));
                if (strpos($response, ",") !== false) {
                    // Try and split on comma
                    $apivalues = explode(",",$response);
                } else {
                    $apivalues = [$response];
                }
            }
            // The returned array elements may be associative or contain sub arrays - convert to list of strings
            $newstrings = [];
            foreach ($apivalues as $attribute=>&$value) {
                if (is_array($value)) {
                    $value = json_encode($value);
                }                
                $newstrings[] = is_int_loose($attribute) ? $value : $attribute . " : " . $value;
            }            
            // update_field() will separate on NODE_NAME_STRING_SEPARATOR
            $newvalue = implode(NODE_NAME_STRING_SEPARATOR, $newstrings);
        } else {
            $newvalue = trim($response, " \"");
        }

        $valid_response = true;

    } else {
        debug("openai_gpt error - empty response received from API: '" . trim($response) . "'");
    }

    foreach ($resources as $resource) {
        $valuepresent = false;
        if (!$GLOBALS["openai_gpt_overwrite_data"]) {
            $current_data = get_data_by_field($resource, $target_field["ref"]);
            if (trim((string) $current_data) !== '') {
                $valuepresent = true;
            }
        }
        if (isset($openai_gpt_processed[$resource . "_" . $target_field["ref"]]) || $valuepresent) {
            // This resource/field has already been processed, or already has data present
            continue;
        }
        if ($valid_response) {
            debug("openai_gpt_update_field() - resource # " . $resource . ", target field #" . $target_field["ref"]);
            // Set a flag to prevent any possibility of infinite recursion within update_field()
            $openai_gpt_processed[$resource . "_" . $target_field["ref"]] = true;
            $result = update_field($resource,$target_field["ref"],$newvalue);
            $results[$resource] = $result;
        } else {
            $results[$resource] = false;
        }
    }
    return $results;
    }

/**
 * Call OpenAI compatibile APIs
 *
 * Refer to https://beta.openai.com/docs/api-reference for detailed explanation
 * 
 * @param string    $endpoint           API endpoint
 * @param string    $api_key            API key 
 * @param string    $model              Model name e.g. "text-davinci-003"
 * @param array     $messages           Array of prompt messages to generate response from API.
 *                                      See https://platform.openai.com/docs/guides/chat/introduction for more information
 * @param float     $temperature        Value between 0 and 1 - higher values means model will take more risks. Default 0.
 * @param int       $max_tokens         Maximum tokens to generate per completion, including reasoning tokens where applicable, default 2048
 * 
 * @return string   The first API response text output
 * 
 */
function openai_gpt_generate_completions($endpoint, $api_key, $model, $messages, $temperature = 0, $max_tokens = 2048)
{
    global $openai_response_cache, $userref, $ai_endpoint_connect_timeout, $ai_endpoint_timeout;

    $provider = openai_gpt_get_provider();

    // $temperature must be between 0 and 1
    $temperature = floatval($temperature);
    $invalid_temperature = $temperature > 1 || $temperature < 0;
    $requested_temperature = $temperature;
    if ($invalid_temperature) {
        $temperature = 0;
    }
    $max_tokens = (int) $max_tokens;

    // Return cached responses before preparing the request.
    $cache_key = md5(json_encode([$provider, $endpoint, $model, $messages, $temperature, $max_tokens]));
    if (isset($openai_response_cache[$cache_key])) {
        debug("openai_gpt_generate_completions() cache hit - returning cached response");
        return $openai_response_cache[$cache_key];
    }

    debug("openai_gpt_generate_completions() \$provider=" . $provider . " \$model = '" . $model . "', \$prompt = '" . json_encode($messages) . "' \$temperature = '" . $temperature . "', \$max_tokens = " . $max_tokens);
    if ($invalid_temperature) {
        debug("openai_gpt invalid temperature value set : '" . $requested_temperature . "'");
    }

    if ($api_key !== "") {
        // Set the headers for the request
        debug("openai_gpt API key provided, setting headers");
        $headers = [
            "Content-Type: application/json",
            "Authorization: Bearer $api_key",
        ];
    } else {
        debug("openai_gpt no API key provided");
        $headers = [];
    }

    // Set the data to send with the request
    if ($provider === 'openai' && $model === 'gpt-6-luna') {
        // Request shape for gpt-6-luna
        $data = [
            "model"                 => $model,
            "messages"              => $messages,
            "temperature"           => $temperature,
            "max_completion_tokens" => $max_tokens,
            "reasoning_effort"      => "none",
        ];
    } else {
        $data = [
            "model"       => $model,
            "messages"    => $messages,
            "temperature" => $temperature,
            "max_tokens"  => $max_tokens,
        ];
    }

    // Initialize cURL
    $ch = curl_init($endpoint);
    
    // Set the options for the request
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => $ai_endpoint_connect_timeout,
        CURLOPT_TIMEOUT => $ai_endpoint_timeout,
    ]);

    // Send the request and get the response
    $response = curl_exec($ch);

    // Decode the response as JSON
    debug("openai_gpt_generate_completions original response : " . print_r($response, true));
    $response_data = json_decode($response, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        debug("openai_gpt error - invalid JSON response received from API: " . json_last_error_msg() . " " . trim($response));
        $openai_response_cache[$cache_key] = false;
        return false;
    }

    $error = $response_data["error"] ?? ($response_data["error"][0] ?? []);

    if (!empty($error)) {
        debug("openai_gpt_generate_completions API error - type:" . $error["type"] . ", message: " . $error["message"]);
        $openai_response_cache[$cache_key] = false;
        return false;
    }

    // Log the usage
    if (isset($response_data["usage"]["total_tokens"]) && is_numeric($response_data["usage"]["total_tokens"])) {
        if ($provider == "openai") {
            daily_stat("OpenAI Token Usage", $userref, $response_data["usage"]["total_tokens"]);
        } else {
            daily_stat("Ollama Usage", $userref, 1);
        }   
    }

    // Return the text from the completions
    if (isset($response_data["choices"][0]["message"]["content"])) {
        $return = $response_data["choices"][0]["message"]["content"];
        $openai_response_cache[$cache_key] = $return;
        return $return;
    }

    return false;
}

/**
 * Resolve the OpenAI model without changing the saved configuration.
 *
 * A nonblank string override takes precedence, including explicitly overridden deprecated models.
 * Invalid or blank overrides are ignored. Other configured model names are preserved, except that
 * invalid, blank and deprecated configured values use the fallback model. This does not select
 * Ollama models or validate model availability with a provider.
 *
 * @return array{model: string, source: string, reason: string|null, invalid_override: bool}
 *     The effective model; its source (override, configured or fallback); the fallback reason
 *     (invalid, blank or deprecated); and whether an invalid or blank override was ignored.
 */
function openai_gpt_resolve_model(): array
{
    global $openai_gpt_model, $openai_gpt_model_override, $openai_gpt_fallback_model,
        $openai_gpt_deprecated_models;

    $invalid_override = isset($openai_gpt_model_override);
    if (is_string($openai_gpt_model_override) && trim($openai_gpt_model_override) !== '') {
        return [
            'model' => trim($openai_gpt_model_override),
            'source' => 'override',
            'reason' => null,
            'invalid_override' => false,
        ];
    }

    $model = is_string($openai_gpt_model) ? trim($openai_gpt_model) : '';
    $reason = null;
    
    if (!is_string($openai_gpt_model)) {
        $reason = 'invalid';
    } elseif ($model === '') {
        $reason = 'blank';
    } elseif (in_array($model, $openai_gpt_deprecated_models, true)) {
        $reason = 'deprecated';
    }

    return [
        'model' => $reason === null ? $model : $openai_gpt_fallback_model,
        'source' => $reason === null ? 'configured' : 'fallback',
        'reason' => $reason,
        'invalid_override' => $invalid_override,
    ];
}

/**
 * Return array of resource type field refs for a given openai_gpt_input_field value.
 * 
 * @param  int   $field   ID of GPT input field.
 */
function openai_gpt_get_dependent_fields(int $field): array
{
    return ps_array("SELECT ref AS `value` FROM resource_type_field WHERE openai_gpt_input_field = ?", ["i", $field]);
}

/**
 * Return an array of resource type field refs for all AI configured fields
 * 
 * @return array    Array field references for all AI configured fields 
 */
function openai_gpt_get_configured_fields(): array
{
    global $valid_ai_field_types;

    $results = [];

    $ai_fields = ps_array("SELECT ref AS `value` FROM resource_type_field WHERE openai_gpt_input_field IS NOT NULL AND openai_gpt_prompt IS NOT NULL ORDER BY ref ASC");

    foreach($ai_fields as $ai_field) {

        $ai_field_data = get_resource_type_field($ai_field);

        if(!in_array($ai_field_data["type"], $valid_ai_field_types)) {
            continue;
        } else {
            $results[] = $ai_field_data;
        }
    }

    return $results;

}

/**
 * Return a count of tokens used by GPT during the number of days passed as a parameter.
 * Defaults to using 30 days if 0 or less is passed.
 * 
 * @return int    Count of tokens used in $days days 
 */
function openai_gpt_get_tokens_used(int $days): int
{
    if ($days <= 0) {
        $days = 30;
    }
    
    clear_query_cache("gpt_token_check");

    return (int) ps_value("SELECT SUM(`count`) value 
                                FROM daily_stat 
                                WHERE activity_type = 'OpenAI Token Usage'
                                AND DATEDIFF(NOW(), CONCAT(`year`, '-', LPAD(`month`, 2, '0'), '-', LPAD(`day`, 2, '0'))) <= ?;", array("i", $days), 0, "gpt_token_check");
}

/**
 * Return the configured AI provider handles the remote override.
 * 
 * @return string    Currently configured AI provider
 */
function openai_gpt_get_provider(): string
{
    global $openai_gpt_provider_override, $openai_gpt_provider;

    return (isset($openai_gpt_provider_override) && $openai_gpt_provider_override) ? $openai_gpt_provider_override : $openai_gpt_provider;

}

/** @return bool Whether this installation can offer offline OpenAI image search. */
function openai_gpt_image_search_available(): bool
{
    return !empty($GLOBALS['openai_gpt_allow_image_search']) && openai_gpt_get_provider() === 'openai';
}

/**
 * @param array $field Target field configuration.
 * @return bool Whether this field uses the preview and hosted image search.
 */
function openai_gpt_image_search_enabled(array $field): bool
{
    return openai_gpt_image_search_available()
        && (int) ($field['openai_gpt_input_field'] ?? 0) === -1
        && !empty($field['openai_gpt_image_search']);
}

/**
 * Request one field value using hosted image and text search. Record billed token usage.
 *
 * @param string $image Base64-encoded JPEG preview.
 * @param string $instructions Field output and language instructions.
 * @param array $field Target field with the administrator's prompt.
 * @param bool $keywords Whether the field expects a list of values.
 * @return string Field text or a JSON list for the existing metadata writer, or empty on failure.
 */
function openai_gpt_search_image(string $image, string $instructions, array $field, bool $keywords): string
{
    global $openai_gpt_api_key, $openai_gpt_image_search_model, $ai_endpoint_connect_timeout, $userref;

    if ($openai_gpt_api_key === '' || $image === '') {
        return '';
    }
    $value_schema = $keywords ? ['type' => 'array', 'items' => ['type' => 'string']] : [
        'type' => 'string',
        'description' => 'The finished metadata in plain text. Use line breaks for paragraphs and plain URLs for links. '
            . 'Do not use Markdown or HTML formatting.',
    ];
    $request = [
        'model' => $GLOBALS['openai_gpt_model_override'] ?? $openai_gpt_image_search_model,
        'instructions' => $instructions
            . ' Compare visual details with web image results. Avoid unsupported identifications.',
        'input' => [['role' => 'user', 'content' => [
            ['type' => 'input_text', 'text' => $field['openai_gpt_prompt']],
            ['type' => 'input_image', 'image_url' => 'data:image/jpeg;base64,' . $image, 'detail' => 'high'],
        ]]],
        'reasoning' => ['effort' => 'high'],
        'tools' => [[
            'type' => 'web_search',
            'search_content_types' => ['image', 'text'],
            'image_settings' => ['max_results' => 8, 'caption' => true],
            'search_context_size' => 'high',
        ]],
        'tool_choice' => 'required',
        'max_tool_calls' => 8,
        'include' => ['web_search_call.results'],
        'max_output_tokens' => 16000,
        'store' => false,
        'text' => ['format' => [
            'type' => 'json_schema',
            'name' => 'metadata_field',
            'strict' => true,
            'schema' => [
                'type' => 'object',
                'properties' => ['value' => $value_schema],
                'required' => ['value'],
                'additionalProperties' => false,
            ],
        ]],
    ];
    $curl = curl_init($GLOBALS['openai_gpt_responses_endpoint']);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $openai_gpt_api_key],
        CURLOPT_POSTFIELDS => json_encode($request, JSON_THROW_ON_ERROR),
        CURLOPT_CONNECTTIMEOUT => $ai_endpoint_connect_timeout,
        CURLOPT_TIMEOUT => 600,
    ]);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($body === false || $status !== 200) {
        debug('OpenAI image search failed (HTTP ' . $status . ', cURL ' . curl_errno($curl) . ')');
        return '';
    }
    $response = json_decode($body, true);
    if (isset($response['usage']['total_tokens'])) {
        daily_stat('OpenAI Token Usage', $userref, (int) $response['usage']['total_tokens']);
    }
    return openai_gpt_image_search_value(is_array($response) ? $response : [], $keywords);
}

/**
 * @param array $response Decoded Responses API result.
 * @param bool $keywords Whether the field expects a list of values.
 * @return string Field value, or empty if the search or field output was incomplete.
 */
function openai_gpt_image_search_value(array $response, bool $keywords): string
{
    if (($response['status'] ?? '') !== 'completed') {
        return '';
    }
    $found_image = false;
    $text = '';
    foreach ($response['output'] ?? [] as $item) {
        if ($item['type'] === 'web_search_call' && ($item['status'] ?? '') === 'completed') {
            $found_image = $found_image || in_array('image_result', array_column($item['results'] ?? [], 'type'), true);
        } elseif ($item['type'] === 'message') {
            foreach ($item['content'] ?? [] as $part) {
                if ($part['type'] !== 'output_text') {
                    return '';
                }
                $text .= $part['text'];
            }
        }
    }
    $value = json_decode($text, true)['value'] ?? null;
    if (!$found_image) {
        return '';
    }
    if (!$keywords) {
        return is_string($value) ? trim($value) : '';
    }
    if (!is_array($value) || !array_is_list($value) || $value === []) {
        return '';
    }
    foreach ($value as $keyword) {
        if (!is_string($keyword) || trim($keyword) === '') {
            return '';
        }
    }
    return json_encode($value, JSON_THROW_ON_ERROR);
}
