<?php

$lang["clip-natural-language-search"] = '自然语言搜索';
$lang["clip-configuration"] = 'CLIP 配置';
$lang["clip-ai-smart-search"] = 'AI智能搜索';
$lang["clip-visually-similar-images"] = '视觉相似图像';
$lang["clip_search_cutoff"] = '自然语言搜索向量距离截止 (建议25%；增加以聚焦搜索，减少以扩展搜索)';
$lang["clip_similar_cutoff"] = '相似图像矢量距离截止 (建议50%；增加以聚焦搜索，减少以扩展搜索)';
$lang["clip_results_limit_search"] = '显示的搜索结果数量';
$lang["clip_results_limit_similar"] = '显示相似资源的数量';
$lang["clip_service_url"] = 'CLIP服务URL';

$lang["clip-natural-language-search-help"] = '输入图像的自然语言描述，例如“红色跑车”。';
$lang["clip-duplicate-images"] = '重复图像';
$lang["clip-duplicate-images-all"] = '查看所有有重复的图像';
$lang["clip-search-upload-image"] = '通过提供图像进行搜索';
$lang["clip_duplicate_cutoff"] = '重复图像矢量距离截止（建议90%；增加以聚焦搜索，减少以扩展搜索）';
$lang["clip_text_search_fields"] = '用于文本向量的元数据字段组合。仅选择那些有助于构建简短有意义描述的字段。过多的字段会稀释含义。建议：仅标题。请勿包含包含代码的字段。';
$lang["clip-vector-on-upload"] = '在文件上传时生成 CLIP 向量';
$lang["clip-generating"] = 'CLIP 正在为资源生成 CLIP 向量：';
$lang["clip-tagging"] = 'CLIP 正在自动标记资源：';
$lang["clip-automatic-tagging"] = '自动标记';
$lang["clip-title-field"] = '基于外部向量数据库中最接近匹配项自动生成标题的字段';
$lang["clip-title-url"] = '外部矢量数据库用于标题';
$lang["clip-keyword-field"] = '外部向量数据库中最接近匹配关键词的字段';
$lang["clip-keyword-url"] = '外部矢量数据库用于关键词';
$lang["clip-keyword-count"] = '设置的关键词数量（按余弦相似度的 x 个最近关键词）';
$lang["clip_show_on_searchbar"] = '在搜索栏上显示CLIP功能';
$lang["clip_show_on_view"] = '在资源查看页面上显示CLIP功能';
$lang["clip_resource_types"] = '创建向量（启用搜索）这些资源类型';
$lang["clip_count_vectors"] = '矢量计数';
$lang["clip_missing_vectors"] = '缺少矢量';
$lang["clip-vector-generation"] = '矢量生成';
$lang["clip_vector-statistics"] = '矢量统计';
$lang["clip-vector-cleanup"] = '删除孤立的矢量';
$lang["clip-vector-cleanup-description"] = '删除属于不再存在或不是上述所选资源类型的资源的矢量';

$lang["page-title_clip_search"] = 'AI智能搜索';
$lang["page-title_clip_setup"] = '设置 CLIP 插件';
$lang["page-title_clip_webcam"] = '网络摄像头标签生成器';
$lang["clip_enable_full_duplicate_search"] = 'BETA：在 AI 智能搜索中启用“重复图像”搜索选项';
$lang["clip-ai_smart_search"] = 'CLIP AI 智能搜索';
$lang["clip-generate_vectors"] = '生成 CLIP 向量';
$lang["clip-configure_job"] = '配置生成 CLIP 向量的任务';
$lang["clip-job_limit"] = '批处理大小限制';
$lang["clip-job_limit_help"] = '设置此选项将限制一次处理的资源数量。';
$lang["clip-job_limit_error"] = '值必须在 1 到 100000 之间，或留空表示无限制';

$lang['plugin-clip-title'] = 'CLIP AI 智能搜索与标记';
$lang['plugin-clip-desc'] = 'AI 自然语言搜索、视觉搜索、相似匹配、重复匹配、标记、标题生成';

$lang['clip-similar-guide'] = '将结果与您的源图像进行比较，以找到视觉匹配。';
$lang['clip-duplicate-guide'] = '在决定是否有重复项之前，请比较图像及其详细信息。';
