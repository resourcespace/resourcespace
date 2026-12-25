<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/include/lang_translation_functions.php';

it('explains an isolated Dash label using its link and already translated neighbours', function (): void {
    $root = dirname(__DIR__, 2);
    $usage = lang_translation_usage_index($root, $hints);
    $english = lang_translation_load_pack($root . '/languages/en.php');
    $examples = lang_translation_examples($english, $hints, '');
    $request = lang_translation_request('test', ['de' => ['dash' => 'Dash']], [
        'component' => 'ResourceSpace core',
        'examples' => $examples,
        'usage' => $usage,
    ]);
    $data = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);
    $example = $data['examples']['dash'];
    expect($data['glossary']['Dash'])->toContain('dashboard')
        ->and($example['ui']['pages/dash_tile.php']['link_to'])->toBe('pages/home.php')
        ->and(strtolower(implode(' ', $example['related'])))->toContain('dash tile')
        ->and($examples['access0']['related'])->toHaveKeys(['access1', 'access2'])
        ->and($data['examples'])->not->toHaveKey('access0')
        ->and($data['strings'])->toBe(['dash' => 'Dash'])
        ->and($data['targets']['de']['keys'])->toBe(['dash'])
        ->and($data)->not->toHaveKey('review')
        ->and($request['messages'][1]['content'])->not->toContain('$baseurl_short');
});

it('rejects misleading reviewed output while keeping other translations', function (string $source, string $bad): void {
    $result = lang_translation_batch_results(
        ['fr' => ['label' => $source, 'save' => 'Save']],
        ['fr' => ['label' => $bad, 'save' => 'Enregistrer']]
    );
    expect($result['rejected']['fr'])->toHaveKey('label')
        ->and($result['accepted']['fr'])->toBe(['save' => 'Enregistrer']);
})->with([
    'punctuation' => ['Dash', '-'],
    'translation instructions' => ['Dash', 'Traduction : Tableau de bord'],
    'changed limit' => ['Maximum 10 files', 'Maximum 100 fichiers'],
    'changed file' => ['Edit include/config.php', 'Modifier include/config.ini'],
    'changed metadata format' => ['Import EXIF data', 'Importer les données IPTC'],
]);

it('accepts local formatting, punctuation labels and repeated acronyms', function (): void {
    $result = lang_translation_batch_results(
        ['fr' => ['limit' => 'CSV: 65,535 bytes', 'ratio' => 'Ratio 1.5', 'divider' => '-']],
        ['fr' => ['limit' => 'CSV : 65 535 octets par CSV', 'ratio' => 'Rapport 1,5', 'divider' => '–']]
    );
    expect($result['rejected'])->toBe([]);
});

it('checks related actions across batches and within each locale independently', function (): void {
    $result = lang_translation_batch_results(
        [
            'fi' => ['download' => 'Download'],
            'pl' => ['action-trim' => 'Trim', 'action-splice' => 'Splice'],
            'de' => ['download' => 'Download'],
        ],
        [
            'fi' => ['download' => 'Lataa'],
            'pl' => ['action-trim' => 'Przytnij', 'action-splice' => 'Przytnij'],
            'de' => ['download' => 'Herunterladen'],
        ],
        ['fi' => ['upload' => 'lataa'], 'de' => ['upload' => 'Hochladen']]
    );
    expect($result['rejected']['fi'])->toHaveKey('download')
        ->and($result['rejected']['pl'])->toHaveKeys(['action-trim', 'action-splice'])
        ->and($result['accepted'])->toBe(['de' => ['download' => 'Herunterladen']]);
});

it('reviews only requested drafts and checks corrections against the original English contract', function (): void {
    $batch = ['de' => ['dash' => 'Dash', 'tile' => '<b>Tile [name]</b>']];
    $draft = ['de' => ['dash' => '-', 'tile' => '[RS_HTML_1]Kachel [name][RS_HTML_2]']];
    $drafts = lang_translation_batch_results($batch, $draft, null)['accepted'];
    $drafts['de']['outside'] = 'Not part of the split batch';
    $request = lang_translation_request('gpt-6-luna', $batch, ['component' => 'core'], $drafts);
    $data = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);
    expect($data['review']['de']['drafts'])->toBe($draft['de'])
        ->and($data['review']['de']['issues']['dash'])->toContain('punctuation')
        ->and($request)->not->toHaveKey('reasoning_effort');

    $reviewed = lang_translation_batch_results($batch, [
        'de' => ['dash' => 'Übersicht', 'tile' => '[RS_HTML_1]Kachel[RS_HTML_2]'],
    ]);
    expect($reviewed['accepted'])->toBe(['de' => ['dash' => 'Übersicht']])
        ->and($reviewed['rejected']['de'])->toHaveKey('tile');
});
