<?php


$lang["video_scene_title"] = 'ভিডিও দৃশ্যসমূহ';
$lang["video_scene_intro"] = 'আপলোড বা প্রিভিউ পুনর্নির্মাণের পরে স্থানীয়ভাবে transnetv2-pytorch দিয়ে দৃশ্য সনাক্ত করুন। প্রক্রিয়াকরণের আগে পাইথন প্যাকেজ ইনস্টল করুন; মডেল ওজন অন্তর্ভুক্ত। একটি ঐচ্ছিক OpenAI API কী দৃশ্য বর্ণনা সক্ষম করে; তারপর কোলাজ এবং দৃশ্যের অডিও OpenAI-তে পাঠানো হয়।';
$lang["video_scene_python"] = 'পাইথন এক্সিকিউটেবল (সম্পূর্ণ পথ)';
$lang["video_scene_threshold"] = 'দৃশ্য পরিবর্তনের থ্রেশহোল্ড (0 থেকে 1 এর মধ্যে)';
$lang["video_scene_api_key"] = 'OpenAI API কী (ঐচ্ছিক)';
$lang["video_scene_model"] = 'OpenAI রিয়েলটাইম মডেল যা ছবি এবং অডিও ইনপুট সমর্থন করে';
$lang["video_scene_audio"] = 'বর্ণনায় দৃশ্যের অডিও অন্তর্ভুক্ত করুন';
$lang["video_scene_audio_overlap"] = 'প্রতিটি দৃশ্যের আগে এবং পরে অডিও প্রসঙ্গ (সেকেন্ড, 0 থেকে 30)';
$lang["video_scene_prompt"] = 'দৃশ্য বর্ণনা প্রম্পট';
$lang["video_scene_search_field"] = 'অনুসন্ধানযোগ্য দৃশ্য বর্ণনা ক্ষেত্র (ঐচ্ছিক)';
$lang["video_scene_prompt_help"] = 'প্রতিটি দৃশ্যের ফ্রেম এবং অডিও থেকে বর্ণনা করার নির্দেশাবলী। সর্বোচ্চ ৮,০০০ বাইট।';
$lang["video_scene_timeout"] = 'প্রতি ভিডিওর সর্বোচ্চ প্রক্রিয়াকরণ সময় (সেকেন্ড)';
$lang["video_scene_invalid_config"] = 'পাইথন পথ, থ্রেশহোল্ড, মডেল, কী এবং প্রক্রিয়াকরণ টাইমআউট পরীক্ষা করুন।';
$lang["video_scene_time"] = 'টাইমস্ট্যাম্প';
$lang["video_scene_thumbnail"] = 'থাম্বনেইল';
$lang["video_scene_description"] = 'বর্ণনা';
$lang["video_scene_edit_description"] = '%time এ দৃশ্যের বর্ণনা সম্পাদনা করুন';
$lang["video_scene_description_missing"] = 'এই দৃশ্যটি আর বিদ্যমান নেই। রিসোর্স ভিউ পুনরায় লোড করুন।';
$lang["video_scene_description_save_failed"] = 'বর্ণনা সংরক্ষণ করা যায়নি। আবার চেষ্টা করুন অথবা রিসোর্স ভিউ পুনরায় লোড করুন।';
$lang["video_scene_description_saved"] = 'দৃশ্যের বর্ণনা সংরক্ষণ করা হয়েছে।';
$lang["video_scene_no_description"] = 'কোনো বর্ণনা উপলব্ধ নেই';
$lang["video_scene_play"] = '%time এ দৃশ্য চালান';
$lang["video_scene_play_unavailable"] = 'এই দৃশ্যটি উপলব্ধ ভিডিও প্রিভিউর বাইরে।';
$lang["video_scene_job_success"] = 'ভিডিও দৃশ্য প্রক্রিয়াকরণ সম্পন্ন হয়েছে';
$lang["video_scene_job_failure"] = 'ভিডিও দৃশ্য প্রক্রিয়াকরণ ব্যর্থ হয়েছে। বিস্তারিত জানতে কাজের লগ দেখুন।';
$lang['plugin-video_scenes-title'] = 'ভিডিও দৃশ্যসমূহ';
$lang['plugin-video_scenes-desc'] = 'স্থানীয়ভাবে transnetv2-pytorch ব্যবহার করে ভিডিও দৃশ্য সনাক্ত করুন, ঐচ্ছিক OpenAI অডিওভিজ্যুয়াল বর্ণনার সাথে।';

$lang['video_scene_partial'] = 'আংশিক সম্পন্ন (%done এর মধ্যে %total বর্ণনা সংরক্ষিত)';
$lang['video_scene_test'] = 'OpenAI সংযোগ পরীক্ষা করুন';
$lang['video_scene_connected'] = 'OpenAI কী, মডেল এবং রিয়েলটাইম সেশন সেটিংস গ্রহণ করেছে।';
$lang['video_scene_test_failed'] = 'OpenAI সংযোগ ব্যর্থ হয়েছে। কী, মডেল এবং পাইথন নির্ভরতা পরীক্ষা করুন।';
$lang['video_scene_field_failed'] = 'অনুসন্ধান ক্ষেত্রের অনুমতি এবং রিসোর্স লক পরীক্ষা করুন।';
$lang['video_scene_require_field'] = 'সম্পূর্ণ মান সূচক ছাড়া কীওয়ার্ড-সূচক টেক্সট ক্ষেত্র নির্বাচন করুন।';
$lang['video_scene_require_key'] = 'সংযোগ পরীক্ষা করতে একটি OpenAI API কী প্রবেশ করান।';

$lang['video_scene_invalid_description'] = '৬৫,৫৩৫ বাইট পর্যন্ত একটি বৈধ বর্ণনা লিখুন।';
$lang['video_scene_backfill'] = 'একটি অফলাইন কাজ যাচাই করা দৃশ্য বর্ণনা দিয়ে এই ক্ষেত্রটি ওভাররাইট করবে। প্রিভিউ সীমাবদ্ধতা বা ডাউনলোড সীমা সহ গ্রুপগুলির জন্য ক্ষেত্র অ্যাক্সেস অস্বীকার করুন।';
