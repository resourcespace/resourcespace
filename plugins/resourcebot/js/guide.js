/* The assistant owns only its drawer. It never dispatches events on application controls. */
function resourceBot(config, csrf) {
    'use strict';
    const root = document.getElementById('resourcebot');
    const t = config.strings;
    const namespace = 'resourcebot.' + config.base + '.';
    const storage = namespace + config.scope;
    const normalise = text => typeof text !== 'string' ? '' : text.trim().replace(/\s+/g, ' ').toLowerCase();
    const labels = new Map(Object.entries(config.labels).map(([key, label]) => [normalise(label), key]));
    const known = new Set(config.keys);
    const roles = new Set(config.roles);
    const routes = new Map(Object.entries(config.routes).map(([name, path]) => [
        new URL(name.startsWith('plugin_') ? path : config.base + path, location.href).href, name
    ]).filter(([href]) => new URL(href).origin === location.origin));
    const selector = [
        'a[href]', 'button', 'input', 'textarea', 'select', 'summary', '[role]', '[onclick]', '[tabindex]',
        '[contenteditable=true]', '[data-guide]', 'h1,h2,h3,h4,h5,h6', 'header,nav,main,section,form,fieldset',
        '.FeaturedSimpleLinks', 'dialog,menu,tr', '[data-menu-panel]', '.collection-bar-toggle-button', '.resource-card', '.SearchBreadcrumbs', '.Question',
        '#modal', '#CentralSpace', 'search'
    ].join(',');
    const aliases = {
        ssearchbox: 'simplesearch', 'admin-menu-toggle': 'teamcentre', 'user-menu-toggle': 'myaccount',
        'admin-menu-tab-system': 'systemsetup', 'admin-menu-tab-config': 'systemconfig',
        'admin-menu-tab-admin': 'teamcentre', newtype: 'admin_resource_type_create', newcollection: 'newcollection'
    };
    const visible = el => {
        if (!el.isConnected || el.closest('[hidden],[inert],[aria-hidden=true]')) return false;
        if (el.closest('.state-closed .collection-bar-actions-section,.state-closed .collection-bar-thumbs-section,'
            + '.state-actions .collection-bar-thumbs-section')) return false;
        const box = el.getBoundingClientRect();
        if (!box.width || !box.height) return false;
        if (el.checkVisibility && !el.checkVisibility({opacityProperty: true, visibilityProperty: true})) {
            return false;
        }
        const style = getComputedStyle(el);
        return style.visibility === 'visible' && style.opacity !== '0';
    };
    function role(el) {
        if (el.id === 'CentralSpace') return 'main';
        if (el.matches('.Question,.FeaturedSimpleLinks')) return 'group';
        if (el.matches('.FeaturedSimpleTile .top-right-menu')) return 'button';
        if (el.matches('.featured-collection.flyout-menu .menu-item')) return 'menuitem';
        if (el.id === 'modal' || el.id === 'viewoverlay') return 'dialog';
        if (el.matches('[data-menu-panel]')) return 'menu';
        if (el.matches('.SearchBreadcrumbs')) return 'breadcrumbs';
        if (el.matches('.resource-card')) return 'group';
        if (el.matches('h1,h2,h3,h4,h5,h6')) return 'heading';
        if (el.localName === 'tr') return 'row';
        if (el.matches('[role=navigation]')) return 'nav';
        if (el.matches('input')) return el.type === 'search' ? 'searchbox' : el.type;
        if (el.matches('a[href]')) return 'link';
        return el.getAttribute('role') || el.localName;
    }
    const editableMenu = '.FeaturedSimpleTile:has(.flyout-menu .icon-square-pen) .top-right-menu';
    function label(el) {
        if (el.matches('.single-resource .tabs-container a.tab') && known.has('tab_' + el.id)) {
            return 'tab_' + el.id;
        }
        if (el.matches('[data-resource-image-panel-target]')) {
            const panel = el.dataset.resourceImagePanelTarget;
            if (panel === 'edit') return 'resource_editor';
            if (known.has('resource_' + panel)) return 'resource_' + panel;
        }
        if (el.matches('[data-resource-lock]')) {
            return el.classList.contains('icon-lock-open') ? 'resource_lock' : 'resource_unlock';
        }
        if (el.matches('.resource-rating-stars')) return 'resource_rating';
        if (el.matches('[data-workflow-submit]')) return 'workflow_apply';
        if (el.matches('.resource-related-create')) return 'create_related';
        if (el.id === 'comment_form_body') return 'comment_body';
        if (el.matches('#comment_form .CommentFormSubmit')) return 'post_comment';
        if (el.matches('a[data-resource-content-link]') && el.origin === location.origin) {
            const path = new URL(config.base, location.href).pathname + 'view/';
            if (el.pathname === path + 'alternative_files.php') return 'manage_alternatives';
            if (el.pathname === path + 'alternative_upload.php') return 'upload_alternative';
        }
        if (el.id === 'EditSelectedResourcesBtn') return 'edit_selected';
        if (el.matches('#simple_search_form .input-wrapper button[type=submit]')) return 'search_resources';
        if (el.matches('#mainform select[name^=modeselect_][id^=modeselectinput_]')) return 'batch_mode';
        if (el.id === 'edit_save_button' && el.form?.querySelector('#editmultipleresources')) return 'batch_save';
        if (el.matches('#collectionform a[href]') && el.origin === location.origin) {
            const base = new URL(config.base, location.href).pathname;
            if (el.pathname === base + 'collection_email.php') return 'collection_email_link';
            if (el.pathname === base + 'collection_share.php' && new URL(el.href).searchParams.has('generateurl')) {
                return 'collection_url_link';
            }
        }
        if (el.matches('#collectionform #access')) return 'share_access';
        if (el.matches('#collectionform #share-expiry')) return 'share_expiry';
        if (el.matches('#collectionform [name=generateurl][type=submit]')) return 'share_generate';
        if (el.matches('#collectionform textarea#message')) return 'collection_message';
        if (el.matches('#collectionform #autocomplete')) return 'collection_recipients';
        if (el.matches('#collectionform [name=save][type=submit]') && el.form.querySelector('#message')) {
            return 'collection_send';
        }
        if (el.matches('.FeaturedSimpleLinks') && el.querySelector(editableMenu)) return 'featured_menus';
        if (el.matches('.featured-collection.flyout-menu .menu-item') && el.querySelector('.icon-square-pen')) {
            return 'featured_edit';
        }
        if (el.matches('#collectionform #selected_featured_collection_category_0')) return 'themecategory';
        if (known.has(el.dataset.guide)) return el.dataset.guide;
        if (el.matches('a[href]') && el.origin === location.origin) {
            const path = new URL(config.base, location.href).pathname;
            if (el.pathname === path + 'dash_tile.php' && el.closest('#CentralSpace')
                && new URL(el.href).searchParams.get('tltype') === 'ftxt'
                && new URL(el.href).searchParams.get('create') === 'true') return 'createdashtilefreetext';
            if (el.pathname === path + 'team/team_dash_tile_special.php' && !el.search) return 'specialdashtiles';
        }
        if (el.matches('#create_dash #previewtitle')) return 'dashtiletitle';
        if (el.matches('#create_dash #previewlink')) return 'dashtilelink';
        if (el.matches('#create_dash #previewtext')) return 'dashtiletext';
        if (el.matches('#create_dash input[type=submit]')) return 'create';
        if (el.matches('.ActionsContainer select')) {
            if (el.closest('#CollectionDiv') && el.querySelector('option[value=save_collection_to_dash]')) {
                return 'createnewdashtile';
            }
            if (el.closest('#CentralSpace') && el.querySelector(
                'option[value=save_search_to_dash],option[value=save_collection_to_dash]'
            )) return 'savethissearchtodash';
        }
        if (el.id === 'permissions_inherit') return 'permissions_inherit';
        if (el.matches('#permissions_area input[type=button]')) return 'launchpermissionsmanager';
        if (el.matches('input[type=submit][name=savexxx]')) return 'save';
        if (el.matches('a[href]') && el.origin === location.origin
            && el.pathname === new URL(config.base, location.href).pathname + 'admin/admin_manage_field_options.php') {
            return 'manage_field_options';
        }
        if (el.matches('button.show-hidden-btn') && el.form?.querySelector('#profile_bio')) return 'profile_api_key';
        if (el.matches('a#profile_link')) return 'profile';
        if (el.matches('[aria-controls=messages-menu-panel]')) return 'mymessages';
        if (el.matches('#message_autocomplete')) return 'message_recipients';
        if (el.matches('#messagetext')) return 'message';
        if (el.matches('#mainform textarea[name=query]')) return 'property-query';
        if (el.matches('#mainform input[name=buttonsave][type=submit]')) return 'save';
        if (el.matches('input[name=newfield]')) return 'newfield';
        if (el.matches('.p-activate')) return 'plugins-activate';
        if (el.matches('.p-deactivate')) return 'plugins-deactivate';
        if (el.matches('a.featured-collection-action-tile') && el.querySelector('.icon-plus')) {
            return 'createnewcollection';
        }
        if (Object.hasOwn(aliases, el.id)) return aliases[el.id];
        if (el.matches('.state-closed .collection-bar-toggle-button')) return 'collection-bar';
        if (el.matches('.resource-card')) return 'resource-card';
        if (el.matches('.UploadButton,.uppy-Dashboard-browse')) return 'upload';
        if (el.matches('[data-resource-download-toggle]')) return 'download_options';
        if (el.matches('#single-resource-share-button')) return 'share';
        if (el.matches('#single-resource-comments-button')) return 'comments';
        if (el.matches('[data-resource-download]')) return 'download';
        if (el.matches('[data-resource-close],.resource-share-close')) return 'close';
        if (el.matches('.resource-metadata-edit')) return 'editmetadata';
        if (el.matches('[data-resource-collection]')) {
            return el.dataset.inCollection === '1' ? 'removefromcurrentcollection' : 'addtocurrentcollection';
        }
        if (el.matches('[type=submit]') && el.form?.querySelector(
            '#newtype,#newcollection,#newuser,#newusergroupname,#filter_name,#new_tab_name,[name=newsizeid],[name=newreportname]'
        )) return 'create';
        if (el.matches('[type=submit][name=save]')) return 'save';
        if (el.matches('input,select,textarea') && known.has(el.name)) return el.name;
        // Never read input values. Only exact dictionary matches can contribute a semantic key.
        for (const candidate of [el.getAttribute('aria-label'), el.getAttribute('title'), el.labels?.[0]?.textContent,
            document.getElementById(el.getAttribute('aria-labelledby'))?.textContent,
            el.matches('a,button,summary,h1,h2,h3,h4,h5,h6,[role=menuitem],[role=tab]') ? el.textContent : '']) {
            if (!candidate || candidate.length > 1000) continue;
            const match = labels.get(normalise(candidate));
            if (match) return match;
        }
        const icon = el.matches('a,button,[onclick]') ? el.querySelector('i,span[class*="icon-"]') : null;
        for (const name of [...el.classList, ...(icon?.classList || [])]) {
            if (name.startsWith('icon-') && known.has(name.slice(5))) return name.slice(5);
        }
        return '';
    }
    function screenName() {
        const batch = document.querySelector('#mainform #editmultipleresources');
        if (batch && visible(batch)) return 'edit_multiple';
        const overlay = document.querySelector('#viewoverlay .single-resource');
        if (overlay && visible(overlay)) return 'view';
        let path = location.pathname;
        const form = document.querySelector('#modal form[action]');
        if (form && visible(form)) {
            const action = new URL(form.getAttribute('action'), location.href);
            if (action.origin === location.origin) path = action.pathname;
        }
        const page = path.split('/').pop().replace(/\.php$/, '');
        return config.screens.includes(page) ? page : 'other';
    }
    function snapshot() {
        const id = Array.from(crypto.getRandomValues(new Uint8Array(8)), n => n.toString(16).padStart(2, '0')).join('');
        const elements = [];
        const positions = new Map();
        const rows = [];
        const fields = {};
        const actions = {};
        const overlay = document.querySelector('#viewoverlay .single-resource');
        const screen = screenName();
        const selection = document.getElementById('ClearSelectedResourcesBtn');
        const modal = [...document.querySelectorAll('#modal,dialog[open],[role=dialog][aria-modal=true]')]
            .find(visible);
        const blocking = modal || (overlay && visible(overlay) ? overlay : null);
        let overflow = false;
        for (const el of document.querySelectorAll(selector)) {
            if (root.contains(el) || el.matches('input[type=hidden],input[type=password],script,style,a h2')
                || el.closest('[data-guide-private]') || !visible(el)) continue;
            if (rows.length >= 4000) {
                overflow = true;
                break;
            }
            let parent = el.parentElement;
            while (parent && !positions.has(parent)) parent = parent.parentElement;
            const kind = role(el);
            const disabled = el.matches(':disabled,[disabled],[readonly],[aria-disabled=true],.disabled')
                || (blocking && !blocking.contains(el));
            const flags = (disabled ? 1 : 0)
                | (el.matches('[aria-expanded=true]') ? 2 : 0)
                | (el.matches(':checked,[aria-selected=true],[aria-pressed=true],[aria-current=page]') ? 4 : 0)
                | (el.matches('[aria-expanded=false]') ? 8 : 0);
            const route = kind === 'link' && el.origin === location.origin ? routes.get(el.href) : '';
            // Only send an integer reference. PHP supplies the permitted field title.
            if (el.matches('input,select,textarea,.Question,.field-input')) {
                const field = el.closest('[data-question_field_ref],[id^=simplesearch_],[id^=field_]');
                const ref = field?.getAttribute('data-question_field_ref')
                    || field?.id.match(/^(?:simplesearch|field)_(\d+)(?:$|[_-])/)?.[1];
                if (ref && /^\d{1,9}$/.test(ref)) fields[rows.length] = Number(ref);
            }
            if (el.matches('.ActionsContainer select') && !disabled) {
                const results = el.closest('#CentralSpace .TopInpageNavLeft');
                actions[rows.length] = config.actions.filter(action =>
                    (!config.collectionActions.includes(action) || (results && !selection))
                    && (action !== 'editsearchresults' || results)
                    && el.querySelector('option[value="' + action + '"]:enabled:not([hidden])'));
            }
            positions.set(el, rows.length);
            rows.push([positions.get(parent) ?? -1, roles.has(kind) ? kind : 'control', label(el), flags, route || '']);
            elements.push(el);
        }
        const paths = destinationPaths(elements, rows, positions);
        const current = routes.get(location.href) || '';
        return {context: {id, screen, rows, overflow, paths, current, fields, actions}, elements};
    }
    function changed(before, after) {
        return before.context.screen !== after.context.screen
            || before.context.current !== after.context.current
            || JSON.stringify(before.context.actions) !== JSON.stringify(after.context.actions)
            || JSON.stringify(before.context.fields) !== JSON.stringify(after.context.fields)
            || JSON.stringify(before.context.paths) !== JSON.stringify(after.context.paths)
            || before.elements.some((el, i) => el !== after.elements[i])
            || JSON.stringify(before.context.rows) !== JSON.stringify(after.context.rows);
    }
    function element(tag, parent, className = '', text = '') {
        const el = document.createElement(tag);
        el.className = className;
        el.textContent = text;
        parent.append(el);
        return el;
    }
    function button(parent, name, action, icon = '') {
        const el = element('button', parent, 'guide-' + name, icon ? '' : t[name]);
        el.type = 'button';
        if (icon) {
            el.setAttribute('aria-label', t[name]);
            el.title = t[name];
            element('i', el, 'icon-' + icon).setAttribute('aria-hidden', 'true');
        }
        el.addEventListener('click', action);
        return el;
    }
    function leadingIcon(control, name) {
        const icon = element('i', control, 'icon-' + name);
        icon.setAttribute('aria-hidden', 'true');
        control.prepend(icon);
    }
    function source(parent, title, url) {
        if (!/^https:\/\/www\.resourcespace\.com\/knowledge-base\/(?:[\w-]+\/)*[\w-]+\/?$/.test(url)) return;
        const link = element('a', parent, 'guide-source');
        const copy = element('span', link, 'guide-source-copy');
        element('span', copy, 'guide-source-label', t.source);
        element('span', copy, 'guide-source-title', title);
        element('i', link, 'icon-external-link').setAttribute('aria-hidden', 'true');
        link.setAttribute('aria-label', [t.source, title, t.new_tab].join('. '));
        leadingIcon(link, 'book-open');
        link.href = url;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
    }

    let state = {};
    try {
        for (const name of Object.keys(sessionStorage)) {
            if (name.startsWith(namespace) && name !== storage) sessionStorage.removeItem(name);
        }
        const saved = JSON.parse(sessionStorage.getItem(storage));
        if (saved?.history?.expires > Date.now() / 1000) state = saved;
        else sessionStorage.removeItem(storage);
    } catch {
        // Storage may be disabled. A single-page guide can still work.
    }
    function save() {
        try {
            const saved = {...state};
            delete saved.pending;
            sessionStorage.setItem(storage, JSON.stringify(saved));
        } catch {
            // Stay in memory when browser storage is unavailable.
        }
    }
    let target, active, controller, timer, frame, pendingInteraction;
    let refreshes = 0;
    let welcomeTimer;
    const descriptionId = 'guide-instruction';
    const tab = button(root, 'ask', () => openPanel(true), 'bot');
    tab.setAttribute('aria-controls', 'guide-drawer');
    const drawer = element('div', root, 'guide-drawer');
    drawer.id = 'guide-drawer';
    const header = element('div', drawer, 'guide-header');
    element('i', header, 'icon-bot').setAttribute('aria-hidden', 'true');
    element('strong', header, '', t.title);
    button(header, 'reset', reset, 'message-square-plus');
    button(header, 'close', closePanel, 'x');
    const log = element('div', drawer, 'guide-log');
    log.setAttribute('role', 'log');
    log.tabIndex = 0;
    const status = element('div', drawer, 'guide-status');
    status.setAttribute('role', 'status');
    const actions = element('div', drawer, 'guide-actions');
    const form = element('form', drawer, 'guide-form');
    const input = element('textarea', form);
    input.rows = 2;
    input.maxLength = 1000;
    input.placeholder = t.ask;
    input.setAttribute('aria-label', t.ask);
    const send = button(form, 'send', () => form.requestSubmit(), 'send');
    element('div', drawer, 'guide-privacy', t.privacy);
    const ring = element('div', root, 'guide-ring');
    ring.hidden = true;
    ring.setAttribute('aria-hidden', 'true');
    const pointer = element('i', ring, 'icon-mouse-pointer-2');
    const observer = new MutationObserver(records => {
        if (records.some(record => !root.contains(record.target))) schedule();
    });
    const pageHeader = document.querySelector('body > header');
    const headerSize = new ResizeObserver(() => {
        document.body.style.setProperty('--guide-header', pageHeader.offsetHeight + 'px');
        reposition();
    });
    function openPanel(focus = false) {
        drawer.inert = false;
        const opening = !root.classList.contains('guide-open');
        root.classList.add('guide-open');
        tab.hidden = true;
        tab.setAttribute('aria-expanded', 'true');
        if (opening) {
            if (pageHeader) headerSize.observe(pageHeader);
            window.dispatchEvent(new Event('resize'));
        }
        log.scrollTop = state.history || state.onboarding || state.pending ? log.scrollHeight : 0;
        if (focus) requestAnimationFrame(() => (config.configured ? input : log).focus({preventScroll: true}));
    }
    function hidePanel() {
        drawer.inert = true;
        if (root.classList.contains('guide-open')) {
            root.classList.remove('guide-open');
            headerSize.disconnect();
            document.body.style.removeProperty('--guide-header');
            window.dispatchEvent(new Event('resize'));
        }
        tab.hidden = false;
        tab.setAttribute('aria-expanded', 'false');
    }
    function closePanel() {
        stop();
        hidePanel();
        tab.focus({preventScroll: true});
    }
    function reset() {
        stop();
        state = {};
        save();
        input.value = '';
        render();
        openPanel(true);
    }
    function render(message = '') {
        log.replaceChildren();
        actions.replaceChildren();
        status.textContent = message;
        form.hidden = !config.configured;
        send.disabled = !!controller || !!welcomeTimer;
        if (!config.configured) {
            element('p', log, '', t.setup);
            element('a', log, 'guide-source', t.title).href = config.setup;
            return;
        }
        if (!state.history && !state.onboarding && !state.pending) {
            element('strong', log, '', t.welcome);
            button(log, 'start', () => {
                state.onboarding = true;
                welcomeTimer = setTimeout(() => {
                    welcomeTimer = null;
                    render();
                }, 2000);
                render();
                input.focus();
            });
            for (const name of ['example', ...(config.upload ? ['upload'] : []), ...(config.admin ? ['admin'] : [])]) {
                button(log, name, () => {
                    ask('question', t[name]);
                    input.focus({preventScroll: true});
                });
            }
        }
        if (state.onboarding) {
            element('p', log, 'guide-question', t.start);
            if (!welcomeTimer) element('p', log, 'guide-answer', t.goal);
            if (!welcomeTimer && !controller && !state.history && config.needsBranding) {
                button(log, 'branding', () => ask('onboarding', t.branding));
            }
        }
        const turns = state.turns || [];
        let answer;
        for (const turn of turns) {
            if (turn.question) element('p', log, 'guide-question', turn.question);
            answer = element('p', log, 'guide-answer', turn.answer);
            if (turn.draft) {
                element('code', answer, 'guide-sql', turn.draft);
                element('span', answer, 'guide-review', t.review);
            }
            if (turn.complete) {
                const done = element('strong', answer, 'guide-complete', t.complete);
                leadingIcon(done, 'check');
                answer.prepend(done);
            }
            if (active && turn === turns.at(-1)) answer.id = descriptionId;
            for (const item of turn.sources) source(answer, item.title, item.url);
        }
        if (state.pending) element('p', log, 'guide-question', state.pending);
        if (controller || welcomeTimer) {
            const loading = element('p', log, 'guide-answer guide-loading');
            element('span', loading, 'guide-dots', '•••').setAttribute('aria-hidden', 'true');
            element('span', loading, 'ui-helper-hidden-accessible', t.busy);
        } else if (active) {
            button(actions, 'stop', stop);
        } else if (answer && !state.dismissed && state.history?.offer) {
            if (state.history.steps >= 12) status.textContent = t.end;
            else {
                const name = state.history.steps ? 'resume' : 'show';
                const show = button(answer, name, event => {
                    state.keyboard = event.detail === 0;
                    ask(name);
                });
                if (name === 'show') leadingIcon(show, 'mouse-pointer-2');
                answer.querySelector('.guide-source')?.before(show);
            }
        }
        log.scrollTop = state.history || state.onboarding || state.pending ? log.scrollHeight : 0;
    }
    function clearStep(keepPointer = false) {
        rememberPointer();
        observer.disconnect();
        resize.disconnect();
        clearTimeout(timer);
        cancelAnimationFrame(frame);
        pointer.getAnimations().forEach(animation => animation.cancel());
        if (keepPointer && state.pointer) parkPointer();
        else ring.hidden = true;
        if (target?.getAttribute('aria-describedby')?.includes(descriptionId)) {
            const previous = target.getAttribute('aria-describedby').split(' ').filter(id => id !== descriptionId);
            if (previous.length) target.setAttribute('aria-describedby', previous.join(' '));
            else target.removeAttribute('aria-describedby');
        }
        target?.classList.remove('guide-choices');
        document.querySelectorAll('select.guide-row-choice').forEach(el => el.classList.remove('guide-row-choice'));
        target = active = null;
        delete state.travelling;
        save();
    }
    function stop(message = '') {
        clearTimeout(welcomeTimer);
        welcomeTimer = null;
        pendingInteraction = null;
        controller?.abort();
        controller = null;
        if (state.pending) input.value = state.pending;
        delete state.pending;
        clearStep();
        render(typeof message === 'string' ? message : '');
        openPanel();
    }
    function rememberPointer() {
        if (!target || ring.hidden || ring.classList.contains('guide-waiting')) return;
        const rect = pointer.getBoundingClientRect();
        // Screen coordinates are local animation state only. They never enter a turn or its history.
        state.pointer = {x: rect.left, y: rect.top};
    }
    function parkPointer() {
        // Keep the cursor in place while the old control and its highlight go away.
        const {x, y} = state.pointer;
        ring.classList.add('guide-waiting');
        Object.assign(ring.style, {top: y + 'px', left: x + 'px', width: '0', height: '0'});
        Object.assign(pointer.style, {top: '0', left: '0'});
        ring.hidden = false;
    }
    function position() {
        if (!target) return;
        if (target.classList.contains('guide-choices')) return;
        if (!visible(target)) {
            rememberPointer();
            pointer.getAnimations().forEach(animation => animation.cancel());
            if (state.pointer) parkPointer();
            return;
        }
        ring.classList.remove('guide-waiting');
        ring.hidden = false;
        const rect = target.getBoundingClientRect();
        Object.assign(ring.style, {
            top: rect.top + 'px', left: rect.left + 'px', width: rect.width + 'px', height: rect.height + 'px'
        });
        // Keep the normal upper-left tip, including at the edges of the viewport.
        const x = Math.min(rect.right - 6, innerWidth - pointer.offsetWidth);
        const y = Math.min(rect.bottom - 6, innerHeight - pointer.offsetHeight);
        Object.assign(pointer.style, {top: (y - rect.top) + 'px', left: (x - rect.left) + 'px'});
    }
    function reposition() {
        if (!target) return;
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(position);
    }
    function refreshScreen() {
        controller?.abort();
        controller = null;
        if (++refreshes > 2 || !state.history?.offer) return stop(t.unavailable);
        if (state.history.steps >= 12) return stop(t.end);
        ask('screen', '', pendingInteraction || 'refresh');
    }
    function schedule() {
        if (!active) return;
        reposition();
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (!active) return;
            if (active.handoff) {
                if (active.interaction || !visible(target)) {
                    clearStep();
                    render();
                }
                return;
            }
            if (window.jQuery?.active) {
                schedule();
                return;
            }
            if (active.until) {
                // Searching, sorting and paging are local. Resume only on the requested kind of record.
                if (active.rowAction) markRowChoices();
                const selector = choiceControls[active.until];
                const screen = screenName();
                if (selector ? [...document.querySelectorAll(selector)].some(visible) : screen === active.until
                    || (active.until === 'collection_share' && screen === 'collection_email')
                    || (active.until === 'upload_batch' && screen === 'edit')
                    || (active.until === 'collection_download' && screen === 'terms')) {
                    ask('screen', '', 'other');
                }
                return;
            }
            // Keep pointing while the user types, adds more results to the selection or cancels Save.
            if (active.transition === 'screen' && active.batch && visible(target)
                && active.snapshot.context.screen === screenName()
                && (!active.action || !document.querySelector('#EditSelectedResourcesBtn'))) return;
            if (changed(active.snapshot, snapshot())) {
                if (active.interaction) ask('screen', '', active.interaction);
                else refreshScreen();
            } else if (active.interaction === 'input') ask('input', '', 'input');
            else if (active.interaction === 'activate' && active.transition === 'manual') ask('action', '', 'activate');
        }, active.interaction === 'input' ? 1100 : 450);
    }
    const resize = new ResizeObserver(reposition);
    function observe() {
        if (target) resize.observe(target);
        observer.observe(document.body, {
            subtree: true, childList: true, attributes: true,
            attributeFilter: ['hidden', 'aria-expanded', 'aria-selected', 'disabled', 'aria-disabled', 'open', 'inert', 'aria-hidden', 'href', 'style', 'class']
        });
    }
    function destinationPaths(elements, rows, positions) {
        // Prefer visible links. Index closed panels by their actual aria-controls relationships.
        const paths = {};
        const panels = new Map();
        const priorities = {};
        const record = (name, index, priority, via = '') => {
            if (!name || index === undefined || rows[index][3] & 1 || priorities[name] >= priority) return;
            paths[name] = [index, via ? [via] : []];
            priorities[name] = priority;
        };
        for (const [index, el] of elements.entries()) {
            const route = rows[index][4];
            if (route) record(route, index, el.closest('[data-menu-panel]') ? 5 : el.closest('nav') ? 4 : 3);
            if (el.matches('[aria-expanded=false]') && !(rows[index][3] & 1)) {
                const panel = el.hasAttribute('aria-controls')
                    ? document.getElementById(el.getAttribute('aria-controls'))
                    : el.closest('[data-menu]')?.querySelector('[data-menu-panel]');
                if (panel && !root.contains(panel)) panels.set(panel, index);
            }
        }
        // Includes the header search filters, account, mobile navigation and Admin tabs.
        for (const [panel, index] of panels) {
            for (const link of panel.querySelectorAll('a[href]')) {
                const name = routes.get(link.href);
                if (!name || link.matches('[aria-disabled=true],.disabled')) continue;
                const tab = link.closest('[role=tabpanel][hidden]');
                const control = tab && document.getElementById(tab.getAttribute('aria-labelledby'));
                record(name, index, 2, control ? label(control) : '');
            }
        }
        for (const tab of document.querySelectorAll('[data-menu-panel] [role=tabpanel][hidden]')) {
            const index = positions.get(document.getElementById(tab.getAttribute('aria-labelledby')));
            if (index === undefined) continue;
            for (const link of tab.querySelectorAll('a[href]')) record(routes.get(link.href), index, 2);
        }
        // The account and message menus are loaded on demand. Insist on actual links when open.
        for (const name of routes.values()) {
            const selector = name === 'send_message' || name === 'read_messages'
                ? '[aria-controls=messages-menu-panel]' : config.accountLinks.includes(name) ? '#user-menu-toggle' : '';
            if (selector) record(name, positions.get(document.querySelector(selector + '[aria-expanded=false]')), 1);
        }
        return paths;
    }
    function reveal(el) {
        // ResourceSpace scrolls inner panes independently. Never move the document or its header.
        for (let pane = el.parentElement; pane && pane !== document.body; pane = pane.parentElement) {
            const style = getComputedStyle(pane);
            const rect = el.getBoundingClientRect();
            const box = pane.getBoundingClientRect();
            if (['auto', 'scroll'].includes(style.overflowY) && (rect.top < box.top || rect.bottom > box.bottom)) {
                pane.scrollTop += rect.top - box.top + (rect.height - pane.clientHeight) / 2;
            }
            if (['auto', 'scroll'].includes(style.overflowX) && (rect.left < box.left || rect.right > box.right)) {
                pane.scrollLeft += rect.left - box.left + (rect.width - pane.clientWidth) / 2;
            }
        }
    }
    const choiceControls = {
        batch_mode: '#mainform select[name^=modeselect_][id^=modeselectinput_]:enabled',
        edit_selected: '#EditSelectedResourcesBtn:enabled',
        share_method: '#collectionform textarea#message, #collectionform input[name=generateurl][type=submit]',
        workflow_apply: '[data-workflow-submit]:enabled'
    };
    const validChoice = until => config.screens.includes(until) || Object.hasOwn(choiceControls, until);
    function markRowChoices() {
        // The application loads a row's options on demand. Do not load them on behalf of the user.
        for (const menu of document.querySelectorAll('#CentralSpace select.collectionactions:enabled')) {
            const eligible = menu.dataset.actionsPopulating === '0'
                || !!menu.querySelector('option[value="' + active.rowAction + '"]:enabled');
            menu.classList.toggle('guide-row-choice', eligible);
        }
    }
    function waitForChoice(until, rowAction) {
        active = {until};
        if (config.collectionActions.includes(rowAction)) {
            active.rowAction = rowAction;
            markRowChoices();
        }
        ring.hidden = true;
        render();
        observe();
        schedule();
    }
    // A field hint is plain language, never a selector. Match labels in the fresh snapshot only.
    // Captions, values and the match itself stay local. Ambiguous captions leave the page guide intact.
    function fieldOnArrival(shot, hint) {
        if (!hint || typeof hint !== 'string' || hint.length > 90) return null;
        const words = text => normalise(text).match(/[\p{L}\p{N}]+/gu) || [];
        const wanted = words(hint);
        if (!wanted.length) return null;
        let best = 0;
        let match = null;
        for (const [i, el] of shot.elements.entries()) {
            if (shot.context.rows[i][3] & 1 || !el.matches('input,textarea,select,[contenteditable=true]')
                || el.matches('[type=submit],[type=reset],[type=button]')
                || !el.closest('#CentralSpace,#modal,.single-resource')) continue;
            const question = el.closest('.Question');
            const label = el.labels?.[0] || question?.querySelector(':scope > label,:scope > form > label');
            const labelledBy = (el.getAttribute('aria-labelledby') || '').split(/\s+/)
                .map(id => document.getElementById(id)?.textContent).join(' ').trim();
            const caption = words(label?.textContent || labelledBy || el.getAttribute('aria-label'));
            if (!wanted.every(word => caption.includes(word))) continue;
            const score = wanted.length / caption.length;
            if (score > best) {
                best = score;
                match = i;
            } else if (score === best) match = null;
        }
        return match === null ? null : {target_id: shot.context.id + '-' + match, transition: 'handoff'};
    }
    function showStep(step, shot) {
        if (step.transition === 'choose' && validChoice(step.until)) {
            return waitForChoice(step.until, step.rowAction);
        }
        const {id, rows} = shot.context;
        const prefix = id + '-';
        if (!step.target_id.startsWith(prefix)) return refreshScreen();
        const index = step.target_id.slice(prefix.length);
        target = shot.elements[index];
        if (!target || rows[index][3] & 1) return refreshScreen();
        if (step.destination && shot.context.paths[step.destination]?.[0] !== Number(index)) {
            return refreshScreen();
        }
        if (!visible(target)) return refreshScreen();
        if (step.action && !shot.context.actions[index]?.includes(step.action)) return refreshScreen();
        active = {
            snapshot: shot, action: step.action, transition: step.transition,
            handoff: step.transition === 'handoff',
            batch: step.index !== undefined && ['batch_edit', 'batch_edit_collection'].includes(state.history.guide)
        };
        render();
        if (rows[index][2] === 'featured_menus') {
            const choices = [...target.querySelectorAll(editableMenu)].filter(visible);
            if (choices.length === 1) {
                target = choices[0];
            } else {
                // Highlight the choices together. Never pick a customer collection by position.
                target.classList.add('guide-choices');
                ring.hidden = true;
                observe();
                return;
            }
        }
        reveal(target);
        position();
        if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
            const rect = pointer.getBoundingClientRect();
            const origin = drawer.getBoundingClientRect();
            const start = state.pointer || {x: origin.left + 48, y: origin.bottom - 96};
            pointer.animate([
                {translate: (start.x - rect.left) + 'px ' + (start.y - rect.top) + 'px'},
                {translate: '0 0'}
            ], {duration: 1450, easing: 'ease-in-out'});
        }
        target.setAttribute('aria-describedby', [target.getAttribute('aria-describedby'), descriptionId]
            .filter(Boolean).join(' '));
        if (state.keyboard && target.matches('a,button,input,textarea,select,[tabindex]')) {
            target.focus({preventScroll: true});
        }
        observe();
    }
    async function ask(event, question = '', interaction = '') {
        if (controller || !config.configured) return;
        if (event !== 'screen') refreshes = 0;
        if (!question && state.history?.steps >= 12) return stop(t.end);
        if (state.history?.expires < Date.now() / 1000) {
            state = {};
            if (!question) return stop(t.expired);
        }
        if (question) state.dismissed = true;
        clearStep(!question && event !== 'show');
        if (question || event === 'show') delete state.pointer;
        pendingInteraction = interaction;
        const current = new AbortController();
        controller = current;
        const timeout = setTimeout(() => current.abort(), 50000);
        let staleCheck;
        let pendingObserver;
        state.pending = question;
        render();
        openPanel();
        try {
            // CentralSpace and the collection bar can finish after window.load.
            for (let attempt = 0; attempt < 40 && window.jQuery?.active; attempt++) {
                await new Promise(resolve => setTimeout(resolve, 100));
                if (controller !== current) return;
            }
            const shot = snapshot();
            if (!question) {
                pendingObserver = new MutationObserver(records => {
                    if (records.every(record => root.contains(record.target))) return;
                    clearTimeout(staleCheck);
                    staleCheck = setTimeout(() => {
                        if (controller === current && changed(shot, snapshot())) refreshScreen();
                    }, 250);
                });
                pendingObserver.observe(document.body, {
                    childList: true, subtree: true, attributes: true,
                    attributeFilter: ['hidden', 'inert', 'disabled', 'aria-expanded', 'aria-selected']
                });
            }
            const turn = JSON.stringify({
                event, question, interaction, context: shot.context, scope: config.scope,
                history: state.history, signature: state.signature
            });
            const response = await fetch(config.endpoint, {
                method: 'POST', credentials: 'same-origin', redirect: 'error', signal: current.signal,
                body: new URLSearchParams({ajax: 'true', turn, ...csrf})
            });
            const result = await response.json();
            if (controller !== current) return;
            if (!response.ok) {
                const key = result.error;
                return stop(Object.hasOwn(t, key) ? t[key] : t.failure);
            }
            if (!result.history || typeof result.answer !== 'string'
                || (question && result.history.goal !== question)) throw new Error();
            if (!question && changed(shot, snapshot())) return refreshScreen();
            controller = null;
            pendingInteraction = null;
            delete state.pending;
            delete state.dismissed;
            state.history = result.history;
            state.signature = result.signature;
            const handoff = result.complete ? fieldOnArrival(shot, result.field_label) : null;
            state.turns = [...(state.turns || []), {
                question, answer: handoff ? result.answer + ' ' + t.field_found : result.answer, sources: result.sources,
                complete: result.complete, draft: result.draft
            }].slice(-13);
            save();
            if (result.step || handoff) {
                showStep(result.step || handoff, shot);
            } else {
                ring.hidden = true;
                render();
                openPanel();
            }
        } catch (error) {
            if (controller === current || (controller === null && !current.signal.aborted)) {
                stop(current.signal.aborted ? t.timeout : t.failure);
            }
        } finally {
            pendingObserver?.disconnect();
            clearTimeout(staleCheck);
            clearTimeout(timeout);
        }
    }
    form.addEventListener('submit', e => {
        e.preventDefault();
        const question = input.value.trim();
        if (!question || controller || welcomeTimer) return;
        input.value = '';
        ask(state.onboarding ? 'onboarding' : 'question', question);
    });
    input.addEventListener('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
            e.preventDefault();
            form.requestSubmit();
        }
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && (active || !drawer.inert)) closePanel();
    });
    document.addEventListener('click', e => {
        if (!active || root.contains(e.target) || !e.isTrusted) return;
        rememberPointer();
        refreshes = 0;
        if (active.until) return schedule();
        if (target.contains(e.target)) {
            // Focusing a field is not an edit, and a form submission may unload the page.
            if (!target.matches('input,textarea,select,[contenteditable=true]') || target.matches('[type=submit],[type=button]')) {
                active.interaction = 'activate';
            }
        } else if (!active.interaction) active.interaction = 'other';
        schedule();
    }, true);
    function fieldChanged(e) {
        if (!active || !e.isTrusted || e.isComposing || !target) return;
        if (active.batch && active.transition === 'input') {
            // Any edit mode is valid, including leaving the default in place. Wait for the actual field.
            if (!e.target.closest('#mainform') || e.target.matches('[name^=modeselect_],[name^=editthis_]')) return;
        } else if (!target.contains(e.target)) return;
        if (active.action && !target.querySelector('option[value="' + active.action + '"]:checked')) {
            active.interaction = 'other';
        } else {
            active.interaction = 'input';
        }
        schedule();
    }
    document.addEventListener('input', fieldChanged, true);
    document.addEventListener('change', fieldChanged, true);
    document.addEventListener('submit', e => {
        if (!active || !e.isTrusted || root.contains(e.target)) return;
        active.interaction = 'submit';
        schedule();
    }, true);
    window.addEventListener('resize', schedule);
    root.addEventListener('ResourceBotConfigured', e => {
        if (config.configured === e.detail) return;
        config.configured = e.detail === true;
        if (controller || active) stop();
        render();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted && active) refreshScreen();
    });
    window.addEventListener('scroll', reposition, true);
    window.visualViewport?.addEventListener('resize', reposition);
    window.addEventListener('pagehide', () => {
        // Invalidate first. A late fetch rejection must never clear the next page's continuation.
        const outgoing = controller;
        controller = null;
        outgoing?.abort();
        clearTimeout(timer);
        observer.disconnect();
        state.open = !drawer.inert;
        if ((active || pendingInteraction) && !state.dismissed && state.history?.offer) {
            rememberPointer();
            state.interaction = active?.interaction || pendingInteraction || 'other';
            state.until = active?.until;
            state.rowAction = active?.rowAction;
            state.travelling = Date.now();
        }
        save();
    });
    render();
    if (state.open && config.configured) openPanel();
    else hidePanel();
    if (config.configured && state.travelling && Date.now() - state.travelling < 30000) {
        const interaction = state.interaction || 'other';
        const until = state.until;
        const rowAction = state.rowAction;
        delete state.rowAction;
        delete state.until;
        delete state.interaction;
        delete state.travelling;
        save();
        openPanel();
        if (until && validChoice(until)) return waitForChoice(until, rowAction);
        if (state.pointer) parkPointer();
        window.addEventListener('load', () => {
            if (!drawer.inert) timer = setTimeout(() => ask('screen', '', interaction), 750);
        }, {once: true});
    }
}
