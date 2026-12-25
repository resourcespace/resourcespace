<?php

$lang["faces-detected-faces"] = 'Oppdagede ansikter';
$lang["faces-detected-face"] = 'Oppdaget ansikt';
$lang["faces-confidence"] = 'Sikkerhet for at dette er et ansikt';
$lang["faces-find-matching"] = 'Finn matchende ansikter';
$lang["faces-configuration"] = 'AI Ansikter Konfigurasjon';
$lang["faces-service-endpoint"] = 'URL til FastAPI-tjenesten i Python';
$lang["faces-match-threshold"] = 'Minste likhet for treff ved ansiktssøk. Anbefalt verdi er 30 %. Øk verdien hvis du får mange feiltreff.';
$lang["faces-tag-threshold"] = 'Minste likhet for automatisk merking av ansikter. Anbefalt verdi er 50 %. Øk verdien hvis mange ansikter merkes feil.';
$lang["faces-tag-field"] = 'Feltet som inneholder navnene på de taggede individene. Dette bør være et dynamisk nedtrekksfelt.';
$lang["faces-name"] = 'Navn';
$lang["faces-detect-on-upload"] = 'Skann for ansikter ved opplasting?';
$lang["faces-tag-on-upload"] = 'Merk gjenkjente ansikter ved opplasting?';
$lang["faces-detecting"] = 'Skanner etter ansikter i ressurs:';
$lang["faces-tagging"] = 'Merking av oppdagede ansikter i ressurs:';
$lang["faces-confidence-threshold"] = 'Ansikt tillitsterskel: Hvor sikker bør modellen være på at den har funnet et menneskelig ansikt? Anbefalt 70% (verdier under dette vil matche skjulte ansikter og ikke-ansikter';
$lang["faces-oneface"] = 'Vennligst velg bare ett alternativ for hver ansikt.';
$lang["faces-show-view"] = 'Vis AI Faces-funksjonaliteten på visningssiden.';
$lang["faces_count_faces"] = 'Totalt antall ansikter oppdaget';
$lang["faces_count_missing"] = 'Bilder som skal behandles';
$lang["faces-tag-field-not-set"] = 'Taggingfeltet er ikke konfigurert.';

$lang["page-title_faces_setup"] = 'Sett opp Faces-plugin';
$lang["faces_insight_faces"] = 'InsightFaces';
$lang["faces_detect_faces"] = 'Oppdag ansikter';
$lang["faces_tag_faces"] = 'Merk ansikter';
$lang["faces_detect_faces_configure"] = 'Konfigurer jobb for å oppdage ansikter';
$lang["faces_tag_faces_configure"] = 'Konfigurer jobb for å merke ansikter';
$lang["faces_detect_faces_intro"] = 'Opprett en jobb for å starte ansiktsgjenkjenning her - denne jobben krever ingen parametere og kan startes så lenge det ikke er andre utestående jobber av denne typen.';
$lang["faces_tag_faces_collection_refs_help"] = 'Ved å sette dette alternativet vil kun ressurser i de oppførte samlingene bli oppdatert. Hvis ingen samlinger er angitt, vil ansiktsmerking bli oppdatert for ALLE egnede ressurser. Samlinger kan angis med en kommaseparert liste samt intervaller, f.eks 100,105,110-115';

$lang['plugin-faces-title'] = 'AI Ansikter - InsightFace';
$lang['plugin-faces-desc'] = 'Moderne automatisk ansiktsgjenkjenning og tagging. Søk etter ansikt.';
