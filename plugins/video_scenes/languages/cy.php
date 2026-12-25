<?php


$lang["video_scene_title"] = 'Golygfeydd fideo';
$lang["video_scene_intro"] = 'Canfod golygfeydd yn lleol gyda transnetv2-pytorch ar ôl uwchlwytho neu ail-greu rhagolwg. Gosodwch y pecyn Python cyn prosesu; mae pwysau\'r model wedi\'u cynnwys. Mae allwedd API OpenAI ddewisol yn galluogi disgrifiadau golygfeydd; yna anfonir collages a sain y golygfeydd i OpenAI.';
$lang["video_scene_python"] = 'Gweithredadwy Python (llwybr absoliwt)';
$lang["video_scene_threshold"] = 'Llethr trawsnewid golygfa (rhwng 0 a 1)';
$lang["video_scene_api_key"] = 'Allwedd API OpenAI (dewisol)';
$lang["video_scene_model"] = 'Model Amser Real OpenAI sy\'n cefnogi mewnbwn delwedd a sain';
$lang["video_scene_audio"] = 'Cynnwys sain y golygfa yn y disgrifiadau';
$lang["video_scene_audio_overlap"] = 'Cyd-destun sain cyn ac ar ôl pob golygfa (eiliadau, 0 i 30)';
$lang["video_scene_prompt"] = 'Cymhelliad disgrifiad golygfa';
$lang["video_scene_search_field"] = 'Maes disgrifiadau golygfa chwiliadwy (dewisol)';
$lang["video_scene_prompt_help"] = 'Cyfarwyddiadau ar gyfer disgrifio pob golygfa o\'i fframiau a\'i sain. Uchafswm 8,000 o byts.';
$lang["video_scene_timeout"] = 'Amser prosesu mwyaf fesul fideo (eiliadau)';
$lang["video_scene_invalid_config"] = 'Gwiriwch y llwybr Python, y llethr, y model, yr allwedd a\'r amser prosesu mwyaf.';
$lang["video_scene_time"] = 'Stamp amser';
$lang["video_scene_thumbnail"] = 'Llun bach';
$lang["video_scene_description"] = 'Disgrifiad';
$lang["video_scene_edit_description"] = 'Golygu disgrifiad y golygfa am %time';
$lang["video_scene_description_missing"] = 'Nid yw\'r olygfa hon yn bodoli mwyach. Ail-lwythwch olygfa\'r adnodd.';
$lang["video_scene_description_save_failed"] = 'Methwyd cadw\'r disgrifiad. Ceisiwch eto neu ail-lwythwch olygfa\'r adnodd.';
$lang["video_scene_description_saved"] = 'Disgrifiad y golygfa wedi\'i gadw.';
$lang["video_scene_no_description"] = 'Dim disgrifiad ar gael';
$lang["video_scene_play"] = 'Chwarae\'r olygfa am %time';
$lang["video_scene_play_unavailable"] = 'Mae\'r olygfa hon y tu allan i\'r rhagolwg fideo sydd ar gael.';
$lang["video_scene_job_success"] = 'Prosesu golygfa fideo wedi\'i gwblhau';
$lang["video_scene_job_failure"] = 'Methwyd prosesu golygfa fideo. Gweler log y swydd am fanylion.';
$lang['plugin-video_scenes-title'] = 'Golygfeydd fideo';
$lang['plugin-video_scenes-desc'] = 'Canfod golygfeydd fideo yn lleol gyda transnetv2-pytorch, gyda disgrifiadau gweledol a chlywedol OpenAI dewisol.';

$lang['video_scene_partial'] = 'Yn rhannol wedi\'i gwblhau (%done o %total o ddisgrifiadau wedi\'u cadw)';
$lang['video_scene_test'] = 'Prawf cysylltiad OpenAI';
$lang['video_scene_connected'] = 'Derbyniodd OpenAI\'r allwedd, y model a gosodiadau sesiwn Realtime.';
$lang['video_scene_test_failed'] = 'Methwyd cysylltiad OpenAI. Gwiriwch yr allwedd, y model a dibyniaethau Python.';
$lang['video_scene_field_failed'] = 'Gwiriwch ganiatâdau maes chwilio a chlo adnodd.';
$lang['video_scene_require_field'] = 'Dewiswch faes testun wedi\'i fynegeio gan allweddair heb fynegeio gwerth cyfan.';
$lang['video_scene_require_key'] = 'Nodwch allwedd API OpenAI i brofi\'r cysylltiad.';

$lang['video_scene_invalid_description'] = 'Rhowch ddisgrifiad dilys hyd at 65,535 byte.';
$lang['video_scene_backfill'] = 'Bydd swyddi all-lein yn disodli\'r maes hwn gyda disgrifiadau golygfeydd wedi\'u gwirio. Deny mynediad i\'r maes i grwpiau sydd â chyfyngiadau rhagolwg neu gyfyngiadau lawrlwytho.';
