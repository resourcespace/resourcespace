<?php

$lang["faces-detected-faces"] = '检测到的面孔';
$lang["faces-detected-face"] = '检测到的面孔';
$lang["faces-confidence"] = '人脸检测置信度';
$lang["faces-find-matching"] = '查找匹配的面孔';
$lang["faces-configuration"] = 'AI 面孔配置';
$lang["faces-service-endpoint"] = 'Python FastAPI 服务 URL';
$lang["faces-match-threshold"] = '搜索人脸时判定为匹配所需的最低相似度。建议设为 30%。如果搜索结果中误匹配较多，请提高此值。';
$lang["faces-tag-threshold"] = '自动标记人脸所需的最低相似度。建议设为 50%。如果错误标记较多，请提高此值。';
$lang["faces-tag-field"] = '包含被标记个体名称的字段。此字段应为动态下拉字段。';
$lang["faces-name"] = '名称';
$lang["faces-detect-on-upload"] = '上传时扫描面孔吗？';
$lang["faces-tag-on-upload"] = '上传时标记识别的人脸？';
$lang["faces-detecting"] = '正在扫描资源中的面孔：';
$lang["faces-tagging"] = '在资源中标记检测到的面孔：';
$lang["faces-confidence-threshold"] = '人脸信心阈值：模型应该对找到人脸的信心有多高？建议70%（低于此值将匹配模糊的人脸和非人脸）';
$lang["faces-oneface"] = '请为每个面只选择一个选项。';
$lang["faces-show-view"] = '在查看页面上显示AI人脸功能。';
$lang["faces_count_faces"] = '检测到的总面数';
$lang["faces_count_missing"] = '待处理的图像';
$lang["faces-tag-field-not-set"] = '标记字段未配置。';

$lang["page-title_faces_setup"] = '设置面孔插件';
$lang["faces_insight_faces"] = 'InsightFaces';
$lang["faces_detect_faces"] = '检测人脸';
$lang["faces_tag_faces"] = '标记人脸';
$lang["faces_detect_faces_configure"] = '配置检测人脸的任务';
$lang["faces_tag_faces_configure"] = '配置标记人脸的任务';
$lang["faces_detect_faces_intro"] = '在此创建一个开始检测人脸的任务 - 该任务不需要任何参数，只要没有其他同类型的未完成任务即可启动。';
$lang["faces_tag_faces_collection_refs_help"] = '设置此选项将意味着只有列出的集合中的资源会被更新。如果未指定集合，则所有适用资源的面部标记将被更新。集合可以使用逗号分隔的列表或范围，例如 100,105,110-115';

$lang['plugin-faces-title'] = 'AI Faces - InsightFace';
$lang['plugin-faces-desc'] = '先进的自动人脸检测与标记。通过人脸搜索。';
