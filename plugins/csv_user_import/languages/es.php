<?php

$lang["csv_user_import_batch_user_import"] = 'Importación masiva de usuarios';
$lang["csv_user_import_import"] = 'Importar';
$lang["csv_user_import"] = 'Importación de usuarios CSV';
$lang["csv_user_import_intro"] = 'Utilice esta función para importar un lote de usuarios a ResourceSpace. Preste mucha atención al formato de su archivo CSV y siga los estándares a continuación:';
$lang["csv_user_import_upload_file"] = 'Seleccionar archivo';
$lang["csv_user_import_processing_file"] = 'PROCESANDO ARCHIVO...';
$lang["csv_user_import_error_found"] = 'Error(es) encontrado(s) - abortando';
$lang["csv_user_import_move_upload_file_failure"] = 'Hubo un error al mover el archivo cargado. Por favor, inténtelo de nuevo o contacte a los administradores.';
$lang["csv_user_import_condition1"] = 'Asegúrate de que el archivo CSV esté codificado utilizando UTF-8';
$lang["csv_user_import_condition2"] = 'El archivo CSV debe tener una fila de encabezado';
$lang["csv_user_import_condition3"] = 'Columnas que tendrán valores que contienen comas ( , ), asegúrese de formatearlas como tipo texto para que no tenga que agregar comillas (""). Al guardar como archivo .csv, asegúrese de marcar la opción de citar celdas de tipo texto';
$lang["csv_user_import_condition4"] = 'Columnas permitidas: *nombre de usuario, *correo electrónico, contraseña, nombre completo, vencimiento de cuenta, comentarios, restricción de IP, idioma. Nota: los campos obligatorios están marcados con *';
$lang["csv_user_import_condition5"] = 'El idioma del usuario volverá al predeterminado establecido usando la opción de configuración "$defaultlanguage" si no se encuentra la columna de idioma o no tiene un valor';
$lang["plugin-csv_user_import-title"] = 'Importación de Usuarios CSV';
$lang["plugin-csv_user_import-desc"] = 'Proporciona la capacidad de importar un lote de usuarios basado en un archivo CSV preformateado';

$lang["page-title_csv_user_import_csv_user_import"] = 'Importación de Usuarios CSV';

$lang['csv_user_import_repeated_identity'] = 'La línea [line] repite el [column] de la línea [first].';

$lang['csv_user_import_unsupported_column'] = 'Columna CSV no compatible "[column]".';
