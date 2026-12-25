<?php


$lang["video_scene_title"] = 'Відэасцэны';
$lang["video_scene_intro"] = 'Вызначайце сцэны лакальна з дапамогай transnetv2-pytorch пасля загрузкі або перастварэння прагляду. Усталюйце пакет Python перад апрацоўкай; вагі мадэлі ўключаны. Неабавязковы ключ API OpenAI дазваляе атрымліваць апісанні сцэн; каляжы і аўдыё сцэн адпраўляюцца ў OpenAI.';
$lang["video_scene_python"] = 'Выканальны файл Python (абсалютны шлях)';
$lang["video_scene_threshold"] = 'Парог пераходу сцэны (ад 0 да 1)';
$lang["video_scene_api_key"] = 'Ключ API OpenAI (неабавязкова)';
$lang["video_scene_model"] = 'Мадэль OpenAI Realtime, якая падтрымлівае ўвод выявы і аўдыё';
$lang["video_scene_audio"] = 'Уключаць аўдыё сцэны ў апісанні';
$lang["video_scene_audio_overlap"] = 'Аўдыёкантэкст перад і пасля кожнай сцэны (секунды, ад 0 да 30)';
$lang["video_scene_prompt"] = 'Падказка для апісання сцэны';
$lang["video_scene_search_field"] = 'Палё для пошуку апісанняў сцэн (неабавязкова)';
$lang["video_scene_prompt_help"] = 'Інструкцыі па апісанні кожнай сцэны з яе кадраў і аўдыё. Максімум 8 000 байт.';
$lang["video_scene_timeout"] = 'Максімальны час апрацоўкі на відэа (секунды)';
$lang["video_scene_invalid_config"] = 'Праверце шлях да Python, парог, мадэль, ключ і час апрацоўкі.';
$lang["video_scene_time"] = 'Часавая пазнака';
$lang["video_scene_thumbnail"] = 'Мініяцюра';
$lang["video_scene_description"] = 'Апісанне';
$lang["video_scene_edit_description"] = 'Рэдагаваць апісанне сцэны ў %time';
$lang["video_scene_description_missing"] = 'Гэтая сцэна больш не існуе. Перазагрузіце прагляд рэсурсу.';
$lang["video_scene_description_save_failed"] = 'Апісанне не ўдалося захаваць. Паспрабуйце яшчэ раз або перазагрузіце прагляд рэсурсу.';
$lang["video_scene_description_saved"] = 'Апісанне сцэны захавана.';
$lang["video_scene_no_description"] = 'Апісанне недаступна';
$lang["video_scene_play"] = 'Прайграць сцэну ў %time';
$lang["video_scene_play_unavailable"] = 'Гэтая сцэна знаходзіцца па-за межамі даступнага прагляду відэа.';
$lang["video_scene_job_success"] = 'Апрацоўка відэа сцэны завершана';
$lang["video_scene_job_failure"] = 'Апрацоўка відэа сцэны не ўдалася. Глядзіце журнал заданняў для падрабязнасцей.';
$lang['plugin-video_scenes-title'] = 'Відэасцэны';
$lang['plugin-video_scenes-desc'] = 'Лакальнае выяўленне відэасцэн з дапамогай transnetv2-pytorch, з неабавязковымі аўдыявізуальнымі апісаннямі OpenAI.';

$lang['video_scene_partial'] = 'Часткова завершанасць (%done з %total апісанняў захавана)';
$lang['video_scene_test'] = 'Тэст злучэння OpenAI';
$lang['video_scene_connected'] = 'OpenAI прыняў ключ, мадэль і налады рэальнага часу сесіі.';
$lang['video_scene_test_failed'] = 'Злучэнне з OpenAI не ўдалося. Праверце ключ, мадэль і залежнасці Python.';
$lang['video_scene_field_failed'] = 'Праверце дазволы поля пошуку і блакіроўку рэсурсу.';
$lang['video_scene_require_field'] = 'Выберыце тэкставае поле з індэксацыяй па ключавых словах без поўнай індэксацыі значэнняў.';
$lang['video_scene_require_key'] = 'Увядзіце ключ API OpenAI для тэставання злучэння.';

$lang['video_scene_invalid_description'] = 'Увядзіце сапраўдны апісанне да 65 535 байтаў.';
$lang['video_scene_backfill'] = 'Афлайн-заданне перазапіша гэтае поле праверанымі апісаннямі сцэн. Адмоўце доступ да поля групам з абмежаваннямі папярэдняга прагляду або загрузкі.';
