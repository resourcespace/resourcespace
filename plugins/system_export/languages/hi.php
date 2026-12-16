<?php
$lang['system_export_title'] = 'सिस्टम निर्यात';
$lang['system_export_intro'] = 'फाइलस्टोर को TAR संग्रह के रूप में और डेटाबेस को अलग SQL डंप के रूप में निर्यात करें।';
$lang['system_export_filestore'] = 'फाइलस्टोर';
$lang['system_export_database'] = 'डेटाबेस';
$lang['system_export_download_all'] = 'पूरे फाइलस्टोर को डाउनलोड करें';

$lang['system_export_download_sql'] = 'SQL डंप डाउनलोड करें';
$lang['system_export_folder_downloads'] = 'शीर्ष-स्तरीय फ़ोल्डर द्वारा डाउनलोड करें';
$lang['system_export_root_files'] = 'फाइलस्टोर रूट पर फाइलें और लिंक';
$lang['system_export_estimate_sizes'] = 'फाइलस्टोर आकार का अनुमान लगाएं';
$lang['system_export_estimate_starting'] = 'फाइलस्टोर आकार का अनुमान लगाया जा रहा है। फाइलस्टोर को स्कैन करने में कुछ समय लग सकता है।';
$lang['system_export_estimate_progress'] = '[folder] स्कैन किया जा रहा है। अब तक [count] फाइलें गिनी गई हैं ([size])।';
$lang['system_export_size_note'] = 'आकार TAR ओवरहेड से पहले कुल फाइल सामग्री हैं। इन्हें गणना करने के लिए फाइलस्टोर को स्कैन किया जाता है।';
$lang['system_export_retry_note'] = 'यदि डाउनलोड बीच में रुक जाता है, तो प्रभावित संग्रह को पुनः प्रयास करें। सभी फ़ोल्डर संग्रह और रूट फाइल संग्रह को एक ही निर्देशिका में निकालें।';
$lang['system_export_filestore_note'] = 'शीर्ष-स्तरीय tmp फ़ोल्डर को बाहर रखा गया है। प्रतीकात्मक लिंक लिंक के रूप में संग्रहित होते हैं।';
$lang['system_export_snapshot_note'] = 'फाइलस्टोर और डेटाबेस डाउनलोड अलग-अलग हैं। एक सुसंगत बैकअप के लिए लेखन और पृष्ठभूमि कार्यों को रोकें।';
$lang['system_export_tar_unavailable'] = 'फाइलस्टोर निर्यात के लिए PHP प्रक्रिया निष्पादन, GNU tar या bsdtar, और पठनीय फाइलस्टोर आवश्यक हैं।';
$lang['system_export_sql_unavailable'] = 'डेटाबेस प्रीफ़्लाइट विफल रहा। PHP प्रक्रिया निष्पादन, कॉन्फ़िगर किए गए MySQL उपयोगिताओं की निर्देशिका, और डेटाबेस कनेक्शन तथा डंप अनुमतियों की जांच करें।';
$lang['system_export_failed'] = 'सिस्टम निर्यात विफल रहा। गतिविधि लॉग और सर्वर के निर्यात उपयोगिताओं तथा अनुमतियों की जांच करें।';
$lang['system_export_incomplete'] = 'सिस्टम निर्यात [filename] शुरू करने के बाद विफल रहा। इस डाउनलोड को रद्द करें और निर्यात पुनः प्रयास करें। विवरण के लिए गतिविधि लॉग देखें।';
$lang['system_export_failure_notice'] = 'यदि डाउनलोड शुरू होने के बाद निर्यात विफल होता है, तो ResourceSpace आपको अधूरा फ़ाइल पहचानने वाला संदेश भेजेगा।';
$lang['system_export_started'] = 'सिस्टम निर्यात शुरू हो गया';
$lang['plugin-system_export-title'] = 'सिस्टम निर्यात';
$lang['plugin-system_export-desc'] = 'फाइलस्टोर को TAR के रूप में और डेटाबेस को SQL के रूप में स्टेजिंग फाइलों के बिना स्ट्रीम करता है।';
