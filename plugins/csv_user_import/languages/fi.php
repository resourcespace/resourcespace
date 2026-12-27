<?php

$lang["csv_user_import_batch_user_import"] = 'Erän käyttäjien tuonti';
$lang["csv_user_import_import"] = 'Tuonti';
$lang["csv_user_import"] = 'CSV-käyttäjätietojen tuonti';
$lang["csv_user_import_intro"] = 'Käytä tätä ominaisuutta tuodaksesi käyttäjäerän ResourceSpaceen. Ole hyvä ja kiinnitä erityistä huomiota CSV-tiedoston muotoon ja noudata alla olevia standardeja:';
$lang["csv_user_import_upload_file"] = 'Valitse tiedosto';
$lang["csv_user_import_processing_file"] = 'KÄSITELLÄÄN TIEDOSTOA...';
$lang["csv_user_import_error_found"] = 'Virhe(t) löydetty - keskeytetään';
$lang["csv_user_import_move_upload_file_failure"] = 'Tiedoston siirrossa tapahtui virhe. Yritä uudelleen tai ota yhteyttä ylläpitäjiin.';
$lang["csv_user_import_condition1"] = 'Varmista, että CSV-tiedosto on koodattu käyttäen UTF-8-merkistöä';
$lang["csv_user_import_condition2"] = 'CSV-tiedoston ensimmäisellä rivillä on oltava otsikkorivi';
$lang["csv_user_import_condition3"] = 'Sarakkeet, joissa on arvoja, jotka sisältävät pilkkuja (,), tulee muotoilla tyypiksi teksti, jotta lainausmerkkejä ("") ei tarvitse lisätä. Tallennettaessa .csv-tiedostona, varmista, että valitset vaihtoehdon lainata tekstityypin soluja';
$lang["csv_user_import_condition4"] = 'Pakolliset sarakkeet: username, email. Valinnaiset sarakkeet: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Jos lang-sarake puuttuu tai on tyhjä, käytetään asetuksen $defaultlanguage mukaista kieltä.';
$lang["plugin-csv_user_import-title"] = 'CSV-käyttäjätuonti';
$lang["plugin-csv_user_import-desc"] = 'Mahdollistaa käyttäjäerän tuomisen ennalta muotoillun CSV-tiedoston perusteella';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Käyttäjän Tuonti';

$lang['csv_user_import_repeated_identity'] = 'Rivi [line] toistaa sarakkeen [column] riviltä [first].';

$lang['csv_user_import_unsupported_column'] = 'CSV-saraketta "[column]" ei tueta.';

$lang['csv_user_import_guide'] = 'Tarkista CSV-muoto ja kohderyhmä ennen lähettämistä. Tuonti voi luoda useita tilejä.';
