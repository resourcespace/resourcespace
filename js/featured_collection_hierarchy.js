/* One permission-scoped snapshot for consecutive CentralSpace navigations. */
let featuredCollectionHierarchyCache;

// Collection edits, membership changes and drag reordering all use jQuery AJAX.
jQuery(document).on('ajaxSuccess', (event, xhr) => {
    if (xhr.getResponseHeader('X-ResourceSpace-Featured-Collections-Changed')) {
        featuredCollectionHierarchyCache = undefined;
        document.getElementById('fc-hierarchy-layout')?.dispatchEvent(new Event('hierarchyChanged'));
    }
});

function initFeaturedCollectionHierarchy(config) {
    const layout = document.getElementById('fc-hierarchy-layout');
    const toggle = document.getElementById('fc-hierarchy-toggle');
    if (!layout || !toggle || layout.dataset.initialised) {
        return;
    }
    layout.dataset.initialised = 'true';

    const panel = layout.querySelector('#fc-hierarchy-panel');
    const tree = panel.querySelector('.fc-hierarchy-tree');
    const status = panel.querySelector('.fc-hierarchy-status');
    const toggleAll = panel.querySelector('[data-fc-action="toggle-all"]');
    const error = document.getElementById('fc-hierarchy-error');
    const branchesKey = 'rs-featured-branches:' + config.account;
    const guestKey = 'rs-featured-hierarchy:' + config.account;
    let expanded = new Set();
    let open = config.open;
    let hierarchy;
    let loading;
    const pending = [];
    let frame;
    let currentLink;
    let restoreScroll = true;
    const scrollKey = 'rs-featured-scroll:' + config.account;
    let savedScroll = 0;
    try {
        savedScroll = Number(sessionStorage.getItem(scrollKey)) || 0;
        expanded = new Set(JSON.parse(sessionStorage.getItem(branchesKey) || '[]'));
        if (!config.userPreference) {
            open = localStorage.getItem(guestKey) === '1';
        }
    } catch (storageError) {
        // The hierarchy still works if browser storage is unavailable.
    }

    // UICenter already accounts for the header and the open collection bar.
    const centre = document.getElementById('UICenter');
    const resize = new ResizeObserver(() => {
        if (!layout.isConnected) {
            resize.disconnect();
        } else if (open) {
            const top = panel.getBoundingClientRect().top + centre.scrollTop;
            const bottom = centre.getBoundingClientRect().bottom;
            const toggleHeight = document.querySelector('.collection-bar-toggle-button')?.offsetHeight || 0;
            panel.style.setProperty('--fc-available-height', (bottom - top - toggleHeight - 16) + 'px');
        }
    });
    resize.observe(centre);
    resize.observe(layout);

    function saveBranches() {
        try {
            sessionStorage.setItem(branchesKey, JSON.stringify([...expanded]));
        } catch (storageError) {
            // Retaining expanded branches is optional when storage is unavailable.
        }
    }

    function expandCurrentPath(parents) {
        if (config.current !== config.root && hierarchy[config.current]) {
            expanded.add(config.current);
        }
        for (let parent = parents.get(config.current); parent !== undefined && parent !== config.root;
            parent = parents.get(parent)) {
            expanded.add(parent);
        }
    }

    function createRow([ref, name, href, category]) {
        const item = document.createElement('li');
        const row = document.createElement('div');
        row.className = 'fc-hierarchy-row';
        const link = document.createElement('a');
        link.href = href;
        const typeIcon = document.createElement('i');
        typeIcon.className = category ? 'icon-folder' : 'icon-layout-dashboard';
        typeIcon.setAttribute('aria-hidden', 'true');
        const label = document.createElement('span');
        label.textContent = name;
        link.append(typeIcon, label);
        if (ref === config.current) {
            link.setAttribute('aria-current', 'page');
            link.setAttribute('aria-label', name + ', ' + config.currentLabel);
            currentLink = link;
        }
        item.append(row);
        if (hierarchy[ref]) {
            const button = document.createElement('button');
            const icon = document.createElement('i');
            const children = document.createElement('ul');
            children.id = 'fc-hierarchy-branch-' + ref;
            button.type = 'button';
            button.className = 'fc-hierarchy-link fc-hierarchy-branch';
            button.dataset.branch = ref;
            button.setAttribute('aria-label', config.branch.replace('%name', () => name));
            button.setAttribute('aria-controls', children.id);
            icon.className = 'icon-chevron-right';
            icon.setAttribute('aria-hidden', 'true');
            button.append(icon);
            row.append(button);
            item.append(children);
            setBranch(button, children, expanded.has(ref));
            if (expanded.has(ref)) {
                pending.push({list: children, parent: ref, index: 0});
            }
        } else {
            row.classList.add('fc-hierarchy-leaf');
        }
        row.append(link);
        return item;
    }

    function restorePosition() {
        panel.scrollTop = savedScroll;
        if (currentLink?.isConnected) {
            const bounds = currentLink.getBoundingClientRect();
            const viewport = panel.getBoundingClientRect();
            if (bounds.top < viewport.top || bounds.bottom > viewport.bottom) {
                panel.scrollTop += bounds.top - viewport.top - (viewport.height - bounds.height) / 2;
            }
        }
    }

    // Bound both script time and the amount of new layout work per frame, even for one wide branch.
    function renderBatch() {
        frame = undefined;
        if (!open || !layout.isConnected) {
            return;
        }
        const start = performance.now();
        let remaining = 64;
        while (pending.length && remaining > 0 && performance.now() - start < 5) {
            const job = pending[pending.length - 1];
            const rows = hierarchy[job.parent] || [];
            const fragment = document.createDocumentFragment();
            while (job.index < rows.length && remaining > 0) {
                fragment.append(createRow(rows[job.index++]));
                remaining--;
                if (pending[pending.length - 1] !== job || performance.now() - start >= 5) {
                    break;
                }
            }
            job.list.append(fragment);
            if (job.index === rows.length && pending[pending.length - 1] === job) {
                pending.pop();
            }
        }
        if (pending.length) {
            frame = requestAnimationFrame(renderBatch);
        } else {
            tree.removeAttribute('aria-busy');
            if (restoreScroll) {
                restorePosition();
                restoreScroll = false;
            }
        }
    }

    function populate(list, parent) {
        if (list === tree) {
            pending.length = 0;
            currentLink = undefined;
        }
        list.replaceChildren();
        pending.push({list, parent, index: 0});
        tree.setAttribute('aria-busy', 'true');
        if (frame) {
            cancelAnimationFrame(frame);
            frame = undefined;
        }
        if (open) {
            renderBatch();
        }
    }

    function setBranch(button, list, show) {
        button.setAttribute('aria-expanded', String(show));
        list.hidden = !show;
    }

    function hasExpandedBranch() {
        // Expanded descendants are visible only when their top-level branch is also expanded.
        return (hierarchy[config.root] || []).some(([ref]) => hierarchy[ref] && expanded.has(ref));
    }

    function updateToggleAll() {
        toggleAll.hidden = !(hierarchy[config.root] || []).some(([ref]) => hierarchy[ref]);
        toggleAll.textContent = hasExpandedBranch() ? config.collapseAll : config.expandAll;
    }

    async function load() {
        if (hierarchy || loading) {
            return;
        }
        status.textContent = config.loading;
        if (featuredCollectionHierarchyCache?.key !== config.cacheKey
            || Date.now() - featuredCollectionHierarchyCache.time > 30000) {
            const request = fetch(config.url).then(response => {
                if (!response.ok) {
                    throw new Error('Featured Collections hierarchy request failed');
                }
                return response.json();
            }).then(({data}) => {
                const parents = new Map();
                for (const [parent, children] of Object.entries(data)) {
                    for (const [ref] of children) {
                        parents.set(ref, Number(parent));
                    }
                }
                return {data, parents};
            });
            featuredCollectionHierarchyCache = {key: config.cacheKey, time: Date.now(), request};
        }
        const cache = featuredCollectionHierarchyCache;
        loading = cache;
        try {
            const {data, parents} = await cache.request;
            if (loading !== cache || !layout.isConnected) {
                return;
            }
            hierarchy = data;
            expandCurrentPath(parents);
            const current = hierarchy[parents.get(config.current)]?.find(([ref]) => ref === config.current);
            panel.querySelector('.fc-hierarchy-current').textContent = current
                ? config.currentLabel + ' ' + current[1] : '';
            restoreScroll = true;
            populate(tree, config.root);
            updateToggleAll();
            status.textContent = hierarchy[config.root] ? '' : config.empty;
        } catch (loadError) {
            if (featuredCollectionHierarchyCache === cache) {
                featuredCollectionHierarchyCache = undefined;
            }
            if (loading === cache) {
                status.textContent = config.error;
            }
        } finally {
            if (loading === cache) {
                loading = undefined;
            }
        }
    }

    layout.addEventListener('hierarchyChanged', () => {
        savedScroll = panel.scrollTop;
        hierarchy = undefined;
        pending.length = 0;
        loading = undefined;
        if (open) {
            load();
        }
    });

    function showPanel(show) {
        open = show;
        panel.hidden = !show;
        layout.classList.toggle('is-open', show);
        toggle.setAttribute('aria-expanded', String(show));
        toggle.querySelector('span').textContent = show ? config.hide : config.show;
        if (show) {
            if (pending.length && !frame) {
                renderBatch();
            }
            load();
        }
    }

    toggle.addEventListener('click', async () => {
        const show = !open;
        if (toggle.getAttribute('aria-disabled') === 'true') {
            return;
        }
        toggle.setAttribute('aria-disabled', 'true');
        error.textContent = '';
        try {
            if (config.userPreference) {
                const response = await fetch(config.url, {
                    method: 'POST',
                    body: new URLSearchParams({...config.token, open: show ? '1' : '0', ajax: 'true'})
                });
                if (!response.ok) {
                    throw new Error('Featured Collections preference request failed');
                }
            } else {
                try {
                    localStorage.setItem(guestKey, show ? '1' : '0');
                } catch (storageError) {
                    // Opening the panel does not depend on being able to store the guest preference.
                }
            }
            showPanel(show);
        } catch (saveError) {
            error.textContent = config.error;
        } finally {
            toggle.removeAttribute('aria-disabled');
        }
    });

    // A user scrolling during a long render takes precedence over the saved position.
    panel.addEventListener('wheel', () => { restoreScroll = false; }, {passive: true});
    panel.addEventListener('touchmove', () => { restoreScroll = false; }, {passive: true});

    panel.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            try {
                sessionStorage.setItem(scrollKey, panel.scrollTop);
            } catch (storageError) {
                // Navigation also works without session storage.
            }
            CentralSpaceLoad(link, true);
            return;
        }
        const button = event.target.closest('button');
        if (!button || !hierarchy) {
            return;
        }
        restoreScroll = false;
        if (button === toggleAll) {
            if (hasExpandedBranch()) {
                expanded.clear();
            } else {
                expanded = new Set(Object.keys(hierarchy).map(Number));
                expanded.delete(config.root);
            }
            populate(tree, config.root);
        } else if (button.dataset.branch) {
            const ref = Number(button.dataset.branch);
            const list = document.getElementById(button.getAttribute('aria-controls'));
            if (expanded.has(ref)) {
                expanded.delete(ref);
                setBranch(button, list, false);
                // Reuse completed branches. Only an interrupted subtree needs rebuilding.
                let interrupted = false;
                for (let i = pending.length - 1; i >= 0; i--) {
                    if (list.contains(pending[i].list)) {
                        pending.splice(i, 1);
                        interrupted = true;
                    }
                }
                if (interrupted) {
                    list.replaceChildren();
                }
            } else {
                expanded.add(ref);
                setBranch(button, list, true);
                if (!list.childElementCount) {
                    populate(list, ref);
                }
            }
        }
        updateToggleAll();
        saveBranches();
    });

    showPanel(open);
}
