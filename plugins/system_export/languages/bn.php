<?php
$lang['system_export_title'] = 'System Export';
$lang['system_export_intro'] = 'ফাইল ভান্ডারটি TAR আর্কাইভ হিসেবে এবং ডেটাবেসটি আলাদা SQL ডাম্প হিসেবে রপ্তানি করুন।';
$lang['system_export_filestore'] = 'Filestore';
$lang['system_export_database'] = 'Database';
$lang['system_export_download_all'] = 'Download entire filestore';
$lang['system_export_download_sql'] = 'Download SQL dump';
$lang['system_export_folder_downloads'] = 'শীর্ষ স্তরের ফোল্ডার অনুযায়ী ডাউনলোড করুন';
$lang['system_export_root_files'] = 'ফাইল ভান্ডারের মূল ডিরেক্টরির ফাইল ও লিঙ্ক';

$lang['system_export_estimate_sizes'] = 'ফাইলস্টোরের আকারের অনুমান';
$lang['system_export_estimate_starting'] = 'ফাইলস্টোরের আকার অনুমান করা হচ্ছে। ফাইলস্টোর স্ক্যান করতে কিছু সময় লাগতে পারে।';
$lang['system_export_estimate_progress'] = '[folder] স্ক্যান করা হচ্ছে। এ পর্যন্ত [count] ফাইল গণনা করা হয়েছে ([size])।';
$lang['system_export_size_note'] = 'আকারগুলি TAR ওভারহেডের আগে মোট ফাইল সামগ্রী। এগুলি গণনা করতে ফাইলস্টোর স্ক্যান করা হয়।';
$lang['system_export_retry_note'] = 'যদি ডাউনলোড বাধাগ্রস্ত হয়, প্রভাবিত আর্কাইভ পুনরায় চেষ্টা করুন। সব ফোল্ডার আর্কাইভ এবং রুট ফাইল আর্কাইভ একই ডিরেক্টরিতে আনজিপ করুন।';
$lang['system_export_filestore_note'] = 'শীর্ষ স্তরের tmp ফোল্ডার বাদ দেওয়া হয়েছে। প্রতীকী লিঙ্কগুলি লিঙ্ক হিসেবে আর্কাইভ করা হয়।';
$lang['system_export_snapshot_note'] = 'ফাইলস্টোর এবং ডাটাবেস ডাউনলোড আলাদা। ধারাবাহিক ব্যাকআপের জন্য লেখালেখি এবং ব্যাকগ্রাউন্ড কাজগুলি বিরতি দিন।';
$lang['system_export_tar_unavailable'] = 'ফাইলস্টোর রপ্তানি করতে PHP প্রসেস এক্সিকিউশন, GNU tar বা bsdtar এবং পাঠযোগ্য ফাইলস্টোর প্রয়োজন।';
$lang['system_export_sql_unavailable'] = 'ডাটাবেস প্রিফ্লাইট ব্যর্থ হয়েছে। PHP প্রসেস এক্সিকিউশন, কনফিগার করা MySQL ইউটিলিটি ডিরেক্টরি, ডাটাবেস সংযোগ এবং ডাম্প অনুমতি পরীক্ষা করুন।';
$lang['system_export_failed'] = 'সিস্টেম রপ্তানি ব্যর্থ হয়েছে। কার্যকলাপ লগ এবং সার্ভারের রপ্তানি ইউটিলিটি ও অনুমতি পরীক্ষা করুন।';
$lang['system_export_incomplete'] = '[filename] শুরু করার পর সিস্টেম রপ্তানি ব্যর্থ হয়েছে। এই ডাউনলোড বাতিল করুন এবং রপ্তানি পুনরায় চেষ্টা করুন। বিস্তারিত জানতে কার্যকলাপ লগ দেখুন।';
$lang['system_export_failure_notice'] = 'যদি ডাউনলোড শুরু হওয়ার পর রপ্তানি ব্যর্থ হয়, ResourceSpace আপনাকে অসম্পূর্ণ ফাইল শনাক্ত করে একটি বার্তা পাঠাবে।';
$lang['system_export_started'] = 'সিস্টেম রপ্তানি শুরু হয়েছে';
$lang['plugin-system_export-title'] = 'সিস্টেম রপ্তানি';
$lang['plugin-system_export-desc'] = 'ফাইলস্টোরকে TAR হিসেবে এবং ডাটাবেসকে SQL হিসেবে স্টেজিং ফাইল ছাড়া স্ট্রিম করে।';
