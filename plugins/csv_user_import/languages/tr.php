<?php

$lang["csv_user_import_batch_user_import"] = 'Toplu kullanıcı içe aktarma';
$lang["csv_user_import_import"] = 'İçe Aktar';
$lang["csv_user_import"] = 'CSV kullanıcı içe aktarma';
$lang["csv_user_import_intro"] = 'Bu özelliği kullanarak bir grup kullanıcıyı ResourceSpace\'e aktarabilirsiniz. CSV dosyanızın formatına dikkat edin ve aşağıdaki standartlara uyun:';
$lang["csv_user_import_upload_file"] = 'Dosya seç';
$lang["csv_user_import_processing_file"] = 'DOSYA İŞLENİYOR...';
$lang["csv_user_import_error_found"] = 'Hata(lar) bulundu - işlem iptal ediliyor';
$lang["csv_user_import_move_upload_file_failure"] = 'Yüklenen dosya taşınırken bir hata oluştu. Lütfen tekrar deneyin veya yöneticilerle iletişime geçin.';
$lang["csv_user_import_condition1"] = 'CSV dosyasının UTF-8 kodlamasıyla olduğundan emin olun';
$lang["csv_user_import_condition2"] = 'CSV dosyasında bir başlık satırı olmalıdır';
$lang["csv_user_import_condition3"] = 'Virgül ( , ) içeren değerler içerecek sütun(lar) için, bunu metin türünde biçimlendirdiğinizden emin olun, böylece tırnak işareti ("") eklemenize gerek kalmaz. .csv dosyası olarak kaydederken, metin türü hücreleri tırnak içine alma seçeneğini işaretlediğinizden emin olun.';
$lang["csv_user_import_condition4"] = 'Zorunlu sütunlar: username, email. İsteğe bağlı sütunlar: password, fullname, account_expires, comments, ip_restrict, lang.';
$lang["csv_user_import_condition5"] = 'lang sütunu yoksa veya boşsa $defaultlanguage ayarında belirtilen dil kullanılır.';
$lang["plugin-csv_user_import-title"] = 'CSV Kullanıcı İçe Aktarma';
$lang["plugin-csv_user_import-desc"] = '[İleri] Önceden biçimlendirilmiş bir CSV dosyasına dayalı olarak toplu kullanıcıları içe aktarma yeteneği sağlar';

$lang["page-title_csv_user_import_csv_user_import"] = 'CSV Kullanıcı İçe Aktarma';

$lang['csv_user_import_repeated_identity'] = 'Satır [line], satır [first] içindeki [column] değerini tekrar ediyor.';

$lang['csv_user_import_unsupported_column'] = 'Desteklenmeyen CSV sütunu "[column]".';

$lang['csv_user_import_guide'] = 'Yüklemeden önce CSV formatını ve hedef grubu kontrol edin. İçe aktarma birden fazla hesap oluşturabilir.';
