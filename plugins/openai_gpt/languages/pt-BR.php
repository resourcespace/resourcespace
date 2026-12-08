<?php


$lang["openai_gpt_temperature"]='Amostragem de temperatura entre 0 e 1 (valores mais altos significam que o modelo assumirá mais riscos)';
$lang["openai_gpt_max_tokens"]='Máximo de tokens';
$lang["openai_gpt_advanced"]='ATENÇÃO - Esta seção é apenas para fins de teste e não deve ser alterada em sistemas ativos. Alterar qualquer uma das opções do plugin aqui afetará o comportamento de todos os campos de metadados que foram configurados. Altere com cautela!';
$lang["openai_gpt_system_message"]='Texto inicial da mensagem do sistema. Os espaços reservados %%IN_TYPE%% e %%OUT_TYPE%% serão substituídos por \'texto\' ou \'json\' dependendo dos tipos de campo de origem/destino';
$lang["openai_gpt_api_key"]='Chave da API OpenAI. Obtenha sua chave da API em <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>';
$lang["plugin-openai_gpt-title"]='Integração com a API GPT da OpenAI';
$lang["plugin-openai_gpt-desc"]='Metadados gerados pelo OpenAI. Passa os dados do campo configurado para a API do OpenAI e armazena as informações retornadas.';
$lang["openai_gpt_model_override"]='O modelo foi bloqueado na configuração global para: [model]';
$lang["openai_gpt_processing_multiple_resources"]='Vários recursos';
$lang["openai_gpt_processing_resource"]='Recurso [resource]';
$lang["openai_gpt_processing_field"]='Processamento de IA para o campo \'[field]\'';
$lang["openai_gpt_language"] = 'Idioma de saída';
$lang["openai_gpt_language_user"] = 'A língua do usuário atual';
$lang["openai_gpt_overwrite_data"] = 'Substituir dados existentes nos campos configurados?';
$lang["openai_gpt_title"] = 'Processamento de metadados OpenAI/Ollama';
$lang["openai_gpt_intro"] = 'Adiciona metadados gerados ao passar dados existentes ou uma imagem de visualização de recurso para a API OpenAI (ou compatível, como Ollama) com um prompt personalizável. Consulte a <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>documentação da OpenAI</a> para mais informações detalhadas.';
$lang["property-openai_gpt_prompt"] = 'Prompt de Processamento de IA';
$lang["property-openai_gpt_input_field"] = 'Processamento de Entrada de IA';
$lang["openai_gpt_model"] = 'Modelo OpenAI a ser usado (por exemplo, \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Source';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = 'Processar campos de IA existentes';
$lang["openai_gpt_process_existing_configure"] = 'Configurar trabalho para processar campos de IA existentes';
$lang["openai_gpt_process_existing_field_ref"] = 'Campo de IA';
$lang["openai_gpt_process_existing_overwrite"] = 'Sobrescrever';
$lang["openai_gpt_process_existing_field_ref_help"] = 'Este é o campo de destino a ser atualizado.';
$lang["openai_gpt_process_existing_collection_refs_help"] = 'Definir esta opção significará que apenas os recursos nas coleções listadas serão processados. Se nenhuma coleção for especificada, então TODOS os recursos adequados serão processados. As coleções podem ser especificadas usando uma lista separada por vírgulas, bem como intervalos, por exemplo, 100,105,110-115.';
$lang["openai_gpt_process_existing_overwrite_help"] = 'Definir esta opção significará que qualquer dado existente no campo de destino será substituído. Observe que, se a substituição estiver ativada e o campo de entrada não contiver dados, o campo de destino será limpo.';
$lang["openai_gpt_limit_warning"] = 'AVISO - O limite de token foi excedido, portanto, novas chamadas à API do OpenAI não funcionarão. Os campos GPT não serão processados.';
$lang["openai_gpt_limit_warning_short"] = 'AVISO - O limite de token foi excedido, portanto os campos GPT não serão processados.';
$lang["openai_gpt_usage_days"] = 'Uso de token nos últimos %%DAYS%% dias';
$lang["openai_gpt_token_limit"] = 'Limite de token';
$lang["openai_gpt_no_token_limit"] = 'Nenhum limite de token configurado';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% por %%DAYS%% dias';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% tokens';
$lang["openai_gpt_provider"] = 'Fornecedor de IA';
$lang["openai_gpt_provider_override"] = 'O provedor foi bloqueado na configuração global para: [provider]';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Modelo de Ollama a ser utilizado (por exemplo, \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Ponto de extremidade Ollama a ser usado (por exemplo, http://[IP]:11434/v1/chat/completions)';

$lang['openai_gpt_image_search'] = 'Use a pesquisa avançada de imagens OpenAI';
$lang['openai_gpt_image_search_help'] = 'Quando a entrada de processamento da IA é a imagem de visualização, a OpenAI pesquisa na web por imagens correspondentes. Essas correspondências fornecem contexto que ajuda a identificar locais, pontos de referência e produtos específicos com mais precisão. Um trabalho offline preenche este campo após o upload, portanto, os metadados não aparecerão imediatamente. O processamento requer a fila de trabalhos offline e seu trabalhador agendado.';

$lang['openai_gpt_model_fallback_blank'] = 'Para OpenAI, [model] será usado porque o modelo configurado está em branco.';
$lang['openai_gpt_model_fallback_invalid'] = 'O modelo OpenAI configurado deve ser texto. Para OpenAI, [model] será usado até que seja corrigido.';
$lang['openai_gpt_model_fallback_deprecated'] = 'Para OpenAI, [model] será usado porque o modelo configurado está obsoleto.';
$lang['openai_gpt_model_invalid_override'] = 'A substituição do modelo OpenAI é inválida ou está em branco e foi ignorada. Para OpenAI, [model] será usado.';
