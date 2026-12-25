<?php

$lang["faces-detected-faces"] = '検出された顔';
$lang["faces-detected-face"] = '検出された顔';
$lang["faces-confidence"] = '顔検出の信頼度';
$lang["faces-find-matching"] = '一致する顔を見つける';
$lang["faces-configuration"] = 'AIフェイス設定';
$lang["faces-service-endpoint"] = 'Python FastAPI サービス URL';
$lang["faces-match-threshold"] = '顔検索で一致と判定する類似度の下限です。推奨値は 30% です。検索結果に別人の顔が多く含まれる場合は、値を上げてください。';
$lang["faces-tag-threshold"] = '顔に自動でタグを付けるために必要な類似度の下限です。推奨値は 50% です。誤ったタグが多い場合は、値を上げてください。';
$lang["faces-tag-field"] = 'タグ付けされた個人の名前を含むフィールドです。これは動的ドロップダウンフィールドである必要があります。';
$lang["faces-name"] = '名前';
$lang["faces-detect-on-upload"] = 'アップロード時に顔をスキャンしますか？';
$lang["faces-tag-on-upload"] = 'アップロード時に認識された顔にタグを付けますか？';
$lang["faces-detecting"] = 'リソース内の顔をスキャンしています:';
$lang["faces-tagging"] = 'リソース内の検出された顔にタグ付け:';
$lang["faces-confidence-threshold"] = '顔の信頼度閾値: モデルは人間の顔を見つけたとどれだけ自信を持つべきですか？ 推奨70%（この値未満は隠れた顔や非顔に一致します）';
$lang["faces-oneface"] = '各面については1つのオプションのみを選択してください。';
$lang["faces-show-view"] = '表示ページでAI Faces機能を表示する。';
$lang["faces_count_faces"] = '検出された顔の合計';
$lang["faces_count_missing"] = '処理する画像';
$lang["faces-tag-field-not-set"] = 'タグ付けフィールドが設定されていません。';

$lang["page-title_faces_setup"] = 'フェイスプラグインの設定';
$lang["faces_insight_faces"] = 'InsightFaces';
$lang["faces_detect_faces"] = '顔を検出';
$lang["faces_tag_faces"] = '顔にタグ付け';
$lang["faces_detect_faces_configure"] = '顔検出ジョブを設定';
$lang["faces_tag_faces_configure"] = '顔タグ付けジョブを設定';
$lang["faces_detect_faces_intro"] = 'ここで顔検出を開始するジョブを作成します - このジョブはパラメータを必要としないため、他の同種のジョブがない限り開始できます。';
$lang["faces_tag_faces_collection_refs_help"] = 'このオプションを設定すると、リストされたコレクション内のリソースのみが更新されます。コレクションが指定されていない場合、すべての適切なリソースに対して顔タグ付けが更新されます。コレクションはカンマ区切りのリストや範囲（例：100,105,110-115）で指定できます。';

$lang['plugin-faces-title'] = 'AIフェイス - InsightFace';
$lang['plugin-faces-desc'] = '最先端の自動顔検出とタグ付け。顔で検索。';
