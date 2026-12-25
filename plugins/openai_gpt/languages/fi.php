<?php


$lang["openai_gpt_temperature"]='Näytteenotto lämpötila välillä 0 ja 1 (korkeammat arvot tarkoittavat sitä, että malli ottaa enemmän riskejä)';
$lang["openai_gpt_max_tokens"]='Maksimi merkkiavaimet';
$lang["openai_gpt_advanced"]='VAROITUS - Tämä osio on tarkoitettu vain testaustarkoituksiin eikä sitä tulisi muuttaa tuotantojärjestelmissä. Tämän osion plugin-asetusten muuttaminen vaikuttaa kaikkien määritettyjen metatietokenttien käyttäytymiseen. Muuta varoen!';
$lang["openai_gpt_system_message"]='Alkuperäinen järjestelmäviestin teksti. Paikkamerkit %%IN_TYPE%% ja %%OUT_TYPE%% korvataan \'text\' tai \'json\' riippuen lähde/kohdekentän tyypeistä';
$lang["openai_gpt_api_key"]='OpenAI API-avain. Hanki API-avaimesi osoitteesta <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>';
$lang["plugin-openai_gpt-title"]='OpenAI API GPT -integraatio';
$lang["plugin-openai_gpt-desc"]='OpenAI luoma metadata. Välittää konfiguroidut kenttätiedot OpenAI API:lle ja tallentaa palautetut tiedot.';
$lang["openai_gpt_model_override"]='Malli on lukittu globaaliin kokoonpanoon: [model]';
$lang["openai_gpt_processing_multiple_resources"]='Useita resursseja';
$lang["openai_gpt_processing_resource"]='Resurssi [resource]';
$lang["openai_gpt_processing_field"]='AI-käsittely kentälle \'[field]\'';
$lang["openai_gpt_language"] = 'Tulostuskieli';
$lang["openai_gpt_language_user"] = 'Nykyisen käyttäjän kieli';
$lang["openai_gpt_overwrite_data"] = 'Korvataanko olemassa olevat tiedot määritetyissä kentissä?';
$lang["openai_gpt_title"] = 'OpenAI/Ollama metadatan käsittely';
$lang["openai_gpt_intro"] = 'Lisää metatietoja, jotka on luotu siirtämällä olemassa olevia tietoja tai resurssin esikatselukuva OpenAI API:lle (tai yhteensopivalle, kuten Ollama) mukautettavan kehotteen avulla. Katso <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>OpenAI-dokumentaatio</a> saadaksesi tarkempaa tietoa.';
$lang["property-openai_gpt_prompt"] = 'AI-käsittelykehotus';
$lang["property-openai_gpt_input_field"] = 'AI-käsittelyn syöte';
$lang["openai_gpt_model"] = 'OpenAI-malli käytettäväksi (esim. \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Source';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = 'Käsittele olemassa olevia AI-kenttiä';
$lang["openai_gpt_process_existing_configure"] = 'Määritä työ olemassa olevien AI-kenttien käsittelemiseksi';
$lang["openai_gpt_process_existing_field_ref"] = 'AI Kenttä';
$lang["openai_gpt_process_existing_overwrite"] = 'Ylikirjoita';
$lang["openai_gpt_process_existing_field_ref_help"] = 'Tämä on päivitettävä kohdekenttä.';
$lang["openai_gpt_process_existing_collection_refs_help"] = 'Tämän vaihtoehdon asettaminen tarkoittaa, että vain luetelluissa kokoelmissa olevat resurssit käsitellään. Jos kokoelmia ei ole määritelty, käsitellään KAIKKI sopivat resurssit. Kokoelmat voidaan määrittää käyttämällä pilkulla erotettua luetteloa sekä alueita, esim. 100,105,110-115';
$lang["openai_gpt_process_existing_overwrite_help"] = 'Tämän vaihtoehdon asettaminen tarkoittaa, että kaikki olemassa oleva tieto kohdekentässä ylikirjoitetaan. Huomaa, että jos ylikirjoitus on käytössä ja syöttökenttä ei sisällä tietoa, kohdekenttä tyhjennetään.';
$lang["openai_gpt_limit_warning"] = 'VAROITUS - Token-raja on ylitetty, joten lisä OpenAI API -kutsut eivät toimi. GPT-kenttiä ei käsitellä.';
$lang["openai_gpt_limit_warning_short"] = 'VAROITUS - Token-raja on ylitetty, joten GPT-kenttiä ei käsitellä.';
$lang["openai_gpt_usage_days"] = 'Tokenin käyttö viime %%DAYS%% päivänä';
$lang["openai_gpt_token_limit"] = 'Token-raja';
$lang["openai_gpt_no_token_limit"] = 'Ei tokenrajaa määritetty';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% per %%DAYS%% päivää';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% tokenia';
$lang["openai_gpt_provider"] = 'AI-toimittaja';
$lang["openai_gpt_provider_override"] = 'Palveluntarjoaja on lukittu globaalissa kokoonpanossa: [provider]';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Ollama-malli käytettäväksi (esim. \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Ollama-päätepiste, jota käytetään — esim. http://[IP]:11434/v1/chat/completions';

$lang['openai_gpt_image_search'] = 'Käytä kehittynyttä OpenAI-kuvahakua';
$lang['openai_gpt_image_search_help'] = 'Kun tekoälyn käsittelysyötteenä on esikatselukuva, OpenAI etsii verkosta vastaavia kuvia. Nämä osumat tarjoavat kontekstia, joka auttaa tunnistamaan tarkemmin tiettyjä paikkoja, maamerkkejä ja tuotteita. Offline-tehtävä täyttää tämän kentän latauksen jälkeen, joten metatiedot eivät näy heti. Käsittely vaatii offline-tehtäväjonon ja sen ajoitetun työntekijän.';

$lang['openai_gpt_model_fallback_blank'] = 'OpenAI:lle käytetään mallia [model], koska määritetty malli on tyhjä.';
$lang['openai_gpt_model_fallback_invalid'] = 'Määritetyn OpenAI-mallin on oltava teksti. OpenAI:lle käytetään mallia [model], kunnes se korjataan.';
$lang['openai_gpt_model_fallback_deprecated'] = 'OpenAI:lle käytetään mallia [model], koska määritetty malli on vanhentunut.';
$lang['openai_gpt_model_invalid_override'] = 'OpenAI-mallin ylikirjoitus on virheellinen tai tyhjä, ja se on ohitettu. OpenAI:lle käytetään mallia [model].';
