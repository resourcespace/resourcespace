<?php

declare(strict_types=1);

it('preserves resource overlay behaviour with controlled responses', function (string $fixture): void {
    visit($this->browserUrl('/tests/Fixtures/ResourceView/' . $fixture))
        ->assertSeeIn('#result', 'PASS:')
        ->assertDontSeeIn('#result', 'FAIL:');
})->with([
    'editor queue and post-save recovery' => ['resource_editor.html'],
    'rights controls and navigation' => ['resource_rights.html'],
    'custom panel lifecycle' => ['resource_custom_panels.html'],
]);
