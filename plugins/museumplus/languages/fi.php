<?php


$lang["museumplus_configuration"]='MuseumPlus asetuksien määritys';
$lang["museumplus_top_menu_title"]='MuseumPlus: virheelliset yhteydet';
$lang["museumplus_api_settings_header"]='API-tiedot';
$lang["museumplus_host"]='Isäntä';
$lang["museumplus_host_api"]='API-isäntä (vain API-kutsuja varten; yleensä sama kuin yllä)';
$lang["museumplus_application"]='Sovelluksen nimi (ei tarvita uudemmissa M+-palvelimen URL-osoitteissa)';
$lang["user"]='Käyttäjä';
$lang["museumplus_api_user"]='Käyttäjä';
$lang["password"]='Salasana';
$lang["museumplus_api_pass"]='Salasana';
$lang["museumplus_RS_settings_header"]='ResourceSpace asetukset';
$lang["museumplus_mpid_field"]='Metatietokentta, jota kaytetaan MuseumPlus-tunnisteen (MpID) tallentamiseen';
$lang["museumplus_module_name_field"]='Metatietokenttä, jota käytetään tallentamaan moduulien nimiä, joille MpID on voimassa. Jos tätä ei ole asetettu, lisäosa käyttää "Object" moduulin asetuksia.';
$lang["museumplus_secondary_links_field"]='Metatietokenttä, jota käytetään toissijaisten linkkien tallentamiseen muihin moduuleihin. ResourceSpace luo jokaiselle linkille MuseumPlus URL-osoitteen. Linkeillä on erityinen syntaksimuoto: moduulin_nimi:ID (esim. "Object:1234")';
$lang["museumplus_object_details_title"]='MuseumPlus yksityiskohdat';
$lang["museumplus_script_header"]='Skriptin asetukset';
$lang["museumplus_last_run_date"]='Skripti suoritettu viimeksi';
$lang["museumplus_enable_script"]='Ota MuseumPlus-skripti käyttöön';
$lang["museumplus_interval_run"]='Anna komentosarjan suoritusväli englanniksi (esim. +1 day, +2 weeks, +1 fortnight). Jos jätät kentän tyhjäksi, komentosarja suoritetaan aina, kun cron_copy_hitcount.php suoritetaan.';
$lang["museumplus_log_directory"]='Hakemisto, johon skriptien lokit tallennetaan. Jos tämä jätetään tyhjäksi tai se on virheellinen, lokitusta ei tapahdu.';
$lang["museumplus_integrity_check_field"]='Eheytyksen tarkistuskenttä';
$lang["museumplus_modules_configuration_header"]='Moduulien konfigurointi';
$lang["museumplus_module"]='Moduuli';
$lang["museumplus_add_new_module"]='Lisää uusi MuseumPlus-moduuli';
$lang["museumplus_mplus_field_name"]='MuseumPlus kentän nimi';
$lang["museumplus_rs_field"]='ResourceSpace-kenttä';
$lang["museumplus_view_in_museumplus"]='Näytä MuseumPlusissa';
$lang["museumplus_confirm_delete_module_config"]='Oletko varma, että haluat poistaa tämän moduulin kokoonpanon? Tätä toimintoa ei voi peruuttaa!';
$lang["museumplus_module_setup"]='Moduulin asennus';
$lang["museumplus_module_name"]='MuseumPlus moduulin nimi';
$lang["museumplus_mplus_id_field"]='MuseumPlus ID -kentän nimi';
$lang["museumplus_mplus_id_field_helptxt"]='Jätä tyhjäksi käyttääksesi teknistä tunnusta \'__id\' (oletusarvoisesti)';
$lang["museumplus_rs_uid_field"]='ResourceSpace UID -kenttä';
$lang["museumplus_applicable_resource_types"]='Soveltuvat resurssityypit';
$lang["museumplus_field_mappings"]='MuseumPlus - ResourceSpace kenttäkartoitukset';
$lang["museumplus_add_mapping"]='Lisää kartoitus';
$lang["museumplus_error_bad_conn_data"]='MuseumPlus-yhteyden tiedot virheelliset';
$lang["museumplus_error_unexpected_response"]='MuseumPlus palautti odottamattoman vastauskoodin: %code';
$lang["museumplus_error_no_data_found"]='MuseoPlus-järjestelmästä ei löytynyt tietoja tälle MpID:lle - %mpid';
$lang["museumplus_warning_script_not_completed"]='VAROITUS: MuseumPlus-skriptiä ei ole suoritettu loppuun asti \'%script_last_ran\' jälkeen. Voit turvallisesti ohittaa tämän varoituksen vain, jos olet saanut ilmoituksen onnistuneesta skriptin suorituksesta.';
$lang["museumplus_error_script_failed"]='MuseumPlus-skripti epäonnistui suorituksessaan, koska prosessilukko oli käytössä. Tämä osoittaa, että edellinen suoritus ei valmistunut
Jos haluat poistaa lukon epäonnistuneen suorituksen jälkeen, suorita skripti seuraavasti:
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='$php_path -asetusvaihtoehto ON OLTAVA asetettu, jotta cron-toiminto voidaan suorittaa onnistuneesti!';
$lang["museumplus_error_not_deleted_module_conf"]='Pyydetyn moduulin asetuskonfiguraation poisto ei onnistu.';
$lang["museumplus_error_unknown_type_saved_config"]='\'museumplus_modules_saved_config\' on tuntematon tyyppi!';
$lang["museumplus_error_invalid_association"]='Virheellinen moduulin liitos. Varmista, että oikea moduuli ja/tai tietueen tunnus on syötetty oikein!';
$lang["museumplus_id_returns_multiple_records"]='Useita tietueita löydetty - syötä tekninen tunnus sen sijaan';
$lang["museumplus_error_module_no_field_maps"]='Ei voida synkronoida tietoja MuseumPlus:sta. Syy: moduulilla \'%name\' ei ole määritetty kenttäkartoituksia.';
$lang["plugin-museumplus-title"]='MuseumPlus';
$lang["plugin-museumplus-desc"]='Mahdollistaa resurssin metatietojen poimimisen MuseumPlusista sen REST API:n (MpRIA) avulla.';
$lang["page-title_museumplus_museumplus_object_details"] = 'MuseumPlus-objektitiedot';
$lang["page-title_museumplus_setup_module"] = 'Aseta MuseumPlus-moduuli';
$lang["page-title_museumplus_setup"] = 'Aseta MuseumPlus-laajennus';
