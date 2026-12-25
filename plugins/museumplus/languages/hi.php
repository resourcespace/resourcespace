<?php


$lang["museumplus_configuration"]='म्यूजियमप्लस कॉन्फ़िगरेशन';
$lang["museumplus_top_menu_title"]='MuseumPlus: अमान्य संघs';
$lang["museumplus_host"]='होस्ट';
$lang["museumplus_host_api"]='एपीआई होस्ट (केवल एपीआई कॉल्स के लिए; आमतौर पर ऊपर दिए गए के समान)';
$lang["museumplus_application"]='एप्लिकेशन का नाम (M+ होस्ट के नए URL के लिए ज़रूरी नहीं)';
$lang["user"]='उपयोगकर्ता';
$lang["museumplus_api_user"]='उपयोगकर्ता';
$lang["password"]='पासवर्ड';
$lang["museumplus_api_pass"]='पासवर्ड';
$lang["museumplus_RS_settings_header"]='ResourceSpace सेटिंग्स';
$lang["museumplus_mpid_field"]='मेटाडेटा फ़ील्ड का उपयोग म्यूज़ियमप्लस पहचानकर्ता (MpID) को संग्रहीत करने के लिए किया जाता है';
$lang["museumplus_module_name_field"]='मेटाडेटा फ़ील्ड का उपयोग उन मॉड्यूल्स के नाम को रखने के लिए किया जाता है जिनके लिए MpID मान्य है। यदि सेट नहीं किया गया है, तो प्लगइन "ऑब्जेक्ट" मॉड्यूल कॉन्फ़िगरेशन पर वापस जाएगा।';
$lang["museumplus_secondary_links_field"]='मेटाडेटा फ़ील्ड का उपयोग अन्य मॉड्यूल्स के लिए द्वितीयक लिंक रखने के लिए किया जाता है। ResourceSpace प्रत्येक लिंक के लिए एक MuseumPlus URL उत्पन्न करेगा। लिंक में एक विशेष सिंटैक्स प्रारूप होगा: module_name:ID (जैसे "Object:1234")';
$lang["museumplus_object_details_title"]='MuseumPlus विवरण';
$lang["museumplus_script_header"]='स्क्रिप्ट सेटिंग्स';
$lang["museumplus_last_run_date"]='स्क्रिप्ट अंतिम बार चलाया गया';
$lang["museumplus_enable_script"]='म्यूजियमप्लस स्क्रिप्ट सक्षम करें';
$lang["museumplus_interval_run"]='स्क्रिप्ट चलाने का अंतराल अंग्रेज़ी में लिखें (जैसे +1 day, +2 weeks, +1 fortnight)। खाली छोड़ने पर हर बार cron_copy_hitcount.php चलने के साथ यह स्क्रिप्ट चलेगी।';
$lang["museumplus_log_directory"]='स्क्रिप्ट लॉग्स को संग्रहीत करने के लिए निर्देशिका। यदि इसे खाली छोड़ दिया जाता है या यह अमान्य है तो कोई लॉगिंग नहीं होगी।';
$lang["museumplus_integrity_check_field"]='सत्यापन जांच क्षेत्र';
$lang["museumplus_modules_configuration_header"]='मॉड्यूल्स कॉन्फ़िगरेशन';
$lang["museumplus_module"]='मॉड्यूल';
$lang["museumplus_add_new_module"]='नया MuseumPlus मॉड्यूल जोड़ें';
$lang["museumplus_mplus_field_name"]='MuseumPlus फ़ील्ड नाम';
$lang["museumplus_rs_field"]='ResourceSpace फ़ील्ड';
$lang["museumplus_view_in_museumplus"]='MuseumPlus में देखें';
$lang["museumplus_confirm_delete_module_config"]='क्या आप वाकई इस मॉड्यूल कॉन्फ़िगरेशन को हटाना चाहते हैं? यह क्रिया पूर्ववत नहीं की जा सकती!';
$lang["museumplus_module_setup"]='मॉड्यूल सेटअप';
$lang["museumplus_module_name"]='म्यूजियमप्लस मॉड्यूल नाम';
$lang["museumplus_mplus_id_field"]='म्यूजियमप्लस आईडी फ़ील्ड नाम';
$lang["museumplus_mplus_id_field_helptxt"]='खाली छोड़ें ताकि तकनीकी आईडी \'__id\' (डिफ़ॉल्ट) का उपयोग हो सके';
$lang["museumplus_rs_uid_field"]='ResourceSpace UID फ़ील्ड';
$lang["museumplus_applicable_resource_types"]='लागू संसाधन प्रकार(ओं)';
$lang["museumplus_field_mappings"]='MuseumPlus - ResourceSpace फ़ील्ड मैपिंग्स';
$lang["museumplus_add_mapping"]='मैपिंग जोड़ें';
$lang["museumplus_error_bad_conn_data"]='MuseumPlus कनेक्शन डेटा अमान्य है';
$lang["museumplus_error_unexpected_response"]='अप्रत्याशित MuseumPlus प्रतिक्रिया कोड प्राप्त हुआ - %code';
$lang["museumplus_error_no_data_found"]='इस MpID - %mpid के लिए MuseumPlus में कोई डेटा नहीं मिला';
$lang["museumplus_warning_script_not_completed"]='चेतावनी: MuseumPlus स्क्रिप्ट \'%script_last_ran\' के बाद से पूरी नहीं हुई है।
आप इस चेतावनी को सुरक्षित रूप से अनदेखा कर सकते हैं केवल अगर आपको बाद में सफल स्क्रिप्ट पूर्णता की सूचना मिली हो।';
$lang["museumplus_error_script_failed"]='MuseumPlus स्क्रिप्ट चलाने में विफल रही क्योंकि एक प्रक्रिया लॉक सक्रिय था। यह संकेत करता है कि पिछला रन पूरा नहीं हुआ।
यदि आपको असफल रन के बाद लॉक को साफ़ करने की आवश्यकता है, तो स्क्रिप्ट को निम्नानुसार चलाएं:
php museumplus_script.php --clear-lock';
$lang["museumplus_php_utility_not_found"]='क्रोन कार्यक्षमता को सफलतापूर्वक चलाने के लिए $php_path कॉन्फ़िगरेशन विकल्प को सेट करना अनिवार्य है!';
$lang["museumplus_error_not_deleted_module_conf"]='अनुरोधित मॉड्यूल कॉन्फ़िगरेशन को हटाने में असमर्थ।';
$lang["museumplus_error_unknown_type_saved_config"]='\'museumplus_modules_saved_config\' अज्ञात प्रकार का है!';
$lang["museumplus_error_invalid_association"]='अमान्य मॉड्यूल(s) संघ। कृपया सुनिश्चित करें कि सही मॉड्यूल और/या रिकॉर्ड आईडी दर्ज की गई है!';
$lang["museumplus_id_returns_multiple_records"]='कई रिकॉर्ड मिले - कृपया तकनीकी आईडी दर्ज करें';
$lang["museumplus_error_module_no_field_maps"]='MuseumPlus से डेटा सिंक करने में असमर्थ। कारण: मॉड्यूल \'%name\' के लिए कोई फ़ील्ड मैपिंग कॉन्फ़िगर नहीं की गई है।';
$lang["museumplus_api_settings_header"]='एपीआई विवरण';
$lang["plugin-museumplus-title"]='MuseumPlus';
$lang["plugin-museumplus-desc"]='[उन्नत] MuseumPlus से इसके REST API (MpRIA) का उपयोग करके संसाधन मेटाडेटा निकालने की अनुमति देता है।';
$lang["page-title_museumplus_museumplus_object_details"] = 'MuseumPlus वस्तु विवरण';
$lang["page-title_museumplus_setup_module"] = 'म्यूजियमप्लस मॉड्यूल सेटअप करें';
$lang["page-title_museumplus_setup"] = 'MuseumPlus प्लगइन सेटअप करें';
