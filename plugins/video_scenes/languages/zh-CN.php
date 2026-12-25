<?php


$lang["video_scene_title"] = '视频场景';
$lang["video_scene_intro"] = '上传或预览重建后，使用 transnetv2-pytorch 本地检测场景。处理前请安装 Python 包；模型权重已包含。可选的 OpenAI API 密钥可启用场景描述；拼贴图和场景音频随后发送至 OpenAI。';
$lang["video_scene_python"] = 'Python 可执行文件（绝对路径）';
$lang["video_scene_threshold"] = '场景切换阈值（介于 0 和 1 之间）';
$lang["video_scene_api_key"] = 'OpenAI API 密钥（可选）';
$lang["video_scene_model"] = '支持图像和音频输入的 OpenAI 实时模型';
$lang["video_scene_audio"] = '在描述中包含场景音频';
$lang["video_scene_audio_overlap"] = '每个场景前后音频上下文（秒，0 到 30）';
$lang["video_scene_prompt"] = '场景描述提示';
$lang["video_scene_search_field"] = '可搜索的场景描述字段（可选）';
$lang["video_scene_prompt_help"] = '描述每个场景的帧和音频的说明。最大 8,000 字节。';
$lang["video_scene_timeout"] = '每个视频的最大处理时间（秒）';
$lang["video_scene_invalid_config"] = '请检查 Python 路径、阈值、模型、密钥和处理超时。';
$lang["video_scene_time"] = '时间戳';
$lang["video_scene_thumbnail"] = '缩略图';
$lang["video_scene_description"] = '描述';
$lang["video_scene_edit_description"] = '编辑 %time 的场景描述';
$lang["video_scene_description_missing"] = '此场景已不存在。请重新加载资源视图。';
$lang["video_scene_description_save_failed"] = '描述保存失败。请重试或重新加载资源视图。';
$lang["video_scene_description_saved"] = '场景描述已保存。';
$lang["video_scene_no_description"] = '无可用描述';
$lang["video_scene_play"] = '播放 %time 的场景';
$lang["video_scene_play_unavailable"] = '此场景超出可用视频预览范围。';
$lang["video_scene_job_success"] = '视频场景处理完成';
$lang["video_scene_job_failure"] = '视频场景处理失败。详情请查看作业日志。';
$lang['plugin-video_scenes-title'] = '视频场景';
$lang['plugin-video_scenes-desc'] = '使用 transnetv2-pytorch 本地检测视频场景，支持可选的 OpenAI 视听描述。';

$lang['video_scene_partial'] = '部分完成（已保存 %done/%total 个描述）';
$lang['video_scene_test'] = '测试 OpenAI 连接';
$lang['video_scene_connected'] = 'OpenAI 已接受密钥、模型和实时会话设置。';
$lang['video_scene_test_failed'] = 'OpenAI 连接失败。请检查密钥、模型和 Python 依赖项。';
$lang['video_scene_field_failed'] = '请检查搜索字段权限和资源锁定。';
$lang['video_scene_require_field'] = '选择一个无整体值索引的关键词索引文本字段。';
$lang['video_scene_require_key'] = '输入 OpenAI API 密钥以测试连接。';

$lang['video_scene_invalid_description'] = '请输入最多65,535字节的有效描述。';
$lang['video_scene_backfill'] = '离线任务将使用已验证的场景描述覆盖此字段。拒绝对具有预览限制或下载限制的组的字段访问权限。';
