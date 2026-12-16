<?php
$lang['system_export_title'] = 'Exportação do Sistema';
$lang['system_export_intro'] = 'Exporte o filestore como um arquivo TAR e o banco de dados como um dump SQL separado.';
$lang['system_export_filestore'] = 'Filestore';
$lang['system_export_database'] = 'Banco de Dados';
$lang['system_export_download_all'] = 'Baixar todo o filestore';
$lang['system_export_download_sql'] = 'Baixar dump SQL';
$lang['system_export_folder_downloads'] = 'Download por pasta de nível superior';
$lang['system_export_root_files'] = 'Arquivos e links na raiz do filestore';
$lang['system_export_estimate_sizes'] = 'Estimar tamanhos do filestore';
$lang['system_export_estimate_starting'] = 'Estimando tamanhos do filestore. A varredura do filestore pode levar algum tempo.';

$lang['system_export_estimate_progress'] = 'Escaneando [folder]. Contados [count] arquivos até agora ([size]).';
$lang['system_export_size_note'] = 'Os tamanhos são o conteúdo total dos arquivos antes da sobrecarga do TAR. Calculá-los escaneia o armazenamento de arquivos.';
$lang['system_export_retry_note'] = 'Se um download for interrompido, tente novamente o arquivo afetado. Extraia todos os arquivos das pastas e o arquivo raiz na mesma pasta.';
$lang['system_export_filestore_note'] = 'A pasta tmp de nível superior está excluída. Links simbólicos são arquivados como links.';
$lang['system_export_snapshot_note'] = 'Os downloads do armazenamento de arquivos e do banco de dados são separados. Pause gravações e tarefas em segundo plano para um backup consistente.';
$lang['system_export_tar_unavailable'] = 'A exportação do armazenamento de arquivos requer execução de processo PHP, GNU tar ou bsdtar, e um armazenamento de arquivos legível.';
$lang['system_export_sql_unavailable'] = 'Pré-verificação do banco de dados falhou. Verifique a execução do processo PHP, o diretório configurado das utilidades MySQL, e a conexão e permissões do banco de dados para dump.';
$lang['system_export_failed'] = 'A exportação do sistema falhou. Verifique o registro de atividades e as utilidades e permissões de exportação do servidor.';
$lang['system_export_incomplete'] = 'A exportação do sistema falhou após iniciar [filename]. Descarte este download e tente a exportação novamente. Verifique o registro de atividades para detalhes.';
$lang['system_export_failure_notice'] = 'Se uma exportação falhar após o início do download, o ResourceSpace enviará uma mensagem identificando o arquivo incompleto.';
$lang['system_export_started'] = 'Exportação do sistema iniciada';
$lang['plugin-system_export-title'] = 'Exportação do Sistema';
$lang['plugin-system_export-desc'] = 'Transmite o armazenamento de arquivos como TAR e o banco de dados como SQL sem arquivos intermediários.';
