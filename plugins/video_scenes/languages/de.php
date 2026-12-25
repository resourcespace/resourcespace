<?php


$lang["video_scene_title"] = 'Videoszenen';
$lang["video_scene_intro"] = 'Erkennen Sie Szenen lokal mit transnetv2-pytorch nach dem Hochladen oder der Vorschau-Neuerstellung. Installieren Sie das Python-Paket vor der Verarbeitung; Modellgewichte sind enthalten. Ein optionaler OpenAI API-Schlüssel ermöglicht Szenenbeschreibungen; Collagen und Szenen-Audio werden dann an OpenAI gesendet.';
$lang["video_scene_python"] = 'Python ausführbare Datei (absoluter Pfad)';
$lang["video_scene_threshold"] = 'Schwellenwert für Szenenübergänge (zwischen 0 und 1)';
$lang["video_scene_api_key"] = 'OpenAI API-Schlüssel (optional)';
$lang["video_scene_model"] = 'OpenAI Echtzeitmodell, das Bild- und Audioeingaben unterstützt';
$lang["video_scene_audio"] = 'Szenen-Audio in Beschreibungen einbeziehen';
$lang["video_scene_audio_overlap"] = 'Audio-Kontext vor und nach jeder Szene (Sekunden, 0 bis 30)';
$lang["video_scene_prompt"] = 'Szenenbeschreibung Aufforderung';
$lang["video_scene_search_field"] = 'Durchsuchbares Feld für Szenenbeschreibungen (optional)';
$lang["video_scene_prompt_help"] = 'Anweisungen zur Beschreibung jeder Szene anhand ihrer Frames und Audios. Maximal 8.000 Bytes.';
$lang["video_scene_timeout"] = 'Maximale Verarbeitungszeit pro Video (Sekunden)';
$lang["video_scene_invalid_config"] = 'Überprüfen Sie den Python-Pfad, Schwellenwert, Modell, Schlüssel und die Verarbeitungszeitüberschreitung.';
$lang["video_scene_time"] = 'Zeitstempel';
$lang["video_scene_thumbnail"] = 'Vorschaubild';
$lang["video_scene_description"] = 'Beschreibung';
$lang["video_scene_edit_description"] = 'Szenenbeschreibung bei %time bearbeiten';
$lang["video_scene_description_missing"] = 'Diese Szene existiert nicht mehr. Laden Sie die Ressourcenansicht neu.';
$lang["video_scene_description_save_failed"] = 'Die Beschreibung konnte nicht gespeichert werden. Versuchen Sie es erneut oder laden Sie die Ressourcenansicht neu.';
$lang["video_scene_description_saved"] = 'Szenenbeschreibung gespeichert.';
$lang["video_scene_no_description"] = 'Keine Beschreibung verfügbar';
$lang["video_scene_play"] = 'Szene bei %time abspielen';
$lang["video_scene_play_unavailable"] = 'Diese Szene liegt außerhalb der verfügbaren Video-Vorschau.';
$lang["video_scene_job_success"] = 'Video-Szenenverarbeitung abgeschlossen';
$lang["video_scene_job_failure"] = 'Video-Szenenverarbeitung fehlgeschlagen. Details im Job-Protokoll einsehen.';
$lang['plugin-video_scenes-title'] = 'Videoszenen';
$lang['plugin-video_scenes-desc'] = 'Lokale Erkennung von Videoszenen mit transnetv2-pytorch, mit optionalen audiovisuellen Beschreibungen von OpenAI.';

$lang['video_scene_partial'] = 'Teilweise abgeschlossen (%done von %total Beschreibungen gespeichert)';
$lang['video_scene_test'] = 'OpenAI-Verbindung testen';
$lang['video_scene_connected'] = 'OpenAI hat den Schlüssel, das Modell und die Realtime-Sitzungseinstellungen akzeptiert.';
$lang['video_scene_test_failed'] = 'OpenAI-Verbindung fehlgeschlagen. Überprüfen Sie den Schlüssel, das Modell und die Python-Abhängigkeiten.';
$lang['video_scene_field_failed'] = 'Überprüfen Sie die Berechtigungen für das Suchfeld und die Ressourcensperre.';
$lang['video_scene_require_field'] = 'Wählen Sie ein schlüsselwortindiziertes Textfeld ohne Ganzwertindizierung.';
$lang['video_scene_require_key'] = 'Geben Sie einen OpenAI-API-Schlüssel ein, um die Verbindung zu testen.';

$lang['video_scene_invalid_description'] = 'Geben Sie eine gültige Beschreibung mit bis zu 65.535 Bytes ein.';
$lang['video_scene_backfill'] = 'Ein Offline-Job überschreibt dieses Feld mit verifizierten Szenenbeschreibungen. Verweigern Sie den Feldzugriff für Gruppen mit Vorschau- oder Downloadbeschränkungen.';
