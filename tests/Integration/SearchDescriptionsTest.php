<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

/*
 * do_search() describes a search as data before it writes any SQL.
 *
 * Three steps each produce a description: search_keyword_classify() reads a keyword into a Keyword with its form,
 * the restriction steps record a SearchRestriction for each rule they apply, and search_special_term() reads a
 * special search into a SpecialSearchTerm. The SQL written from them is covered by SearchSqlSnapshotTest. These
 * tests check the descriptions themselves, which a search provider is given.
 */

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'index_contributed_by', 'uploader_view_override', 'restype_cache',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/**
 * Build the base query and classify the keywords, as do_search() does before any keyword is matched.
 *
 * @param string $search  Search string
 * @param array  $options Named do_search() arguments
 *
 * @return array{query: SearchQuery, stop: SearchStop|null}
 */
function pestSearchDescribe(string $search, array $options = []): array
{
    $ctx = search_context_create($options);
    $parsed = search_parse($search);
    $query = search_query_base($parsed, $ctx);
    return ['query' => $query, 'stop' => search_query_classify($parsed, $ctx, $query)];
}

/**
 * The first keyword of a search, classified.
 *
 * @param string $search  Search string
 * @param array  $options Named do_search() arguments
 */
function pestSearchFirstKeyword(string $search, array $options = []): ?Keyword
{
    return pestSearchDescribe($search, $options)['query']->classified[0] ?? null;
}

/**
 * The restrictions of a search, as [rule name => values].
 *
 * @param string $search  Search string
 * @param array  $options Named do_search() arguments
 */
function pestSearchRules(string $search, array $options = []): array
{
    $rules = [];
    foreach (pestSearchDescribe($search, $options)['query']->restrictions as $restriction) {
        $rules[$restriction->rule->name] = $restriction->values;
    }
    return $rules;
}

it('reads each kind of keyword into a form', function () use (&$fixtures): void {
    $id = generateRandomTestID(8);
    $text_name = 'desctext' . $id;
    $date_name = 'descdate' . $id;
    $text = $fixtures->field('Description text', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $text_name, true);
    $fixtures->field('Description date', 0, FIELD_TYPE_DATE, $date_name, true);
    $typed = $fixtures->field('Description typed', 2, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'desctyped' . $id, true);
    $resource = $fixtures->resource(1, 0);

    // The "-" prefix, wildcards and alternatives
    $keyword = pestSearchFirstKeyword('-omitted');
    expect($keyword->kind)->toBe(KeywordKind::Standard)
        ->and($keyword->form->omit)->toBeTrue()
        ->and($keyword->form->text)->toBe('omitted');

    $keyword = pestSearchFirstKeyword('wild*');
    expect($keyword->form->wildcards)->toBeTrue()->and($keyword->form->text)->toBe('wild*');

    $keyword = pestSearchFirstKeyword('red725;blue725');
    expect($keyword->form->or)->toBeTrue()
        ->and($keyword->form->alternatives)->toBe(['red725', 'blue725'])
        ->and($keyword->form->wildcards)->toBeFalse();

    // Common words
    expect(pestSearchFirstKeyword('and;the')->kind)->toBe(KeywordKind::NoMatch)
        ->and(pestSearchFirstKeyword('-and;the')->kind)->toBe(KeywordKind::Ignored)
        ->and(pestSearchFirstKeyword('plain725 and')->kind)->toBe(KeywordKind::Standard)
        ->and(pestSearchDescribe('plain725 and')['query']->classified[1]->kind)->toBe(KeywordKind::Ignored);

    $keyword = pestSearchFirstKeyword("{$text_name}:value725");
    expect($keyword->kind)->toBe(KeywordKind::Standard)
        ->and((int) $keyword->field['ref'])->toBe($text)
        ->and($keyword->form->text)->toBe('value725');

    // A separator outside the characters that make a keyword a phrase
    expect(pestSearchFirstKeyword("left725\u{2019}right725")->form->separator_parts)->toBe(['left725', 'right725'])
        ->and(pestSearchFirstKeyword('whole725')->form->separator_parts)->toBeNull();

    // !empty: the field and the resource types whose resources are looked at
    $keyword = pestSearchFirstKeyword("!empty{$text}");
    expect($keyword->form->empty_field)->toBe($text)->and($keyword->form->empty_types)->toBeNull();
    expect(pestSearchFirstKeyword("!empty{$text_name}", ['restypes' => '1,2'])->form->empty_types)->toEqual([1, 2])
        ->and(pestSearchFirstKeyword("!empty{$typed}")->form->empty_types)->toEqual([2])
        ->and(pestSearchFirstKeyword("!empty{$typed}", ['restypes' => '1'])->form->empty_types)->toBe([]);
    $stop = pestSearchDescribe('!emptynosuchfield725')['stop'];
    expect($stop)->toBeInstanceOf(SearchStop::class)->and($stop->result)->toBeFalse();

    // Dates
    $keyword = pestSearchFirstKeyword("{$date_name}:2024|05");
    expect($keyword->kind)->toBe(KeywordKind::Date)
        ->and($keyword->form->form)->toBe(DateForm::Value)
        ->and($keyword->form->value)->toBe('2024-05')
        ->and($keyword->form->from)->toBe('2024-05')
        ->and($keyword->form->to)->toBe('2024-05-99');
    $keyword = pestSearchFirstKeyword("{$date_name}:rangestart2024-01-01end2024-12-31");
    expect($keyword->form->form)->toBe(DateForm::Range)
        ->and($keyword->form->from)->toBe('2024-01-01')
        ->and($keyword->form->to)->toBe('2024-12-31 23:59:59');
    $keyword = pestSearchFirstKeyword("{$date_name}:rangeend2024-12-31");
    expect($keyword->form->from)->toBeNull()->and($keyword->form->to)->toBe('2024-12-31 23:59:59');
    $keyword = pestSearchFirstKeyword('basicmonth:05');
    expect($keyword->form->form)->toBe(DateForm::Part)
        ->and($keyword->form->part)->toBe('month')
        ->and($keyword->form->value)->toBe('05')
        ->and((int) $keyword->field['ref'])->toBe((int) $GLOBALS['date_field']);

    // Numeric range and phrase
    $keyword = pestSearchFirstKeyword("{$text_name}:numrangeneg5|10");
    expect($keyword->kind)->toBe(KeywordKind::NumRange)
        ->and($keyword->form->min)->toBe('-5')
        ->and($keyword->form->max)->toBe('10');
    $keyword = pestSearchFirstKeyword('"black725 and white725"');
    expect($keyword->kind)->toBe(KeywordKind::Phrase)
        ->and($keyword->form->words)->toBe(['black725', 'white725'])
        ->and($keyword->form->steps)->toBe([1, 2])
        ->and($keyword->form->omit)->toBeFalse()
        ->and(pestSearchFirstKeyword('-"black725 white725"')->form->omit)->toBeTrue();

    // What a keyword matches apart from metadata. The list of resource types is cached without regard to the user,
    // so an earlier test that searched as a user who may not see a type would leave that type out.
    clear_restype_cache();
    $non_field = pestSearchFirstKeyword('photo')->form->non_field;
    expect($non_field->resource_type)->toBe('photo')
        ->and($non_field->matches())->toBeTrue()
        ->and(pestSearchFirstKeyword((string) $resource)->form->non_field->resource_id)->toBe($resource)
        ->and(pestSearchFirstKeyword('plain725')->form->non_field->matches())->toBeFalse();
    $GLOBALS['index_contributed_by'] = true;
    expect(pestSearchFirstKeyword('admin')->form->non_field->contributors)->toContain(1);
});

it('records a restriction for each rule the base filter applies', function () use (&$fixtures): void {
    $userref = (int) $GLOBALS['userref'];
    $administrator = $GLOBALS['userpermissions'];
    $collection = $fixtures->collection($userref, 'Description test ' . generateRandomTestID(8));

    // An administrator
    $rules = pestSearchRules('plain725');
    expect(array_keys($rules))->toBe(['ArchiveStates', 'NotTemplate'])
        ->and($rules['ArchiveStates']['states'])->toEqual([0]);

    // What the caller asked for
    $rules = pestSearchRules(
        'plain725',
        ['restypes' => '1,3', 'archive' => '0,2', 'resource_collection' => $collection]
    );
    expect(array_keys($rules))->toBe(['ResourceTypes', 'ArchiveStates', 'NotTemplate', 'CollectionMembers'])
        ->and($rules['ResourceTypes']['types'])->toEqual([1, 3])
        ->and(array_values($rules['ArchiveStates']['states']))->toEqual([0, 2])
        ->and($rules['CollectionMembers']['collection'])->toBe($collection);

    // A restricted user. With $uploader_view_override the user still sees their own resources in a blocked state.
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0', 'T2', 'z1', 'ert3'];
    $GLOBALS['uploader_view_override'] = true;
    expect((int) pestSearchRules('plain725')['BlockedStates']['user'])->toBe($userref);

    $GLOBALS['uploader_view_override'] = false;
    $rules = pestSearchRules('plain725');
    expect(array_keys($rules))->toBe([
        'HiddenTypes', 'Confidential', 'ArchiveStates', 'Pending', 'BlockedStates', 'NotTemplate', 'CustomAccess',
    ])
        ->and($rules['HiddenTypes']['types'])->toEqual([2])
        ->and((int) $rules['Pending']['user'])->toBe($userref)
        ->and($rules['Pending']['types'])->toEqual([3])
        ->and($rules['BlockedStates']['states'])->toEqual([1])
        ->and($rules['BlockedStates']['user'])->toBeNull()
        ->and((int) $rules['CustomAccess']['user'])->toBe($userref)
        ->and((int) $rules['CustomAccess']['usergroup'])->toBe((int) $GLOBALS['usergroup']);

    // An editable-only search: the parts that apply to this user, in order
    $parts = [];
    foreach (pestSearchRules('plain725', ['editable_only' => true])['Editable']['parts'] as $part) {
        $parts[$part->rule->name] = $part->values;
    }
    expect(array_keys($parts))->toBe(['EditableRestricted', 'EditablePending', 'EditableStates'])
        ->and($parts['EditableStates']['states'])->toEqual([-2, -1, 1, 2, 3])
        ->and($parts['EditableStates']['types'])->toEqual([3]);

    // A collection search covers every archive state and resource type
    $GLOBALS['userpermissions'] = $administrator;
    expect(array_keys(pestSearchRules("!collection{$collection}", ['restypes' => '1'])))->toBe(['NotTemplate']);
});

it('reads a core special search into its name and values', function (
    string $search,
    string $name,
    array $values,
): void {
    $term = search_special_term($search);
    expect($term)->toBeInstanceOf(SpecialSearchTerm::class)
        ->and($term->name)->toBe($name)
        ->and($term->values)->toBe($values);
})->with([
    'collection' => ['!collection12 keyword725', 'collection', ['collection' => 12]],
    'last' => ['!last10', 'last', ['count' => 10]],
    'last without a count' => ['!lastabc', 'last', ['count' => null]],
    'duplicates' => ['!duplicates', 'duplicates', ['resource' => '']],
    'duplicates of a resource' => ['!duplicates7', 'duplicates', ['resource' => '7']],
    'related' => ['!related5 keyword725', 'related', ['resource' => '5']],
    'relatedpushed' => ['!relatedpushed5', 'relatedpushed', ['resource' => '5']],
    'geo' => ['!geo51bm1t52b0', 'geo', ['bottom_left' => ['51', '-1'], 'top_right' => ['52', '0']]],
    'geo without a box' => ['!geo', 'geo', ['bottom_left' => null, 'top_right' => null]],
    'colourkey' => ['!colourkeyRGBW', 'colourkey', ['key' => 'RGBW']],
    'colour' => ['!colourR', 'colour', ['colour' => 'R']],
    'rgb' => ['!rgb:250,10,5', 'rgb', ['rgb' => ['250', '10', '5']]],
    'resource' => ['!resource9', 'resource', ['resource' => '9']],
    'contributions' => ['!contributions4', 'contributions', ['user' => '4']],
    'list' => ['!list3:4:x', 'list', ['resources' => ['3', '4'], 'all' => false]],
    'listall' => ['!listall3', 'list', ['resources' => ['3'], 'all' => true]],
    'hasdata' => ['!hasdata8', 'hasdata', ['field' => 8]],
    'properties' => [
        '!propertieshmin:100;bogus;a:b:c;fext:jpg',
        'properties',
        ['properties' => [['hmin', '100'], ['fext', 'jpg']]],
    ],
    'report' => ['!report18p0d23', 'report', ['report' => '18', 'period' => ['period' => '0', 'period_days' => '23']]],
    'images' => ['!images', 'images', []],
    'nodownloads' => ['!nodownloads', 'nodownloads', []],
]);

it('reads no special search term from other searches', function (string $search): void {
    expect(search_special_term($search))->toBeNull();
})->with([
    'a keyword' => ['plain725'],
    'a special search with trailing text it does not take' => ['!images keyword725'],
    'an empty field search' => ['!empty8'],
    'an unknown special search' => ['!notaspecialsearch725'],
]);

it('holds the special search term in the parsed search', function (): void {
    expect(search_parse('!collection12 keyword725')->special?->name)->toBe('collection');
});

it('builds !noningested only for a system administrator', function (): void {
    $term = search_special_term('!noningested');
    expect(search_special_builder($term))->toBe('search_special_noningested');

    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0'];
    expect(search_special_builder($term))->toBeNull();
});
