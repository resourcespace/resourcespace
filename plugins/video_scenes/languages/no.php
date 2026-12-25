<?php


$lang["video_scene_title"] = 'Videoscener';
$lang["video_scene_intro"] = 'Oppdag scener lokalt med transnetv2-pytorch etter opplasting eller forhåndsvisningsrekreasjon. Installer Python-pakken før behandling; modellvekter er inkludert. En valgfri OpenAI API-nøkkel muliggjør scene beskrivelser; kollasjer og scene lyd sendes deretter til OpenAI.';
$lang["video_scene_python"] = 'Python-eksekverbar fil (absolutt sti)';
$lang["video_scene_threshold"] = 'Grense for sceneskifte (mellom 0 og 1)';
$lang["video_scene_api_key"] = 'OpenAI API-nøkkel (valgfritt)';
$lang["video_scene_model"] = 'OpenAI Realtime-modell som støtter bilde- og lydinngang';
$lang["video_scene_audio"] = 'Inkluder scene lyd i beskrivelser';
$lang["video_scene_audio_overlap"] = 'Lydkontekst før og etter hver scene (sekunder, 0 til 30)';
$lang["video_scene_prompt"] = 'Prompt for scene beskrivelse';
$lang["video_scene_search_field"] = 'Søkbart felt for scene beskrivelser (valgfritt)';
$lang["video_scene_prompt_help"] = 'Instruksjoner for å beskrive hver scene ut fra dens bilder og lyd. Maksimalt 8 000 byte.';
$lang["video_scene_timeout"] = 'Maksimal behandlingstid per video (sekunder)';
$lang["video_scene_invalid_config"] = 'Sjekk Python-sti, grense, modell, nøkkel og behandlingstidsavbrudd.';
$lang["video_scene_time"] = 'Tidsstempel';
$lang["video_scene_thumbnail"] = 'Miniatyrbilde';
$lang["video_scene_description"] = 'Beskrivelse';
$lang["video_scene_edit_description"] = 'Rediger scenebeskrivelse ved %time';
$lang["video_scene_description_missing"] = 'Denne scenen finnes ikke lenger. Last inn ressursvisningen på nytt.';
$lang["video_scene_description_save_failed"] = 'Beskrivelsen kunne ikke lagres. Prøv igjen eller last inn ressursvisningen på nytt.';
$lang["video_scene_description_saved"] = 'Scenebeskrivelse lagret.';
$lang["video_scene_no_description"] = 'Ingen beskrivelse tilgjengelig';
$lang["video_scene_play"] = 'Spill av scene ved %time';
$lang["video_scene_play_unavailable"] = 'Denne scenen er utenfor tilgjengelig videoforhåndsvisning.';
$lang["video_scene_job_success"] = 'Videosceneprosessering fullført';
$lang["video_scene_job_failure"] = 'Videosceneprosessering mislyktes. Se jobbloggen for detaljer.';
$lang['plugin-video_scenes-title'] = 'Videoscener';
$lang['plugin-video_scenes-desc'] = 'Oppdag videoscener lokalt med transnetv2-pytorch, med valgfrie OpenAI audiovisuelle beskrivelser.';

$lang['video_scene_partial'] = 'Delvis fullført (%done av %total beskrivelser lagret)';
$lang['video_scene_test'] = 'Test OpenAI-tilkobling';
$lang['video_scene_connected'] = 'OpenAI godkjente nøkkelen, modellen og sanntidsinnstillingene.';
$lang['video_scene_test_failed'] = 'OpenAI-tilkobling mislyktes. Sjekk nøkkelen, modellen og Python-avhengigheter.';
$lang['video_scene_field_failed'] = 'Sjekk tillatelser for søkefeltet og ressurslås.';
$lang['video_scene_require_field'] = 'Velg et tekstfelt indeksert på nøkkelord uten indeksering av hele verdier.';
$lang['video_scene_require_key'] = 'Skriv inn en OpenAI API-nøkkel for å teste tilkoblingen.';

$lang['video_scene_invalid_description'] = 'Skriv inn en gyldig beskrivelse på opptil 65 535 byte.';
$lang['video_scene_backfill'] = 'En offlinejobb vil overskrive dette feltet med verifiserte scenebeskrivelser. Nek tilgang til feltet for grupper med forhåndsvisningsbegrensninger eller nedlastingsgrenser.';
