<?php

$lang["csv_user_import_batch_user_import"] = 'Impor pengguna secara massal';
$lang["csv_user_import_import"] = 'Impor';
$lang["csv_user_import"] = 'Impor pengguna CSV';
$lang["csv_user_import_intro"] = 'Gunakan fitur ini untuk mengimpor sekelompok pengguna ke ResourceSpace. Harap perhatikan dengan seksama format file CSV Anda dan ikuti standar di bawah ini:';
$lang["csv_user_import_upload_file"] = 'Pilih berkas';
$lang["csv_user_import_processing_file"] = 'SEDANG MEMPROSES BERKAS...';
$lang["csv_user_import_error_found"] = 'Kesalahan ditemukan - membatalkan';
$lang["csv_user_import_move_upload_file_failure"] = 'Terjadi kesalahan saat memindahkan file yang diunggah. Silakan coba lagi atau hubungi administrator.';
$lang["csv_user_import_condition1"] = 'Pastikan file CSV di-encode menggunakan UTF-8';
$lang["csv_user_import_condition2"] = 'File CSV harus memiliki baris header';
$lang["csv_user_import_condition3"] = 'Kolom yang akan memiliki nilai yang mengandung koma (,), pastikan Anda memformatnya sebagai tipe teks sehingga Anda tidak perlu menambahkan tanda kutip (""). Saat menyimpan sebagai file .csv, pastikan untuk memeriksa opsi mengutip sel tipe teks';
$lang["csv_user_import_condition4"] = 'Kolom wajib: username, email. Kolom opsional: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'Jika kolom lang tidak ada atau kosong, bahasa yang ditetapkan dalam $defaultlanguage akan digunakan.';
$lang["plugin-csv_user_import-title"] = 'Impor Pengguna CSV';
$lang["plugin-csv_user_import-desc"] = 'Menyediakan kemampuan untuk mengimpor sekelompok pengguna berdasarkan file CSV yang telah diformat sebelumnya';

$lang["page-title_csv_user_import_csv_user_import"] = 'Impor Pengguna CSV';

$lang['csv_user_import_repeated_identity'] = 'Baris [line] mengulangi [column] dari baris [first].';

$lang['csv_user_import_unsupported_column'] = 'Kolom CSV "[column]" tidak didukung.';

$lang['csv_user_import_guide'] = 'Periksa format CSV dan grup target sebelum mengunggah. Impor dapat membuat beberapa akun.';
