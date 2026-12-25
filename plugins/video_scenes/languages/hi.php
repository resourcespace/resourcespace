<?php


$lang["video_scene_title"] = 'वीडियो दृश्य';
$lang["video_scene_intro"] = 'अपलोड या पूर्वावलोकन पुनर्निर्माण के बाद transnetv2-pytorch के साथ स्थानीय रूप से दृश्य पहचानें। प्रसंस्करण से पहले Python पैकेज इंस्टॉल करें; मॉडल वज़न शामिल हैं। एक वैकल्पिक OpenAI API कुंजी दृश्य विवरण सक्षम करती है; फिर कोलाज और दृश्य ऑडियो OpenAI को भेजे जाते हैं।';
$lang["video_scene_python"] = 'Python निष्पादन योग्य (पूर्ण पथ)';
$lang["video_scene_threshold"] = 'दृश्य संक्रमण सीमा (0 और 1 के बीच)';
$lang["video_scene_api_key"] = 'OpenAI API कुंजी (वैकल्पिक)';
$lang["video_scene_model"] = 'OpenAI रियलटाइम मॉडल जो छवि और ऑडियो इनपुट का समर्थन करता है';
$lang["video_scene_audio"] = 'विवरणों में दृश्य ऑडियो शामिल करें';
$lang["video_scene_audio_overlap"] = 'प्रत्येक दृश्य से पहले और बाद का ऑडियो संदर्भ (सेकंड, 0 से 30)';
$lang["video_scene_prompt"] = 'दृश्य विवरण संकेत';
$lang["video_scene_search_field"] = 'खोज योग्य दृश्य विवरण फ़ील्ड (वैकल्पिक)';
$lang["video_scene_prompt_help"] = 'प्रत्येक दृश्य को उसके फ्रेम और ऑडियो से वर्णित करने के निर्देश। अधिकतम 8,000 बाइट।';
$lang["video_scene_timeout"] = 'प्रति वीडियो अधिकतम प्रसंस्करण समय (सेकंड)';
$lang["video_scene_invalid_config"] = 'Python पथ, सीमा, मॉडल, कुंजी और प्रसंस्करण समय सीमा जांचें।';
$lang["video_scene_time"] = 'समय मुहर';
$lang["video_scene_thumbnail"] = 'थंबनेल';
$lang["video_scene_description"] = 'विवरण';
$lang["video_scene_edit_description"] = '%time पर दृश्य विवरण संपादित करें';
$lang["video_scene_description_missing"] = 'यह दृश्य अब मौजूद नहीं है। संसाधन दृश्य पुनः लोड करें।';
$lang["video_scene_description_save_failed"] = 'विवरण सहेजा नहीं जा सका। पुनः प्रयास करें या संसाधन दृश्य पुनः लोड करें।';
$lang["video_scene_description_saved"] = 'दृश्य विवरण सहेजा गया।';
$lang["video_scene_no_description"] = 'कोई विवरण उपलब्ध नहीं है';
$lang["video_scene_play"] = '%time पर दृश्य चलाएं';
$lang["video_scene_play_unavailable"] = 'यह दृश्य उपलब्ध वीडियो पूर्वावलोकन के बाहर है।';
$lang["video_scene_job_success"] = 'वीडियो दृश्य प्रसंस्करण पूरा हुआ';
$lang["video_scene_job_failure"] = 'वीडियो दृश्य प्रसंस्करण विफल रहा। विवरण के लिए जॉब लॉग देखें।';
$lang['plugin-video_scenes-title'] = 'वीडियो दृश्य';
$lang['plugin-video_scenes-desc'] = 'स्थानीय रूप से transnetv2-pytorch के साथ वीडियो दृश्य पहचानें, वैकल्पिक OpenAI ऑडियोविज़ुअल विवरणों के साथ।';

$lang['video_scene_partial'] = 'आंशिक रूप से पूर्ण (%done में से %total विवरण सहेजे गए)';
$lang['video_scene_test'] = 'OpenAI कनेक्शन का परीक्षण करें';
$lang['video_scene_connected'] = 'OpenAI ने कुंजी, मॉडल और रियलटाइम सत्र सेटिंग्स स्वीकार कर ली हैं।';
$lang['video_scene_test_failed'] = 'OpenAI कनेक्शन विफल। कुंजी, मॉडल और Python निर्भरताओं की जाँच करें।';
$lang['video_scene_field_failed'] = 'खोज फ़ील्ड अनुमतियों और संसाधन लॉक की जाँच करें।';
$lang['video_scene_require_field'] = 'पूरी मान अनुक्रमण के बिना एक कीवर्ड-सूचीबद्ध पाठ फ़ील्ड चुनें।';
$lang['video_scene_require_key'] = 'कनेक्शन का परीक्षण करने के लिए OpenAI API कुंजी दर्ज करें।';

$lang['video_scene_invalid_description'] = '65,535 बाइट तक का एक मान्य विवरण दर्ज करें।';
$lang['video_scene_backfill'] = 'एक ऑफ़लाइन कार्य इस फ़ील्ड को सत्यापित दृश्य विवरणों से अधिलेखित करेगा। पूर्वावलोकन प्रतिबंधों या डाउनलोड सीमाओं वाले समूहों के लिए फ़ील्ड एक्सेस अस्वीकार करें।';
