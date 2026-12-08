<?php


$lang["openai_gpt_api_key"] = 'OpenAI API kunci. Dapatkan kunci API anda dari <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>';
$lang["openai_gpt_temperature"] = 'Suhu pengambilan antara 0 dan 1 (nilai yang lebih tinggi bermakna model akan mengambil lebih banyak risiko)';
$lang["openai_gpt_max_tokens"] = 'Jumlah maksimum token';
$lang["openai_gpt_advanced"] = 'AMARAN - Bahagian ini hanya untuk tujuan ujian dan tidak boleh diubah pada sistem yang sedang berjalan. Mengubah mana-mana pilihan plugin di sini akan mempengaruhi tingkah laku semua medan metadata yang telah dikonfigurasikan. Ubah dengan berhati-hati!';
$lang["openai_gpt_system_message"] = 'Teks mesej sistem awal. Pemegang tempat %%IN_TYPE%% dan %%OUT_TYPE%% akan digantikan dengan \'teks\' atau \'json\' bergantung pada jenis medan sumber/sasaran';
$lang["openai_gpt_model_override"] = 'Model telah dikunci dalam konfigurasi global kepada: [model]';
$lang["openai_gpt_processing_multiple_resources"] = 'Banyak sumber';
$lang["openai_gpt_processing_resource"] = 'Sumber [resource]';
$lang["openai_gpt_processing_field"] = 'Penjanaan metadata AI untuk medan \'[field]\'';
$lang["openai_gpt_language"] = 'Bahasa keluaran';
$lang["openai_gpt_language_user"] = 'Bahasa pengguna semasa';
$lang["openai_gpt_overwrite_data"] = 'Tulis semula data sedia ada dalam medan yang telah dikonfigurasikan?';
$lang["openai_gpt_title"] = 'Pemprosesan metadata OpenAI/Ollama';
$lang["openai_gpt_intro"] = 'Menambah metadata yang dihasilkan dengan menghantar data sedia ada atau imej pratonton sumber kepada API OpenAI (atau yang serasi, seperti Ollama) dengan prompt yang boleh disesuaikan. Rujuk kepada <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>dokumentasi OpenAI</a> untuk maklumat lebih terperinci.';
$lang["property-openai_gpt_prompt"] = 'Pemprosesan AI Prompt';
$lang["property-openai_gpt_input_field"] = 'Pemprosesan Input AI';
$lang["openai_gpt_model"] = 'Model OpenAI untuk digunakan (contoh \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Source';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = 'Proses bidang AI yang sedia ada';
$lang["openai_gpt_process_existing_configure"] = 'Konfigurasikan tugas untuk memproses medan AI yang sedia ada';
$lang["openai_gpt_process_existing_field_ref"] = 'Medan AI';
$lang["openai_gpt_process_existing_overwrite"] = 'Tulis semula';
$lang["openai_gpt_process_existing_field_ref_help"] = 'Ini adalah medan sasaran yang perlu dikemas kini.';
$lang["openai_gpt_process_existing_collection_refs_help"] = 'Mengatur pilihan ini bermakna hanya sumber dalam koleksi yang disenaraikan akan diproses. Jika tiada koleksi yang ditentukan, maka SEMUA sumber yang sesuai akan diproses. Koleksi boleh ditentukan menggunakan senarai yang dipisahkan dengan koma serta julat contohnya 100,105,110-115';
$lang["openai_gpt_process_existing_overwrite_help"] = 'Mengaktifkan pilihan ini akan bermakna sebarang data sedia ada dalam medan sasaran akan ditimpa. Sila ambil perhatian bahawa jika timpa diaktifkan dan medan input tidak mengandungi sebarang data, maka medan sasaran akan dikosongkan.';
$lang["openai_gpt_limit_warning"] = 'AMARAN - Had token telah melebihi, jadi panggilan API OpenAI seterusnya tidak akan berfungsi. Medan GPT tidak akan diproses.';
$lang["openai_gpt_limit_warning_short"] = 'AMARAN - Had token telah melebihi, jadi medan GPT tidak akan diproses.';
$lang["openai_gpt_usage_days"] = 'Penggunaan token dalam %%DAYS%% hari yang lalu';
$lang["openai_gpt_token_limit"] = 'Had token';
$lang["openai_gpt_no_token_limit"] = 'Tiada had token yang dikonfigurasikan';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% setiap %%DAYS%% hari';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% token';
$lang["openai_gpt_provider"] = 'Penyedia AI';
$lang["openai_gpt_provider_override"] = 'Penyedia telah dikunci dalam konfigurasi global kepada: [provider]';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Ollama model untuk digunakan (contoh: \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Sila terjemahkan: Titik akhir Ollama untuk digunakan (contohnya http://[IP]:11434/v1/chat/completions';

$lang['plugin-openai_gpt-title'] = 'Pemprosesan metadata OpenAI/Ollama';
$lang['plugin-openai_gpt-desc'] = 'Pemprosesan automatik metadata dan imej menggunakan AI.';

$lang['openai_gpt_image_search'] = 'Gunakan carian imej OpenAI lanjutan';
$lang['openai_gpt_image_search_help'] = 'Apabila input pemprosesan AI adalah imej pratonton, OpenAI mencari imej yang sepadan di web. Padanan ini menyediakan konteks yang membantu mengenal pasti tempat, mercu tanda dan produk tertentu dengan lebih tepat. Tugas luar talian mengisi medan ini selepas muat naik, jadi metadata tidak akan muncul serta-merta. Pemprosesan memerlukan barisan tugas luar talian dan pekerja yang dijadualkan.';

$lang['openai_gpt_model_fallback_blank'] = 'Untuk OpenAI, [model] akan digunakan kerana model yang dikonfigurasikan kosong.';
$lang['openai_gpt_model_fallback_invalid'] = 'Model OpenAI yang dikonfigurasikan mesti berupa teks. Untuk OpenAI, [model] akan digunakan sehingga ia diperbetulkan.';
$lang['openai_gpt_model_fallback_deprecated'] = 'Untuk OpenAI, [model] akan digunakan kerana model yang dikonfigurasikan sudah lapuk.';
$lang['openai_gpt_model_invalid_override'] = 'Tindakan ganti model OpenAI tidak sah atau kosong dan telah diabaikan. Untuk OpenAI, [model] akan digunakan.';
