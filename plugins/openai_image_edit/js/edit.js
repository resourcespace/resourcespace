// Each resource panel has its own canvas and requests, including when it is opened again.
document.querySelectorAll('[data-openai-editor]:not([data-initialized])').forEach(root => {
    root.dataset.initialized = '1';
    const config = JSON.parse(root.dataset.openaiEditor);
    const get = selector => root.querySelector(selector);
    const preview = get('.ai-editor-preview');
    const canvas = get('[data-mask]');
    const brush = get('[data-brush]');
    const ctx = canvas.getContext('2d');
    const guide = brush.getContext('2d');
    const source = get('[data-source]');
    const pen = get('[data-pen]');
    const updatePen = () => pen.style.setProperty('--gamma-position', ((pen.value - pen.min) / (pen.max - pen.min) * 100) + '%');
    pen.addEventListener('input', updatePen);
    updatePen();
    const prompt = get('[data-prompt]');
    const generate = get('[data-generate]');
    const reset = get('[data-reset]');
    const options = get('[data-export-options]');
    const status = get('[role=status]');
    let resultImage, lastPoint, exportedImage, resultPrompt;
    let maskChanged = false;
    const controller = new AbortController();
    root.closest('.resource-image-panel-content')?.addEventListener('resource-image-tool-check', event => {
        const exported = resultImage && resultImage === exportedImage;
        if (root.isConnected && (maskChanged || reset.disabled || (resultImage && !exported)
            || prompt.value !== (exported ? resultPrompt : prompt.defaultValue))) {
            event.preventDefault();
        }
    }, {signal: controller.signal});
    const observer = new MutationObserver(() => {
        if (!root.isConnected) {
            controller.abort();
            observer.disconnect();
        }
    });
    observer.observe(document.body, {subtree: true, childList: true});

    const resetImage = () => {
        canvas.width = brush.width = source.naturalWidth;
        canvas.height = brush.height = source.naturalHeight;
        ctx.drawImage(source, 0, 0);
        resultImage = exportedImage = null;
        maskChanged = false;
        reset.hidden = true;
        options.hidden = true;
        generate.disabled = false;
        preview.dataset.ready = '1';
        status.textContent = '';
    };
    status.textContent = config.loading;
    source.decode().then(resetImage).catch(() => { status.textContent = config.error; });
    reset.addEventListener('click', resetImage);

    const point = event => {
        const rect = canvas.getBoundingClientRect();
        return [(event.clientX - rect.left) * canvas.width / rect.width,
            (event.clientY - rect.top) * canvas.height / rect.height];
    };
    const updateBrush = event => {
        const [x, y] = point(event);
        guide.clearRect(0, 0, brush.width, brush.height);
        guide.beginPath();
        guide.arc(x, y, Number(pen.value) / 2, 0, Math.PI * 2);
        guide.strokeStyle = 'white';
        guide.lineWidth = 3;
        guide.stroke();
        guide.strokeStyle = 'black';
        guide.lineWidth = 1;
        guide.stroke();
        if (!lastPoint || !canvas.hasPointerCapture(event.pointerId)) return;
        ctx.save();
        ctx.globalCompositeOperation = 'destination-out';
        ctx.lineWidth = Number(pen.value);
        ctx.lineCap = 'round';
        ctx.beginPath();
        ctx.moveTo(...lastPoint);
        ctx.lineTo(x, y);
        ctx.stroke();
        ctx.beginPath();
        ctx.arc(x, y, Number(pen.value) / 2, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
        lastPoint = [x, y];
        maskChanged = true;
        reset.hidden = false;
    };
    canvas.addEventListener('pointerdown', event => {
        if (event.button !== 0 || !event.isPrimary || generate.disabled) return;
        canvas.setPointerCapture(event.pointerId);
        lastPoint = point(event);
        updateBrush(event);
    });
    canvas.addEventListener('pointermove', updateBrush);
    canvas.addEventListener('lostpointercapture', () => { lastPoint = null; });
    canvas.addEventListener('pointerleave', () => guide.clearRect(0, 0, brush.width, brush.height));

    const post = async (url, data) => {
        const response = await fetch(url, {
            method: 'POST', signal: controller.signal,
            body: new URLSearchParams({...data, ...config.csrf, ajax: 'true'})
        });
        const json = await response.json();
        if (!response.ok || json.error || json.status === 'fail') {
            throw new Error(json.error?.message || json.data?.message || config.error);
        }
        return json;
    };

    generate.addEventListener('click', async () => {
        if (!prompt.value.trim() || !prompt.reportValidity()) { prompt.focus(); return; }
        generate.disabled = reset.disabled = true;
        status.textContent = config.generating;
        const submittedPrompt = prompt.value;
        try {
            const result = await post(config.submit, {mask: canvas.toDataURL(), prompt: submittedPrompt});
            if (!result.image_base64) throw new Error(config.error);
            const image = new Image();
            image.src = 'data:image/png;base64,' + result.image_base64;
            await image.decode();
            if (!root.isConnected) return;
            resultImage = image;
            resultPrompt = submittedPrompt;
            maskChanged = false;
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
            options.hidden = reset.hidden = false;
            status.textContent = '';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            generate.disabled = reset.disabled = false;
        }
    });
    const exportButton = get('[data-export]');
    exportButton.addEventListener('click', async () => {
        if (!resultImage) return;
        const output = document.createElement('canvas');
        output.width = resultImage.naturalWidth;
        output.height = resultImage.naturalHeight;
        output.getContext('2d').drawImage(resultImage, 0, 0);
        const imageType = get('[data-format]').value;
        const imageData = output.toDataURL(imageType);
        const action = get('[data-action]').value;
        if (action === 'download') {
            const link = document.createElement('a');
            link.href = imageData;
            link.download = 'ai_edited.' + imageType.split('/')[1];
            link.click();
            exportedImage = resultImage;
            return;
        }
        exportButton.disabled = true;
        try {
            const result = await post(config[action], {imageData, imageType});
            if (!root.isConnected) return;
            const url = new URL(config.view, window.location.href);
            if (action === 'new') url.searchParams.set('ref', result.data.resource);
            if (root.closest('.single-resource')) ViewOverlayLoad(url.href);
            else window.location.assign(url.href);
        } catch (error) {
            status.textContent = error.message;
        } finally {
            exportButton.disabled = false;
        }
    });
});
