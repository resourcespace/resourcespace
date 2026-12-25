<?php

$lang["faces-detected-faces"] = 'Upptäckta ansikten';
$lang["faces-detected-face"] = 'Upptäckt ansikte';
$lang["faces-confidence"] = 'Säkerhet i ansiktsdetekteringen';
$lang["faces-find-matching"] = 'Hitta matchande ansikten';
$lang["faces-configuration"] = 'AI Ansiktskonfiguration';
$lang["faces-service-endpoint"] = 'URL till FastAPI-tjänsten i Python';
$lang["faces-match-threshold"] = 'Minsta likhet för en träff vid ansiktssökning. Rekommenderat värde är 30 %. Höj värdet om du får många felaktiga träffar.';
$lang["faces-tag-threshold"] = 'Minsta likhet för automatisk taggning av ansikten. Rekommenderat värde är 50 %. Höj värdet om många ansikten får fel tagg.';
$lang["faces-tag-field"] = 'Fältet som innehåller namnen på de taggade individerna. Detta bör vara ett dynamiskt rullgardinsfält.';
$lang["faces-name"] = 'Namn';
$lang["faces-detect-on-upload"] = 'Skanna efter ansikten vid uppladdning?';
$lang["faces-tag-on-upload"] = 'Tagga igenkända ansikten vid uppladdning?';
$lang["faces-detecting"] = 'Skannar efter ansikten i resurs:';
$lang["faces-tagging"] = 'Taggning av upptäckta ansikten i resurs:';
$lang["faces-confidence-threshold"] = 'Ansiktskonfidensgräns: Hur säker bör modellen vara på att den har funnit ett mänskligt ansikte? Föreslagen 70% (värden under detta kommer att matcha dolda ansikten och icke-ansikten)';
$lang["faces-oneface"] = 'Vänligen välj endast ett alternativ för varje ansikte.';
$lang["faces-show-view"] = 'Visa AI Faces-funktionen på visningssidan.';
$lang["faces_count_faces"] = 'Totalt antal ansikten upptäckta';
$lang["faces_count_missing"] = 'Bilder att bearbeta';
$lang["faces-tag-field-not-set"] = 'Taggningsfältet är inte konfigurerat.';

$lang["page-title_faces_setup"] = 'Installera Faces-plugin';
$lang["faces_insight_faces"] = 'InsightFaces';
$lang["faces_detect_faces"] = 'Upptäck ansikten';
$lang["faces_tag_faces"] = 'Märk ansikten';
$lang["faces_detect_faces_configure"] = 'Konfigurera jobb för att upptäcka ansikten';
$lang["faces_tag_faces_configure"] = 'Konfigurera jobb för att märka ansikten';
$lang["faces_detect_faces_intro"] = 'Skapa ett jobb för att starta ansiktsdetektering här - detta jobb kräver inga parametrar och kan startas så länge det inte finns några andra utestående jobb av denna typ.';
$lang["faces_tag_faces_collection_refs_help"] = 'Genom att aktivera detta alternativ kommer endast resurser i de listade samlingarna att uppdateras. Om inga samlingar anges kommer ansiktsmärkning att uppdateras för ALLA lämpliga resurser. Samlingar kan anges med en kommaseparerad lista samt intervall, t.ex. 100,105,110-115';

$lang['plugin-faces-title'] = 'AI Faces - InsightFace';
$lang['plugin-faces-desc'] = 'Avancerad automatisk ansiktsigenkänning och taggning. Sök med ansikte.';
