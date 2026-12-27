<?php

$lang["csv_user_import_batch_user_import"] = 'Importação em lote de usuários';
$lang["csv_user_import_import"] = 'Importar';
$lang["csv_user_import"] = 'Importação de usuário CSV';
$lang["csv_user_import_intro"] = 'Use esta funcionalidade para importar um lote de usuários para o ResourceSpace. Preste muita atenção ao formato do seu arquivo CSV e siga os padrões abaixo:';
$lang["csv_user_import_upload_file"] = 'Selecionar arquivo';
$lang["csv_user_import_processing_file"] = 'PROCESSANDO ARQUIVO...';
$lang["csv_user_import_error_found"] = 'Erro(s) encontrado(s) - abortando';
$lang["csv_user_import_move_upload_file_failure"] = 'Houve um erro ao mover o arquivo enviado. Por favor, tente novamente ou entre em contato com os administradores.';
$lang["csv_user_import_condition1"] = 'Certifique-se de que o arquivo CSV esteja codificado usando UTF-8';
$lang["csv_user_import_condition2"] = 'O arquivo CSV deve ter uma linha de cabeçalho';
$lang["csv_user_import_condition3"] = 'Coluna(s) que terão valores contendo vírgulas ( , ), certifique-se de formatá-la(s) como tipo texto para que não seja necessário adicionar aspas (""). Ao salvar como arquivo .csv, certifique-se de marcar a opção de colocar aspas em células do tipo texto';
$lang["csv_user_import_condition4"] = 'Colunas obrigatórias: username, email. Colunas opcionais: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Se a coluna lang não existir ou estiver vazia, será utilizado o idioma definido em $defaultlanguage.';
$lang["plugin-csv_user_import-title"] = 'Importação de Usuários via CSV';
$lang["plugin-csv_user_import-desc"] = '[Avançado] Fornece a capacidade de importar um lote de usuários com base em um arquivo CSV pré-formatado';

$lang["page-title_csv_user_import_csv_user_import"] = 'Importação de Usuário CSV';

$lang['csv_user_import_repeated_identity'] = 'A linha [line] repete o [column] da linha [first].';

$lang['csv_user_import_unsupported_column'] = 'Coluna CSV não suportada "[column]".';

$lang['csv_user_import_guide'] = 'Verifique o formato CSV e o grupo-alvo antes de carregar. Uma importação pode criar várias contas.';
