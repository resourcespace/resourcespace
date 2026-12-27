<?php

$lang["clip-natural-language-search"] = 'Búsqueda en lenguaje natural';
$lang["clip-configuration"] = 'Configuración de CLIP';
$lang["clip-ai-smart-search"] = 'Búsqueda Inteligente AI';
$lang["clip-visually-similar-images"] = 'Imágenes visualmente similares';
$lang["clip_search_cutoff"] = 'Corte de distancia del vector de búsqueda en lenguaje natural (sugerido 25%; aumentar para enfocar la búsqueda, disminuir para expandir la búsqueda)';
$lang["clip_similar_cutoff"] = 'Imágenes similares distancia de corte de vector (sugerido 50%; aumentar para enfocar la búsqueda, disminuir para expandir la búsqueda)';
$lang["clip_results_limit_search"] = 'Número de resultados de búsqueda a mostrar';
$lang["clip_results_limit_similar"] = 'Número de recursos similares a mostrar';
$lang["clip_service_url"] = 'URL del servicio CLIP';

$lang["clip-natural-language-search-help"] = 'Ingrese una descripción en lenguaje natural de la imagen, por ejemplo, \'Un coche deportivo rojo\'.';
$lang["clip-duplicate-images"] = 'Imágenes duplicadas';
$lang["clip-duplicate-images-all"] = 'Ver todas las imágenes con duplicados';
$lang["clip-search-upload-image"] = 'Buscar proporcionando una imagen';
$lang["clip_duplicate_cutoff"] = 'Corte de distancia de vector de imágenes duplicadas (sugerido 90%; aumentar para enfocar la búsqueda, disminuir para ampliar la búsqueda)';
$lang["clip_text_search_fields"] = 'Campos de metadatos a combinar para el vector de texto. Seleccione solo aquellos campos que ayudarán a estructurar una descripción corta y significativa. Campos excesivos diluirán el significado. Sugerencia: solo título. No incluya campos que contengan códigos.';
$lang["clip-vector-on-upload"] = 'Generar vector CLIP al subir archivo';
$lang["clip-generating"] = 'CLIP está generando vectores CLIP para el recurso:';
$lang["clip-tagging"] = 'CLIP está etiquetando automáticamente el recurso:';
$lang["clip-automatic-tagging"] = 'Etiquetado Automático';
$lang["clip-title-field"] = 'Campo para el título generado automáticamente basado en la coincidencia más cercana en la base de datos de vectores externa';
$lang["clip-title-url"] = 'Base de datos de vectores externa para títulos';
$lang["clip-keyword-field"] = 'Campo para las palabras clave más cercanas en la base de datos de vectores externa';
$lang["clip-keyword-url"] = 'Base de datos externa de vectores para palabras clave';
$lang["clip-keyword-count"] = 'Número de palabras clave a establecer (x palabras clave más cercanas por similitud coseno)';
$lang["clip_show_on_searchbar"] = 'Mostrar características de CLIP en la barra de búsqueda';
$lang["clip_show_on_view"] = 'Mostrar características de CLIP en la página de vista de recursos';
$lang["clip_resource_types"] = 'Crear vectores (habilitar la búsqueda de) estos tipos de recursos';
$lang["clip_count_vectors"] = 'Recuento de vectores';
$lang["clip_missing_vectors"] = 'Vectores faltantes';
$lang["clip-vector-generation"] = 'Generación de vectores';
$lang["clip_vector-statistics"] = 'Estadísticas de vectores';
$lang["clip-vector-cleanup"] = 'Eliminar vectores huérfanos';
$lang["clip-vector-cleanup-description"] = 'Eliminar vectores que pertenecen a recursos que ya no existen o que no son uno de los tipos de recursos seleccionados anteriormente';

$lang["page-title_clip_search"] = 'Búsqueda Inteligente de IA';
$lang["page-title_clip_setup"] = 'Configurar el complemento CLIP';
$lang["page-title_clip_webcam"] = 'Generador de Etiquetas de Webcam';
$lang["clip_enable_full_duplicate_search"] = 'BETA: Habilitar la opción de búsqueda \'Imágenes duplicadas\' en Búsqueda inteligente AI';
$lang["clip-ai_smart_search"] = 'Búsqueda inteligente AI CLIP';
$lang["clip-generate_vectors"] = 'Generar vectores CLIP';
$lang["clip-configure_job"] = 'Configurar trabajo para generar vectores CLIP';
$lang["clip-job_limit"] = 'Límite de tamaño de lote';
$lang["clip-job_limit_help"] = 'Establecer esta opción limitará la cantidad de recursos procesados en una ejecución.';
$lang["clip-job_limit_error"] = 'El valor debe estar entre 1 y 100000 o en blanco para sin límite';

$lang['plugin-clip-title'] = 'Búsqueda y Etiquetado Inteligente CLIP AI';
$lang['plugin-clip-desc'] = 'Búsqueda en lenguaje natural con IA, búsqueda visual, coincidencia por similitud, detección de duplicados, etiquetado, generación de títulos';

$lang['clip-similar-guide'] = 'Compare los resultados con su imagen de origen para encontrar una coincidencia visual.';
$lang['clip-duplicate-guide'] = 'Compare las imágenes y sus detalles antes de decidir si alguna es duplicada.';
