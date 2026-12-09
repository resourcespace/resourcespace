<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

use function ImageBanks\apply_import_metadata;

it('applies Openverse metadata without losing embedded values or bypassing field access', function (): void {
    require_once dirname(__DIR__, 2) . '/include/image_banks_functions.php';
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures(['userpermissions']);
    try {
        $resource = $fixtures->resource(1, 0);
        $fields = array_column(get_resource_field_data($resource), 'ref', 'name');
        expect(update_field($resource, $fields['caption'], 'Embedded photograph caption'))->toBeTrue()
            ->and(update_field($resource, $fields['keywords'], 'Embedded keyword'))->toBeTrue();
        apply_import_metadata($resource, [
            'title' => 'Catalogue title',
            'caption' => 'Catalogue description',
            'credit' => 'Catalogue photographer',
            'keywords' => ['River, tributary', 'Water'],
            'notes' => 'CC BY 4.0 https://creativecommons.org/licenses/by/4.0/',
        ]);
        expect(get_data_by_field($resource, $GLOBALS['view_title_field']))->toBe('Catalogue title')
            ->and(get_data_by_field($resource, $fields['caption']))->toBe('Embedded photograph caption')
            ->and(get_data_by_field($resource, $fields['credit']))->toBe('Catalogue photographer')
            ->and(get_data_by_field($resource, $fields['notes']))->toContain('CC BY 4.0');
        $keywords = get_resource_field_data($resource);
        $keywords = array_column($keywords, 'nodes_values', 'name')['keywords'];
        expect(array_values($keywords))->toEqualCanonicalizing(['Embedded keyword', 'River, tributary', 'Water']);

        $GLOBALS['userpermissions'][] = 'F' . $GLOBALS['view_title_field'];
        apply_import_metadata($resource, ['title' => 'Forbidden edit']);
        expect(get_data_by_field($resource, $GLOBALS['view_title_field']))->toBe('Catalogue title');
    } finally {
        $fixtures->cleanUp();
    }
});
