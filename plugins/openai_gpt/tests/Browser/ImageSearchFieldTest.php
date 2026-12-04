<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('offers offline image search only on enabled installations and saves the field choice', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('openai_gpt');
        CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/openai_gpt/dbstruct');
        $field = $fixtures->field('Image search description');
        $url = $this->browserUrl('/pages/admin/admin_resource_type_field_edit.php?ref=' . $field);
        setTestConfiguration('$offline_job_queue = false; $openai_gpt_allow_image_search = false;');
        $login = visit($this->browserUrl('/login.php'));
        $page = $this->loginAsAdmin($login);
        $browser = new BrowserPage($page);
        $control = '#field_edit_openai_gpt_image_search';
        $browser->openAndWaitFor($url, '#showhiddenfields');
        $page->assertNotPresent($control);
        setTestConfiguration('');
        $browser->openAndWaitFor($url, '#showhiddenfields');
        $browser->startAjaxTracking();
        $page->assertScript(<<<'JS'
            Array.from(document.querySelectorAll('.Question :is(input, textarea, select)[name]'))
                .map(control => control.name)
                .join(',').includes(
                    'read_only,openai_gpt_prompt,openai_gpt_input_field,openai_gpt_image_search,help_text'
                )
            JS)
            ->assertNotChecked($control)
            ->assertSee('specific places, landmarks and products more accurately')
            ->assertSee('the metadata will not appear immediately')
            ->select('#field_edit_openai_gpt_input_field', '-1')
            ->fill('textarea[name="openai_gpt_prompt"]', 'Describe the image.')
            ->check($control);
        $advanced = '#admin_hidden_field_properties ';
        $page->click('#showhiddenfields')
            ->fill($advanced . '[name="exiftool_field"]', 'Headline')
            ->fill($advanced . '[name="fits_field"]', 'description');
        $flags = ['personal_data', 'hide_when_uploading', 'hide_when_restricted'];
        foreach ($flags as $flag) {
            $page->check($advanced . '[name="' . $flag . '"]');
        }
        $page->click('input[type="submit"][name="save"]');
        $browser->waitForAjax();
        $browser->openAndWaitFor($url, '#showhiddenfields');
        $page->assertChecked($control)
            ->assertValue('textarea[name="openai_gpt_prompt"]', 'Describe the image.')
            ->assertValue('#field_edit_openai_gpt_input_field', '-1')
            ->click('#showhiddenfields')
            ->assertValue($advanced . '[name="exiftool_field"]', 'Headline')
            ->assertValue($advanced . '[name="fits_field"]', 'description');
        foreach ($flags as $flag) {
            $page->assertChecked($advanced . '[name="' . $flag . '"]');
        }
    } finally {
        setTestConfiguration('');
        $fixtures->cleanUp();
    }
});
