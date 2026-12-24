<?php

// Served only by the opt-in, isolated HTTP test router.
if (!defined('RS_TEST_MODE') || getenv('RS_UPLOAD_BROWSER_FIXTURE') !== '1'
    || !isset($test_login, $test_ref, $test_image_ref)) {
    http_response_code(404);
    exit();
}
?>
<!doctype html>
<meta charset="utf-8">
<link id="view-css" rel="stylesheet" href="/browser/view.css">
<style id="view-size">#viewoverlay { display: flex; width: 1120px; height: 680px; }</style>
<script src="/browser/jquery.js"></script>
<script src="/browser/uppy.js"></script>
<script src="/browser/toastify.js"></script>
<script src="/browser/global.js"></script>
<script>const ResourceSpace = {Modules: {}};</script>
<script src="/browser/view.js"></script>
<div id="viewoverlay"></div>
<pre id="upload-result">PENDING</pre>
<script>
const fixtureLogin = <?php echo encode_js_value($test_login); ?>;
const resource = <?php echo (int) $test_ref; ?>;
const imageResource = <?php echo (int) $test_image_ref; ?>;
const alerts = [];
let refresh;
function styledalert(title, message) {
    alerts.push(message);
}
function ViewOverlayLoad(url) {
    refresh = (async () => {
        const response = await fetch(url);
        if (!response.ok) throw new Error('Resource view returned ' + response.status);
        jQuery('#viewoverlay').html(await response.text());
        jQuery(document).trigger('CentralSpaceLoaded');
    })();
    return false;
}
const waitFor = async (condition, message, attempts = 500) => {
    for (let count = 0; count < attempts; count++) {
        const value = condition();
        if (value) return value;
        await new Promise(resolve => setTimeout(resolve, 20));
    }
    throw new Error(message + (alerts.length ? ': ' + alerts.join(', ') : ''));
};
const post = (url, data) => fetch(url, {method: 'POST', body: new URLSearchParams(data)});
const find = selector => document.querySelector(selector);
const uploaderPage = () => find('[data-resource-content-uploader]');
const checkUploadHistory = (field, filename, outcome) => {
    const [intro, ...entries] = field.value.split('\n');
    const messages = entries.map(line => line.split(' - ' + filename + ' - ')[1]);
    if (!intro.includes('server time') || entries.length !== 4
        || messages[0] !== 'File selected' || messages[1] !== 'Upload started'
        || messages[2] !== 'File upload complete. Processing...' || !messages[3]?.includes(outcome)) {
        throw new Error('Unexpected event history for ' + filename + ': ' + field.value);
    }
};
const openReplacement = async () => {
    (await waitFor(() => find('[data-resource-image-panel-target="replace"]'), 'Replace action missing')).click();
    return waitFor(() => uploaderPage()?.resourceUploader && uploaderPage(), 'Replacement uploader missing');
};
const seedResume = async (uploader, fileId, uploadTempId = '') => {
    const file = uploader.getFile(fileId);
    const {endpoint, headers} = uploader.getPlugin('Tus').opts;
    const stem = file.name.slice(0, file.name.lastIndexOf('.'));
    const encoded = (btoa(stem) + file.name.slice(stem.length)).slice(-30);
    const metadata = uploadTempId ? {uploadTempId, filename: uploadTempId + '-' + encoded}
        : {key: '7', filename: '7-' + encoded};
    const tusHeaders = {...headers, 'Tus-Resumable': '1.0.0'};
    const created = await fetch(endpoint, {
        method: 'POST',
        headers: {
            ...tusHeaders,
            'Upload-Length': file.size,
            'Upload-Metadata': Object.entries(metadata).map(([k, v]) => k + ' ' + btoa(v)).join(','),
        },
    });
    if (created.status !== 201) throw new Error('Could not seed resumable upload: ' + created.status);
    const uploadUrl = new URL(created.headers.get('Location'), new URL(endpoint, window.location.href)).href;
    const partial = await fetch(uploadUrl, {
        method: 'PATCH',
        headers: {...tusHeaders, 'Upload-Offset': '0', 'Content-Type': 'application/offset+octet-stream'},
        body: file.data.slice(0, 5),
    });
    if (partial.status !== 204) throw new Error('Could not seed partial bytes: ' + partial.status);
    const fingerprint = ['tus', fileId, endpoint].join('-');
    localStorage.setItem('tus::' + fingerprint + '::1', JSON.stringify({
        uploadUrl, size: file.size, metadata, creationTime: new Date().toString(),
    }));
    return async () => {
        const completed = await fetch(uploadUrl, {method: 'HEAD', headers: tusHeaders});
        if (completed.headers.get('Upload-Offset') !== String(file.size)) {
            throw new Error('Uploader started over instead of resuming ' + file.name);
        }
    };
};
const upload = async (page, name, bytes, legacyResume = false) => {
    const fileId = page.resourceUploader.addFile({
        name,
        type: 'text/plain',
        data: new File([bytes], name, {type: 'text/plain'}),
    });
    const checkResume = legacyResume ? await seedResume(page.resourceUploader, fileId) : null;
    const trigger = await waitFor(() => page.querySelector('.uppy-StatusBar-actionBtn--upload'), 'Upload button missing');
    trigger.click();
    return checkResume;
};
const checkToolbars = async () => {
    ViewOverlayLoad('/pages/view.php?ref=' + imageResource + '&tab=files');
    await refresh;
    const preview = find('.preview-image-container');
    const toolbar = preview.querySelector('.preview-image-toolbar');
    const rail = find('.resource-image-tool-rail');
    const transform = toolbar.querySelector('[data-resource-image-panel-target="edit"]');
    const uploadPreview = toolbar.querySelector('[data-resource-image-panel-target="upload"]');
    if (!transform || !uploadPreview) {
        throw new Error('Missing preview toolbar action: ' + (transform ? 'Upload Preview' : 'Transform'));
    }
    const bounds = () => {
        const {x, y, width, height} = toolbar.getBoundingClientRect();
        return [x, y, width, height];
    };
    const origin = bounds();
    if (origin[2] <= 0 || origin[3] <= 0) throw new Error('Preview toolbar has no layout');
    const stillInPlace = () => {
        if (toolbar.parentElement !== preview || !origin.every((value, index) => value === bounds()[index])
            || getComputedStyle(toolbar.querySelector('.image-toolbar')).flexDirection !== 'row') {
            throw new Error('Preview toolbar moved or changed orientation');
        }
    };
    const noTools = () => {
        if (!rail.hidden || rail.children.length !== 0) throw new Error('Empty rail occupied the middle space');
    };
    noTools();
    transform.click();
    const tools = await waitFor(() => rail.querySelector('[data-resource-image-tools]'), 'Transform tools missing');
    stillInPlace();
    if (rail.hidden || rail.getBoundingClientRect().left < preview.getBoundingClientRect().right
        || tools.getBoundingClientRect().height <= 0) {
        throw new Error('Transform toolbar missing from the middle space');
    }
    uploadPreview.click();
    const uploadPage = await waitFor(() => find('.resource-image-upload'), 'Upload Preview did not open');
    noTools();
    stillInPlace();
    uploadPage.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape', bubbles: true, cancelable: true}));
    await waitFor(() => uploadPreview.getAttribute('aria-expanded') === 'false', 'Escape did not close Upload Preview');
    if (document.activeElement !== uploadPreview) throw new Error('Escape did not restore focus to the preview toolbar');
    noTools();
    stillInPlace();
};
const run = async () => {
    const login = await (await post('/login', fixtureLogin)).json();
    if (!login.valid) throw new Error('Browser login failed');
    const identity = await (await fetch('/identity')).json();
    const setLock = async locked => {
        const response = await post('/browser-upload-lock', {locked, [identity.identifier]: identity.token});
        if (!response.ok) throw new Error('Fixture lock returned ' + response.status);
    };
    ResourceSpace.Modules.ResourceView.init();
    await checkToolbars();
    find('#view-css').remove();
    find('#view-size').remove();
    ViewOverlayLoad('/pages/view.php?ref=' + resource + '&tab=files');
    await refresh;
    (await waitFor(() => find('[data-resource-content-link][href*="alternative_files.php"]'), 'Files manager link missing')).click();
    (await waitFor(() => find('[data-resource-content-link][href*="alternative_upload.php"]'), 'Alternative upload link missing')).click();
    const alternative = await waitFor(() => uploaderPage()?.resourceUploader && uploaderPage(), 'Alternative uploader missing');
    const checkLegacyResume = await upload(alternative, 'browser-alt.txt', 'Browser alternative bytes', true);
    await waitFor(() => !alternative.isConnected && find('[href*="alternative_upload.php"]'), 'Alternative did not return to manager');
    await checkLegacyResume();

    const rejected = await openReplacement();
    await setLock('1');
    await upload(rejected, 'browser-rejected.txt', 'Rejected replacement bytes');
    await waitFor(() => alerts.length === 1, 'Locked replacement did not report a failure');
    const failedLog = rejected.querySelector('details');
    if (failedLog.open) throw new Error('Replacement log should start collapsed');
    if (!failedLog.querySelector('[data-upload-log-latest]').textContent.includes(alerts[0])) {
        throw new Error('Collapsed log did not show the processing error');
    }
    failedLog.querySelector('summary').click();
    checkUploadHistory(failedLog.querySelector('textarea'), 'browser-rejected.txt', alerts[0]);
    if (failedLog.querySelector('textarea').value.includes('Processing complete')) {
        throw new Error('Rejected replacement reported successful processing');
    }
    if (!rejected.isConnected) throw new Error('Rejected replacement closed its panel');
    if (find('.toastify-Success')) throw new Error('Rejected replacement showed a success toast');
    rejected.closest('[data-resource-image-panel]').querySelector('[data-resource-image-panel-close]').click();
    await waitFor(() => !rejected.isConnected, 'Replacement panel did not close');
    await setLock('0');

    const permitted = await openReplacement();
    const preview = find('.preview-image-container');
    if (!permitted.querySelector('[name=no_exif]').checked) throw new Error('Metadata default was not honoured');
    permitted.querySelector('[data-replace-keep-original]').checked = true;
    await upload(permitted, 'browser-replacement.txt', 'Browser replacement bytes');
    const toast = await waitFor(() => find('.toastify-Success'), 'Replacement success toast missing');
    if (!toast.textContent.includes('Upload complete') || !permitted.isConnected) {
        throw new Error('Success toast must appear before the uploader closes');
    }
    await new Promise(resolve => setTimeout(resolve, 250));
    if (!permitted.isConnected) throw new Error('Replacement uploader closed without a delay');
    await waitFor(() => !permitted.isConnected, 'Successful replacement did not close the panel');
    await refresh;
    if (!preview || preview.isConnected || !find('.preview-image-container') || !toast.isConnected) {
        throw new Error('The preview did not refresh with the success toast still visible');
    }
    if (alerts.length !== 1) throw new Error('Permitted upload reported an error');

    const logged = await openReplacement();
    logged.querySelector('[name=no_exif]').click();
    logged.querySelector('[data-replace-keep-original]').checked = false;
    const log = logged.querySelector('details');
    const latest = log.querySelector('[data-upload-log-latest]');
    const history = log.querySelector('textarea');
    let beginTransfer;
    logged.resourceUploader.addPreProcessor(() => new Promise(resolve => { beginTransfer = resolve; }));
    let beforeFinalisation;
    logged.resourceUploader.on('upload-success', () => {
        beforeFinalisation = [latest.innerText, history.value];
    });
    const selection = new DataTransfer();
    selection.items.add(new File(['Browser replacement bytes'], 'logged-replacement.txt', {type: 'text/plain'}));
    const picker = logged.querySelector('input.uppy-Dashboard-input[type=file]');
    picker.files = selection.files;
    picker.dispatchEvent(new Event('change', {bubbles: true}));
    (await waitFor(() => logged.querySelector('.uppy-StatusBar-actionBtn--upload'), 'Upload button missing')).click();
    await waitFor(() => beginTransfer, 'The upload did not reach preparation');
    if (!latest.getClientRects().length || !latest.innerText.endsWith('Upload started')
        || !history.value.endsWith('Upload started')) {
        throw new Error('Upload start missing during preparation: ' + latest.innerText);
    }
    log.querySelector('summary').click();
    if (!history.getClientRects().length || !history.value.endsWith('Upload started')) {
        throw new Error('Expanded history did not display the in-progress upload');
    }
    beginTransfer();
    await waitFor(() => beforeFinalisation, 'The transfer did not complete');
    if (!beforeFinalisation.every(value => value.endsWith('File upload complete. Processing...'))) {
        throw new Error('Missing live transfer completion: ' + beforeFinalisation);
    }
    await waitFor(() => log.querySelector('textarea').value.endsWith(' ' + resource),
        'Replacement outcome missing from log');
    if (!latest.textContent.includes('Processing complete') || !history.value.includes('Processing complete')) {
        throw new Error('Successful processing did not update the visible log: ' + history.value);
    }
    await new Promise(resolve => setTimeout(resolve, 1400));
    if (!logged.isConnected || !log.open) throw new Error('Success closed the replacement log');
    checkUploadHistory(log.querySelector('textarea'), 'logged-replacement.txt', ' ' + resource);
    logged.closest('[data-resource-image-panel]').querySelector('[data-resource-image-panel-close]').click();
    await waitFor(() => !logged.isConnected, 'Finished replacement panel did not close');
    await refresh;

    const checkPreview = async (container, findDashboard, done, colour) => {
        const panel = await waitFor(findDashboard, 'Preview dashboard missing');
        const uppy = panel.resourceUploader;
        if (uppy.getPlugin('Webcam')?.opts.preferredImageMimeType !== 'image/jpeg' ||
            uppy.opts.restrictions.maxNumberOfFiles !== 1 || !uppy.opts.restrictions.allowedFileTypes.includes('.jpeg')) {
            throw new Error('Missing preview source or JPEG restrictions');
        }
        const canvas = container.createElement('canvas');
        canvas.width = 800;
        canvas.height = 600;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = colour;
        ctx.fillRect(0, 0, 800, 600);
        const jpeg = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg'));
        uppy.addFile({name: 'camera-preview.jpeg', type: 'image/jpeg', data: jpeg});
        await uppy.upload();
        await waitFor(done, 'Preview upload failed to refresh the resource');
    };
    find('[data-resource-image-panel-target="upload"]').click();
    await checkPreview(document, () => uploaderPage()?.resourceUploader && uploaderPage(),
        () => !uploaderPage() && !find('.resource-image-upload'), 'blue');
    await refresh;
    const direct = document.createElement('iframe');
    direct.src = '/pages/upload_preview.php?ref=' + resource + '&search=preview';
    document.body.append(direct);
    await waitFor(() => direct.contentDocument.querySelector('[data-resource-content-uploader]')?.resourceUploader,
        'Standalone preview did not initialise');
    await checkPreview(direct.contentDocument, () => direct.contentDocument.querySelector('[data-resource-content-uploader]'),
        () => direct.contentWindow.location.pathname === '/pages/view.php'
            && new URL(direct.contentWindow.location.href).searchParams.get('search') === 'preview', '#00ff00');
    direct.remove();

    ViewOverlayLoad('/pages/view.php?ref=' + imageResource + '&tab=files');
    await refresh;
    const displayed = () => find('.preview-image-container > img');
    const original = displayed();
    await original.decode();
    const replacement = await openReplacement();
    replacement.querySelector('[data-replace-keep-original]').checked = false;
    const openLog = replacement.querySelector('details');
    openLog.querySelector('summary').click();
    const canvas = document.createElement('canvas');
    canvas.width = 1600;
    canvas.height = 1000;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#0000ff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    const jpeg = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg'));
    replacement.resourceUploader.addFile({name: 'new-preview.jpg', type: 'image/jpeg', data: jpeg});
    await replacement.resourceUploader.upload();
    await waitFor(() => openLog.querySelector('textarea').value.includes('Processing complete'),
        'Image replacement did not finish processing');
    if (<?php echo encode_js_value(getenv('RS_REPLACEMENT_OFFLINE_PREVIEWS') === '1'); ?>) {
        const response = await fetch('/pages/view.php?preview_only=true&ref=' + imageResource);
        if (response.status !== 202 || displayed() !== original) throw new Error('Pending preview appeared ready');
        const job = await post('/browser-image-preview-job', {[identity.identifier]: identity.token});
        if (!(await job.text()).includes('Complete')) throw new Error('Preview worker failed');
    }
    const updated = await waitFor(() => displayed() !== original && displayed()?.naturalWidth && displayed(),
        'Generated replacement did not reach the open preview');
    ctx.drawImage(updated, 0, 0, canvas.width, canvas.height);
    const [red, green, blue] = ctx.getImageData(800, 500, 1, 1).data;
    if (red > 20 || green > 20 || blue < 235 || !openLog.open || !openLog.isConnected) {
        throw new Error('Displayed RGB ' + [red, green, blue] + ' at ' + updated.naturalWidth + 'x' + updated.naturalHeight
            + ', log open=' + openLog.open + ', attached=' + openLog.isConnected);
    }
    replacement.closest('[data-resource-image-panel]').querySelector('[data-resource-image-panel-close]').click();
    await waitFor(() => !replacement.isConnected, 'Replacement stayed open after close');
    await refresh;

    if (<?php echo encode_js_value(getenv('RS_REPLACEMENT_OFFLINE_PREVIEWS') === '1'); ?>) {
        const autoClose = await openReplacement();
        autoClose.querySelector('[data-replace-keep-original]').checked = false;
        ctx.fillStyle = '#00ff00';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        const greenImage = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg'));
        autoClose.resourceUploader.addFile({name: 'next-preview.jpg', type: 'image/jpeg', data: greenImage});
        await autoClose.resourceUploader.upload();
        await waitFor(() => !autoClose.isConnected, 'Replacement panel did not close while previews were queued');
        await refresh;
        await waitFor(() => find('.single-resource[data-refresh-upload-preview][data-view-initialized="1"]'),
            'Reopened resource did not resume the preview check');
        const beforeJob = displayed();
        const job = await post('/browser-image-preview-job', {[identity.identifier]: identity.token});
        if (!(await job.text()).includes('Complete')) throw new Error('Second preview worker failed');
        const ready = await waitFor(() => displayed() !== beforeJob && displayed()?.naturalWidth && displayed(),
            'Closed panel lost the pending preview refresh', 2000);
        ctx.drawImage(ready, 0, 0, canvas.width, canvas.height);
        const pixel = ctx.getImageData(800, 500, 1, 1).data;
        if (pixel[1] < 235 || pixel[0] > 20 || pixel[2] > 20) throw new Error('Closed panel showed stale pixels');
    }

    const frame = document.createElement('iframe');
    frame.src = '/pages/upload_batch.php?replace_resource=' + imageResource + '&search=replacement';
    document.body.append(frame);
    const standalone = await waitFor(() => frame.contentWindow.uppy, 'Standalone uploader missing');
    const readStandaloneLog = <?php echo encode_js_value(getenv('RS_REPLACEMENT_OFFLINE_PREVIEWS') !== '1'); ?>;
    if (readStandaloneLog) {
        await waitFor(() => frame.contentWindow.jQuery('#UploadLogSection').is(':hidden'),
            'Standalone collapsible controls did not initialise');
        const head = frame.contentDocument.querySelector('#UploadLogSectionHead');
        head.click();
        if (!head.classList.contains('expanded')) throw new Error('Standalone log did not expand');
    }
    frame.contentDocument.querySelector('#keep_original').checked = false;
    const image = document.createElement('canvas');
    image.width = 1600;
    image.height = 1000;
    const context = image.getContext('2d');
    context.fillStyle = '#ff0000';
    context.fillRect(0, 0, image.width, image.height);
    const blob = await new Promise(resolve => image.toBlob(resolve, 'image/jpeg'));
    const standaloneId = standalone.addFile({name: 'standalone-replacement.jpg', type: 'image/jpeg', data: blob});
    const checkUuidResume = await seedResume(standalone, standaloneId, '12345678-1234-4123-8123-123456789000');
    const button = await waitFor(() => frame.contentDocument.querySelector('.uppy-StatusBar-actionBtn--upload'),
        'Standalone upload button missing');
    button.click();
    if (readStandaloneLog) {
        const proceed = await waitFor(() => {
            const button = frame.contentDocument.querySelector('#upload_continue');
            return button?.getClientRects().length && button;
        }, 'Opening the standalone log did not defer its redirect');
        checkUploadHistory(frame.contentDocument.querySelector('#upload_log'), 'standalone-replacement.jpg', ' ' + imageResource);
        if (!frame.contentDocument.querySelector('#upload_log').value.includes('Processing complete')) {
            throw new Error('Standalone replacement did not log processing completion');
        }
        proceed.click();
    }
    const target = await waitFor(() => {
        if (frame.contentWindow.standaloneAlerts?.length) {
            throw new Error('Standalone replacement failed: ' + frame.contentWindow.standaloneAlerts.join(', '));
        }
        const url = new URL(frame.contentWindow.location.href);
        return url.pathname.endsWith('/pages/view.php') && url;
    }, 'Standalone replacement did not return to the resource view');
    if (target.searchParams.get('ref') !== String(imageResource) || target.searchParams.get('search') !== 'replacement') {
        throw new Error('Standalone replacement lost the resource or search context');
    }
    await checkUuidResume();
};
run().then(() => find('#upload-result').textContent = 'PASS preview and panel toolbars, overlay upload and standalone image replacement')
    .catch(error => find('#upload-result').textContent = 'FAIL ' + error.message);
</script>
