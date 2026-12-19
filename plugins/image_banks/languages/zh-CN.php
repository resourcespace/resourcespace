<?php


$lang["image_banks_configuration"]='图像库';
$lang["image_banks_search_image_banks_label"]='搜索外部图像库';
$lang["image_banks_pixabay_api_key"]='API密钥';
$lang["image_banks_image_bank"]='图像库';
$lang["image_banks_create_new_resource"]='创建新资源';
$lang["image_banks_provider_unmet_dependencies"]='提供者 \'%PROVIDER\' 存在未满足的依赖关系！';
$lang["image_banks_provider_id_required"]='需要提供提供者ID以完成搜索。';
$lang["image_banks_provider_not_found"]='无法使用ID识别提供者。';
$lang["image_banks_bad_request_title"]='错误请求';
$lang["image_banks_bad_request_detail"]='请求无法被 \'%FILE\' 处理。';
$lang["image_banks_unable_to_create_resource"]='无法创建新资源！';
$lang["image_banks_unable_to_upload_file"]='无法从外部图像库上传文件到资源＃%RESOURCE。';
$lang["image_banks_try_again_later"]='请稍后再试！';
$lang["image_banks_warning"]='警告：';
$lang["image_banks_warning_rate_limit_almost_reached"]='提供者 \'%PROVIDER\' 仅允许进行 %RATE-LIMIT-REMAINING 次搜索。此限制将在 %TIME 后重置。';
$lang["image_banks_try_something_else"]='请尝试其他内容。';
$lang["image_banks_error_detail_curl"]='php-curl包未安装。';
$lang["image_banks_local_download_attempt"]='用户尝试使用ImageBank插件下载“%FILE”，但指向的系统不在允许的提供者列表中。';
$lang["image_banks_bad_file_create_attempt"]='用户尝试使用ImageBank插件创建一个资源，指向一个不在允许提供者列表中的系统，文件名为\'%FILE\'。';
$lang["image_banks_shutterstock_token"]='Shutterstock令牌（<a href=\'https://www.shutterstock.com/account/developers/apps\' target=\'_blank\'>生成</a>）';
$lang["image_banks_shutterstock_result_limit"]='结果限制（免费帐户最多1000个）';
$lang["image_banks_shutterstock_id"]='Shutterstock 图片 ID';
$lang["image_banks_createdfromimagebanks"]='从图像库插件创建';
$lang["image_banks_image_bank_source"]='图片库来源';
$lang["image_banks_label_resourcespace_instances_cfg"]='实例访问（格式：i18n 名称|基本URL|用户名|密钥|配置）';
$lang["image_banks_resourcespace_file_information_description"]='ResourceSpace %SIZE_CODE 大小';
$lang["image_banks_label_select_providers"]='选择活跃的提供者';
$lang["image_banks_view_on_provider_system"]='在 %PROVIDER 系统上查看';
$lang["image_banks_system_unmet_dependencies"]='ImageBanks 插件有未满足的系统依赖！';
$lang["image_banks_error_generic_parse"]='无法解析提供者的配置（用于多实例）';
$lang["image_banks_error_resourcespace_invalid_instance_cfg"]='\'%PROVIDER\'（提供者）实例的配置格式无效';
$lang["image_banks_error_bad_url_scheme"]='发现无效的 URL 方案用于 \'%PROVIDER\'（提供者）实例';
$lang["image_banks_error_unexpected_response"]='对不起，收到来自提供者的意外响应。请联系您的系统管理员以进一步调查（请参阅调试日志）。';
$lang["plugin-image_banks-title"]='图片库';
$lang["plugin-image_banks-desc"]='允许用户选择外部图片库进行搜索。用户可以根据返回的结果下载或创建新资源。';
$lang["page-title_image_banks_download"] = '下载资源';
$lang["page-title_image_banks_search"] = '搜索';
$lang["page-title_image_banks_setup"] = '设置图像库插件';
$lang["page-title_image_banks_shutterstock_license"] = '查看Shutterstock图像';
$lang["page-title_image_banks_view"] = '查看资源';

$lang['image_banks_openverse_setup'] = '在上方选择 Openverse 以搜索开放许可的图片。支持导入 Wikimedia Commons 的照片。其他结果将在 Openverse 打开。';
$lang['image_banks_license_record_failed'] = '资源已创建，但其许可无法记录。';

$lang['image_banks_attribution'] = '照片由 %AUTHOR 于 %SOURCE 提供';
$lang['image_banks_unsplash_key_required'] = 'Unsplash 需要有效的服务器端访问密钥。';
$lang['image_banks_unsplash_unavailable'] = 'Unsplash 搜索当前不可用。';
$lang['image_banks_unsplash_key'] = 'Unsplash 应用访问密钥';
$lang['image_banks_unsplash_setup'] = '输入访问密钥，然后选择上方的 Unsplash。留空以保留已保存的密钥。在 Unsplash 上打开结果以下载。';
$lang['image_banks_openverse_unavailable'] = 'Openverse 搜索当前不可用。';
$lang['image_banks_openverse_source'] = 'Openverse 来源';
$lang['image_banks_openverse_all_sources'] = '所有来源';
$lang['image_banks_openverse_commons'] = 'Wikimedia Commons（支持导入）';
$lang['image_banks_import_resource'] = '导入';

$lang['image_banks_openverse_licence'] = 'Openverse 许可';
$lang['image_banks_openverse_commercial'] = '允许商业使用';
$lang['image_banks_openverse_all_licences'] = '所有许可';
$lang['image_banks_importing_resource'] = '正在导入资源';
$lang['image_banks_import_all'] = '导入此页全部';
$lang['image_banks_importing_page'] = '正在导入图片 %CURRENT% / %TOTAL%';
$lang['image_banks_import_summary'] = '已导入：%IMPORTED%。失败：%FAILED%。';

$lang['image_banks_shutterstock_token_required'] = 'Shutterstock 需要有效的访问令牌。';
