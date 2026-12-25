<?php


$lang["action_dates_configuration"] = 'Выберыце палі, якія будуць выкарыстоўвацца для аўтаматычнага выканання ўказаных дзеянняў.';
$lang["action_dates_deletesettings"] = 'Аўтаматычныя налады асноўных дзеянняў рэсурсаў - выкарыстоўвайце з асцярожнасцю';
$lang["action_dates_delete"] = 'Аўтаматычна выдаляць або змяняць стан рэсурсаў, калі будзе дасягнута дата ў гэтым полі';
$lang["action_dates_eligible_states"] = 'Штаты, якія маюць права на асноўнае аўтаматычнае дзеянне. Калі ніякія штаты не выбраны, то ўсе штаты маюць права.';
$lang["action_dates_restrict"] = 'Аўтаматычна абмяжуйце доступ да рэсурсаў, калі будзе дасягнута дата ў гэтым полі. Гэта тычыцца толькі рэсурсаў, доступ да якіх у цяперашні час адкрыты.';
$lang["action_dates_delete_logtext"] = '- Аўтаматычна выканана плагінам action_dates';
$lang["action_dates_restrict_logtext"] = 'Аўтаматычна абмежавана плагінам action_dates';
$lang["action_dates_reallydelete"] = 'Назаўсёды выдаляць рэсурс пасля даты дзеяння? Калі параметр выключаны, рэсурсы пераходзяць у стан, зададзены ў resource_deletion_state, і іх можна аднавіць.';
$lang["action_dates_email_admin_days"] = 'Паведаміць сістэмных адміністратараў за пэўную колькасць дзён да дасягнення гэтай даты. Пакіньце гэтую опцыю пустой, каб не адпраўляць паведамленне.';
$lang["action_dates_email_text_restrict"] = 'Наступныя рэсурсы павінны быць абмежаваны праз [days] дзён.';
$lang["action_dates_email_text_state"] = 'Наступныя рэсурсы павінны змяніць стан праз [days] дзён.';
$lang["action_dates_email_text"] = 'Наступныя рэсурсы павінны быць абмежаваны і/або змяніць стан праз [days] дзён.';
$lang["action_dates_email_range_restrict"] = 'Наступныя рэсурсы павінны быць абмежаваны на працягу [days_min] да [days_max] дзён.';
$lang["action_dates_email_range_state"] = 'Наступныя рэсурсы павінны змяніць стан на працягу [days_min] да [days_max] дзён.';
$lang["action_dates_email_range"] = 'Наступныя рэсурсы павінны быць абмежаваны і/або змяніць стан на працягу [days_min] да [days_max] дзён.';
$lang["action_dates_email_subject_restrict"] = 'Аповяшчэнне аб рэсурсах, якія падлягаюць абмежаванню';
$lang["action_dates_email_subject_state"] = 'Аповяшчэнне аб рэсурсах у сувязі з зменай стану';
$lang["action_dates_email_subject"] = 'Аповяшчэнне аб рэсурсах, якія павінны быць абмежаваныя і/або змяніць стан';
$lang["action_dates_new_state"] = 'Новая стадыя для пераходу (калі вышэйзгаданы варыянт усталяваны на поўнае выдаленне рэсурсаў, гэта будзе ігнаравацца)';
$lang["action_dates_notification_subject"] = 'Аднаўленне з плагіна дат дзеянняў';
$lang["action_dates_additional_settings"] = 'Дадатковыя дзеянні';
$lang["action_dates_additional_settings_info"] = 'Дадаткова перамясціць рэсурсы ў абраны стан, калі будзе дасягнута ўказанае поле';
$lang["action_dates_additional_settings_date"] = 'Калі гэтая дата будзе дасягнута';
$lang["action_dates_additional_settings_status"] = 'Перамясціць рэсурсы ў гэты архіўны стан';
$lang["action_dates_remove_from_collection"] = 'Выдаліць рэсурсы з усіх звязаных калекцый, калі стан змяняецца?';
$lang["action_dates_email_for_state"] = 'Адправіць апавяшчэнне аб змене стану рэсурсаў. Патрабуецца наладзіць палі змены стану вышэй.';
$lang["action_dates_email_for_restrict"] = 'Адправіць апавяшчэнне аб рэсурсах, якія павінны быць абмежаваны. Патрабуецца наладзіць вышэйзгаданыя палі абмежавання рэсурсаў.';
$lang["action_dates_workflow_actions"] = 'Калі ўключаны плагін Расширэннага працэсу, ці павінны яго апавяшчэнні прымяняцца да зменаў стану, ініцыяваных гэтым плагінам?';
$lang["action_dates_weekdays"] = 'Выберыце дні тыдня, калі дзеянні будуць апрацоўвацца.';
$lang["weekday-0"] = 'Нядзеля';
$lang["weekday-1"] = 'Панядзелак';
$lang["weekday-2"] = 'Аўторак';
$lang["weekday-3"] = 'Серада';
$lang["weekday-4"] = 'Чацвер';
$lang["weekday-5"] = 'Пятніца';
$lang["weekday-6"] = 'Субота';
$lang["page-title_action_dates_setup"] = 'Наладка плагіна дзеянняў па датах';
$lang["action_dates_additional_settings_email_admin_days"] = 'Паведаміць адміністратарам за некалькі дзён да правядзення дзеяння (астаўце пустым, каб адключыць)';

$lang['plugin-action_dates-title'] = 'Даты дзеянняў';
$lang['plugin-action_dates-desc'] = 'Дазваляе запланаваць выдаленне або абмежаванне рэсурсаў на аснове палёў з датамі.';
