<?php

declare(strict_types=1);

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('reports alternative preview job state only for the matching resource and file', function () use (&$cleanup): void {
    include_once __DIR__ . '/../../include/image_processing.php';

    $names = [
        'userpermissions', 'no_preview_extensions', 'ffmpeg_supported_extensions',
        'unoconv_extensions', 'ghostscript_extensions', 'calibre_extensions',
    ];
    $saved = [];
    foreach ($names as $name) {
        $saved[$name] = $GLOBALS[$name];
    }
    $resource = create_resource(1, 0);
    $alternative = add_alternative_file($resource, 'Preview state fixture', '', 'fixture.rstest', 'rstest', 0);
    $jobs = [];
    $original = '';
    $check = static function (bool $condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };
    $cleanup = static function () use (&$jobs, &$saved, &$original, &$resource): void {
        foreach ($jobs as $job) {
            // Fixture jobs have a deliberately nonexistent owner and never run/create logs.
            ps_query('DELETE FROM job_queue WHERE ref = ?', ['i', $job]);
        }
        foreach ($saved as $name => $value) {
            $GLOBALS[$name] = $value;
        }
        if (is_file($original)) {
            unlink($original);
        }
        delete_resource($resource);
    };

    $GLOBALS['userpermissions'] = ['s', 'g'];
    foreach (array_slice($names, 2) as $name) {
        $GLOBALS[$name] = [];
    }
    foreach ([-1, $alternative] as $target) {
        $GLOBALS['no_preview_extensions'] = ['png'];
        $check(
            !resource_preview_supported($resource, 'PNG', $target),
            'Excluded preview extension accepted'
        );
        $GLOBALS['no_preview_extensions'] = [];
        $check(resource_preview_supported($resource, 'png', $target), 'Image MIME preview support lost');
        $check(!resource_preview_supported($resource, '', $target), 'Missing extension accepted');
        $check(!resource_preview_supported($resource, 'rstest', $target), 'Unknown missing file accepted');
        $GLOBALS['unoconv_extensions'] = ['rstest'];
        $check(
            resource_preview_supported($resource, 'rstest', $target),
            'Configured converter support lost'
        );
        $GLOBALS['unoconv_extensions'] = [];
    }
    $check(resource_preview_supported($resource, 'PNG'), 'Default original format support lost');

    // MIME fallback must read the selected file, not another file on the resource.
    $image = imagecreatetruecolor(2, 2);
    $original = get_resource_path($resource, true, '', true, 'rstest');
    imagepng($image, $original);
    $check(resource_preview_supported($resource, 'rstest'), 'Original MIME detection failed');
    $check(
        !resource_preview_supported($resource, 'rstest', $alternative),
        'Alternative support incorrectly used the resource original'
    );
    imagepng($image, get_resource_path($resource, true, '', true, 'rstest', true, 1, false, '', $alternative));
    imagedestroy($image);
    $check(
        resource_preview_supported($resource, 'rstest', $alternative),
        'Alternative MIME detection failed'
    );
    $GLOBALS['no_preview_extensions'] = ['rstest'];
    foreach ([-1, $alternative] as $target) {
        $check(
            !resource_preview_supported($resource, 'rstest', $target),
            'Detected MIME bypassed an excluded extension'
        );
    }

    $check(!resource_preview_job_in_progress($resource), 'Unexpected original preview job');
    $check(!resource_preview_job_in_progress($resource, $alternative), 'Unexpected alternative preview job');
    // Omitted and explicit -1 alternatives both represent the original in the worker.
    foreach ([null, -1, $alternative] as $target) {
        $data = ['resource' => $resource];
        if ($target !== null) {
            $data['alternative'] = $target;
        }
        $job = job_queue_add('create_previews', $data, $GLOBALS['userref'] + 1000);
        $check(is_int($job) && $job > 0, 'Could not create preview job fixture');
        $jobs[] = $job;
        foreach ([STATUS_ACTIVE, STATUS_INPROGRESS] as $status) {
            job_queue_update($job, [], $status);
            $check(
                resource_preview_job_in_progress($resource, $target ?? -1),
                'Other user\'s active/in-progress preview job was hidden'
            );
            $check(
                resource_preview_job_in_progress($resource) === ($target !== $alternative)
                && resource_preview_job_in_progress($resource, $alternative) === ($target === $alternative),
                'Original and alternative preview jobs were confused'
            );
            $check(
                !resource_preview_job_in_progress($resource, $alternative + 1)
                && !resource_preview_job_in_progress($resource + 1, $target ?? -1),
                'Unrelated resource or alternative was blocked'
            );
        }
        foreach ([STATUS_COMPLETE, STATUS_ERROR, STATUS_DISABLED] as $status) {
            job_queue_update($job, [], $status);
            $check(
                !resource_preview_job_in_progress($resource, $target ?? -1),
                'Non-pending preview job blocked editing'
            );
        }
    }
    $job = job_queue_add('extract_text', ['resource' => $resource], $GLOBALS['userref'] + 1000);
    $check(is_int($job) && $job > 0, 'Could not create unrelated job fixture');
    $jobs[] = $job;
    $check(!resource_preview_job_in_progress($resource), 'Unrelated job type matched a preview job');
    foreach ([-2, 0] as $invalid_alternative) {
        $check(
            !resource_preview_job_in_progress($resource, $invalid_alternative),
            'Invalid alternative had pending preview state'
        );
    }
    $check(!resource_preview_job_in_progress(0), 'Invalid resource had pending preview state');

    $owner = $GLOBALS['userref'] + 1000;
    $job = job_queue_add('upload_processing', ['resource' => (string) $resource], $owner);
    expect($job)->toBeInt();
    $jobs[] = $job;
    expect(resource_preview_job_in_progress($resource))->toBeFalse()
        ->and(resource_preview_job_in_progress($resource, include_upload_processing: true))->toBeTrue();
    job_queue_update($job, ['resource' => $resource, 'alternative' => $alternative], STATUS_INPROGRESS);
    expect(resource_preview_job_in_progress($resource, include_upload_processing: true))->toBeFalse()
        ->and(resource_preview_job_in_progress($resource, $alternative, true))->toBeTrue();

    // A miss must not scan unrelated active jobs, even those belonging to other users.
    for ($i = 1; $i <= 30; ++$i) {
        $other = job_queue_add('create_previews', ['resource' => $resource + $i], $owner);
        expect($other)->toBeInt();
        $jobs[] = $other;
    }
    $reads = static fn(): int => (int) array_sum(array_column(
        ps_query("SHOW SESSION STATUS LIKE 'Handler_read%'"),
        'Value'
    ));
    $before = $reads();
    $found = resource_preview_job_in_progress($resource, $alternative + 1, true);
    expect($found)->toBeFalse()->and($reads() - $before)->toBeLessThan(30);
});
