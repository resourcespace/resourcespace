<?php

$lang["faces-detected-faces"] = 'Registrerede ansigtstræk';
$lang["faces-detected-face"] = 'Registreret ansigt';
$lang["faces-confidence"] = 'Sikkerhed for, at dette er et ansigt';
$lang["faces-find-matching"] = 'Find matchende ansigtstræk';
$lang["faces-configuration"] = 'AI Ansigt Konfiguration';
$lang["faces-service-endpoint"] = 'URL til FastAPI-tjenesten i Python';
$lang["faces-match-threshold"] = 'Mindste lighed for et match ved søgning efter ansigter. Anbefalet værdi er 30 %. Hæv værdien, hvis mange søgeresultater er forkerte.';
$lang["faces-tag-threshold"] = 'Mindste lighed for automatisk mærkning af ansigter. Anbefalet værdi er 50 %. Hæv værdien, hvis mange ansigter mærkes forkert.';
$lang["faces-tag-field"] = 'Feltet, der indeholder navnene på de taggede personer. Dette skal være et dynamisk dropdown-felt.';
$lang["faces-name"] = 'Navn';
$lang["faces-detect-on-upload"] = 'Scan efter ansigtter ved upload?';
$lang["faces-tag-on-upload"] = 'Tag genkendte ansigtter ved upload?';
$lang["faces-detecting"] = 'Scanning efter ansigtstræk i ressource:';
$lang["faces-tagging"] = 'Tagging af registrerede ansigtstræk i ressource:';
$lang["faces-confidence-threshold"] = 'Ansigt tillidstærskel: Hvor sikker skal modellen være på, at den har fundet et menneskeligt ansigt? Foreslået 70% (værdier under dette vil matche skjulte ansigtstræk og ikke-ansigtstræk';
$lang["faces-oneface"] = 'Vælg venligst kun én mulighed for hver ansigt.';
$lang["faces-show-view"] = 'Vis AI Faces-funktionen på visningssiden.';
$lang["faces_count_faces"] = 'Samlede ansigtet opdaget';
$lang["faces_count_missing"] = 'Billeder til behandling';
$lang["faces-tag-field-not-set"] = 'Taggingfeltet er ikke konfigureret.';

$lang["page-title_faces_setup"] = 'Opsæt Faces Plugin';
$lang["faces_insight_faces"] = 'InsightFaces';
$lang["faces_detect_faces"] = 'Genkend ansigter';
$lang["faces_tag_faces"] = 'Mærk ansigter';
$lang["faces_detect_faces_configure"] = 'Konfigurer job til at genkende ansigter';
$lang["faces_tag_faces_configure"] = 'Konfigurer job til at mærke ansigter';
$lang["faces_detect_faces_intro"] = 'Opret et job for at starte ansigtsgenkendelse her - dette job kræver ingen parametre, så det kan startes, så længe der ikke er andre igangværende jobs af denne type.';
$lang["faces_tag_faces_collection_refs_help"] = 'Ved at aktivere denne mulighed vil kun ressourcer i de angivne samlinger blive opdateret. Hvis ingen samlinger er angivet, vil ansigtsmærkning blive opdateret for ALLE egnede ressourcer. Samlinger kan angives med en kommasepareret liste samt intervaller f.eks. 100,105,110-115';

$lang['plugin-faces-title'] = 'AI Ansigter - InsightFace';
$lang['plugin-faces-desc'] = 'Topmoderne automatisk ansigtsgenkendelse og tagging. Søg efter ansigt.';
