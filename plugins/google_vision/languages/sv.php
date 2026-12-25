<?php


$lang["google_vision_api_key"]='Google API-nyckel';
$lang["google_vision_label_field"]='Fält för föreslagna nyckelord';
$lang["google_vision_landmarks_field"]='Fält för landmärken';
$lang["google_vision_text_field"]='Fält för extraherad text';
$lang["google_vision_logo_field"]='Fält för identifierade populära logotyper';
$lang["google_vision_restypes"]='Aktiverade resurstyper';
$lang["google_vision_features"]='Aktiverad funktion detektering';
$lang["google_vision_autotitle"]='Automatiskt sätt titeln till det högst rankade sökordet';
$lang["google_vision_help"]='<strong>VIKTIGT</strong> - Det föreslås att nya fält skapas för att lagra Google Vision-data, så att det tydligt skiljer sig från användarangivet innehåll.';
$lang["google_vision_face_detect"]='Ansiktsigenkänning';
$lang["google_vision_face_detect_field"]='Fält för att lagra ansiktsigenkänningsdata (valfritt)';
$lang["google_vision_face_detect_fullface"]='Om du lagrar ansiktsdata, upptäck hela ansikten och inte bara hudområden. Se <a href=\'https://cloud.google.com/vision/docs/reference/rest/v1/images/annotate#FaceAnnotation\' target=\'_blank\'>denna länk</a> för mer information';
$lang["google_vision_face_detect_verbose"]='Lagra utförlig ansiktsigenkänningsdata (inkluderar all ansiktsdata, platser för ansiktsdrag och information om känslodetektion)';
$lang["google_vision_face_dependent_field"]='Välj en metadatafält som kommer att döljas när ansiktsigenkänningsdatafältet är tomt (valfritt)';
$lang["google_vision_translation"]='Multispråkig översättning';
$lang["google_vision_translation_intro"]='Google Vision returnerar endast engelska nyckelord. Den separata översättnings-API:en kan användas för att översätta dessa till andra språk. Se till att översättnings-API:et är aktiverat i Google-konsolen.';
$lang["google_vision_translation_api_key"]='Aktivera översättning av Vision-nyckelord via översättnings-API genom att ange en giltig Google API-nyckel';
$lang["google_vision_translation_languages"]='Komma separerad lista av språkkoder, t.ex. "no,es"';
$lang["google_vision_translation_keep_english"]='Behåll de ursprungliga engelska nyckelorden?';
$lang["google_vision_api"]='Google Vision API';
$lang["plugin-google_vision-title"]='Google Vision API';
$lang["plugin-google_vision-desc"]='Bildigenkänningskapacitet. Skickar uppladdade bilder till Google Cloud Vision API och ställer in föreslagen metadata.';
$lang["page-title_google_vision_process_existing"] = 'Bearbeta befintliga resurser med Google Vision';
$lang["page-title_google_vision_setup"] = 'Installera Google Vision-plugin';
$lang["page-title_google_vision_test_jpg"] = 'Google Vision Test';
$lang["page-title_google_vision_test"] = 'Google Vision Test';
$lang["google_vision"] = 'Google Vision';
$lang["google_vision_process_existing"] = 'Bearbeta olästa resurser';
$lang["google_vision_process_existing_configure"] = 'Konfigurera jobb för att bearbeta olästa resurser';
$lang["google_vision_process_existing_collection_refs_help"] = 'Genom att ställa in detta alternativ kommer endast resurser i de listade samlingarna att bearbetas. Om inga samlingar anges kommer ALLA lämpliga resurser att bearbetas. Samlingar kan anges med hjälp av kommaseparerade listor samt intervall, t.ex. 100,105,110-115';
