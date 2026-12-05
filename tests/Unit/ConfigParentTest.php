<?php

declare(strict_types=1);

it('renders each dependent control with its own parent and preserves its configured value', function (): void {
    $toggle = static fn(string $name, string $value): array =>
        config_add_boolean_select($name, $name, ['No', 'Yes'], title: '') + ['current' => $value];
    $parent = $toggle('test_feature', '0');
    $child = config_with_parent($toggle('test_show_text', '1'), 'test_feature');
    $sibling = config_with_parent($toggle('test_show_title', '0'), 'test_feature');
    $field = config_add_single_select('test_text_field', 'Text field', [8 => 'Title', 12 => 'Caption'], title: '');
    $field['current'] = '12';
    $grandchild = config_with_parent($field, 'test_show_text');

    expect($grandchild['parent_config'])->toBe('test_show_text')
        ->and($grandchild['current'])->toBe('12')
        ->and($field)->not->toHaveKey('parent_config');

    ob_start();
    try {
        config_generate_html([$parent, $child, $sibling, $grandchild]);
        $parent['current'] = '1';
        config_generate_html([$parent, $child, $sibling, $grandchild]);
        $document = new DOMDocument();
        $document->loadHTML(ob_get_contents(), LIBXML_NOERROR | LIBXML_NOWARNING);
    } finally {
        ob_end_clean();
    }
    $xpath = new DOMXPath($document);
    foreach (['test_show_text', 'test_show_title', 'test_text_field'] as $name) {
        $expected_parent = $name === 'test_text_field' ? 'test_show_text' : 'test_feature';
        expect($xpath->evaluate("string(//select[@id='{$name}']/ancestor::*[@data-config-parent][1]/@data-config-parent)"))
            ->toBe($expected_parent);
    }
    $group = '(//*[@data-config-name="test_feature"])[1]/following-sibling::*[1][@class="config-sub-options"]';
    expect($xpath->evaluate("count({$group}/fieldset)"))->toBe(2.0)
        ->and($xpath->evaluate("count({$group}/div[@class='config-sub-options']//select[@id='test_text_field'])"))
        ->toBe(1.0);
    // Two editors can render the same settings with different scoped values on one page.
    $editors = '//*[@data-config-fields]';
    expect($xpath->evaluate("count({$editors})"))->toBe(2.0)
        ->and($xpath->evaluate("count(({$editors})[1]//*[@data-config-parent][@disabled][@inert])"))->toBe(3.0)
        ->and($xpath->evaluate("count(({$editors})[2]//*[@data-config-parent][@disabled])"))->toBe(0.0);
    expect($xpath->evaluate("string(//select[@id='test_text_field']/option[@selected]/@value)"))->toBe('12')
        ->and($xpath->evaluate("count(//*[@data-config-name='test_feature'])"))->toBeGreaterThan(0)
        ->and($xpath->evaluate("count(//*[@data-config-name='test_show_text'])"))->toBeGreaterThan(0);
});

it('resolves nested and inverted conditions against saved values even when the parent is on another page', function (): void {
    $child = config_with_parent(['boolean_select', 'show_text'], 'hide_slideshow', false);
    $grandchild = config_with_parent(['single_select', 'caption'], 'show_text');
    $fields = ['show_text' => $child];
    expect(config_parents_enabled($grandchild, $fields, ['hide_slideshow' => '0', 'show_text' => '1']))->toBeTrue()
        ->and(config_parents_enabled($grandchild, $fields, ['hide_slideshow' => '1', 'show_text' => '1']))->toBeFalse()
        ->and(config_parents_enabled($grandchild, $fields, ['hide_slideshow' => '0', 'show_text' => '0']))->toBeFalse()
        ->and(config_parents_enabled($grandchild, $fields, ['show_text' => '1']))->toBeFalse();
});

it('preserves editable ancestors when a controlling field is locked or filtered out', function (): void {
    $feature = ['boolean_select', 'feature', 'Feature'];
    $captions = config_with_parent(['boolean_select', 'captions', 'Show captions'], 'feature');
    $text = config_with_parent(['single_select', 'text_field', 'Caption source'], 'captions');
    $fields = [$feature, $captions, $text];
    $filtered = config_filter_by_search($fields, [], 'Caption source', 'no');
    expect(array_column($filtered, 1))->toBe(['feature', 'captions', 'text_field']);

    $editable = config_exclude_hidden_fields($fields, ['captions'], ['captions' => true]);
    expect(array_column($editable, 1))->toBe(['feature', 'text_field'])
        ->and($editable[1]['parent_config'])->toBe('feature')
        ->and(config_exclude_hidden_fields($fields, ['captions'], ['captions' => false]))->toBe([$feature]);
});

it('finds a whole settings family by label or configuration name', function (): void {
    $parent = ['boolean_select', 'enable_related_resources', 'Enable related resources'];
    $child = config_with_parent(['boolean_select', 'relate_on_upload', 'Relate uploads'], $parent[1]);
    $default = config_with_parent(['boolean_select', 'relate_on_upload_default', 'Select by default'], $child[1]);
    $sibling = config_with_parent(['text_input', 'related_caption', 'Caption'], $parent[1]);
    $fields = [$parent, ['text_input', 'email_from', 'Email address'], $child, $default, $sibling];
    foreach (['Enable related resources', 'RELATE_ON_UPLOAD_DEFAULT', 'Caption'] as $query) {
        expect(config_filter_by_search($fields, [], $query, 'no'))->toBe([$parent, $child, $default, $sibling]);
    }
    expect(config_filter_by_search($fields, [], 'unmatched term', 'no'))->toBe([]);
});
