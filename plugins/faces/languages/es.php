<?php

$lang["faces-detected-faces"] = 'Rostros detectados';
$lang["faces-detected-face"] = 'Rostro detectado';
$lang["faces-confidence"] = 'Confianza en la detección del rostro';
$lang["faces-find-matching"] = 'Encontrar rostros coincidentes';
$lang["faces-configuration"] = 'Configuración de Caras de IA';
$lang["faces-service-endpoint"] = 'URL del servicio FastAPI en Python';
$lang["faces-match-threshold"] = 'Similitud mínima para considerar que dos rostros coinciden en una búsqueda. Se recomienda un 30 %. Aumente el valor si hay muchas coincidencias incorrectas.';
$lang["faces-tag-threshold"] = 'Similitud mínima para etiquetar rostros automáticamente. Se recomienda un 50 %. Aumente el valor si se asignan muchas etiquetas incorrectas.';
$lang["faces-tag-field"] = 'El campo que contiene los nombres de los individuos etiquetados. Este debería ser un campo de lista desplegable dinámica.';
$lang["faces-name"] = 'Nombre';
$lang["faces-detect-on-upload"] = '¿Detectar rostros al subir archivos?';
$lang["faces-tag-on-upload"] = '¿Etiquetar caras reconocidas al subir?';
$lang["faces-detecting"] = 'Buscando rostros en el recurso:';
$lang["faces-tagging"] = 'Etiquetando los rostros detectados en el recurso:';
$lang["faces-confidence-threshold"] = 'Umbral de confianza de la cara: ¿Qué tan seguro debe estar el modelo de que ha encontrado una cara humana? Sugerido 70% (valores por debajo de esto coincidirán con caras ocultas y no caras)';
$lang["faces-oneface"] = 'Por favor, seleccione solo una opción para cada cara.';
$lang["faces-show-view"] = 'Mostrar la funcionalidad de AI Faces en la página de vista.';
$lang["faces_count_faces"] = 'Total de rostros detectados';
$lang["faces_count_missing"] = 'Imágenes para procesar';
$lang["faces-tag-field-not-set"] = 'El campo de etiquetado no está configurado.';

$lang["page-title_faces_setup"] = 'Configurar el complemento Faces';
$lang["faces_insight_faces"] = 'InsightFaces';
$lang["faces_detect_faces"] = 'Detectar rostros';
$lang["faces_tag_faces"] = 'Etiquetar caras';
$lang["faces_detect_faces_configure"] = 'Configurar tarea de detección de rostros';
$lang["faces_tag_faces_configure"] = 'Configurar trabajo para etiquetar caras';
$lang["faces_detect_faces_intro"] = 'Crea un trabajo para comenzar la detección de caras aquí; este trabajo no requiere parámetros, por lo que puede iniciarse siempre que no haya otros trabajos pendientes de este tipo.';
$lang["faces_tag_faces_collection_refs_help"] = 'Configurar esta opción significará que solo los recursos en las colecciones listadas serán actualizados. Si no se especifican colecciones, la etiquetación de caras se actualizará para TODOS los recursos adecuados. Las colecciones pueden especificarse usando una lista separada por comas así como rangos, por ejemplo 100,105,110-115';

$lang['plugin-faces-title'] = 'Rostros IA - InsightFace';
$lang['plugin-faces-desc'] = 'Detección y etiquetado automático de rostros de última generación. Buscar por rostro.';
