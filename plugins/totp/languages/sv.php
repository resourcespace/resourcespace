<?php

$lang["totp_set_up"] = 'Ställ in flerfaktorsautentisering (MFA)';
$lang["totp_set_up_details"] = 'Skanna QR-koden nedan med en TOTP-applikation på din mobila enhet, till exempel Google Authenticator som finns i appbutiken.<br><br> När du har skannat koden framgångsrikt, ange de sex siffror som visas av appen för att verifiera installationen. Vid efterföljande inloggningar kommer du att bli ombedd att ange koden från appen.';
$lang["totp_code"] = 'Authenticator-kod';
$lang["totp_confirm"] = 'Bekräfta';
$lang["totp_skip"] = 'Hoppa över för idag (endast administratörer)';
$lang["totp_tries_exceeded"] = 'Du har överskridit det maximala antalet försök. Kontakta en administratör.';
$lang["totp_tries_left"] = 'försök kvar';
$lang["totp_code_details"] = 'Vänligen ange koden från din autentiseringsapp.';
$lang["totp_reset"] = 'Återställ TOTP/MFA-statusen för den här användaren; de kommer att uppmanas att ställa in TOTP igen.';

$lang["totp_date_binding"] = 'Användare kommer att bli ombedda att ange en TOTP-kod igen efter slutet av...';
$lang["totp_date_binding_d"] = 'Den aktuella dagen';
$lang["totp_date_binding_w"] = 'Den aktuella veckan (som börjar på en måndag)';
$lang["totp_date_binding_m"] = 'Den nuvarande månaden';
$lang["totp_date_binding_y"] = 'Det aktuella året';
$lang["page-title_totp_setup"] = 'Installera TOTP-plugin';
$lang["page-title_totp_totp"] = 'TOTP';
$lang["totp_saml"] = 'Inaktivera TOTP för användare som redan är autentiserade via SAML (kräver SAML-plugin)';

$lang['plugin-totp-title'] = 'TOTP';
$lang['plugin-totp-desc'] = 'Stöd för TFA/MFA via Google Authenticator';
