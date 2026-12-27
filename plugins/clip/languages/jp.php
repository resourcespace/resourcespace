<?php

$lang["clip-natural-language-search"] = '自然言語検索';
$lang["clip-configuration"] = 'CLIP設定';
$lang["clip-ai-smart-search"] = 'AIスマート検索';
$lang["clip-visually-similar-images"] = '視覚的に類似した画像';
$lang["clip_search_cutoff"] = '自然言語検索ベクトル距離カットオフ (推奨25%; 検索を絞り込むには増加させ、検索を拡大するには減少させる)';
$lang["clip_similar_cutoff"] = '類似画像のベクトル距離カットオフ (推奨50%; 検索を絞り込むには増加、検索を拡大するには減少)';
$lang["clip_results_limit_search"] = '表示する検索結果の数';
$lang["clip_results_limit_similar"] = '表示する類似リソースの数';
$lang["clip_service_url"] = 'CLIPサービスURL';

$lang["clip-natural-language-search-help"] = '画像の自然言語による説明を入力してください。例：\'赤いスポーツカー\'。';
$lang["clip-duplicate-images"] = '重複画像';
$lang["clip-duplicate-images-all"] = '重複する画像をすべて表示';
$lang["clip-search-upload-image"] = '画像を提供して検索してください';
$lang["clip_duplicate_cutoff"] = '重複画像のベクトル距離カットオフ（推奨90%；検索を絞り込むには増加、検索を拡大するには減少）';
$lang["clip_text_search_fields"] = 'テキストベクターを組み合わせるためのメタデータフィールド。短く意味のある説明を構成するのに役立つフィールドのみを選択してください。過剰なフィールドは意味を希薄にします。提案：タイトルのみ。コードを含むフィールドは含めないでください。';
$lang["clip-vector-on-upload"] = 'ファイルアップロード時にCLIPベクトルを生成する';
$lang["clip-generating"] = 'CLIPはリソースのためにCLIPベクトルを生成しています:';
$lang["clip-tagging"] = 'CLIPはリソースに自動的にタグを付けています:';
$lang["clip-automatic-tagging"] = '自動タグ付け';
$lang["clip-title-field"] = '外部ベクターデータベースの最も近い一致に基づいて自動生成されたタイトルのためのフィールド';
$lang["clip-title-url"] = 'タイトル用の外部ベクターデータベース';
$lang["clip-keyword-field"] = '外部ベクターデータベースで最も一致するキーワードのフィールド';
$lang["clip-keyword-url"] = 'キーワードのための外部ベクターデータベース';
$lang["clip-keyword-count"] = 'キーワードを設定する数（コサイン類似度によるx個の近いキーワード）';
$lang["clip_show_on_searchbar"] = '検索バーにCLIP機能を表示';
$lang["clip_show_on_view"] = 'リソースビューページにCLIP機能を表示する';
$lang["clip_resource_types"] = 'これらのリソースタイプのベクターを作成する（検索を有効にする）';
$lang["clip_count_vectors"] = 'ベクター数';
$lang["clip_missing_vectors"] = 'ベクターが見つかりません';
$lang["clip-vector-generation"] = 'ベクター生成';
$lang["clip_vector-statistics"] = 'ベクター統計';
$lang["clip-vector-cleanup"] = '孤立したベクターを削除';
$lang["clip-vector-cleanup-description"] = '存在しないリソースに属するベクターまたは上記で選択されたリソースタイプのいずれでもないベクターを削除してください';

$lang["page-title_clip_search"] = 'AIスマート検索';
$lang["page-title_clip_setup"] = 'CLIPプラグインの設定';
$lang["page-title_clip_webcam"] = 'ウェブカメラタグジェネレーター';
$lang["clip_enable_full_duplicate_search"] = 'BETA: AIスマート検索で「重複画像」検索オプションを有効にする';
$lang["clip-ai_smart_search"] = 'CLIP AIスマート検索';
$lang["clip-generate_vectors"] = 'CLIPベクトルを生成';
$lang["clip-configure_job"] = 'CLIPベクトル生成ジョブを設定';
$lang["clip-job_limit"] = 'バッチサイズの制限';
$lang["clip-job_limit_help"] = 'このオプションを設定すると、1回の実行で処理されるリソースの数が制限されます。';
$lang["clip-job_limit_error"] = '値は1から100000の間、または制限なしの場合は空白にしてください';

$lang['plugin-clip-title'] = 'CLIP AIスマート検索とタグ付け';
$lang['plugin-clip-desc'] = 'AIによる自然言語検索、ビジュアル検索、類似性マッチング、重複マッチング、タグ付け、タイトル生成';

$lang['clip-similar-guide'] = '元の画像と結果を比較して、視覚的な一致を見つけてください。';
$lang['clip-duplicate-guide'] = '画像とその詳細を比較して、重複があるかどうかを判断してください。';
