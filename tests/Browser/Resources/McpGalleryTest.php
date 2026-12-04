<?php

declare(strict_types=1);

it('passes the selected resource and a full image file to the chat host', function (): void {
    $page = visit($this->browserUrl('/api/mcp/gallery.html'));
    // Exercise the widget using a host double. Actual ChatGPT approval requires an interactive account.
    $page->script(<<<'JS'
        (() => {
            window.openai = {
                setWidgetState: state => { window.saved = state; },
                callTool: async (name, args) => {
                    window.args = args;
                    return {_meta: {fileData: window.imageData}};
                },
                uploadFile: async file => {
                    const image = await createImageBitmap(file);
                    window.received = {name: file.name, size: file.size, width: image.width};
                    // Represent a downloadable brief with a self-contained copy of the selected image.
                    const imageUrl = await new Promise(resolve => {
                        const reader = new FileReader();
                        reader.onload = () => resolve(reader.result);
                        reader.readAsDataURL(file);
                    });
                    const brief = new Blob(['<h1>Coast brief</h1><img alt="Coast" src="' + imageUrl + '">'], {type: 'text/html'});
                    const documentCopy = new DOMParser().parseFromString(await brief.text(), 'text/html');
                    window.embeddedImage = documentCopy.querySelector('img').src === 'data:image/png;base64,' + window.imageData;
                    return {fileId: 'file-test'};
                },
            };
            window.deliver = structuredContent => window.postMessage({
                jsonrpc: '2.0', method: 'ui/notifications/tool-result', params: {structuredContent}
            }, '*');
            window.deliver({resources: [{ref: 42, title: 'Coastline', width: 800, height: 600}]});
        })()
        JS);
    $page->click('button[aria-pressed]');
    expect($page->script('window.saved.modelContent'))->toContain('resource 42');
    $page->script(<<<'JS'
        (() => {
            const canvas = document.createElement('canvas');
            canvas.width = 800;
            canvas.height = 600;
            const context = canvas.getContext('2d');
            const pixels = context.createImageData(800, 600);
            for (let i = 0; i < pixels.data.length; i += 4) {
                const rgb = Math.floor(Math.random() * 16777216);
                pixels.data.set([rgb >>> 16, (rgb >>> 8) & 255, rgb & 255, 255], i);
            }
            context.putImageData(pixels, 0, 0);
            window.imageData = canvas.toDataURL('image/png').split(',')[1];
            window.deliver({ref: 42, alternative: 7, name: 'coast.png', mimeType: 'image/png', size: atob(imageData).length});
        })()
        JS);
    $page->click('text=Use file in ChatGPT')->assertSee('Added coast.png to ChatGPT.');
    expect($page->script('window.args'))->toBe(['ref' => 42, 'delivery' => 'attachment', 'alternative' => 7])
        ->and($page->script('window.received.width'))->toBe(800)
        ->and($page->script('window.received.size'))->toBeGreaterThan(1048576)
        ->and($page->script('window.embeddedImage'))->toBeTrue()
        ->and($page->script('window.saved.imageIds'))->toBe(['file-test']);
});
