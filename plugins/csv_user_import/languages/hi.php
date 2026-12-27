<?php

$lang["csv_user_import_batch_user_import"] = 'बैच उपयोगकर्ता आयात';
$lang["csv_user_import_import"] = 'आयात';
$lang["csv_user_import"] = 'CSV उपयोगकर्ता आयात';
$lang["csv_user_import_intro"] = 'इस सुविधा का उपयोग ResourceSpace में उपयोगकर्ताओं के एक बैच को आयात करने के लिए करें। कृपया अपने CSV फ़ाइल के प्रारूप पर विशेष ध्यान दें और नीचे दिए गए मानकों का पालन करें:';
$lang["csv_user_import_upload_file"] = 'फ़ाइल चुनें';
$lang["csv_user_import_processing_file"] = 'फ़ाइल संसाधित हो रही है...';
$lang["csv_user_import_error_found"] = 'त्रुटि(याँ) पाई गईं - प्रक्रिया रोक दी गई';
$lang["csv_user_import_move_upload_file_failure"] = 'अपलोड की गई फ़ाइल को स्थानांतरित करने में त्रुटि हुई। कृपया पुनः प्रयास करें या प्रशासकों से संपर्क करें।';
$lang["csv_user_import_condition1"] = 'सुनिश्चित करें कि CSV फ़ाइल को UTF-8 का उपयोग करके एन्कोड किया गया है';
$lang["csv_user_import_condition2"] = 'CSV फ़ाइल में एक हेडर पंक्ति होनी चाहिए';
$lang["csv_user_import_condition3"] = 'जिन स्तंभों में अल्पविराम( , ) शामिल होंगे, उन्हें पाठ प्रकार के रूप में प्रारूपित करना सुनिश्चित करें ताकि आपको उद्धरण चिह्न ("") जोड़ने की आवश्यकता न हो। .csv फ़ाइल के रूप में सहेजते समय, पाठ प्रकार की कोशिकाओं को उद्धृत करने का विकल्प चुनना सुनिश्चित करें।';
$lang["csv_user_import_condition4"] = 'अनिवार्य कॉलम: username, email। वैकल्पिक कॉलम: password, fullname, account_expires, comments, ip_restrict, lang।';
$lang["csv_user_import_condition5"] = 'अगर lang कॉलम मौजूद नहीं है या खाली है, तो $defaultlanguage में तय की गई भाषा का उपयोग होगा।';
$lang["plugin-csv_user_import-title"] = 'CSV उपयोगकर्ता आयात';
$lang["plugin-csv_user_import-desc"] = '[उन्नत] पूर्व-स्वरूपित CSV फ़ाइल के आधार पर उपयोगकर्ताओं के एक बैच को आयात करने की क्षमता प्रदान करता है';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV उपयोगकर्ता आयात';

$lang['csv_user_import_repeated_identity'] = 'पंक्ति [line] पंक्ति [first] से [column] दोहराती है।';

$lang['csv_user_import_unsupported_column'] = 'असमर्थित CSV कॉलम "[column]"।';

$lang['csv_user_import_guide'] = 'अपलोड करने से पहले CSV प्रारूप और लक्षित समूह की जाँच करें। एक आयात कई खाते बना सकता है।';
