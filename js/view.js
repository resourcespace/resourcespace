ResourceSpace.Modules.ResourceView = (() => {
    let initialized = false;
    let zoomLibrary;
    let expandedResource;
    const lightboxButton = '.preview-image-toolbar .image-toolbar-button[data-lightbox]';

    // Chart.js retains each chart until destroy() is called, including when an overlay is replaced.
    if (!customElements.get('resource-analytics-chart')) {
        customElements.define('resource-analytics-chart', class extends HTMLElement {
            connectedCallback() {
                if (!window.Chart && document.readyState !== 'complete') {
                    this.onPageLoad = () => this.connectedCallback();
                    window.addEventListener('load', this.onPageLoad, {once: true});
                    return;
                }
                this.frame = requestAnimationFrame(() => {
                    if (!window.Chart || !this.isConnected) return;
                    const rows = [...this.querySelectorAll('li')];
                    const type = this.dataset.type;
                    const style = getComputedStyle(this);
                    const ticks = {color: () => style.color};
                    const grid = {color: style.getPropertyValue('--colour-neutral-600').trim()};
                    const accent = style.getPropertyValue('--colour-feedback-success-default').trim();
                    const palette = ['#54c5b0', '#6286ce', '#8978ff', '#ff928f', '#33c4dd', '#ffb348'];
                    const colours = rows.map((row, i) => {
                        const colour = palette[i % palette.length];
                        row.style.setProperty('--chart-colour', colour);
                        return colour;
                    });
                    this.querySelector('.resource-chart-plot').hidden = false;
                    this.chart = new Chart(this.querySelector('canvas'), {
                        type,
                        data: {
                            labels: rows.map(row => row.querySelector('span').textContent),
                            datasets: [{
                                data: rows.map(row => Number(row.querySelector('data').value)),
                                backgroundColor: type === 'line' ? accent : colours,
                                borderColor: type === 'line' ? accent : style.getPropertyValue('--colour-neutral-50').trim(),
                                borderWidth: 2,
                                pointRadius: 4
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: false,
                            plugins: {legend: {display: false}},
                            ...(type === 'line' ? {scales: {
                                x: {ticks, grid},
                                y: {beginAtZero: true, ticks: {...ticks, precision: 0}, grid}
                            }} : {})
                        }
                    });
                    if (type === 'line') {
                        this.colourScheme = window.matchMedia('(prefers-color-scheme: dark)');
                        this.onColourSchemeChange = () => this.chart.update('none');
                        this.colourScheme.addEventListener('change', this.onColourSchemeChange);
                    }
                    this.classList.add('chart-ready');
                });
            }

            disconnectedCallback() {
                this.colourScheme?.removeEventListener('change', this.onColourSchemeChange);
                if (this.onPageLoad) window.removeEventListener('load', this.onPageLoad);
                cancelAnimationFrame(this.frame);
                this.chart?.destroy();
            }
        });
    }

    /** Open a resource, optionally showing an empty layout while its content loads. */
    function OpenResourceView(url, params = {}, placeholder = null)
    {
        const target = new URL(url, window.location.href);
        Object.entries(params).forEach(([name, value]) => target.searchParams.set(name, value));
        const overlay = document.getElementById('viewoverlay');
        if (overlay && placeholder) {
            overlay.replaceChildren(placeholder);
        }
        const result = ViewOverlayLoad(target.href);
        if (overlay && placeholder) {
            jQuery(overlay).css('display', 'flex');
        }
        return result;
    }

    /** Fade the trailing edge only while there are more tabs to reveal. */
    function UpdateResourceTabOverflow(tabs)
    {
        tabs.classList.toggle('has-more-tabs', tabs.scrollWidth - tabs.clientWidth > Math.abs(tabs.scrollLeft) + 1);
    }

    /** Keep the selected tab visible on direct links and after resizing. */
    function RevealResourceTab(tab)
    {
        const tabs = tab.parentElement;
        if (tabs.scrollWidth > tabs.clientWidth) {
            tab.scrollIntoView({block: 'nearest', inline: 'nearest'});
        }
        UpdateResourceTabOverflow(tabs);
    }

    /** Keep the selected tab and any open download menu in view when the layout changes. */
    function LayoutResourceHeader(root)
    {
        const selected = root.querySelector('.tabs-container .tab.active');
        if (selected) RevealResourceTab(selected);
        const toggle = root.querySelector('[data-resource-download-toggle][aria-expanded="true"]');
        if (toggle) PositionResourceDownloads(toggle);
    }

    /** Align the popover with the split button, keeping it inside a narrow or short viewport. */
    function PositionResourceDownloads(toggle)
    {
        const button = toggle.getBoundingClientRect();
        const menu = toggle.popoverTargetElement;
        menu.style.setProperty('--button-bottom', button.bottom + 'px');
        menu.style.setProperty('--button-right', button.right + 'px');
    }

    /** Use the first available size for the shortcut and keep the normal Files actions for all links. */
    function InitializeResourceDownloads(root)
    {
        const menu = root.querySelector('[data-resource-download-menu]');
        if (!menu) return;
        if (!menu.showPopover) {
            menu.parentElement.hidden = true;
            return;
        }
        const toggle = root.querySelector('[data-resource-download-toggle]');
        const links = Array.from(menu.querySelectorAll('a'));
        const files = root.querySelector('.tabs-container #files');
        InitializeResourceDownloadForms(menu);
        root.querySelector('[data-resource-download]').addEventListener('click', () => links[0].click());
        menu.addEventListener('beforetoggle', event => {
            toggle.setAttribute('aria-expanded', String(event.newState === 'open'));
            if (event.newState === 'open') PositionResourceDownloads(toggle);
        });
        root.addEventListener('click', event => {
            if (menu.contains(event.target) && event.target.closest('a')) menu.hidePopover();
        }, true);
        menu.querySelector('[data-resource-download-files]').addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            files.focus();
            files.click();
        });
        menu.parentElement.addEventListener('keydown', event => {
            if (!menu.matches(':popover-open')) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                menu.hidePopover();
                RestoreResourcePanelFocus(toggle);
            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const index = links.indexOf(document.activeElement);
                const next = event.key === 'ArrowDown' ? index + 1 : (index <= 0 ? links.length : index) - 1;
                links[next % links.length].focus();
            }
        });
    }

    /** Load a tab using the resource and search context in its link. */
    function LoadResourceContent(link, url = link.href, onLoaded = null)
    {
        const root = link.closest('.single-resource');
        LoadResourceContentPage(link, url, () => {
            root.querySelectorAll('.tabs-container .tab').forEach((tab) => tab.classList.remove('active'));
            link.classList.add('active');
            RevealResourceTab(link);
            root.querySelectorAll('[data-resource-navigation-url]').forEach((navigation) => {
                const url = new URL(navigation.dataset.resourceNavigationUrl);
                url.searchParams.set('tab', link.id);
                navigation.dataset.resourceNavigationUrl = url.href;
                if (navigation.hasAttribute('href')) navigation.href = url.href;
            });
            root.querySelectorAll('#single-resource-share-button, #single-resource-comments-button').forEach((overlay) => {
                const url = new URL(overlay.href);
                url.searchParams.set('tab', link.id);
                overlay.href = url.href;
            });
            onLoaded?.();
        });
    }

    /** Handle navigation shortcuts while a resource view covers the search results. */
    function navigate(direction, event)
    {
        const overlay = document.getElementById('viewoverlay');
        if (!overlay || !jQuery(overlay).is(':visible')) return false;

        // Consume the shortcut even at a result boundary or while the view is loading.
        // Never allow it to change the search page beneath the resource view.
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey
            || event.target.closest('[data-metadata-report-url] .Listview, [data-resource-image-panel="zoom"]')
            || event.target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"]), [role="tab"], [role="combobox"], [role="slider"], video, audio')
            || jQuery('#modal, #menu-overlay').is(':visible')) {
            return true;
        }

        event.preventDefault();
        const link = overlay.querySelector(
            '[data-resource-navigation-direction="' + direction + '"][data-resource-navigation][href]:not([aria-disabled="true"])'
        );
        if (link) link.click();
        return true;
    }

    /** Check result boundaries without delaying the initial resource view render. */
    function InitializeResourceNavigation(root)
    {
        const controls = root.querySelector('[data-resource-navigation-check]');
        if (!controls) return;

        jQuery.ajax({
            url: controls.dataset.resourceNavigationCheck,
            method: 'GET',
            headers: {'X-Modal-Request': '1'},
            dataType: 'json'
        }).done((state) => {
            controls.querySelectorAll('[data-resource-navigation-direction]').forEach((link) => {
                if (state[link.dataset.resourceNavigationDirection] !== false) return;
                link.removeAttribute('href');
                link.removeAttribute('data-resource-navigation');
                link.setAttribute('aria-disabled', 'true');
                link.setAttribute('tabindex', '-1');
            });
        }).fail((xhr) => {
            console.error('Resource navigation check failed:', xhr.status);
        }).always(() => {
            controls.removeAttribute('aria-busy');
        });
    }

    /** Reflect the selected collection's membership in every open resource header. */
    function UpdateResourceViewCollectionButtons()
    {
        const selected = document.getElementById('currentusercollection');
        document.querySelectorAll('[data-resource-collection]').forEach((button) => {
            if (selected) {
                button.dataset.collectionRef = selected.textContent.trim();
                if (typeof collection_resources !== 'undefined' && Array.isArray(collection_resources)) {
                    button.dataset.inCollection = collection_resources.some(
                        (ref) => Number(ref) === Number(button.dataset.resourceRef)
                    ) ? '1' : '0';
                }
            }
            const inCollection = button.dataset.inCollection === '1';
            const label = inCollection ? button.dataset.removeLabel : button.dataset.addLabel;
            button.classList.toggle('icon-circle-plus', !inCollection);
            button.classList.toggle('icon-circle-minus', inCollection);
            if (button.getAttribute('aria-label') !== label) button.title = label;
            button.setAttribute('aria-label', label);
            button.disabled = button.dataset.collectionPending === '1'
                || button.dataset.collectionAllowed !== '1'
                || Number(button.dataset.collectionRef) <= 0;
        });
    }

    /** Toggle membership using the existing native collection API and refresh the collection bar. */
    function InitializeResourceCollection(root)
    {
        const button = root.querySelector('[data-resource-collection]');
        if (!button) return;

        button.addEventListener('click', () => {
            UpdateResourceViewCollectionButtons();
            if (button.disabled) return;

            const resource = Number(button.dataset.resourceRef);
            const collection = Number(button.dataset.collectionRef);
            const removing = button.dataset.inCollection === '1';
            api(
                removing ? 'remove_resource_from_collection' : 'add_resource_to_collection',
                {resource, collection},
                (response) => {
                    if (response !== true) {
                        styledalert('', typeof response === 'string' ? response : button.dataset.errorLabel);
                        return;
                    }
                    if (Number(button.dataset.collectionRef) === collection) {
                        button.dataset.inCollection = removing ? '0' : '1';
                        if (typeof collection_resources !== 'undefined' && Array.isArray(collection_resources)) {
                            collection_resources = collection_resources.filter((ref) => Number(ref) !== resource);
                            if (!removing) collection_resources.push(resource);
                        }
                    }
                    jQuery('#CentralSpace').trigger(
                        removing ? 'resourceremovedfromcollection' : 'resourceaddedtocollection',
                        [[resource]]
                    );
                    CollectionDivLoad(baseurl_short + 'pages/collections.php');
                },
                JSON.parse(removing ? button.dataset.removeCsrf : button.dataset.addCsrf),
                {
                    onStart: () => {
                        button.dataset.collectionPending = '1';
                        button.setAttribute('aria-busy', 'true');
                        button.disabled = true;
                    },
                    onEnd: () => {
                        delete button.dataset.collectionPending;
                        button.removeAttribute('aria-busy');
                        UpdateResourceViewCollectionButtons();
                    }
                }
            );
        });
        UpdateResourceViewCollectionButtons();
    }

    /** Toggle the resource lock through the existing lock endpoint. */
    function InitializeResourceLock(root)
    {
        const button = root.querySelector('[data-resource-lock]');
        if (!button || button.disabled) return;

        button.addEventListener('click', () => {
            if (button.disabled) return;
            const locking = button.dataset.locked !== '1';
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            jQuery.ajax({
                url: button.dataset.lockUrl,
                method: 'POST',
                dataType: 'json',
                data: {
                    ...JSON.parse(button.dataset.lockCsrf),
                    ajax: 'true',
                    action: 'updatelock',
                    ref: Number(button.dataset.resourceRef),
                    lock: locking ? 'true' : 'false'
                }
            }).done(() => {
                button.dataset.locked = locking ? '1' : '0';
                button.classList.toggle('icon-lock', locking);
                button.classList.toggle('icon-lock-open', !locking);
                button.title = locking ? button.dataset.lockedLabel : button.dataset.lockLabel;
                button.setAttribute('aria-label', locking ? button.dataset.unlockLabel : button.dataset.lockLabel);
            }).fail((xhr) => {
                styledalert(button.dataset.errorLabel, xhr.responseJSON?.message || button.dataset.errorMessage);
            }).always(() => {
                button.disabled = false;
                button.removeAttribute('aria-busy');
            });
        });
    }

    /** Delete the confirmed resource and show the result in the page's toast area. */
    function DeleteResourceFromView(link)
    {
        if (link.getAttribute('aria-busy') === 'true' || !confirm(link.dataset.deleteConfirm)) return;

        const showFailure = () => toastNotification('Error', link.dataset.deleteError, {
            plainText: true,
            pauseOnHover: false
        });
        api(
            'delete_resource',
            {resource: Number(link.dataset.resourceRef)},
            (deleted) => {
                if (deleted !== true) {
                    showFailure();
                    return;
                }
                toastNotification('Success', link.dataset.deleteSuccess, {
                    dismissible: true,
                    plainText: true,
                    keepOnModalClose: true,
                    pauseOnHover: false
                });
                if (link.isConnected) {
                    if (link.closest('#viewoverlay')) {
                        const url = new URL(ViewOverlayReturnUrl());
                        if (url.pathname.endsWith('/pages/search.php')) {
                            CentralSpaceLoad(url.href);
                        } else {
                            ViewOverlayClose();
                        }
                    } else {
                        CentralSpaceLoad(link.dataset.deleteResultsUrl);
                    }
                }
            },
            JSON.parse(link.dataset.deleteCsrf),
            {
                onStart: () => link.setAttribute('aria-busy', 'true'),
                onEnd: () => link.removeAttribute('aria-busy'),
                onError: showFailure
            }
        );
    }

    /** Remember only the most recent visible comment from another author on this browser. */
    function initializeCommentBadge(panel, trigger) {
        const key = trigger.pathname + ':' + trigger.dataset.commentsKey;
        const refs = JSON.parse(trigger.dataset.commentRefs || '[]');
        let seen = 0;
        try {
            seen = Number(localStorage.getItem(key)) || 0;
        } catch {
            // Blocked storage still allows the current drawer to clear the badge.
        }
        trigger.dataset.unreadComments = String(refs.filter(ref => ref > seen).length);
        panel.addEventListener('resourcecommentsloaded', (event) => {
            if (panel.hidden) return;
            trigger.dataset.unreadComments = '0';
            const last = Number(event.target.dataset.lastComment);
            if (last > seen) {
                seen = last;
                try {
                    localStorage.setItem(key, String(Math.max(last, Number(localStorage.getItem(key)) || 0)));
                } catch {
                    // Storage is optional.
                }
            }
        });
    }

    /** Return to a panel's launcher without treating the return as keyboard navigation. */
    function RestoreResourcePanelFocus(trigger)
    {
        if (!trigger?.isConnected) return;
        trigger.setAttribute('data-restoring-panel-focus', '');
        trigger.focus({preventScroll: true});
        trigger.removeAttribute('data-restoring-panel-focus');
    }

    /** Bind a share or comments panel to this resource view, including AJAX loads. */
    function InitializeResourceOverlay(root, name)
    {
        const panel = root.querySelector('.single-resource-' + name);
        const trigger = root.querySelector('#single-resource-' + name + '-button');
        if (!panel || !trigger) return;
        if (name === 'comments' && trigger.dataset.commentsKey) initializeCommentBadge(panel, trigger);

        const closeButton = panel.querySelector('button');
        const content = panel.querySelector('.single-resource-' + name + '-content');
        const backdrop = root.querySelector('.single-resource-' + name + '-backdrop');
        const commentAnchor = name === 'comments' && panel.dataset.open === '1' ? window.location.hash : '';
        let request;
        let loaded = false;
        let shareSelects = jQuery();

        function destroyShareSelects() {
            if (shareSelects.length) {
                shareSelects.select2('close').select2('destroy');
                shareSelects = jQuery();
            }
        }

        function closeOverlay(restoreFocus = true) {
            destroyShareSelects();
            panel.hidden = true;
            if (backdrop) backdrop.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            if (request) {
                request.abort();
                request = null;
            }
            content.removeAttribute('aria-busy');
            if (restoreFocus) RestoreResourcePanelFocus(trigger);
        }

        function loadContent(url, method = 'GET', data) {
            content.setAttribute('aria-busy', 'true');
            request = jQuery.ajax({
                url, method, data,
                headers: {'X-Modal-Request': '1'},
                dataType: 'html'
            }).done((html) => {
                loaded = true;
                destroyShareSelects();
                jQuery(content).html(html);
                if (name === 'share' && jQuery.fn.select2) {
                    shareSelects = jQuery(content).find('select.stdwidth:is([name="access"], [name="expires"], [name="usergroup"])')
                        .not('[multiple], .select2-hidden-accessible');
                    shareSelects.select2({
                        width: '100%',
                        dropdownParent: jQuery(panel),
                        minimumResultsForSearch: 10,
                        templateResult(option, item) {
                            if (option.element?.classList.contains('optionWeekend')) item.classList.add('optionWeekend');
                            return option.text;
                        }
                    });
                    shareSelects.each(function () {
                        const label = this.labels[0];
                        if (!label) return;
                        label.id ||= this.id + '-label';
                        const control = jQuery(this).next('.select2').find('[role="combobox"]');
                        control.attr({'aria-describedby': control.attr('aria-labelledby'), 'aria-labelledby': label.id});
                    });
                }
                if (content.isConnected && /^#comment[1-9][0-9]*$/.test(commentAnchor)) {
                    content.querySelector('.CommentEntry' + commentAnchor)?.scrollIntoView({block: 'nearest'});
                }
            }).fail((xhr, status) => {
                if (status !== 'abort') {
                    if (method === 'POST' && content.querySelector('form')) {
                        let error = content.querySelector('[role="alert"]');
                        if (!error) {
                            error = document.createElement('p');
                            error.setAttribute('role', 'alert');
                            content.prepend(error);
                        }
                        error.textContent = panel.dataset.errorText;
                        error.scrollIntoView({block: 'nearest'});
                    } else {
                        content.textContent = panel.dataset.errorText;
                    }
                }
            }).always(() => {
                content.removeAttribute('aria-busy');
                request = null;
            });
        }

        if (name === 'share') {
            content.addEventListener('click', (event) => {
                const link = event.target.closest('a[data-share-edit]');
                if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                if (!request) {
                    loadContent(link.href);
                }
            });
            content.addEventListener('submit', (event) => {
                if (event.defaultPrevented || !event.target.matches('form[data-resource-share-form]')) return;
                event.preventDefault();
                if (request || !event.submitter) return;
                const data = jQuery(event.target).serializeArray();
                data.push({name: event.submitter.name, value: event.submitter.value});
                loadContent(event.target.action, 'POST', data);
            });
        }

        trigger.addEventListener('click', (event) => {
            if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (!panel.hidden) {
                closeOverlay();
                return;
            }
            panel.hidden = false;
            if (backdrop) backdrop.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            closeButton.focus();
            // Keep a Comments draft and its scroll position when the drawer is reopened.
            if (name === 'comments' && loaded) return;
            content.textContent = panel.dataset.loadingText;
            loadContent(trigger.href);
        });

        closeButton.addEventListener('click', () => closeOverlay());
        root.addEventListener('click', (event) => {
            if (!panel.hidden && !panel.contains(event.target) && !trigger.contains(event.target)) {
                const focused = document.activeElement;
                closeOverlay(event.target === backdrop || focused === document.body
                    || focused === root.closest('#viewoverlay') || panel.contains(focused));
            }
        }, true);
        root.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !event.defaultPrevented && !panel.hidden) {
                event.preventDefault();
                event.stopPropagation();
                closeOverlay();
            }
        });
        if (panel.dataset.open === '1') {
            trigger.click();
        }
    }

    /** Initialize the existing Uppy/TUS upload flow inside a resource content page. */
    function InitializeResourceContentUploader(root, onPanelComplete)
    {
        const page = root.querySelector('[data-resource-content-uploader]');
        if (!page || page.resourceUploader) return;
        const config = JSON.parse(page.dataset.resourceContentUploader);
        const singleFile = config.replace || Boolean(config.previewUrl);
        const resourceView = page.closest('.single-resource');
        const processing = new Map();
        let disposed = false;
        const transport = CreateTusUploadHandlers(() => uploader);
        const uploader = new Uppy.Uppy({
            autoProceed: false,
            restrictions: {
                maxFileSize: config.maxFileSize,
                ...(singleFile ? {maxNumberOfFiles: 1} : {}),
                ...(config.previewUrl ? {allowedFileTypes: ['.jpg', '.jpeg']} : {})
            },
            locale: {strings: config.strings},
            onBeforeUpload: transport.prepare
        });
        page.resourceUploader = uploader;
        const logField = page.querySelector('.resource-replace-upload-log textarea');
        const log = logField && CreateUploadLog(uploader, logField, config.logMessages);
        uploader.setMeta(config.meta);
        uploader.use(Uppy.Dashboard, {
            target: page.querySelector('[data-resource-upload-dashboard]'),
            inline: true,
            width: '100%',
            height: 350,
            theme: config.theme,
            showProgressDetails: true,
            proudlyDisplayPoweredByUppy: false
        });
        uploader.use(Uppy.Tus, {
            endpoint: config.endpoint,
            headers: config.headers,
            limit: config.limit,
            retryDelays: config.retryDelays,
            ...(config.chunkSize ? {chunkSize: config.chunkSize} : {}),
            withCredentials: true,
            overridePatchMethod: true,
            removeFingerprintOnSuccess: true,
            onBeforeRequest: transport.onBeforeRequest
        });
        config.plugins.forEach(name => {
            if (Uppy[name]) uploader.use(Uppy[name], {
                target: Uppy.Dashboard,
                ...(name === 'Webcam' && config.previewUrl ? {modes: ['picture'], preferredImageMimeType: 'image/jpeg'} : {}),
                ...(name !== 'Webcam' ? {companionUrl: config.companionUrl} : {})
            });
        });
        uploader.on('file-removed', transport.forget);
        uploader.on('upload-error', (file, error) => {
            transport.forget(file);
            log?.write(file, error.message || config.errorMessage);
        });
        uploader.on('upload-success', (file, response) => {
            if (disposed) return;
            file = transport.completed(file, response);
            const batch = {};
            if (!config.previewUrl) {
                Object.assign(batch, {
                    resource_type: config.resourceType,
                    upload_session: config.session,
                    collection_add: 'false'
                });
                if (config.replace) {
                    batch.replace_resource = config.resource;
                    batch.k = config.accessKey;
                    const keepOriginal = page.querySelector('[data-replace-keep-original]')?.checked ?? config.keepOriginal;
                    batch.keep_original = keepOriginal ? 'true' : '';
                    const noExif = page.querySelector('input[name="no_exif"]');
                    if (noExif) batch.no_exif = noExif.checked ? 'yes' : '';
                } else {
                    batch.alternative = config.resource;
                }
            }
            const request = jQuery.ajax({
                url: config.previewUrl || config.endpoint,
                method: 'POST',
                dataType: 'json',
                data: {
                    ...config.csrf,
                    ajax: 'true',
                    processupload: 'true',
                    file_name: file.name,
                    file_size: file.size ?? file.progress?.bytesTotal ?? '',
                    upload_temp_id: file.meta.uploadTempId ?? '',
                    key: file.meta.key ?? '',
                    ...batch
                }
            });
            // Record failures as resolved results so completion can retain the page for retry.
            processing.set(file.id, Promise.resolve(request).then(response => {
                if (response.status !== true) {
                    throw Object.assign(new Error(response.message || config.errorMessage), {responseJSON: response});
                }
                log?.result(file, response);
                if (singleFile && !disposed && page.isConnected) {
                    toastNotification('Success', config.successMessage, {plainText: true, keepOnModalClose: true});
                }
                if (singleFile && ((!disposed && page.isConnected) || resourceView?.isConnected)) {
                    onPanelComplete?.();
                }
                return true;
            }).catch(error => {
                if (!disposed) {
                    const message = error.responseJSON?.message || error.message || config.errorMessage;
                    log?.result(file, {...error.responseJSON, message});
                    uploader.info(message, 'error', 10000);
                    styledalert(config.errorTitle, message);
                }
                return false;
            }));
        });
        uploader.on('complete', async (result) => {
            if (singleFile) return;
            const results = await Promise.all(result.successful.map(file => processing.get(file.id)));
            if (disposed || !page.isConnected || result.failed.length || !results.length || results.some(value => value !== true)) return;
            LoadResourceContentPage(page, config.backUrl, null, {transition: 'close'});
        });
        // Cancel the instance when navigating to another tab, resource, or content page.
        const observer = new MutationObserver(() => {
            if (!page.isConnected) dispose();
        });
        const dispose = () => {
            if (disposed) return;
            disposed = true;
            observer.disconnect();
            uploader.destroy();
        };
        observer.observe(document.body, {childList: true, subtree: true});
        page.resourceContentCleanup = dispose;
    }

    /** Keep edit tabs in sync with fields hidden by metadata display conditions. */
    function UpdateResourceEditTabs(form)
    {
        form.querySelectorAll('[data-resource-edit-section]').forEach((section) => {
            const panels = Array.from(section.querySelectorAll('[data-segmented-panel]'));
            const populated = panels.filter(panel => Array.from(panel.querySelectorAll('.Question.field-input'))
                .some(field => !field.hidden && getComputedStyle(field).display !== 'none'));
            section.hidden = populated.length === 0;
            const controls = section.querySelector('.segmented-control-container');
            if (!controls) return;

            const tabs = Array.from(controls.querySelectorAll('[data-segmented-tab]'));
            tabs.forEach((tab) => {
                tab.hidden = !populated.some(panel => panel.id === tab.getAttribute('aria-controls'));
            });
            const visible = tabs.filter(tab => !tab.hidden);
            const selected = visible.find(tab => tab.getAttribute('aria-selected') === 'true') || visible[0];
            controls.hidden = visible.length < 2;
            tabs.forEach((tab) => {
                const active = tab === selected;
                tab.setAttribute('aria-selected', String(active));
                tab.tabIndex = active ? 0 : -1;
                const panel = section.querySelector('#' + CSS.escape(tab.getAttribute('aria-controls')));
                if (panel) panel.hidden = !active;
            });
        });
    }

    /** Connect date parts to the calendar and validate forms that submit a complete ISO date. */
    function InitializeResourceEditDates(form)
    {
        form.querySelectorAll('[data-resource-date-parts]').forEach((parts) => {
            const prefix = parts.dataset.resourceDateParts;
            const year = form.elements.namedItem(prefix + '-y');
            const month = form.elements.namedItem(prefix + '-m');
            const day = form.elements.namedItem(prefix + '-d');
            const picker = parts.querySelector('.resource-date-picker');
            const button = parts.querySelector('.resource-date-calendar-button');
            const numericParts = [...parts.querySelectorAll('.resource-date-part input')];
            const syncCompleteDate = () => {
                if (!parts.hasAttribute('data-invalid-date')) return;
                const iso = year.value + '-' + month.value.padStart(2, '0') + '-' + day.value.padStart(2, '0');
                picker.value = /^\d{4}$/.test(year.value) && month.value && day.value ? iso : '';
                const valid = !numericParts.some(input => input.value) || (picker.value !== '' && picker.validity.valid);
                day.setCustomValidity(valid ? '' : parts.dataset.invalidDate);
            };
            if (parts.matches('fieldset') && prefix === 'expires') {
                form.elements.no_expiry_date.addEventListener('change', (event) => {
                    parts.disabled = event.target.checked;
                    syncCompleteDate();
                });
            }
            for (const input of numericParts) {
                input.addEventListener('input', () => {
                    const sign = !parts.hasAttribute('data-invalid-date') && input === year && input.value.startsWith('-') ? '-' : '';
                    const digits = input.value.replace(/\D/g, '').slice(0, input === year ? 4 : 2);
                    if (input.value !== sign + digits) input.value = sign + digits;
                    syncCompleteDate();
                });
            }
            const padPart = (input) => {
                if (input !== year && /^\d$/.test(input.value)) input.value = input.value.padStart(2, '0');
            };
            parts.addEventListener('change', (event) => {
                if (numericParts.includes(event.target)) {
                    padPart(event.target);
                    syncCompleteDate();
                }
            }, true);
            form.addEventListener('submit', () => numericParts.forEach(padPart));
            if (!picker.showPicker) {
                button.hidden = true;
                picker.classList.add('resource-date-picker-fallback');
                picker.tabIndex = 0;
            }
            button.addEventListener('click', () => {
                picker.value = /^\d{4}$/.test(year.value) && Number(year.value) > 0 && month.value && day.value
                    ? year.value + '-' + month.value.padStart(2, '0') + '-' + day.value.padStart(2, '0') : '';
                picker.showPicker();
            });
            picker.addEventListener('change', () => {
                if (!picker.value && !parts.hasAttribute('data-invalid-date')) return;
                const values = picker.value ? picker.value.split('-') : ['', '', ''];
                year.value = values[0];
                month.value = values[1];
                day.value = values[2];
                // Dispatch after setting every part so validation sees a complete date.
                year.dispatchEvent(new Event('change', {bubbles: true}));
            });
        });
    }

    /** Queue field saves and refresh checksums before another request can use them. */
    function InitializeResourceEdit(form)
    {
        if (form.resourceEditFlush) return;
        InitializeResourceEditDates(form);
        const pending = new Set();
        const failures = new Map();
        const savedFields = new Map();
        const status = form.closest('.resource-edit').querySelector('.resource-edit-status');
        let active = null;
        let activeField;
        let timer;
        let feedbackTimer;
        let savingMessage = '';
        const showStatus = () => {
            status.textContent = [savingMessage, ...savedFields.values(), ...failures.values()]
                .filter(Boolean).join('\n');
        };
        const drain = () => {
            if (active) return active;
            if (!form.isConnected || pending.size === 0) {
                pending.clear();
                return Promise.resolve();
            }
            const field = pending.values().next().value;
            pending.delete(field);
            activeField = field;
            const label = form.elements.namedItem('field_' + field + '_displayed')
                ?.closest('.Question')?.querySelector('.form-input-label')?.firstChild?.textContent.trim();
            const fieldMessage = (message) => label && !message.startsWith(label + ':')
                ? label + ': ' + message : message;
            window.tinymce?.triggerSave();
            const data = new URLSearchParams(new FormData(form));
            data.set('autosave', 'true');
            data.set('autosave_field', field);
            data.set('tweak', '');
            savedFields.delete(field);
            savingMessage = fieldMessage(form.dataset.savingText);
            showStatus();
            active = new Promise((resolve) => {
                jQuery.ajax({
                    url: form.action,
                    method: 'POST',
                    data: data.toString(),
                    dataType: 'json',
                    headers: {'X-Modal-Request': '1'}
                }).done((response) => {
                    if (!form.isConnected) return;
                    Object.entries(response?.checksums || {}).forEach(([ref, checksum]) => {
                        const input = form.elements.namedItem('field_' + ref + '_checksum');
                        if (input) input.value = checksum;
                    });
                    if (response?.result !== 'SAVED') {
                        const errors = Object.values(response?.errors || {}).join('\n');
                        failures.set(field, fieldMessage(errors || form.dataset.saveErrorText));
                        return;
                    }
                    failures.delete(field);
                    savedFields.set(field, fieldMessage(form.dataset.savedText));
                    clearTimeout(feedbackTimer);
                    feedbackTimer = setTimeout(() => {
                        savedFields.clear();
                        if (form.isConnected) showStatus();
                    }, 2000);
                }).fail(() => {
                    if (!form.isConnected) return;
                    failures.set(field, fieldMessage(form.dataset.saveErrorText));
                }).always(() => {
                    savingMessage = '';
                    if (form.isConnected) showStatus();
                    resolve();
                });
            }).then(() => {
                active = null;
                activeField = undefined;
            });
            return active;
        };
        form.resourceEditFlush = async (retryFailures = false) => {
            clearTimeout(timer);
            if (retryFailures) {
                for (const field of failures.keys()) {
                    if (field !== activeField) pending.add(field);
                }
            }
            while (active || pending.size > 0) await drain();
            return failures.size === 0;
        };
        form.resourceEditAutosave = (field) => {
            if (form.dataset.autosave !== '1' || form.dataset.submitting === '1') return;
            pending.add(field);
            clearTimeout(timer);
            timer = setTimeout(() => form.resourceEditFlush(), 150);
        };
        // Shared metadata widgets call this legacy entry point from inline handlers.
        if (form.dataset.autosave === '1') window.AutoSave = AutoSave;
        form.addEventListener('keydown', (event) => {
            if (form.dataset.ctrlsToSave === '1' && (event.ctrlKey || event.metaKey)
                && event.key.toLowerCase() === 's') {
                event.preventDefault();
                form.requestSubmit();
            }
        });
    }

    /** Route shared metadata widget changes to the current resource editor. */
    function AutoSave(field)
    {
        document.querySelector('.single-resource .resource-edit-form')?.resourceEditAutosave?.(String(field));
    }

    /** Fetch the original file's metadata once per Info tab, retrying on reopen after a failed request. */
    async function LoadResourceMetadataReport(event)
    {
        const report = event.currentTarget;
        const content = report.querySelector('.Listview');
        if (!report.open || content.hasAttribute('aria-busy')) return;

        const workspace = report.closest('[data-resource-image-workspace]');
        content.setAttribute('aria-busy', 'true');
        content.textContent = workspace.dataset.loadingText;
        try {
            const response = await fetch(report.dataset.metadataReportUrl, {redirect: 'error'});
            if (!response.ok) throw new Error(response.statusText);
            const html = await response.text();
            if (!report.isConnected) return;
            content.innerHTML = html;
            // Only keep the field column if an original, FITS or new tag has a visible mapping.
            const table = content.querySelector('table.InfoTable');
            if (table && !table.querySelector('td:first-child:not([colspan], :empty)')) {
                for (const row of table.rows) {
                    if (row.cells[0].colSpan > 1) row.cells[0].colSpan--;
                    else row.deleteCell(0);
                }
            }
            report.removeEventListener('toggle', LoadResourceMetadataReport);
        } catch {
            content.textContent = workspace.dataset.errorText;
        } finally {
            content.removeAttribute('aria-busy');
        }
    }

    /** Initialise a Leaflet map once the Location panel is visible. */
    function InitializeResourceLocation(root)
    {
        const element = root.querySelector('[data-resource-location-map]');
        if (!element || element.dataset.initialized || !window.L) return;
        element.dataset.initialized = '1';
        const panel = element.closest('details');
        const form = element.closest('[data-resource-location-editor]')?.querySelector('[data-resource-content-form]');
        let map;
        function showMap() {
            if (panel && !panel.open) return;
            if (map) {
                map.invalidateSize();
                return;
            }
            const located = element.dataset.latitude !== '' && element.dataset.longitude !== '';
            const point = located
                ? [Number(element.dataset.latitude), Number(element.dataset.longitude)]
                : L.CRS.EPSG3857.unproject(L.point(Number(element.dataset.centreX), Number(element.dataset.centreY)));
            const zoom = Number(element.dataset.zoom);
            const slider = element.dataset.zoomSlider === '1' && Boolean(L.Control.Zoomslider);
            map = L.map(element, {
                scrollWheelZoom: Boolean(form),
                worldCopyJump: Boolean(form),
                zoomsliderControl: slider,
                zoomControl: !slider,
            }).setView(point, zoom);
            if (L.tileLayer.provider) {
                AddResourceLocationLayers(map, element);
            }
            const icon = window[element.dataset.markerColour + 'Icon'];
            let marker;
            const coordinateLabel = (lat, lng) => Number(lat.toFixed(6)) + ', ' + Number(lng.toFixed(6));
            function placeMarker(latLng) {
                marker?.remove();
                const options = {title: coordinateLabel(latLng.lat, latLng.lng) + ' (WGS84)'};
                if (icon) options.icon = icon;
                marker = L.marker(latLng, options).addTo(map);
            }
            if (located) placeMarker(L.latLng(point));
            L.control.scale().addTo(map);
            if (element.dataset.zoomHistory === '1' && L.control.navbar) L.control.navbar().addTo(map);
            if (!form) return;

            L.Control.geocoder?.().addTo(map);
            if (element.dataset.kmlUrl && window.omnivore) {
                window.omnivore.kml(element.dataset.kmlUrl).addTo(map);
            }
            const coordinates = form.elements.namedItem('geo-loc');
            const mapZoom = form.elements.namedItem('map-zoom');
            const updateZoom = () => { mapZoom.value = map.getZoom(); };
            updateZoom();
            map.on('zoomend', updateZoom);
            map.on('click', ({latlng}) => {
                if (form.dataset.submitting === '1' || form.dataset.saving === '1') return;
                const point = map.wrapLatLng(latlng);
                placeMarker(point);
                coordinates.value = coordinateLabel(point.lat, point.lng);
                map.panTo(point);
                if (form.dataset.locationAutosave === '1') SaveResourceLocationFromMap(form);
            });
        }
        panel?.addEventListener('toggle', showMap);
        const resize = new ResizeObserver(() => map?.invalidateSize());
        resize.observe(element);
        const cleanup = () => {
            panel?.removeEventListener('toggle', showMap);
            resize.disconnect();
            observer.disconnect();
            const oldMap = map;
            map = null;
            oldMap?.remove();
        };
        element.resourceLocationCleanup = cleanup;
        const observer = new MutationObserver(() => {
            if (!element.isConnected) cleanup();
        });
        observer.observe(document.body, {childList: true, subtree: true});
        showMap();
    }

    /** Save map clicks in order while leaving the location editor open. */
    function SaveResourceLocationFromMap(form)
    {
        const status = form.querySelector('[data-location-status]');
        const data = new URLSearchParams(new FormData(form));
        data.set('location_autosave', '1');
        form.resourceLocationSave = (form.resourceLocationSave || Promise.resolve()).then(async () => {
            if (!form.isConnected) return;
            status.textContent = form.dataset.savingText;
            try {
                await jQuery.ajax({
                    url: form.action,
                    method: 'POST',
                    data: data.toString(),
                    headers: {'X-Modal-Request': '1'},
                });
                status.textContent = form.dataset.savedText;
            } catch {
                status.textContent = form.dataset.errorText;
            }
        });
    }

    /** Use the Leaflet providers loaded by the shared header and the current resource's tile URLs. */
    function AddResourceLocationLayers(map, element)
    {
        const {dataset} = element;
        const sources = JSON.parse(dataset.layers);
        const groups = new Map();
        const layers = new Map();
        for (const source of sources) {
            let layer;
            try {
                layer = L.tileLayer.provider(source.provider, {
                    useCache: dataset.useCache === '1',
                    detectRetina: dataset.retina === '1',
                    ...source.options,
                });
            } catch (error) {
                console.error('Unable to load the resource map provider', error);
                continue;
            }
            if (source.url) layer.setUrl(source.url);
            layers.set(source.provider, layer);
            if (!groups.has(source.group)) groups.set(source.group, Object.create(null));
            const label = document.createElement('span');
            label.textContent = source.label;
            groups.get(source.group)[label.innerHTML] = layer;
        }
        let initialLayer = layers.get(dataset.provider);
        if (!initialLayer) {
            try {
                initialLayer = L.tileLayer.provider(dataset.provider, {
                    useCache: dataset.useCache === '1',
                    detectRetina: dataset.retina === '1',
                });
            } catch (error) {
                console.error('Unable to load the resource map provider', error);
                initialLayer = layers.values().next().value;
            }
        }
        initialLayer?.addTo(map);
        if ((layers.size > 1 || (layers.size === 1 && !layers.has(dataset.provider))) && L.Control.styledLayerControl) {
            const basemaps = Array.from(groups, ([name, layers]) => {
                const label = document.createElement('span');
                label.textContent = name;
                return {groupName: label.innerHTML, expanded: true, layers};
            });
            L.Control.styledLayerControl(basemaps, [], {
                container_maxHeight: Math.max(element.clientHeight - 40, 0) + 'px',
                group_maxHeight: '180px',
            }).addTo(map);
        }
    }

    /** Page an already authorised Rights list and derive the column choices from its actual headers. */
    function initializeRightsTable(controls) {
        const table = controls.closest('[data-segmented-panel]').querySelector('.rights-table');
        const [header, ...rows] = table.rows;
        const menu = controls.querySelector('.resource-log-columns-menu');
        const pager = controls.querySelector('[data-rights-pager]');
        const sizes = controls.querySelectorAll('[data-rights-size]');
        let size = Number(sizes[0].dataset.rightsSize);
        let page = 0;

        const columns = Array.from(header.cells, (cell, index) => {
            const label = document.createElement('label');
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = true;
            label.append(checkbox, ' ' + cell.textContent.trim());
            menu.append(label);
            checkbox.addEventListener('change', () => {
                for (const row of table.rows) row.cells[index].hidden = !checkbox.checked;
                const only = columns.filter(input => input.checked).length === 1;
                columns.forEach(input => { input.disabled = input.checked && only; });
            });
            return checkbox;
        });
        controls.querySelector('[data-rights-display-all]').addEventListener('click', () => {
            columns.forEach(input => { input.checked = true; input.disabled = false; });
            table.querySelectorAll('th[hidden], td[hidden]').forEach(cell => { cell.hidden = false; });
            menu.parentElement.open = false;
        });

        function showPage() {
            const pages = size ? Math.ceil(rows.length / size) : 1;
            rows.forEach((row, i) => { row.hidden = size > 0 && Math.floor(i / size) !== page; });
            sizes.forEach(button => button.setAttribute('aria-pressed', Number(button.dataset.rightsSize) === size));
            pager.hidden = pages <= 1;
            pager.querySelector('span').textContent = (page + 1) + ' / ' + pages;
            pager.querySelector('[data-step="-1"]').disabled = page === 0;
            pager.querySelector('[data-step="1"]').disabled = page + 1 >= pages;
        }
        sizes.forEach(button => button.addEventListener('click', () => {
            size = Number(button.dataset.rightsSize);
            page = 0;
            showPage();
        }));
        pager.querySelectorAll('button').forEach(button => button.addEventListener('click', () => {
            page += Number(button.dataset.step);
            showPage();
        }));
        showPage();
        controls.hidden = false;
    }

    /** Save a rating without reloading the Info tab or changing its scroll position. */
    async function SaveResourceRating(event)
    {
        event.preventDefault();
        const form = event.currentTarget;
        if (!event.submitter || form.hasAttribute('aria-busy')) return;
        const fields = new FormData(form);
        fields.set('rating', event.submitter.value);
        const status = form.querySelector('[role=status]');
        form.setAttribute('aria-busy', 'true');
        status.textContent = '';
        try {
            const {data} = await jQuery.ajax({
                url: form.action,
                method: 'POST',
                data: new URLSearchParams(fields).toString(),
                dataType: 'json',
            });
            const count = form.querySelector('#RatingCount');
            (count.querySelector('a') || count).textContent = data.count;
            const stars = form.querySelector('.resource-rating-stars');
            stars.setAttribute('aria-label', data.label);
            const remove = form.querySelector('button[value="0"]');
            stars.querySelectorAll('button').forEach(star => {
                star.classList.toggle('rated', Number(star.value) <= data.average);
                if (remove) star.setAttribute('aria-pressed', String(star === event.submitter));
            });
            if (remove) {
                if (remove === document.activeElement) stars.querySelector('button').focus();
                remove.hidden = remove === event.submitter;
            }
            status.textContent = data.message;
        } catch {
            status.textContent = form.dataset.error;
        } finally {
            form.removeAttribute('aria-busy');
        }
    }

    /** Show the selected action's form, including its optional note, and bind the submit button. */
    function InitializeResourceWorkflow(panel)
    {
        const submit = panel.querySelector('[data-workflow-submit]');
        if (!submit) return;
        const forms = panel.querySelectorAll('form[data-resource-content-form]');
        const select = (action) => {
            const id = action.dataset.workflowForm;
            forms.forEach(form => { form.hidden = form.id !== id; });
            submit.setAttribute('form', id);
            submit.textContent = action.dataset.workflowLabel;
            submit.classList.toggle('destructive', Boolean(action.dataset.workflowConfirm));
            submit.disabled = false;
        };
        panel.querySelectorAll('[data-workflow-form]').forEach(action => {
            action.addEventListener('change', () => select(action));
            if (action.value === panel.dataset.workflowSelected) {
                action.checked = true;
                select(action);
            }
        });
    }

    /** Ask before applying a destructive workflow action, with Cancel as the initial focus. */
    function ConfirmResourceWorkflow(action, cancelLabel)
    {
        return new Promise(resolve => {
            let confirmed = false;
            const dialog = jQuery('<div>').text(action.dataset.workflowConfirm).dialog({
                title: action.dataset.workflowLabel,
                modal: true,
                resizable: false,
                classes: {'ui-dialog': 'ui-corner-all no-close'},
                buttons: [
                    {text: cancelLabel, click() { dialog.dialog('close'); }},
                    {text: action.dataset.workflowLabel, click() {
                        confirmed = true;
                        dialog.dialog('close');
                    }}
                ],
                close() {
                    dialog.dialog('destroy').remove();
                    resolve(confirmed);
                }
            });
            // Let the dialog handle Escape and keep resource navigation shortcuts behind it inactive.
            dialog.dialog('widget').on('keydown keyup', event => event.stopPropagation());
        });
    }

    /** Keep usage and terms forms in Files, including links supplied by plugins. */
    function InitializeResourceDownloadForms(container)
    {
        const selector = '[data-resource-usage-downloads] :is(.resource-content-actions a, a[data-download-size])[href]';
        container.querySelectorAll(selector).forEach(link => {
            if (link.matches('.icon-eye[target="_blank"]')) return;
            if (link.origin === window.location.origin && [
                baseurl_short + 'pages/download_usage.php', baseurl_short + 'pages/terms.php'
            ].includes(link.pathname)) {
                link.removeAttribute('onclick');
                link.dataset.resourceContentLink = '';
                link.dataset.resourceContentTransition = 'open';
            }
        });
    }

    /** Initialise the loaded tab and synchronise the status chip with its saved workflow state. */
    function InitializeResourceContentControls(root)
    {
        const closed = root.querySelector('.single-resource-content [data-workflow-close]');
        if (closed) {
            const message = document.createTextNode(closed.textContent);
            ViewOverlayClose();
            styledalert('', message);
            return;
        }
        root.querySelectorAll('[data-rights-controls][hidden]').forEach(initializeRightsTable);
        const status = root.querySelector('.single-resource-content template[data-resource-header-status]');
        if (status) {
            root.querySelector('.single-resource-header-card-status')
                ?.replaceWith(status.content.firstElementChild);
            status.remove();
        }
        const workflow = root.querySelector('.single-resource-content .resource-workflow');
        if (workflow) InitializeResourceWorkflow(workflow);
        root.querySelector('.single-resource-content [data-workflow-feedback]')?.focus();
        InitializeResourceLocation(root);
        root.querySelector('[data-metadata-report-url]')?.addEventListener('toggle', LoadResourceMetadataReport);
        root.querySelector('.resource-view-rating form')?.addEventListener('submit', SaveResourceRating);
        InitializeResourceContentUploader(root);
        const filesBack = root.querySelector('[data-resource-files-back]');
        if (filesBack) filesBack.href = root.querySelector('.tabs-container #files').href;
        InitializeResourceDownloadForms(root.querySelector('.single-resource-content'));
        root.querySelectorAll('[data-view-media]').forEach(link => {
            const type = link.dataset.viewMedia;
            const player = document.createElement(type.startsWith('audio/') ? 'audio' : 'video');
            if (!player.canPlayType(type)) link.remove();
        });
        root.querySelectorAll('.resource-rights-editor form').forEach(InitializeResourceEditDates);
        root.querySelectorAll('.resource-edit-form').forEach((form) => {
            InitializeResourceEdit(form);
            if (form.dataset.tabsInitialized === '1') return;
            form.dataset.tabsInitialized = '1';
            UpdateResourceEditTabs(form);
            const observer = new MutationObserver((changes) => {
                if (changes.some(change => change.target.matches('.Question.field-input'))) {
                    UpdateResourceEditTabs(form);
                }
            });
            observer.observe(form, {subtree: true, attributes: true, attributeFilter: ['style', 'hidden', 'class']});
        });
        if (root.querySelector('[data-resource-preview-refresh]')) {
            root.querySelectorAll('.single-resource-preview img').forEach((preview) => {
                const url = new URL(preview.src, window.location.href);
                url.searchParams.set('v', String(Date.now()));
                preview.src = url.href;
            });
        }
        root.querySelectorAll('.single-resource-content .TableNav [onkeydown]').forEach((control) => {
            control.setAttribute('onkeydown', control.getAttribute('onkeydown').replace(
                /\b(?:CentralSpaceLoad|ModalLoad)\(/g,
                'LoadResourceContentPage(this, '
            ));
        });
    }

    /** Slide to or from the panel's desktop launcher side at every viewport width. */
    function slideResourcePanel(panel, opening, fill = 'none')
    {
        if (!panel || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return null;
        const edge = {transform: panel.dataset.resourceSlideSide === 'left' ? 'translateX(-100%)' : 'translateX(100%)'};
        const centre = {transform: 'translateX(0)'};
        return panel.animate(opening ? [edge, centre] : [centre, edge], {duration: 220, easing: 'ease-in-out', fill});
    }

    /** Load a page or form into resource content, with optional slide navigation. */
    function LoadResourceContentPage(source, url = source.href, onLoaded = null, options = {})
    {
        const root = source.closest('.single-resource');
        const content = root?.querySelector('.single-resource-content');
        // A tab change must not supersede the action's status update or loss-of-access response.
        if (!content || root.inert) return false;

        const submittedForm = source.matches('form[data-resource-content-form]') && options.method === 'POST'
            ? source : null;
        if (submittedForm?.dataset.saving === '1') return false;
        const refreshView = submittedForm?.matches('.resource-workflow form, [data-log-revert]');
        if (refreshView) root.inert = true;
        const submitButtons = submittedForm
            ? Array.from(submittedForm.elements).filter(button => button.type === 'submit' && !button.disabled)
            : [];
        if (submittedForm) {
            submittedForm.dataset.saving = '1';
            submitButtons.forEach(button => { button.disabled = true; });
        }

        const request = Number(content.dataset.contentRequest || 0) + 1;
        content.dataset.contentRequest = String(request);
        content.setAttribute('aria-busy', 'true');
        content.resourceContentAnimation?.cancel();
        const previousFocus = document.activeElement;
        const transition = options.transition || source.dataset.resourceContentTransition;
        const animate = async (opening) => {
            const panel = content.querySelector(':scope > .resource-content') ?? content.firstElementChild;
            const animation = slideResourcePanel(panel, opening, 'forwards');
            if (!animation) return;
            content.resourceContentAnimation = animation;
            await animation.finished.catch(() => {});
            animation.cancel();
            if (content.resourceContentAnimation === animation) delete content.resourceContentAnimation;
        };
        jQuery.ajax({
            url,
            method: options.method || 'GET',
            data: options.data,
            ...(options.data instanceof FormData ? {processData: false, contentType: false} : {}),
            headers: {'X-Modal-Request': '1', 'X-Resource-Content': '1'},
            dataType: 'html'
        }).done(async (html, status, xhr) => {
            try {
                if (!root.isConnected || Number(content.dataset.contentRequest) !== request
                    || !root.contains(content)) return;
                if (refreshView && xhr.getResponseHeader('X-Resource-View') === '1') {
                    // The saved resource may have a different title, preview, access or available actions.
                    const container = jQuery(root.parentElement);
                    jQuery(root).replaceWith(html);
                    container.trigger('CentralSpaceLoaded', [{url}]);
                    return;
                }
                if (xhr?.getResponseHeader('Content-Type')?.includes('application/json')) {
                    const response = JSON.parse(html);
                    if (response.redirecturl) {
                        LoadResourceContentPage(source, response.redirecturl, onLoaded, {transition: response.transition});
                        return;
                    }
                }
                if (transition === 'close') await animate(false);
                if (!root.isConnected || Number(content.dataset.contentRequest) !== request
                    || !root.contains(content)) return;
                content.querySelectorAll('[data-resource-content-uploader]').forEach(page => page.resourceContentCleanup?.());
                content.querySelector('[data-resource-location-map]')?.resourceLocationCleanup?.();
                // Keep legacy plugin panels and their listeners when replacing tab content.
                const editorScroll = ':scope > .resource-edit > .resource-edit-scroll';
                const customPanels = content.querySelector(':scope > [data-resource-custom-panels]')
                    ?? content.querySelector(editorScroll)?.querySelector(':scope > [data-resource-custom-panels]');
                customPanels?.remove();
                jQuery(content).html(html);
                if (customPanels) {
                    (content.querySelector(editorScroll) ?? content).append(customPanels);
                }
                content.dataset.contentUrl = url;
                content.scrollTop = 0;
                // In the stacked layout the preview and tab content share the scroll area.
                const workspace = content.closest('[data-resource-image-workspace]');
                if (workspace && workspace.scrollTop > content.offsetTop) workspace.scrollTop = content.offsetTop;
                InitializeResourceContentControls(root);
                if (transition === 'open') await animate(true);
                if (!root.isConnected || Number(content.dataset.contentRequest) !== request) return;
                if (transition === 'open' && (document.activeElement === previousFocus || document.activeElement === document.body)) {
                    content.querySelector('.resource-rights-editor h1, [data-resource-log-entry] h1')?.focus({preventScroll: true});
                }
                if (source.dataset.logBack) {
                    content.querySelector('#resource-log-' + source.dataset.logBack + ' a')?.focus();
                }
                onLoaded?.();
            } finally {
                if (Number(content.dataset.contentRequest) === request) content.removeAttribute('aria-busy');
            }
        }).fail((xhr) => {
            if (root.isConnected && root.contains(content) && Number(content.dataset.contentRequest) === request) {
                content.removeAttribute('aria-busy');
                if (submittedForm?.hasAttribute('data-log-revert') && [409, 422].includes(xhr.status)) {
                    const error = document.createElement('p');
                    error.setAttribute('role', 'alert');
                    error.textContent = xhr.responseText;
                    submittedForm.replaceWith(error);
                } else {
                    if (refreshView && [403, 404].includes(xhr.status)) ViewOverlayClose();
                    styledalert('', xhr.statusText);
                }
            }
        }).always(() => {
            if (!submittedForm) return;
            if (refreshView) root.inert = false;
            delete submittedForm.dataset.saving;
            delete submittedForm.dataset.submitting;
            submitButtons.forEach(button => { button.disabled = false; });
        });
        return false;
    }

    /** Refresh the matching resource's visible info content after its edit modal closes. */
    function RefreshResourceInfoOnModalClose(event, detail)
    {
        if (!detail?.url) return;
        const editUrl = new URL(detail.url, window.location.href);
        if (!editUrl.pathname.endsWith('/pages/edit.php')) return;

        document.querySelectorAll('.single-resource .tabs-container .tab.active[id="info"]').forEach((link) => {
            const infoUrl = new URL(link.href, window.location.href);
            if (infoUrl.searchParams.get('ref') === editUrl.searchParams.get('ref')) {
                LoadResourceContentPage(link);
            }
        });
    }

    /** Fit the application page to its tool frame while retaining its scripts and forms. */
    function fitResourcePanelFrame(doc)
    {
        const central = doc?.getElementById('CentralSpace');
        if (central) {
            central.classList.add('resource-image-frame-content');
            for (let node = central.parentElement; node; node = node.parentElement) {
                node.classList.add('resource-image-frame-path');
            }
            const style = doc.createElement('style');
            // jQuery UI places toolbar tooltips directly under the frame's body.
            style.textContent = '.resource-image-frame-path > :not(.resource-image-frame-path,'
                + '.resource-image-frame-content,.resource-view-tooltip){display:none!important}'
                + '.resource-image-frame-path,.resource-image-frame-content{width:100%!important;'
                + 'min-width:0!important;margin:0!important;padding:0!important;position:static!important;'
                + 'float:none!important;box-sizing:border-box}';
            doc.head.append(style);
        }
        return central;
    }

    /** Open the authorised preview or tile pyramid inside the preview panel. */
    function CreateResourceZoomViewer(panel, button)
    {
        const content = panel.querySelector('.resource-image-panel-content');
        const source = JSON.parse(button.dataset.zoomSource);
        if (source.tileUrl) {
            source.getTileUrl = (level, x, y) => {
                const url = new URL(source.tileUrl);
                url.searchParams.set('tile_region', '1');
                url.searchParams.set('tile_scale', 2 ** (source.maxLevel - level));
                url.searchParams.set('tile_col', x);
                url.searchParams.set('tile_row', y);
                return url.href;
            };
        }
        content.replaceChildren();
        const viewer = OpenSeadragon({
            element: content,
            hash: panel.id,
            prefixUrl: button.dataset.zoomLibrary + '/images/',
            degrees: Number(button.dataset.zoomDegrees),
            tileSources: source,
            showFullPageControl: document.fullscreenEnabled
        });
        // OpenSeadragon's full-page mode detaches the overlay. Keep it and the close button mounted.
        if (viewer.fullPageButton) {
            viewer.fullPageButton.removeAllHandlers('release');
            viewer.fullPageButton.addHandler('release', () => {
                const toggle = document.fullscreenElement === panel ? document.exitFullscreen() : panel.requestFullscreen();
                toggle.catch(error => console.warn('Zoom fullscreen unavailable', error));
            });
        }
        return viewer;
    }

    /** Bind image tool panels, retaining each linked page's request and permission handling. */
    function InitializeResourceImagePanels(root)
    {
        const workspace = root.querySelector('[data-resource-image-workspace]');
        if (!workspace) return;
        const previewPane = workspace.querySelector('.single-resource-preview');
        const preview = workspace.querySelector('.preview-image-container');
        const rail = workspace.querySelector('.resource-image-tool-rail');
        const tabContent = workspace.querySelector('.single-resource-content');
        const pdfPanel = workspace.querySelector('[data-resource-image-panel="annotations-pdf"]');
        let pdfLauncher;
        let tabWasInert = false;
        let refreshAfterUpload = false;
        let refreshAfterToolSave = false;
        let active, trigger, request, animation, zoomViewer;
        let previewScroll = 0;
        let revision = 0;
        let previewMedia;
        let previewRequest, previewTimer;
        let previewRevision = 0;

        const positionOverlay = () => {
            const bounds = workspace.getBoundingClientRect();
            const edge = previewPane.getBoundingClientRect().right;
            workspace.style.setProperty('--resource-image-overlay-left', (edge - bounds.left) + 'px');
            const mediaSize = previewMedia?.getBoundingClientRect();
            const size = mediaSize?.width && mediaSize.height ? mediaSize : preview.getBoundingClientRect();
            preview.style.setProperty('--resource-image-preview-width', size.width + 'px');
            preview.style.setProperty('--resource-image-preview-height', size.height + 'px');
        };
        const resizeObserver = new ResizeObserver(positionOverlay);
        resizeObserver.observe(workspace);
        resizeObserver.observe(previewPane);
        // Size the first slide immediately, then expand the loaded image from the preview.
        preview.addEventListener('click', event => {
            if (!event.target.closest(lightboxButton)) return;
            expandedResource = root;
            const image = preview.querySelector(':scope > img:first-child');
            if (!image || jQuery('#lightbox').is(':visible')) return;
            const from = image.getBoundingClientRect();
            if (!from.width || !from.height || !window.lightbox) return;
            const box = document.querySelector('#lightbox .lb-outerContainer');
            if (!box) return;
            const duration = lightbox.options.resizeDuration;
            const events = 'lightbox:change lightbox:close';
            const show = event => {
                jQuery(document).off(events, show);
                lightbox.option({resizeDuration: duration});
                box.style.visibility = '';
                if (event.type !== 'lightbox:change' || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                const to = box.getBoundingClientRect();
                if (!to.width || !to.height) return;
                const x = from.left - to.left;
                const y = from.top - to.top;
                box.animate([
                    {transform: `translate(${x}px, ${y}px) scale(${from.width / to.width}, ${from.height / to.height})`},
                    {transform: 'none'}
                ], {duration, easing: 'ease-out'});
            };
            box.style.visibility = 'hidden';
            lightbox.option({resizeDuration: 0});
            jQuery(document).on(events, show);
        });

        // A plugin can put its own reveal control before the image. Keep that control and document links intact.
        const bindLightbox = () => {
            const image = preview.querySelector(':scope > img:first-child');
            const button = preview.querySelector(lightboxButton);
            if (!image || !button) return;

            // Reuse the authorised toolbar link without adding a duplicate image to the album.
            image.setAttribute('role', 'button');
            image.setAttribute('aria-label', button.getAttribute('aria-label'));
            image.tabIndex = 0;
            image.addEventListener('click', () => {
                // The preview may have refreshed while Lightbox was open.
                jQuery(document).one('lightbox:close', () => previewMedia?.focus({preventScroll: true}));
                button.click();
            });
            image.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                if (!event.repeat) image.click();
            });
        };
        const observeMedia = () => {
            if (previewMedia) resizeObserver.unobserve(previewMedia);
            previewMedia = preview.querySelector(
                ':scope > img, :scope > .resource-document-preview > img, :scope > .videojscontent'
            );
            if (previewMedia) resizeObserver.observe(previewMedia);
            bindLightbox();
        };
        observeMedia();

        const refreshPreview = (delay = 1000) => {
            const current = ++previewRevision;
            clearTimeout(previewTimer);
            previewRequest?.abort();
            if (!root.isConnected) return;
            const retry = () => {
                if (current === previewRevision && root.isConnected) {
                    previewTimer = setTimeout(() => refreshPreview(Math.min(delay * 2, 30000)), delay);
                }
            };
            previewRequest = jQuery.ajax({
                url: workspace.dataset.resourceViewUrl,
                data: {preview_only: 'true'},
                headers: {'X-Modal-Request': '1'},
                dataType: 'html'
            }).done(async (html, status, xhr) => {
                if (xhr.status === 202) { retry(); return; }
                if (xhr.getResponseHeader('X-Resource-Preview') !== 'ready') return;
                const media = jQuery(jQuery.parseHTML(html, document, true));
                const image = media.filter('img')[0] || media.filter('.resource-document-preview').find('img')[0];
                if (image) {
                    // Same-second replacements can have the same file modification timestamp.
                    const url = new URL(image.src);
                    if (url.origin === window.location.origin) {
                        url.searchParams.set('v', String(Date.now()));
                        image.src = url.href;
                    }
                    try { await image.decode(); } catch { retry(); return; }
                }
                if (current !== previewRevision || !root.isConnected) return;
                preview.querySelectorAll('.video-js').forEach(el => window.videojs?.getPlayer(el.id)?.dispose());
                jQuery(preview).contents().not('.preview-image-toolbar, [data-resource-image-preview]').remove();
                jQuery(preview).children('.preview-image-toolbar').before(media);
                InitializeResourcePreviewPlayers(preview);
                observeMedia();
                positionOverlay();
            }).fail((xhr, status) => {
                if (status !== 'abort' && (xhr.status === 0 || xhr.status >= 500)) retry();
            });
        };
        if (root.hasAttribute('data-refresh-upload-preview')) refreshPreview();

        const animate = async (opening) => {
            animation?.cancel();
            const current = slideResourcePanel(active.closest('.resource-image-panel-group'), opening);
            if (!current) return;
            animation = current;
            await current.finished.catch(() => {});
            if (animation === current) animation = null;
        };
        // Compare submitted values so reverting a field also clears its warning.
        const toolFormState = (container) => {
            const values = new URLSearchParams();
            container.querySelectorAll('form').forEach(form => {
                for (const [name, value] of new FormData(form)) {
                    if (typeof value !== 'string') {
                        if (value.name) values.append(name, JSON.stringify([value.name, value.size, value.lastModified]));
                    } else if (value !== '') {
                        values.append(name, value);
                    }
                }
            });
            values.sort();
            return values.toString();
        };
        let parentTool, pendingTool, toolFormChanged;
        const trackToolForm = (container) => {
            const initial = toolFormState(container);
            toolFormChanged = () => toolFormState(container) !== initial;
        };
        const restoreTool = () => {
            if (!parentTool) return;
            const {content, controls, media, painted, pressed, link, url} = parentTool;
            jQuery(content).empty().append(controls);
            jQuery(preview.querySelector('[data-resource-image-preview]')).remove();
            jQuery(preview).append(media);
            preview.classList.toggle('resource-image-editor-active', painted || !!media.find('#cropimage')[0]?.naturalWidth);
            pressed.forEach(button => button.setAttribute('aria-pressed', 'true'));
            link.removeAttribute('aria-current');
            active.removeAttribute('aria-busy');
            active.dataset.url = url;
            toolFormChanged = parentTool.formChanged;
            parentTool = null;
        };
        const clearEditor = () => {
            restoreTool();
            toolFormChanged = null;
            const editor = preview.querySelector('[data-resource-image-preview]');
            jQuery(editor).remove();
            rail.querySelector('[data-resource-image-tools]')?.remove();
            rail.hidden = true;
            preview.classList.remove('resource-image-editor-active');
        };
        const showPanel = () => {
            if (!active.hidden) return;
            const focused = document.activeElement;
            const focusPanel = !trigger.hasAttribute('aria-busy') || focused === trigger
                || focused === document.body || tabContent.contains(focused);
            previewScroll = workspace.scrollTop;
            active.hidden = false;
            if (active.closest('.resource-image-panels')) {
                tabContent.inert = true;
                workspace.classList.add('resource-image-panel-open');
            }
            workspace.scrollTop = 0;
            positionOverlay();
            trigger.removeAttribute('aria-busy');
            trigger.setAttribute('aria-expanded', 'true');
            if (focusPanel) active.querySelector('[data-resource-image-panel-close]').focus();
        };
        // The export form covers the content tab while the annotation canvas remains interactive.
        const closeAnnotationPdf = (restoreFocus) => {
            if (!pdfPanel || pdfPanel.hidden) return false;
            pdfPanel.hidden = true;
            pdfPanel.querySelector('.resource-image-panel-content').replaceChildren();
            workspace.classList.remove('resource-image-panel-open');
            tabContent.inert = tabWasInert;
            pdfLauncher?.setAttribute('aria-expanded', 'false');
            if (restoreFocus) RestoreResourcePanelFocus(pdfLauncher);
            return true;
        };
        const bindAnnotationPdf = (doc) => {
            pdfLauncher = doc?.querySelector('[data-annotations-pdf]');
            if (!pdfLauncher || !pdfPanel) return;
            pdfLauncher.setAttribute('aria-expanded', String(!pdfPanel.hidden));
            pdfLauncher.addEventListener('click', event => {
                if (event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                if (closeAnnotationPdf(true)) return;
                const url = new URL(pdfLauncher.href);
                url.searchParams.set('resource_image_panel', 'annotations-pdf');
                const frame = document.createElement('iframe');
                frame.title = pdfPanel.getAttribute('aria-label');
                frame.addEventListener('load', () => {
                    if (!frame.isConnected) return;
                    const pdf = frame.contentDocument;
                    fitResourcePanelFrame(pdf);
                    pdf?.addEventListener('keydown', event => {
                        if (event.key === 'Escape' && !event.defaultPrevented) {
                            event.preventDefault();
                            closeAnnotationPdf(true);
                        }
                    });
                });
                frame.src = url.href;
                pdfPanel.querySelector('.resource-image-panel-content').append(frame);
                pdfPanel.hidden = false;
                workspace.classList.add('resource-image-panel-open');
                positionOverlay();
                tabContent.inert = true;
                pdfLauncher.setAttribute('aria-expanded', 'true');
                pdfPanel.querySelector('[data-resource-image-panel-close]').focus();
                slideResourcePanel(pdfPanel.parentElement, true);
            });
        };
        const openZoom = async (panel, button) => {
            const current = revision;
            const failed = () => {
                if (current !== revision) return;
                zoomViewer?.destroy();
                zoomViewer = null;
                panel.querySelector('.resource-image-panel-content').textContent = workspace.dataset.errorText;
            };
            try {
                if (!window.OpenSeadragon) {
                    zoomLibrary ??= jQuery.getScript(button.dataset.zoomLibrary + '/openseadragon.min.js');
                    await zoomLibrary;
                }
                if (current !== revision || !root.isConnected) return;
                zoomViewer = CreateResourceZoomViewer(panel, button);
                zoomViewer.addHandler('open-failed', failed);
            } catch {
                zoomLibrary = null;
                failed();
            }
        };
        const clearPanel = () => {
            closeAnnotationPdf(false);
            pdfLauncher = null;
            request?.abort();
            request = null;
            pendingTool = null;
            clearEditor();
            if (active) {
                if (document.fullscreenElement === active) document.exitFullscreen();
                zoomViewer?.destroy();
                zoomViewer = null;
                const wasVisible = !active.hidden;
                active.hidden = true;
                active.removeAttribute('aria-busy');
                jQuery(active.querySelector('.resource-image-panel-content')).empty();
                workspace.classList.remove('resource-image-panel-open');
                tabContent.inert = tabWasInert;
                if (wasVisible) workspace.scrollTop = previewScroll;
            }
            trigger?.removeAttribute('aria-busy');
            trigger?.setAttribute('aria-expanded', 'false');
        };
        const close = async (refresh = refreshAfterUpload || refreshAfterToolSave) => {
            if (!active) return;
            const closing = ++revision;
            request?.abort();
            if (!active.hidden) await animate(false);
            if (closing !== revision) return;
            const focused = document.activeElement;
            const restoreFocus = active.contains(focused) || rail.contains(focused)
                || preview.querySelector('[data-resource-image-preview]')?.contains(focused)
                || focused === document.body || focused === trigger;
            const tab = root.querySelector('.tabs-container .tab.active');
            clearPanel();
            active = null;
            const refreshPreviewAfterUpload = refreshAfterUpload;
            refreshAfterUpload = false;
            refreshAfterToolSave = false;
            if (restoreFocus && !refresh) RestoreResourcePanelFocus(trigger);
            if (refresh && root.isConnected) {
                const url = new URL(workspace.dataset.resourceViewUrl, window.location.href);
                if (tab) url.searchParams.set('tab', tab.id);
                if (refreshPreviewAfterUpload) url.searchParams.set('refresh_preview', 'true');
                ViewOverlayLoad(url.href);
            }
        };
        const load = (source, href = source.href || source.action, opening = false, onLoaded) => {
            if (!active) return false;
            const url = new URL(href, active.dataset.url || window.location.href);
            if (url.origin !== window.location.origin) return false;
            if (url.pathname.endsWith('/pages/view.php')) {
                close(true);
                return false;
            }
            const panel = active;
            const toolLink = source.closest('[data-resource-image-tool-page]');
            const parentUrl = panel.dataset.url;
            pendingTool = toolLink;
            url.searchParams.set('resource_image_panel', panel.dataset.resourceImagePanel);
            const content = panel.querySelector('.resource-image-panel-content');
            const current = ++revision;
            request?.abort();
            if (!toolLink) panel.dataset.url = url.href;
            panel.setAttribute('aria-busy', 'true');
            // Freeze the outgoing draft while a confirmed switch is loading.
            const outgoing = toolLink || onLoaded
                ? [content, preview.querySelector('[data-resource-image-preview]')].filter(Boolean) : [];
            const setOutgoingInert = value => outgoing.forEach(element => { element.inert = value; });
            setOutgoingInert(true);
            const enterTool = (frame) => {
                if (toolLink) {
                    const controls = jQuery(content).contents().not(frame || []);
                    const media = jQuery(preview.querySelector('[data-resource-image-preview]'));
                    if (parentTool) {
                        controls.remove();
                        media.remove();
                        parentTool.link.removeAttribute('aria-current');
                        parentTool.link = toolLink;
                    } else {
                        parentTool = {
                            content, link: toolLink, url: parentUrl, formChanged: toolFormChanged,
                            controls: controls.detach(), media: media.detach(),
                            pressed: rail.querySelectorAll('button[aria-pressed="true"]'),
                            painted: preview.classList.contains('resource-image-editor-active')
                        };
                    }
                    toolFormChanged = null;
                    preview.classList.remove('resource-image-editor-active');
                    parentTool.pressed.forEach(button => button.setAttribute('aria-pressed', 'false'));
                    panel.dataset.url = url.href;
                    toolLink.setAttribute('aria-current', 'page');
                } else {
                    clearEditor();
                }
            };
            if (panel.dataset.loadMode === 'frame' || toolLink?.hasAttribute('data-resource-image-tool-frame')) {
                const frame = document.createElement('iframe');
                if (toolLink) {
                    // Keep the outgoing tool painted until the incoming document has its panel styles.
                    frame.hidden = true;
                    request = {abort: () => {
                        frame.remove();
                        setOutgoingInert(false);
                    }};
                    url.searchParams.set('resource_tool_frame', 'true');
                } else {
                    enterTool();
                }
                url.searchParams.delete('ajax');
                url.searchParams.delete('modal');
                frame.title = toolLink?.getAttribute('aria-label') || panel.getAttribute('aria-label');
                frame.addEventListener('load', () => {
                    if (!frame.isConnected || active !== panel) return;
                    if (current !== revision && (frame.hidden || pendingTool || parentTool?.link !== toolLink)) return;
                    const doc = frame.contentDocument;
                    if (doc && frame.contentWindow.location.pathname.endsWith('/pages/view.php')) {
                        close(true);
                        return;
                    }
                    if (doc) frame.contentWindow.ViewOverlayLoad = () => { close(true); return false; };
                    const central = fitResourcePanelFrame(doc);
                    if (panel.dataset.resourceImagePanel === 'annotations') bindAnnotationPdf(doc);
                    if (frame.hidden) {
                        enterTool(frame);
                        frame.hidden = false;
                        setOutgoingInert(false);
                        request = null;
                        pendingTool = null;
                    }
                    if (!pendingTool) panel.removeAttribute('aria-busy');
                    showPanel();
                    if (toolLink && doc) {
                        trackToolForm(central || doc);
                        if (doc.querySelector('[data-resource-image-tool-saved]')) refreshAfterToolSave = true;
                    }
                    doc?.addEventListener('keydown', (event) => {
                        if (event.key === 'Escape' && !event.defaultPrevented) {
                            event.preventDefault();
                            if (!closeAnnotationPdf(true) && (!editorChanged() || confirmDiscard())) close();
                        }
                    });
                    if (opening) {
                        opening = false;
                        animate(true);
                    }
                });
                frame.src = url.href;
                if (toolLink) content.append(frame);
                else content.replaceChildren(frame);
                return false;
            }
            url.searchParams.set('ajax', 'true');
            url.searchParams.set('resource_image_panel', panel.dataset.resourceImagePanel);
            const form = source instanceof HTMLFormElement ? source : null;
            const method = form?.method.toUpperCase() || 'GET';
            const data = form ? new FormData(form) : null;
            if (form && method === 'GET') {
                data.forEach((value, name) => url.searchParams.set(name, value));
            }
            const showLoadError = () => {
                showPanel();
                const error = document.createElement('p');
                error.setAttribute('role', 'alert');
                error.textContent = workspace.dataset.errorText;
                content.prepend(error);
            };
            request = jQuery.ajax({
                url: url.href,
                method,
                ...(method === 'POST' ? {data, processData: false, contentType: false} : {}),
                headers: {'X-Modal-Request': '1'},
                dataType: 'html'
            }).done((html, status, xhr) => {
                if (current !== revision || !root.isConnected) return;
                if (xhr.getResponseHeader('Content-Type')?.includes('application/json')) {
                    try {
                        const response = JSON.parse(html);
                        if (response?.resourceImagePanelComplete) {
                            if (panel.dataset.resourceImagePanel === 'upload') refreshAfterUpload = true;
                            close(true);
                        } else if (response?.redirecturl) load(source, response.redirecturl, opening);
                        else showLoadError();
                    } catch {
                        showLoadError();
                    }
                    return;
                }
                enterTool();
                jQuery(content).html(html);
                const firstTool = opening && content.querySelector('[data-open-first-tool] [data-resource-image-tool-page]');
                const openingFrame = firstTool && firstTool.hasAttribute('data-resource-image-tool-frame');
                if (!openingFrame) showPanel();
                const editor = content.querySelector('[data-resource-image-preview]');
                if (editor) {
                    preview.append(editor);
                    const image = editor.querySelector('#cropimage');
                    if (image) {
                        const fit = async () => {
                            if (!image.naturalWidth) return;
                            if (!editor.querySelector('.cropper-container')) {
                                const box = editor.getBoundingClientRect();
                                const scale = Math.min(box.width / image.naturalWidth, box.height / image.naturalHeight);
                                image.style.width = image.naturalWidth * scale + 'px';
                                image.style.height = image.naturalHeight * scale + 'px';
                            }
                            // Keep the original painted until the replacement can be drawn in the same frame.
                            try {
                                await image.decode();
                            } catch {
                                return;
                            }
                            if (editor.parentElement === preview) {
                                preview.classList.add('resource-image-editor-active');
                            }
                        };
                        image.addEventListener('load', fit);
                        if (image.complete) fit();
                    } else {
                        preview.classList.add('resource-image-editor-active');
                    }
                }
                const tools = content.querySelector('[data-resource-image-tools]');
                if (tools) {
                    rail.append(tools);
                    rail.hidden = false;
                }
                if (panel.dataset.resourceImagePanel === 'edit') {
                    trackToolForm(content);
                    if (onLoaded) {
                        // Transform initialises its default action and crop page on document ready.
                        jQuery(() => {
                            if (current === revision && panel.isConnected) onLoaded();
                        });
                    }
                }
                InitializeResourceContentUploader(content, async () => {
                    refreshPreview();
                    if (current !== revision) return;
                    refreshAfterUpload = true;
                    await new Promise(resolve => setTimeout(resolve, 1200));
                    if (current === revision && root.isConnected && !content.querySelector('.resource-replace-upload-log[open]')) {
                        close();
                    }
                });
                if (opening) {
                    if (!openingFrame) animate(true);
                    if (firstTool) load(firstTool, firstTool.href, openingFrame);
                }
            }).fail((xhr, status) => {
                if (current !== revision || status === 'abort') return;
                showLoadError();
            }).always(() => {
                setOutgoingInert(false);
                if (current === revision) {
                    pendingTool = null;
                    panel.removeAttribute('aria-busy');
                }
            });
            return false;
        };

        const editorChanged = () => {
            if (active?.dataset.resourceImagePanel !== 'edit') return false;
            const content = active.querySelector('.resource-image-panel-content');
            return !content.dispatchEvent(new Event('resource-image-tool-check', {cancelable: true})) || toolFormChanged?.();
        };
        const confirmDiscard = () => window.confirm(workspace.dataset.discardToolChanges);
        const openAfterDiscard = (control) => {
            // Regenerate the clean Transform preview before opening the other editor.
            load(trigger, active.dataset.url, false, () => {
                Array.from(rail.querySelectorAll('[data-resource-image-tool-page]'))
                    .find(link => link.href === control.href)?.click();
            });
            pendingTool = control;
        };

        root.resourceImagePanels = {load, close};
        root.addEventListener('click', (event) => {
            if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const railControl = event.target.closest('[data-resource-image-tools] :is(button, a)');
            if (railControl && active) {
                if (pendingTool) {
                    const cancelSwitch = railControl === pendingTool || railControl === parentTool?.link;
                    ++revision;
                    request?.abort();
                    pendingTool = null;
                    active.removeAttribute('aria-busy');
                    if (cancelSwitch) {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        return;
                    }
                }
                const pageButton = railControl.matches('[data-image-crop-tool], [data-image-adjustments-tool]');
                const pluginLink = railControl.hasAttribute('data-resource-image-tool-page');
                if ((parentTool || pluginLink) && editorChanged()) {
                    const discard = confirmDiscard();
                    if (!discard || (!parentTool && active.querySelector('#imagetools_form'))) {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        if (discard) openAfterDiscard(railControl);
                        return;
                    }
                }
                const toggled = railControl === parentTool?.link;
                const returningToOpenPage = parentTool && pageButton && Array.from(parentTool.pressed).includes(railControl);
                if (!pluginLink || toggled) restoreTool();
                if (returningToOpenPage) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    return;
                }
                if (pluginLink) {
                    event.preventDefault();
                    if (!toggled) load(railControl);
                    return;
                }
            }
            const button = event.target.closest('[data-resource-image-panel-target]');
            if (button) {
                const panel = Array.from(workspace.querySelectorAll('[data-resource-image-panel]'))
                    .find(panel => panel.dataset.resourceImagePanel === button.dataset.resourceImagePanelTarget);
                if (!panel) return;
                event.preventDefault();
                event.stopImmediatePropagation();
                if (editorChanged() && !confirmDiscard()) return;
                if (active === panel) { close(); return; }
                if (!active) tabWasInert = tabContent.inert;
                ++revision;
                animation?.cancel();
                clearPanel();
                active = panel;
                trigger = button;
                if (['edit', 'upload', 'replace'].includes(panel.dataset.resourceImagePanel)) {
                    button.setAttribute('aria-busy', 'true');
                } else {
                    showPanel();
                    panel.querySelector('.resource-image-panel-content').textContent = workspace.dataset.loadingText;
                }
                if (panel.dataset.resourceImagePanel === 'zoom') {
                    openZoom(panel, button);
                } else {
                    load(button, button.dataset.resourceImagePanelUrl || button.href, true);
                }
            } else if (event.target.closest('[data-resource-image-panel-close]')) {
                event.preventDefault();
                if (pdfPanel?.contains(event.target)) { closeAnnotationPdf(true); return; }
                if (!editorChanged() || confirmDiscard()) close();
            } else if (active && event.target.closest('.tabs-container .tab, [data-download-size][data-resource-content-link]')) {
                if (editorChanged() && !confirmDiscard()) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    return;
                }
                close();
            } else if (active && event.target.closest('[data-resource-image-panel] a[href]:not([href^="#"])')) {
                const link = event.target.closest('a');
                if (link.target || link.hasAttribute('download')) return;
                event.preventDefault();
                event.stopImmediatePropagation();
                load(link);
            }
        }, true);
        root.addEventListener('submit', (event) => {
            if (event.defaultPrevented || !event.target.closest('[data-resource-image-panel]')) return;
            if (event.target.id === 'imagetools_form' && event.target.elements.saveaction?.value === 'download') return;
            event.preventDefault();
            event.stopImmediatePropagation();
            load(event.target);
        });
        root.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && active && !event.defaultPrevented) {
                event.preventDefault();
                event.stopPropagation();
                if (closeAnnotationPdf(true)) return;
                if (!editorChanged() || confirmDiscard()) close();
            }
        });
        const observer = new MutationObserver(() => {
            if (root.isConnected) return;
            ++revision;
            animation?.cancel();
            clearPanel();
            ++previewRevision;
            clearTimeout(previewTimer);
            previewRequest?.abort();
            resizeObserver.disconnect();
            observer.disconnect();
        });
        observer.observe(document.body, {childList: true, subtree: true});
    }

    /** Initialise the players in newly rendered media and release them when it is removed. */
    function InitializeResourcePreviewPlayers(container)
    {
        const players = Array.from(container.querySelectorAll('.video-js'))
            .map(el => window.videojs && (window.videojs.getPlayer(el.id) || window.videojs(el)))
            .filter(Boolean);
        if (!players.length) return;
        players.forEach(InitializeResourcePreviewPlayer);
        const observer = new MutationObserver(() => {
            for (const player of players) {
                if (!player.isDisposed() && !player.el().isConnected) player.dispose();
            }
            if (players.every(player => player.isDisposed())) observer.disconnect();
        });
        observer.observe(document.body, {childList: true, subtree: true});
    }

    /** Fit a video or audio poster inside the preview without adding letterboxing around its content. */
    function InitializeResourcePreviewPlayer(player)
    {
        const element = player.el();
        const preview = element.closest('.preview-image-container');
        if (!preview || element.closest('.resource-audio-preview:not(.resource-audio-preview-image)')) return;

        let width = player.width();
        let height = player.height();
        let poster;
        const fit = () => {
            if (player.isDisposed() || width <= 0 || height <= 0) return;
            const scale = Math.min(1, preview.clientWidth / width, preview.clientHeight / height);
            if (scale <= 0) return;
            player.dimensions(width * scale, height * scale);
        };
        const metadata = () => {
            if (player.videoWidth() > 0 && player.videoHeight() > 0) {
                width = player.videoWidth();
                height = player.videoHeight();
            }
            fit();
        };
        const observer = new ResizeObserver(fit);
        observer.observe(preview);
        player.on('loadedmetadata', metadata);
        if (player.poster()) {
            poster = new Image();
            poster.onload = () => {
                if (player.isDisposed()) return;
                // Video dimensions take precedence over a poster with a different aspect ratio.
                if (!player.videoWidth() || !player.videoHeight()) {
                    width = poster.naturalWidth;
                    height = poster.naturalHeight;
                }
                metadata();
            };
            poster.src = player.poster();
        }
        player.one('dispose', () => {
            observer.disconnect();
            if (poster) poster.onload = null;
        });
        metadata();
    }

    /** Show translated tooltips on mouse hover and keyboard navigation. */
    function InitializeResourceTooltips(root)
    {
        if (!jQuery.fn.tooltip || jQuery(root).tooltip('instance')) return;
        const controls = '.single-resource-header-controls > a[href], .single-resource-header-controls > button:enabled, '
            + '.resource-header-download > button:not([aria-expanded="true"]), '
            + '.image-toolbar-button:not(:disabled), [data-resource-image-tools] :is(a[href], button:enabled)';
        const items = '[data-resource-tooltip]';
        const position = root.matches('.resource-annotation-tools')
            ? {my: 'right-8 center', at: 'left center', collision: 'flipfit'}
            : {my: 'center top+8', at: 'center bottom', collision: 'flipfit'};
        const view = jQuery(root).tooltip({
            items,
            classes: {'ui-tooltip': 'resource-view-tooltip'},
            position,
            show: false,
            hide: false
        });

        // Limit jQuery UI's delegated mouseover and focusin handlers to a fresh interaction.
        const dismiss = (control = root.querySelector(items)) => {
            if (!control) return false;
            control.removeAttribute('data-resource-tooltip');
            view.tooltip('close', jQuery.Event('blur', {currentTarget: control}));
            return true;
        };
        const enable = (control, source) => {
            if (!control.title) return;
            dismiss();
            control.dataset.resourceTooltip = source;
        };
        root.addEventListener('pointerover', event => {
            if (event.pointerType !== 'mouse') return;
            const control = event.target.closest(controls);
            if (control && !control.contains(event.relatedTarget)) enable(control, 'mouse');
        });
        root.addEventListener('pointerout', event => {
            if (event.pointerType !== 'mouse') return;
            const control = event.target.closest('[data-resource-tooltip="mouse"]');
            if (control && !control.contains(event.relatedTarget)) dismiss(control);
        });
        root.addEventListener('focusin', event => {
            const control = event.target;
            if (control.matches(controls) && control.matches(':focus-visible:not([data-restoring-panel-focus])')) {
                enable(control, 'keyboard');
            }
        }, true);
        root.addEventListener('focusout', event => {
            if (event.target.dataset.resourceTooltip === 'keyboard') dismiss(event.target);
        });
        root.addEventListener('click', () => dismiss(), true);
        root.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || !dismiss()) return;
            event.preventDefault();
            event.stopPropagation();
        }, true);
        root.addEventListener('scroll', event => {
            const control = root.querySelector(items);
            if (!control || !event.target.contains(control)) return;
            const bounds = event.target.getBoundingClientRect();
            const button = control.getBoundingClientRect();
            if (button.right > bounds.left && button.left < bounds.right
                && button.bottom > bounds.top && button.top < bounds.bottom) {
                const tooltip = document.getElementById(jQuery(control).data('ui-tooltip-id'));
                if (tooltip) jQuery(tooltip).position({...position, of: control});
            } else {
                dismiss(control);
            }
        }, true);
    }

    /** Initialize each newly rendered view once, on full loads and AJAX navigation. */
    function InitializeResourceViews()
    {
        // The annotation toolbar lives in its own document, outside the overlay's event handlers.
        document.querySelectorAll('.resource-annotation-tools').forEach(InitializeResourceTooltips);
        document.querySelectorAll('.single-resource').forEach((root) => {
            if (root.dataset.viewInitialized === '1') return;
            root.dataset.viewInitialized = '1';
            LayoutResourceHeader(root);
            root.querySelector('.tabs-container')?.addEventListener('scroll', event => UpdateResourceTabOverflow(event.target));
            InitializeResourceTooltips(root.closest('#viewoverlay') || root);
            InitializeResourceDownloads(root);
            InitializeResourceImagePanels(root);
            if (expandedResource && !expandedResource.isConnected && root.closest('#viewoverlay')) {
                const next = root.querySelector(lightboxButton);
                lightbox.end();
                if (next) {
                    jQuery('#lightbox, #lightboxOverlay').stop(true, true).show();
                    next.click();
                }
            }

            // Keep the latest navigation intent while queued form saves finish.
            let editNavigation = 0;
            const prepareEditNavigation = async () => {
                const request = ++editNavigation;
                const form = root.querySelector('.resource-edit-form');
                const locationForm = root.querySelector('[data-resource-location-editor] [data-resource-content-form]');
                if (locationForm?.dataset.submitting === '1' || locationForm?.dataset.saving === '1') return false;
                const saved = await form?.resourceEditFlush?.();
                await locationForm?.resourceLocationSave;
                return saved !== false && root.isConnected && (!form || form.isConnected)
                    && request === editNavigation;
            };

            InitializeResourcePreviewPlayers(root);

            root.addEventListener('click', (event) => {
                const button = event.target.closest('[data-resource-log-display-all]');
                if (!button) return;
                const form = button.closest('form');
                form.querySelectorAll('input[name="log_columns[]"]').forEach((checkbox) => {
                    checkbox.checked = true;
                });
                form.requestSubmit();
            });
            root.addEventListener('submit', async (event) => {
                const form = event.target.closest('[data-resource-content-form]');
                if (!form) return;
                const workflow = form.closest('.resource-workflow');
                if (workflow && event.defaultPrevented) return;
                event.preventDefault();
                if (workflow) {
                    const action = workflow.querySelector('[data-workflow-form]:checked');
                    if (root.inert || form.dataset.submitting === '1'
                        || action?.dataset.workflowForm !== form.id) return;
                    if (action.dataset.workflowConfirm) {
                        form.dataset.submitting = '1';
                        const confirmed = await ConfirmResourceWorkflow(action, workflow.dataset.workflowCancel);
                        delete form.dataset.submitting;
                        if (!confirmed || !form.isConnected || !action.checked) return;
                    }
                }
                if (form.matches('.resource-edit-form')) {
                    if (form.dataset.submitting === '1') return;
                    form.dataset.submitting = '1';
                    const saved = await form.resourceEditFlush?.(true);
                    if (!form.isConnected) return;
                    if (saved === false) {
                        delete form.dataset.submitting;
                        return;
                    }
                    window.tinymce?.triggerSave();
                }
                if (form.closest('[data-resource-location-editor]')) {
                    if (form.dataset.submitting === '1') return;
                    form.dataset.submitting = '1';
                    await form.resourceLocationSave;
                    if (!form.isConnected) return;
                }
                const url = new URL(form.action, window.location.href);
                const fields = new FormData(form);
                if (form.method.toUpperCase() === 'POST') {
                    const multipart = form.enctype === 'multipart/form-data';
                    if (multipart && event.submitter?.name) fields.append(event.submitter.name, event.submitter.value);
                    const data = multipart ? fields : new URLSearchParams(fields).toString();
                    LoadResourceContentPage(form, url.href, null, {method: 'POST', data});
                } else {
                    url.search = new URLSearchParams(fields).toString();
                    LoadResourceContentPage(form, url.href);
                }
            });
            // Capture before the standard table's inline handlers can replace the full page or modal.
            root.addEventListener('click', async (event) => {
                const row = event.target.closest('[data-resource-log] .LogTable tr');
                const link = row?.querySelector('td a[href]')
                    ?? event.target.closest('.single-resource-content .TableNav a[href], [data-resource-content-link]');
                if (!link || !root.contains(link) || link.getAttribute('href').startsWith('#')) return;
                if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                event.stopImmediatePropagation();
                if (row) {
                    LoadResourceContentPage(link, link.href, null, {transition: 'open'});
                    return;
                }
                if (link.hasAttribute('data-share-custom-access')) {
                    const focusAccess = () => {
                        const drawer = root.querySelector('.single-resource-share');
                        if (!drawer.hidden) {
                            drawer.querySelector('.resource-share-close').click();
                            root.querySelector('#resource-edit-access')?.focus();
                        }
                    };
                    if (root.querySelector('select#resource-edit-access')) {
                        focusAccess();
                    } else if (await prepareEditNavigation()) {
                        LoadResourceContent(root.querySelector('.tabs-container #info'), link.href, focusAccess);
                    }
                    return;
                }
                if (root.querySelector('.resource-edit-form, [data-resource-location-editor]')
                    && !await prepareEditNavigation()) return;
                if (link.hasAttribute('data-download-size')) {
                    LoadResourceContent(root.querySelector('.tabs-container #files'), link.href);
                } else {
                    LoadResourceContentPage(link);
                }
            }, true);
            root.addEventListener('click', async (event) => {
                if (event.target.closest('[data-resource-workflow-open]')) {
                    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                    event.preventDefault();
                    const tab = root.querySelector('.tabs-container #workflow');
                    tab?.focus();
                    if (tab && !tab.classList.contains('active')) tab.click();
                    return;
                }
                const control = event.target.closest('.tabs-container .tab, [data-resource-navigation], [data-resource-delete], [data-resource-close]');
                if (!control || !root.contains(control)) return;
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

                event.preventDefault();
                if (root.querySelector('.resource-edit-form, [data-resource-location-editor]')
                    && !await prepareEditNavigation()) return;
                if (control.matches('.tab')) {
                    LoadResourceContent(control);
                } else if (control.matches('[data-resource-navigation]')) {
                    ViewOverlayLoad(control);
                } else if (control.matches('[data-resource-delete]')) {
                    DeleteResourceFromView(control);
                } else {
                    ViewOverlayClose(true);
                }
            });

            const selectedTab = root.querySelector('[data-resource-tab]')?.dataset.resourceTab || 'info';
            const tabLink = root.querySelector('.tabs-container .tab[id="' + selectedTab + '"]');
            if (root.dataset.workflowMessage) {
                styledalert('', document.createTextNode(root.dataset.workflowMessage));
            }
            if (tabLink && root.querySelector('.single-resource-content > .resource-workflow')) {
                tabLink.classList.add('active');
                RevealResourceTab(tabLink);
                InitializeResourceContentControls(root);
            } else if (tabLink) {
                LoadResourceContent(tabLink, root.dataset.resourceInitialContentUrl || tabLink.href, () => {
                    if (tabLink.id !== 'rights' || !root.dataset.resourceRightsCreate) return;
                    const create = root.querySelector('[data-segmented-panel]:not([hidden]) [data-resource-rights-create]');
                    if (create?.dataset.resourceRightsCreate === root.dataset.resourceRightsCreate) {
                        LoadResourceContentPage(create);
                    }
                });
            }
            InitializeResourceNavigation(root);
            InitializeResourceCollection(root);
            InitializeResourceLock(root);
            InitializeResourceOverlay(root, 'share');
            InitializeResourceOverlay(root, 'comments');
        });

        document.querySelectorAll('[data-open-resource-url]').forEach((marker) => {
            const url = marker.dataset.openResourceUrl;
            const params = JSON.parse(marker.dataset.openResourceParams);
            const placeholder = marker.querySelector('.single-resource')?.cloneNode(true);
            OpenResourceView(url, params, placeholder);
            marker.remove();
        });
    }

    /** Switch segmented tabs within their own resource content, including keyboard navigation. */
    function HandleResourceSegmentedTab(event) {
        if (event.type === 'click') {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || (event.button !== undefined && event.button !== 0)) return;
            event.preventDefault();
        }
        const list = this.closest('[role="tablist"]');
        const tabs = Array.from(list.querySelectorAll('[data-segmented-tab]')).filter(tab => !tab.hidden);
        let selected = this;
        if (event.type === 'keydown') {
            let index = tabs.indexOf(this);
            if (event.key === 'ArrowRight') index = (index + 1) % tabs.length;
            else if (event.key === 'ArrowLeft') index = (index + tabs.length - 1) % tabs.length;
            else if (event.key === 'Home') index = 0;
            else if (event.key === 'End') index = tabs.length - 1;
            else return;
            event.preventDefault();
            selected = tabs[index];
            selected.focus();
        }
        // Retain the selected segment when content is refreshed or reopened after editing.
        const root = selected.closest('.single-resource');
        if (root && selected.hasAttribute('href')) {
            const selectedUrl = new URL(selected.href, window.location.href);
            [['info', 'metadata_tab'], ['rights', 'rights_panel']].forEach(([name, parameter]) => {
                const link = root.querySelector('.tabs-container .tab[id="' + name + '"]');
                const value = selectedUrl.searchParams.get(parameter);
                if (!link || value === null) return;
                const url = new URL(link.href, window.location.href);
                url.searchParams.set(parameter, value);
                link.href = url.href;
            });
        }
        tabs.forEach((tab) => {
            const active = tab === selected;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            const panel = document.getElementById(tab.getAttribute('aria-controls'));
            if (panel) panel.hidden = !active;
        });
    }

    /** Close the resource view after nested panels have had a chance to handle Escape. */
    function HandleResourceEscape(event)
    {
        if (event.key !== 'Escape' || event.defaultPrevented
            || !jQuery('#viewoverlay').is(':visible')
            || document.querySelector('#viewoverlay [data-resource-standalone]')
            || jQuery('#modal, #lightbox, #menu-overlay').is(':visible')) {
            return;
        }

        event.preventDefault();
        const editor = document.querySelector('#viewoverlay [data-resource-location-editor]');
        const close = editor?.closest('.single-resource')?.querySelector('[data-resource-close]');
        if (close) {
            close.click();
            return;
        }
        ViewOverlayClose(true);
    }

    /** Open the authorised preview without overriding Space on interactive controls. */
    function HandleResourcePreviewShortcut(event)
    {
        if (event.key !== ' ' || event.defaultPrevented || event.ctrlKey || event.altKey || event.metaKey
            || event.shiftKey || event.target.isContentEditable) return;
        const overlay = document.getElementById('viewoverlay');
        if (!overlay || (event.target !== document.body && event.target !== overlay && !event.target.closest(lightboxButton))
            || jQuery('#modal, #lightbox, #menu-overlay').is(':visible')) return;
        const button = overlay.querySelector(lightboxButton);
        if (!button?.getClientRects().length || overlay.querySelector(
            '.single-resource-share:not([hidden]), .single-resource-comments:not([hidden]), .resource-image-panel:not([hidden])'
        )) return;
        event.preventDefault();
        if (!event.repeat) button.click();
    }

    function init()
    {
        if (initialized) return;
        initialized = true;
        // The expanded collection bar can grow as controls wrap. Keep its floating toggle over the viewer.
        const collection = document.getElementById('CollectionDiv');
        const overlay = document.getElementById('viewoverlay');
        if (collection && overlay) {
            new ResizeObserver(() => {
                const toggle = collection.querySelector('.collection-bar-toggle-button');
                if (toggle) {
                    const height = collection.getBoundingClientRect().height - toggle.getBoundingClientRect().height;
                    overlay.style.setProperty('--resource-bar-height', height + 'px');
                }
            }).observe(collection);
        }
        window.addEventListener('resize', () => document.querySelectorAll('.single-resource').forEach(LayoutResourceHeader));
        document.addEventListener('keydown', HandleResourceEscape);
        document.addEventListener('keydown', HandleResourcePreviewShortcut);
        jQuery(document).on('lightbox:close', () => { expandedResource = null; });
        // Intercept the resource viewer's arrows before Lightbox handles album keyboard shortcuts.
        document.addEventListener('keyup', event => {
            if (!expandedResource || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.stopImmediatePropagation();
            navigate(event.key === 'ArrowLeft' ? 'previous' : 'next', event);
        }, true);
        jQuery(document).on('CentralSpaceLoaded', InitializeResourceViews);
        jQuery(document).on('CollectionDiv_loaded', UpdateResourceViewCollectionButtons);
        jQuery(document).on('ModalClosed', RefreshResourceInfoOnModalClose);
        jQuery(document).on('click keydown', '[data-segmented-tab]', HandleResourceSegmentedTab);
        InitializeResourceViews();
    }

    return {init, navigate, OpenResourceView, LoadResourceContent, LoadResourceContentPage, InitializeResourceContentUploader};
})();

// Preserve entry points used by inline handlers and dynamically loaded content.
function OpenResourceView(...args) {
    return ResourceSpace.Modules.ResourceView.OpenResourceView(...args);
}
function LoadResourceContent(...args) {
    return ResourceSpace.Modules.ResourceView.LoadResourceContent(...args);
}
function LoadResourceContentPage(...args) {
    return ResourceSpace.Modules.ResourceView.LoadResourceContentPage(...args);
}
/** Submit an inline image tool form through its resource view panel. */
function LoadResourceImagePanel(source, url) {
    return source.closest('.single-resource')?.resourceImagePanels?.load(source, url) ?? false;
}
