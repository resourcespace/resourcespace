<?php


$lang["video_scene_title"] = 'Mga eksena ng video';
$lang["video_scene_intro"] = 'Tuklasin ang mga eksena nang lokal gamit ang transnetv2-pytorch pagkatapos ng pag-upload o muling paggawa ng preview. I-install ang Python package bago magproseso; kasama ang mga timbang ng modelo. Ang opsyonal na OpenAI API key ay nagpapagana ng mga paglalarawan ng eksena; ang mga collage at audio ng eksena ay ipapadala sa OpenAI.';
$lang["video_scene_python"] = 'Python executable (ganap na landas)';
$lang["video_scene_threshold"] = 'Threshold ng paglipat ng eksena (sa pagitan ng 0 at 1)';
$lang["video_scene_api_key"] = 'OpenAI API key (opsyonal)';
$lang["video_scene_model"] = 'OpenAI Realtime na modelo na sumusuporta sa input ng larawan at audio';
$lang["video_scene_audio"] = 'Isama ang audio ng eksena sa mga paglalarawan';
$lang["video_scene_audio_overlap"] = 'Audio context bago at pagkatapos ng bawat eksena (segundo, 0 hanggang 30)';
$lang["video_scene_prompt"] = 'Prompt para sa paglalarawan ng eksena';
$lang["video_scene_search_field"] = 'Field ng mga maaring hanapin na paglalarawan ng eksena (opsyonal)';
$lang["video_scene_prompt_help"] = 'Mga tagubilin para ilarawan ang bawat eksena mula sa mga frame at audio nito. Maximum na 8,000 bytes.';
$lang["video_scene_timeout"] = 'Pinakamataas na oras ng pagproseso bawat video (segundo)';
$lang["video_scene_invalid_config"] = 'Suriin ang landas ng Python, threshold, modelo, key at timeout ng pagproseso.';
$lang["video_scene_time"] = 'Oras';
$lang["video_scene_thumbnail"] = 'Maliit na larawan';
$lang["video_scene_description"] = 'Paglalarawan';
$lang["video_scene_edit_description"] = 'I-edit ang paglalarawan ng eksena sa %time';
$lang["video_scene_description_missing"] = 'Hindi na umiiral ang eksenang ito. I-reload ang view ng resource.';
$lang["video_scene_description_save_failed"] = 'Hindi maisave ang paglalarawan. Subukang muli o i-reload ang view ng resource.';
$lang["video_scene_description_saved"] = 'Naisave ang paglalarawan ng eksena.';
$lang["video_scene_no_description"] = 'Walang magagamit na paglalarawan';
$lang["video_scene_play"] = 'I-play ang eksena sa %time';
$lang["video_scene_play_unavailable"] = 'Ang eksenang ito ay nasa labas ng magagamit na preview ng video.';
$lang["video_scene_job_success"] = 'Natapos ang pagproseso ng eksena ng video';
$lang["video_scene_job_failure"] = 'Nabigo ang pagproseso ng eksena ng video. Tingnan ang job log para sa mga detalye.';

$lang['plugin-video_scenes-title'] = 'Mga eksena ng video';
$lang['plugin-video_scenes-desc'] = 'Tuklasin ang mga eksena ng video nang lokal gamit ang transnetv2-pytorch, na may opsyonal na mga audiovisual na paglalarawan ng OpenAI.';

$lang['video_scene_partial'] = 'Bahagyang kumpleto (%done ng %total mga paglalarawang na-save)';
$lang['video_scene_test'] = 'Subukan ang koneksyon ng OpenAI';
$lang['video_scene_connected'] = 'Tinanggap ng OpenAI ang key, modelo, at mga setting ng Real-time session.';
$lang['video_scene_test_failed'] = 'Nabigo ang koneksyon ng OpenAI. Suriin ang key, modelo, at mga dependency ng Python.';
$lang['video_scene_field_failed'] = 'Suriin ang mga permiso sa patlang ng paghahanap at ang pag-lock ng yaman.';
$lang['video_scene_require_field'] = 'Pumili ng isang keyword-indexed na text field na walang whole-value indexing.';
$lang['video_scene_require_key'] = 'Ipasok ang OpenAI API key upang subukan ang koneksyon.';

$lang['video_scene_invalid_description'] = 'Maglagay ng wastong paglalarawan na hanggang 65,535 bytes.';
$lang['video_scene_backfill'] = 'Isang offline na trabaho ang mag-o-overwrite sa patlang na ito gamit ang mga beripikadong paglalarawan ng eksena. I-deny ang access sa patlang para sa mga grupo na may mga limitasyon sa preview o pag-download.';
