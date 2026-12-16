<?php
$lang['system_export_intro'] = 'Vie tiedostovarasto TAR-arkistona ja tietokanta erillisenä SQL-dumpina.';
$lang['system_export_filestore'] = 'Tiedostovarasto';
$lang['system_export_database'] = 'Tietokanta';
$lang['system_export_download_all'] = 'Lataa koko tiedostovarasto';
$lang['system_export_download_sql'] = 'Lataa SQL-dumppi';
$lang['system_export_folder_downloads'] = 'Lataa ylimmän tason kansioittain';
$lang['system_export_root_files'] = 'Tiedostot ja linkit tiedostovaraston juuressa';
$lang['system_export_estimate_sizes'] = 'Arvioi tiedostovaraston koot';
$lang['system_export_estimate_starting'] = 'Arvioidaan tiedostovaraston kokoja. Tiedostovaraston skannaus voi kestää hetken.';
$lang['system_export_estimate_progress'] = 'Skannataan [folder]. Tähän mennessä laskettu [count] tiedostoa ([size]).';
$lang['system_export_size_note'] = 'Koot ovat tiedostojen kokonaiskoot ennen TAR-ylläpitoa. Niiden laskeminen vaatii tiedostovaraston skannauksen.';
$lang['system_export_retry_note'] = 'Jos lataus keskeytyy, yritä uudelleen kyseistä arkistoa. Pura kaikki kansioarkistot ja juuritasoarkisto samaan hakemistoon.';
$lang['system_export_filestore_note'] = 'Ylimmän tason tmp-kansio on poissuljettu. Symboliset linkit arkistoidaan linkkeinä.';
$lang['system_export_snapshot_note'] = 'Tiedostovaraston ja tietokannan lataukset ovat erillisiä. Keskeytä kirjoitukset ja taustatehtävät johdonmukaisen varmuuskopion saamiseksi.';
$lang['system_export_tar_unavailable'] = 'Tiedostovaraston vienti vaatii PHP-prosessin suorituksen, GNU tarin tai bsdtarin sekä luettavan tiedostovaraston.';
$lang['system_export_sql_unavailable'] = 'Tietokannan esivalvonta epäonnistui. Tarkista PHP-prosessin suoritus, määritetty MySQL-apuohjelmien hakemisto sekä tietokantayhteys ja dumpin käyttöoikeudet.';
$lang['system_export_failed'] = 'Järjestelmän vienti epäonnistui. Tarkista toimintaloki sekä palvelimen vientityökalut ja käyttöoikeudet.';
$lang['system_export_incomplete'] = 'Järjestelmän vienti epäonnistui tiedoston [filename] alkamisen jälkeen. Hylkää tämä lataus ja yritä vienti uudelleen. Tarkista toimintaloki lisätietoja varten.';
$lang['system_export_failure_notice'] = 'Jos vienti epäonnistuu latauksen alkamisen jälkeen, ResourceSpace lähettää sinulle viestin, jossa kerrotaan keskeneräisestä tiedostosta.';
$lang['system_export_started'] = 'Järjestelmän vienti aloitettu';
$lang['plugin-system_export-title'] = 'Järjestelmän vienti';
$lang['plugin-system_export-desc'] = 'Virtaa tiedostovarasto TAR-muodossa ja tietokanta SQL-muodossa ilman välitallennusta.';

$lang['system_export_title'] = 'Järjestelmän vienti';
