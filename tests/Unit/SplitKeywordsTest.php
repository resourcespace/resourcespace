<?php

declare(strict_types=1);

beforeEach(function (): void {
    $this->originalKeywordConfig = array_intersect_key($GLOBALS, [
        'config_separators' => true,
        'keyword_allowed_symbols' => true,
        'advanced_search_properties' => true,
    ]);
});

afterEach(function (): void {
    unset($GLOBALS['config_separators'], $GLOBALS['keyword_allowed_symbols'], $GLOBALS['advanced_search_properties']);
    foreach ($this->originalKeywordConfig as $key => $value) {
        $GLOBALS[$key] = $value;
    }
});

it('applies the keyword allowlist in searches and indexing', function (
    array $separators,
    array $allowlist,
    string $input,
    array $searchKeywords,
    array $indexKeywords
): void {
    $GLOBALS['config_separators'] = $separators;
    $GLOBALS['keyword_allowed_symbols'] = $allowlist;

    expect(split_keywords($input, keepquotes: true))->toBe($searchKeywords)
        ->and(split_keywords($input, index: true))->toBe($indexKeywords);
})->with([
    'empty allowlist' => [['_'], [], '2020.3a-l', ['2020.3al'], ['2020.3al']],
    'allowlisted hyphen' => [['_'], ['-'], '2020.3a-l', ['2020.3a-l'], ['2020.3a-l']],
    'allowlisted ampersand' => [['_'], ['&'], 'a&b', ['a&b'], ['a&b']],
    'allowlisted forward slash' => [['_'], ['/'], 'album/disc', ['album/disc'], ['album/disc']],
    'separator takes precedence' => [['_', '-'], ['-'], '2020.3a-l', ['2020.3a', 'l'], ['2020.3a', 'l']],
    'keyword exclusion' => [['_', '-'], ['&'], 'photo -draft', ['photo', '-draft'], ['photo', 'draft']],
]);

it('keeps quoted search terms intact when a form query is submitted again', function (
    string $input,
    string $expected,
): void {
    $GLOBALS['advanced_search_properties'] = [];
    $GLOBALS['keyword_allowed_symbols'] = [];
    $GLOBALS['config_separators'] = [];
    $previous = $_POST;
    try {
        $_POST = ['allfields' => $input];
        $query = search_form_to_search_query([]);
        expect($query)->toBe($expected);
        $_POST = ['search' => $query];
        expect(search_form_to_search_query([], true))->toBe($expected);
    } finally {
        $_POST = $previous;
    }
})->with([
    'quoted field value' => ['"title:winter sky"', '"title:winter sky"'],
    'phrase and exclusion' => ['"winter sky" -summer', '"winter sky", -summer'],
    'ordinary keywords' => ['winter sky', 'winter, sky'],
]);

it('splits keywords following a special search command', function (string $input, array $expected): void {
    $GLOBALS['config_separators'] = ['_'];
    $GLOBALS['keyword_allowed_symbols'] = [];

    expect(split_keywords($input, keepquotes: true))->toBe($expected);
})->with([
    'comma without whitespace' => ['!test,cat dog', ['!test', 'cat', 'dog']],
    'single keyword after a comma' => ['!multi_part_test,cat', ['!multi_part_test', 'cat']],
    'comma and whitespace' => ['!test, cat dog', ['!test', 'cat', 'dog']],
    'whitespace only' => ['!multi_part_test cat dog', ['!multi_part_test', 'cat', 'dog']],
    'command alone' => ['!multi_part_test', ['!multi_part_test']],
    'RGB with a keyword after the third channel' => ['!rgb:123,45,67,red', ['!rgb:123,45,67', 'red']],
    'RGB with a quoted phrase' => ['!rgb:123,45,67 "red fox"', ['!rgb:123,45,67', '"red fox"']],
    'properties followed by a field search' => [
        '!propertieswmin:1000;fext:jpg, title:summer',
        ['!propertieswmin:1000;fext:jpg', 'title:summer'],
    ],
    'plugin command with underscores' => ['!example_plugin_search, cat', ['!example_plugin_search', 'cat']],
    'plugin command with a numeric argument' => ['!exampleplugin7, cat', ['!exampleplugin7', 'cat']],
    'plugin command with a free-text argument' => [
        '!exampleprompt red fox, snow',
        ['!exampleprompt', 'red', 'fox', 'snow'],
    ],
]);

it('separates a leading special search from the unparsed remainder', function (string $input, array $expected): void {
    expect(split_special_search($input))->toBe($expected);
})->with([
    'RGB arguments' => ['!rgb:123,45,67, red', ['!rgb:123,45,67', 'red']],
    'plugin prompt' => [' !exampleprompt "red  fox", snow', ['!exampleprompt', '"red  fox", snow']],
    'command alone' => ['!example_plugin_search', ['!example_plugin_search', '']],
    'ordinary search' => [' title:"look !exampleplugin7"', [null, ' title:"look !exampleplugin7"']],
    'malformed RGB' => ['!rgb:123,45', [null, '!rgb:123,45']],
]);
