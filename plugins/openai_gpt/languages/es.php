<?php


$lang["openai_gpt_temperature"]='Muestreo de temperatura entre 0 y 1 (valores más altos significan que el modelo tomará más riesgos)';
$lang["openai_gpt_max_tokens"]='Máximo de tokens';
$lang["openai_gpt_advanced"]='ADVERTENCIA: Esta sección es solo para fines de prueba y no debe ser modificada en sistemas en vivo. Cambiar cualquiera de las opciones del complemento aquí afectará el comportamiento de todos los campos de metadatos que se hayan configurado. ¡Realice cambios con precaución!';
$lang["openai_gpt_system_message"]='Texto inicial del mensaje del sistema. Los marcadores %%IN_TYPE%% y %%OUT_TYPE%% serán reemplazados por \'texto\' o \'json\' dependiendo de los tipos de campo de origen/destino';
$lang["openai_gpt_api_key"]='Clave API de OpenAI. Obtén tu clave API desde <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>';
$lang["plugin-openai_gpt-title"]='Integración de la API GPT de OpenAI';
$lang["plugin-openai_gpt-desc"]='Metadatos generados por OpenAI. Pasa los datos de campo configurados a la API de OpenAI y almacena la información devuelta.';
$lang["openai_gpt_model_override"]='El modelo ha sido bloqueado en la configuración global a: [model]';
$lang["openai_gpt_processing_multiple_resources"]='Múltiples recursos';
$lang["openai_gpt_processing_resource"]='Recurso [resource]';
$lang["openai_gpt_processing_field"]='Procesamiento de IA para el campo \'[field]\'';
$lang["openai_gpt_language"] = 'Idioma de salida';
$lang["openai_gpt_language_user"] = 'El idioma del usuario actual';
$lang["openai_gpt_overwrite_data"] = '¿Sobrescribir los datos existentes en los campos configurados?';
$lang["openai_gpt_title"] = 'Procesamiento de metadatos de OpenAI/Ollama';
$lang["openai_gpt_intro"] = 'Agrega metadatos generados al pasar datos existentes o una imagen de vista previa de un recurso a la API de OpenAI (o compatible, como Ollama) con un aviso personalizable. Consulta la <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>documentación de OpenAI</a> para obtener información más detallada.';
$lang["property-openai_gpt_prompt"] = 'Solicitud de procesamiento de IA';
$lang["property-openai_gpt_input_field"] = 'Entrada de Procesamiento de IA';
$lang["openai_gpt_model"] = 'Modelo de OpenAI a utilizar (por ejemplo, \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Source';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = 'Procesar campos de IA existentes';
$lang["openai_gpt_process_existing_configure"] = 'Configurar trabajo para procesar campos de IA existentes';
$lang["openai_gpt_process_existing_field_ref"] = 'Campo de IA';
$lang["openai_gpt_process_existing_overwrite"] = 'Sobrescribir';
$lang["openai_gpt_process_existing_field_ref_help"] = 'Este es el campo objetivo que se debe actualizar.';
$lang["openai_gpt_process_existing_collection_refs_help"] = 'Configurar esta opción significará que solo se procesarán los recursos en las colecciones listadas. Si no se especifican colecciones, se procesarán TODOS los recursos adecuados. Las colecciones se pueden especificar utilizando una lista separada por comas, así como rangos, por ejemplo, 100,105,110-115';
$lang["openai_gpt_process_existing_overwrite_help"] = 'Configurar esta opción significará que cualquier dato existente en el campo de destino será sobrescrito. Tenga en cuenta que si la opción de sobrescribir está habilitada y el campo de entrada no contiene datos, entonces el campo de destino será borrado.';
$lang["openai_gpt_limit_warning"] = 'ADVERTENCIA - Se ha superado el límite de tokens, por lo que las llamadas adicionales a la API de OpenAI no funcionarán. Los campos de GPT no serán procesados.';
$lang["openai_gpt_limit_warning_short"] = 'ADVERTENCIA - Se ha superado el límite de tokens, por lo que los campos de GPT no serán procesados.';
$lang["openai_gpt_usage_days"] = 'Uso de tokens en los últimos %%DAYS%% días';
$lang["openai_gpt_token_limit"] = 'Límite de tokens';
$lang["openai_gpt_no_token_limit"] = 'No se ha configurado un límite de tokens';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% por %%DAYS%% días';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% tokens';
$lang["openai_gpt_provider"] = 'Proveedor de IA';
$lang["openai_gpt_provider_override"] = 'El proveedor ha sido bloqueado en la configuración global a: [provider]';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Modelo de Ollama a utilizar (por ejemplo, \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Punto final de Ollama a usar (por ejemplo, http://[IP]:11434/v1/chat/completions';

$lang['openai_gpt_image_search'] = 'Usar búsqueda avanzada de imágenes de OpenAI';
$lang['openai_gpt_image_search_help'] = 'Cuando la entrada de procesamiento de IA es la imagen previa, OpenAI busca en la web imágenes coincidentes. Estas coincidencias proporcionan contexto que ayuda a identificar lugares, puntos de referencia y productos específicos con mayor precisión. Un trabajo fuera de línea llena este campo después de la carga, por lo que los metadatos no aparecerán inmediatamente. El procesamiento requiere la cola de trabajos fuera de línea y su trabajador programado.';

$lang['openai_gpt_model_fallback_blank'] = 'Para OpenAI, se usará [model] porque el modelo configurado está en blanco.';
$lang['openai_gpt_model_fallback_invalid'] = 'El modelo configurado de OpenAI debe ser de texto. Para OpenAI, se usará [model] hasta que se corrija.';
$lang['openai_gpt_model_fallback_deprecated'] = 'Para OpenAI, se usará [model] porque el modelo configurado está obsoleto.';
$lang['openai_gpt_model_invalid_override'] = 'La anulación del modelo OpenAI no es válida o está en blanco y se ha ignorado. Para OpenAI, se usará [model].';
