<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestScript;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
$temp = null;
beforeEach(function () use (&$fixtures, &$temp): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $fixtures->systemSwitch('csv_upload');
    $temp = get_temp_dir(false, 'csv-wizard-' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($temp));
    setTestConfiguration('$offline_job_queue = true; $tempdir = ' . var_export($temp, true) . ';');
});
afterEach(function () use (&$fixtures): void {
    setTestConfiguration('');
    $fixtures?->cleanUp();
});

it('maps CSV columns and creates the requested records', function (bool $alternatives, bool $match_title) use (&$fixtures, &$temp): void {
    $id = generateRandomTestID(12);
    $password = 'Import1!' . $id;
    $user = $fixtures->user('csvwizard' . $id, 3);
    expect(save_user($user, ['fullname' => 'Catalogue user', 'password' => $password, 'approved' => 1]))->toBeTrue();
    $page = $this->loginAs('csvwizard' . $id, $password);
    $form = '#upload_csv_form';
    $link = 'a[href$="/pages/csv_upload/csv_upload.php"]';
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor($this->browserUrl('/pages/team/team_resource.php'), $link);
    $page->click($link)->assertVisible($form . ' input[type=file]');
    $file = $temp . '/input.csv';
    if ($alternatives) {
        $resource = $fixtures->resource(1, 0);
        $match = (string) $resource;
        if ($match_title) {
            $match = 'Alternative target ' . $id;
            $errors = [];
            expect(update_field($resource, (int) $GLOBALS['view_title_field'], $match, $errors))->toBeTrue();
        }
        file_put_contents($file, "Identifier,Filename,Name,Description\n{$match},detail.png,Detail,Detail for {$id}\n");
    } else {
        $sample = $page->page()->locator('a[href$="csv_upload_example.csv"]')->getAttribute('href');
        expect($sample)->toBe('../../documentation/csv_upload_example.csv');
        $text = file_get_contents($this->browserUrl('/documentation/csv_upload_example.csv'));
        expect($text)->toContain('Original filename,resource_type,status,access,Title,Location');
        // The sample's location tree belongs to the example taxonomy. Import the portable columns.
        $csv = fopen($file, 'wb');
        foreach (explode("\n", trim($text)) as $line) {
            $columns = str_getcsv($line, escape: '\\');
            fputcsv($csv, [str_replace('CSV upload ', $id . ' ', $columns[4]), $columns[1]], escape: '\\');
        }
        fclose($csv);
    }
    $browser->addFileToUppy($file, $form . ' input[type=file]');
    $mode = $alternatives ? 'create_alternatives' : 'create_new';
    $page->click($form . " input[value='{$mode}']")->click($form . ' input[type=submit]')
        ->assertSee('Step 2 - Default resource options');
    if ($alternatives) {
        foreach (
            ['id_column', 'alternative_file_filename_column', 'alternative_file_name_column',
                'alternative_file_description_column'] as $index => $field
        ) {
            $page->select('#' . $field, (string) $index);
        }
        $page->select('#id_column_match', $match_title ? (string) $GLOBALS['view_title_field'] : '0')->click($form . ' input[type=submit]')
            ->assertSee('Step 4 - Checking CSV data')->assertPresent('#upload_csv_form #submit');
        $page->click($form . ' #submit')->assertSee('Step 5 - Processing CSV');
        $alts = get_alternative_files($resource);
        expect($alts)->toHaveCount(1)->and($alts[0])->toMatchArray([
            'name' => 'Detail', 'file_name' => 'detail.png', 'description' => 'Detail for ' . $id,
        ]);
        return;
    }
    $page->select('#resource_type_default', '1')->select('#resource_type_column', '1')
        ->click($form . ' input[type=submit]')->assertSee('Step 3 - Map columns to metadata fields')
        ->assertSeeIn('#csv_upload_table', $id . ' 1');
    $page->select("select[name='fieldmapping[0]']", (string) $GLOBALS['view_title_field'])
        ->click('#process_offline')->click($form . ' input[type=submit]')->assertSee('Step 5 - Processing CSV');
    $jobs = job_queue_get_jobs('csv_upload', STATUS_ACTIVE, $user);
    expect($jobs)->toHaveCount(1);
    $job = $jobs[0]['ref'];
    $fixtures->onCleanup(static fn () => job_queue_delete($job));
    $fixtures->onCleanup(static function () use ($user): void {
        foreach (ps_array('SELECT message AS value FROM user_message WHERE user = ?', ['i', $user]) as $message) {
            message_remove($message);
        }
    });
    LocalTestScript::run('pages/tools/offline_jobs.php', [
        'offline_job_queue' => true, 'offline_job_delete_completed' => false, 'tempdir' => $temp,
    ], ['--job=' . $job]);
    $resources = ps_array('SELECT ref AS value FROM resource WHERE created_by = ? AND ref > 0', ['i', $user]);
    foreach ($resources as $resource) {
        $fixtures->trackResource($resource);
    }
    expect((int) job_queue_get_job($job)['status'])->toBe(STATUS_COMPLETE)
        ->and(array_map(static fn ($ref) => get_data_by_field($ref, $GLOBALS['view_title_field']), $resources))
        ->toEqualCanonicalizing([$id . ' 1', $id . ' 2', $id . ' 3']);
})->with([
    'alternative by resource ID' => [true, false],
    'alternative by title' => [true, true],
    'offline resource import' => [false, false],
]);
