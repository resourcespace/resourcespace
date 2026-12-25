<?php

$lang["faces-detected-faces"] = 'Volti rilevati';
$lang["faces-detected-face"] = 'Volto rilevato';
$lang["faces-confidence"] = 'Livello di confidenza nel rilevamento del volto';
$lang["faces-find-matching"] = 'Trova volti corrispondenti';
$lang["faces-configuration"] = 'Configurazione AI Faces';
$lang["faces-service-endpoint"] = 'URL del servizio FastAPI in Python';
$lang["faces-match-threshold"] = 'Somiglianza minima per considerare due volti corrispondenti nella ricerca. Si consiglia il 30%. Aumenta il valore se ci sono molte corrispondenze errate.';
$lang["faces-tag-threshold"] = 'Somiglianza minima per assegnare automaticamente i tag ai volti. Si consiglia il 50%. Aumenta il valore se vengono assegnati molti tag errati.';
$lang["faces-tag-field"] = 'Il campo contenente i nomi degli individui taggati. Questo dovrebbe essere un campo a discesa dinamico.';
$lang["faces-name"] = 'Nome';
$lang["faces-detect-on-upload"] = 'Scansiona per volti al caricamento?';
$lang["faces-tag-on-upload"] = 'Tagga i volti riconosciuti al caricamento?';
$lang["faces-detecting"] = 'Scansione dei volti nella risorsa:';
$lang["faces-tagging"] = 'Tagging dei volti rilevati nella risorsa:';
$lang["faces-confidence-threshold"] = 'Soglia di fiducia del volto: Quanto deve essere sicuro il modello di aver trovato un volto umano? Suggerito 70% (valori al di sotto di questo corrisponderanno a volti oscurati e non volti)';
$lang["faces-oneface"] = 'Si prega di selezionare solo un\'opzione per ogni faccia.';
$lang["faces-show-view"] = 'Mostra la funzionalità AI Faces nella pagina di visualizzazione.';
$lang["faces_count_faces"] = 'Volti totali rilevati';
$lang["faces_count_missing"] = 'Immagini da elaborare';
$lang["faces-tag-field-not-set"] = 'Il campo di tagging non è configurato.';

$lang["page-title_faces_setup"] = 'Imposta il plugin Faces';
$lang["faces_insight_faces"] = 'InsightFaces';
$lang["faces_detect_faces"] = 'Rileva volti';
$lang["faces_tag_faces"] = 'Tagga volti';
$lang["faces_detect_faces_configure"] = 'Configura il lavoro per rilevare i volti';
$lang["faces_tag_faces_configure"] = 'Configura il lavoro per taggare i volti';
$lang["faces_detect_faces_intro"] = 'Crea un lavoro per avviare il rilevamento dei volti qui - questo lavoro non richiede parametri e può essere avviato finché non ci sono altri lavori in sospeso di questo tipo.';
$lang["faces_tag_faces_collection_refs_help"] = 'Impostando questa opzione, verranno aggiornate solo le risorse nelle collezioni elencate. Se nessuna collezione è specificata, il tagging dei volti verrà aggiornato per TUTTE le risorse idonee. Le collezioni possono essere specificate usando un elenco separato da virgole o intervalli, ad esempio 100,105,110-115';

$lang['plugin-faces-title'] = 'Volti AI - InsightFace';
$lang['plugin-faces-desc'] = 'Rilevamento e tagging automatico dei volti all\'avanguardia. Cerca per volto.';
