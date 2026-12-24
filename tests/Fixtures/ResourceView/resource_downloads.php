<?php

if (!defined('RS_TEST_MODE') || getenv('RS_FILES_DOWNLOAD_BROWSER') !== '1'
    || !isset($test_login, $test_ref, $test_alt)) {
    http_response_code(404);
    exit();
}
?>
<!doctype html>
<meta charset="utf-8">
<script src="/browser/jquery.js"></script>
<script src="/browser/global.js"></script>
<div id="files"></div>
<pre id="files-result">PENDING</pre>
<script>
const login = <?php echo encode_js_value($test_login); ?>;
const resource = <?php echo (int) $test_ref; ?>;
const alternative = <?php echo (int) $test_alt; ?>;
const allowed = <?php echo encode_js_value((bool) $restricted_full_download); ?>;

// Use a minimal modal shell but load the request form from the application.
ModalLoad = element => {
    const frame = document.createElement('iframe');
    frame.id = 'request-frame';
    frame.src = element.href;
    document.body.append(frame);
    return false;
};

const waitFor = async (find, error) => {
    for (let attempt = 0; attempt < 200; attempt++) {
        const result = find();
        if (result) return result;
        await new Promise(resolve => setTimeout(resolve, 20));
    }
    throw new Error(error);
};

async function run() {
    const account = await fetch('/login', {method: 'POST', body: new URLSearchParams(login)});
    if (!(await account.json()).valid) throw new Error('Login failed');
    const contents = await fetch('/pages/view/files.php?ref=' + resource);
    if (!contents.ok) throw new Error('Files panel returned ' + contents.status);
    document.querySelector('#files').innerHTML = await contents.text();
    const row = Array.from(document.querySelectorAll('.resource-content-row'))
        .find(element => element.querySelector('h3')?.textContent === 'HTTP alternative');
    if (!row) throw new Error('Visible alternative missing');
    const download = row.querySelector('a.icon-download');
    const request = row.querySelector('a[href*="resource_request.php"]');
    if (allowed) {
        if (!download || request) throw new Error('Wrong actions for a permitted download');
        download.click();
        const frame = await waitFor(() => document.querySelector('#dlIFrm'), 'Download frame missing');
        const target = new URL(frame.src);
        if (!target.pathname.endsWith('/download_progress.php') || target.searchParams.get('ref') !== String(resource)
            || target.searchParams.get('alternative') !== String(alternative)) {
            throw new Error('Download frame did not open the alternative');
        }
    } else {
        if (download || !request) throw new Error('Wrong actions for a restricted download');
        request.click();
        const target = await waitFor(() => document.querySelector('#request-frame')?.contentDocument
            ?.querySelector('form input[name="ref"]'), 'Request form missing');
        if (target.value !== String(resource)) throw new Error('Request form lost its resource');
    }
}

run().then(() => document.querySelector('#files-result').textContent = 'PASS')
    .catch(error => document.querySelector('#files-result').textContent = 'FAIL ' + error.message);
</script>
