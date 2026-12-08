<?php

global $openai_gpt_api_key, $openai_gpt_model, $openai_gpt_token_limit, $openai_gpt_token_limit_days, 
       $openai_gpt_provider, $ollama_endpoint, $ollama_model, $ai_endpoint_connect_timeout, $ai_endpoint_timeout;

// Installation-only controls for hosted image search. Set allow_image_search to false on restricted sites.
global $openai_gpt_allow_image_search, $openai_gpt_image_search_model;
$openai_gpt_allow_image_search = $openai_gpt_allow_image_search ?? true;
$openai_gpt_image_search_model = $openai_gpt_image_search_model ?? 'gpt-6-astra';

// Provider to use for metadata processing requests - can be overriden remotely.
$openai_gpt_provider = $openai_gpt_provider ?? "openai";

// OpenAI key from https://openai.com/api/ - can be overriden remotely.
$openai_gpt_api_key = $openai_gpt_api_key ?? "";

// OpenAI GPT model to use - can be overriden remotely.
$openai_gpt_model = $openai_gpt_model ?? "gpt-6-luna";

// Ollama endpoint - can be overriden remotely.
$ollama_endpoint = $ollama_endpoint ?? "";

// Ollama model - can be overriden remotely.
$ollama_model = $ollama_model ?? "";

// The number of tokens that can be used in the specified time period, 0 is no limit
$openai_gpt_token_limit = $openai_gpt_token_limit ?? 0;

// The number of days the token limit applies to
$openai_gpt_token_limit_days = $openai_gpt_token_limit_days ?? 0;

$openai_gpt_fallback_model = "gpt-6-luna";
$openai_gpt_system_message = "You are a formal API required to extract or convert information from the data provided. For the provided %%IN_TYPE%% input, you will respond with %%OUT_TYPE%%";

$openai_gpt_example_json_user = "List the largest five cities in: Scotland";
$openai_gpt_example_json_assistant = json_encode(["Glasgow","Edinburgh","Aberdeen","Dundee","Inverness"]);

$openai_gpt_example_text_user = "Summarise this text in a single sentence with a maximum of 30 words: Jupiter is the fifth planet from the Sun 
and the largest in the Solar System. It is a gas giant with a mass one-thousandth that of the Sun, but two-and-a-half times that of 
all the other planets in the Solar System combined. Jupiter is one of the brightest objects visible to the naked eye in the night sky, 
and has been known to ancient civilizations since before recorded history. It is named after the Roman god Jupiter. When viewed from Earth,
 Jupiter can be bright enough for its reflected light to cast visible shadows, and is on average the third-brightest natural object 
 in the night sky after the Moon and Venus.";
$openai_gpt_example_text_assistant = "Jupiter, the largest planet in the Solar System, is a gas giant positioned fifth from the Sun, 
known for its brightness and ability to cast visible shadows, and is named after the Roman god Jupiter.";

$openai_gpt_message_text = "text inputs";
$openai_gpt_message_output_text = "plain text ready to display in a metadata field. Use ordinary sentences or paragraphs "
    . "without Markdown or HTML. Avoid heading markers, emphasis markers, tables and formatted links. "
    . "If the prompt asks for sources, write their URLs as plain text.";
$openai_gpt_message_input_JSON = "JSON encoded values.";
$openai_gpt_message_output_json = "a JSON encoded list of values as if provided by a traditional API.";

$openai_gpt_temperature = 0;

// Language to use for translations. If set to the empty string then the user's own language setting is used.
$openai_gpt_language = "";

// The following can't be changed from the plugin setup page
$openai_gpt_responses_endpoint = 'https://api.openai.com/v1/responses';
$openai_gpt_endpoint = "https://api.openai.com/v1/chat/completions";
$openai_gpt_max_tokens = 1000;
$openai_gpt_max_data_length = 10000;

$valid_ai_field_types = [
    FIELD_TYPE_RADIO_BUTTONS,
    FIELD_TYPE_CHECK_BOX_LIST,
    FIELD_TYPE_DROP_DOWN_LIST,
    FIELD_TYPE_DYNAMIC_KEYWORDS_LIST,
    FIELD_TYPE_TEXT_BOX_SINGLE_LINE,
    FIELD_TYPE_TEXT_BOX_MULTI_LINE,
    FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE,
    FIELD_TYPE_WARNING_MESSAGE,
    FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE,
    ];

// Allow plugin to overwrite existing data (e.g. exif data)
$openai_gpt_overwrite_data = false;

// Endpoint connect timeout in seconds, used for OpenAI AND Ollama requests
$ai_endpoint_connect_timeout = $ai_endpoint_connect_timeout ?? 3;

// Endpoint timeout in seconds, used for OpenAI AND Ollama requests
$ai_endpoint_timeout = $ai_endpoint_timeout ?? 30;

// OpenAI deprecated models that will be automatically overriden to $openai_gpt_fallback_model
$openai_gpt_deprecated_models = ['text-davinci-003',
                                 'gpt-4o',
                                 'gpt-4o-mini', 
                                 'gpt-4o-2024-05-13', 
                                 'gpt-4o-2024-08-06', 
                                 'gpt-4o-2024-11-20', 
                                 'gpt-4.1',
                                 'gpt-4.1-2025-04-14',
                                 'gpt-4.1-mini',
                                 'gpt-4.1-mini-2025-04-14',
                                ];
