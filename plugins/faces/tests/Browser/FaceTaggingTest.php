<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('persists the name selected for a detected face on the resource view page', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('faces');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        $field = $fixtures->field('People in portrait', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
        $name = 'Sitter' . generateRandomTestID(10);
        $node = set_node(null, $field, $name, null, 10);
        expect(set_plugin_config('faces', ['faces_tag_field' => $field]))->toBeTrue();
        $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
        expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue();
        ps_query('INSERT INTO resource_face (resource, bbox, det_score, vector_blob) VALUES (?, ?, ?, ?)', [
            'i', $ref, 's', '[10,10,80,90]', 'd', 0.99, 's', pack('f', 0.5),
        ]);
        $face = sql_insert_id();
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM resource_face WHERE ref = ?', ['i', $face]));
        $login = visit($this->browserUrl('/login.php'));
        $page = $this->loginAsAdmin($login);
        $browser = new BrowserPage($page);
        $selector = '#face_' . $face . '_selector';
        $path = $this->browserUrl('/pages/view.php?ref=' . $ref);
        $browser->openAndWaitFor($path, $selector)->startAjaxTracking();
        $page->fill($selector, $name)->click('.ui-autocomplete:visible .ui-menu-item-wrapper:text-is("' . $name . '")');
        $browser->waitForAjax();
        $browser->openAndWaitFor($path, '#face_' . $face . '_selected .keywordselected');
        expect((int) ps_value('SELECT node AS value FROM resource_face WHERE ref = ?', ['i', $face], 0))->toBe($node)
            ->and(array_map('intval', get_resource_nodes($ref, $field)))->toContain($node);
    } finally {
        $fixtures->cleanUp();
    }
});
