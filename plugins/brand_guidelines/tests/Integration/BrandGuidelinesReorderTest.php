<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

use function Montala\ResourceSpace\Plugins\BrandGuidelines\create_page_content;
use function Montala\ResourceSpace\Plugins\BrandGuidelines\save_page_content;
use function Montala\ResourceSpace\Plugins\BrandGuidelines\render_resource_item;
use function Montala\ResourceSpace\Plugins\BrandGuidelines\create_content_item;
use function Montala\ResourceSpace\Plugins\BrandGuidelines\create_page;
use function Montala\ResourceSpace\Plugins\BrandGuidelines\delete_pages;
use function Montala\ResourceSpace\Plugins\BrandGuidelines\get_page_contents;
use function Montala\ResourceSpace\Plugins\BrandGuidelines\reorder_page_content;

$previous_plugins = [];
$enabled_plugin = false;

beforeAll(function () use (&$previous_plugins, &$enabled_plugin): void {
    $previous_plugins = $GLOBALS['plugins'];
    if (!is_plugin_activated('brand_guidelines')) {
        $enabled_plugin = activate_plugin('brand_guidelines');
        expect($enabled_plugin)->toBeTrue();
    }

    if (!in_array('brand_guidelines', $GLOBALS['plugins'], true)) {
        $GLOBALS['plugins'][] = 'brand_guidelines';
    }

    CheckDBStruct('plugins/brand_guidelines/dbstruct');
    if (!defined('BRAND_GUIDELINES_DB_COLS_CONTENT')) {
        require_once dirname(__DIR__, 2) . '/hooks/all.php';
        HookBrand_guidelinesAllInitialise();
    }
});

$reorder_fixture = new class () {
    public array $page_refs = [];
};
afterEach(function () use ($reorder_fixture): void {
    if ($reorder_fixture->page_refs !== []) {
        $page_refs = $reorder_fixture->page_refs;
        $reorder_fixture->page_refs = [];
        expect(delete_pages($page_refs))->toBeTrue();
    }
});

afterAll(function () use (&$previous_plugins, &$enabled_plugin): void {
    if ($enabled_plugin) {
        deactivate_plugin('brand_guidelines');
    }
    $GLOBALS['plugins'] = $previous_plugins;
});

test('moving a whole colour group up and down preserves its display order', function (
    bool $swap_members
) use ($reorder_fixture): void {
    $prefix = 'Guidelines reorder ' . generateRandomTestID(16);
    $section = create_page($prefix . ' section', 0);
    expect($section)->toBeGreaterThan(0);
    $reorder_fixture->page_refs[] = $section;
    $page = create_page($prefix . ' page', $section);
    expect($page)->toBeGreaterThan(0);
    $reorder_fixture->page_refs[] = $page;

    $add_item = static function (string $type, array $values) use ($page): int {
        $fields = [];
        foreach ($values as $id => $value) {
            $fields[] = ['id' => $id, 'type' => FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'value' => $value];
        }
        $ref = create_content_item($page, [
            'type' => BRAND_GUIDELINES_CONTENT_TYPES[$type],
            'fields' => $fields,
            'position_after' => 0,
        ]);
        expect($ref)->toBeGreaterThan(0);

        return $ref;
    };

    $intro = $add_item('text', ['richtext' => '<p>Introduction</p>']);
    $usage = $add_item('text', ['richtext' => '<p>Usage</p>']);
    $red = $add_item('colour', ['name' => 'Red', 'hex' => 'FF0000', 'rgb' => '255,0,0', 'cmyk' => '0,100,100,0']);
    $green = $add_item('colour', [
        'name' => 'Green',
        'hex' => '00FF00',
        'rgb' => '0,255,0',
        'cmyk' => '100,0,100,0',
    ]);
    $blue = $add_item('colour', ['name' => 'Blue', 'hex' => '0000FF', 'rgb' => '0,0,255', 'cmyk' => '100,100,0,0']);
    $notes = $add_item('text', ['richtext' => '<p>Notes</p>']);

    $members = [$red, $green, $blue];
    if ($swap_members) {
        $contents = array_column(get_page_contents($page), null, 'ref');
        expect(reorder_page_content('down', $contents, [$red]))->toBeTrue();
        $members = [$green, $red, $blue];
    }

    $contents = array_column(get_page_contents($page), null, 'ref');
    expect(array_keys($contents))->toBe([$intro, $usage, ...$members, $notes]);

    expect(reorder_page_content('up', $contents, $members))->toBeTrue();

    $contents = array_column(get_page_contents($page), null, 'ref');
    expect(array_keys($contents))->toBe([$intro, ...$members, $usage, $notes]);

    expect(reorder_page_content('down', $contents, $members))->toBeTrue();
    expect(array_column(get_page_contents($page), 'ref'))->toBe([$intro, $usage, ...$members, $notes]);
})->with([
    'members in creation order' => [false],
    'members in a different display order' => [true],
]);

it('checks guideline resource access for editors and viewers and hides denied titles', function () use (
    $reorder_fixture
): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'brand_guidelines_fallback_size_for_thumbnail', 'hide_real_filepath',
        'resource_access_cache', 'get_resource_data_cache',
    ]);
    try {
        $id = generateRandomTestID(8);
        $page = create_page('Access ' . $id, 0);
        $reorder_fixture->page_refs[] = $page;
        $editor = $fixtures->user('editor' . $id, $fixtures->group('Editor ' . $id, 's,g,f*,bge'));
        $reader = $fixtures->user('reader' . $id, $fixtures->group('Reader ' . $id, 's,g,f*'));
        $allowed = $fixtures->resource(1, 0, file_extension: 'jpg');
        $denied = $fixtures->resource(1, 0, file_extension: 'jpg');
        $title = 'Guideline logo ' . $id;
        foreach ([$allowed, $denied] as $ref) {
            expect(update_field($ref, $GLOBALS['view_title_field'], $title))->toBeTrue()
                ->and(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, 'thm', true, 'jpg')))
                ->toBeTrue();
        }
        expect(put_resource_data($denied, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
        $item = static fn (int $ref): array => [
            'type' => BRAND_GUIDELINES_CONTENT_TYPES['resource'],
            'fields' => [['id' => 'resource_id', 'type' => FIELD_TYPE_NUMERIC, 'value' => $ref]],
            'position_after' => 0,
        ];
        setup_user(get_user($editor));
        $GLOBALS['resource_access_cache'] = [];
        $GLOBALS['get_resource_data_cache'] = [];
        expect(create_page_content($page, $item($denied)))->toBeFalse()
            ->and(create_page_content($page, $item($allowed)))->toBeTrue();
        $item_id = (int) get_page_contents($page)[0]['ref'];
        expect(save_page_content($item_id, $item($denied)))->toBeFalse();

        setup_user(get_user($reader));
        $GLOBALS['resource_access_cache'] = [];
        $GLOBALS['get_resource_data_cache'] = [];
        $GLOBALS['brand_guidelines_fallback_size_for_thumbnail'] = 'thm';
        $render = static fn (int $ref): string => cast_echo_to_string(static function () use ($item_id, $ref): void {
            $content = ['resource_id' => $ref, 'layout' => 'thumbnail'];
            render_resource_item(['ref' => $item_id, 'content' => $content], []);
        });
        foreach ([true, false] as $hidden) {
            $GLOBALS['hide_real_filepath'] = $hidden;
            expect($render($allowed))->toContain($title, '<img')
                ->and($render($denied))->not->toContain($title, '<img', '?r=' . $denied);
        }
        $GLOBALS['userpermissions'][] = 'f-' . $GLOBALS['view_title_field'];
        expect($render($allowed))->toContain('<img')->not->toContain($title);
    } finally {
        $fixtures->cleanUp();
    }
});
