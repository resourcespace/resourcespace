/* One permission-scoped snapshot for consecutive CentralSpace navigations. */
let featuredCollectionHierarchyCache;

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
    try {
        expanded = new Set(JSON.parse(sessionStorage.getItem(branchesKey) || '[]'));
        if (!config.userPreference) {
            open = localStorage.getItem(guestKey) === '1';
        }
    } catch (storageError) {
        // The hierarchy still works if browser storage is unavailable.
    }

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

    function populate(list, parent) {
        const pending = [[list, parent]];
        while (pending.length) {
            const [target, branch] = pending.pop();
            const content = document.createDocumentFragment();
            for (const [ref, name, href, category] of hierarchy[branch] || []) {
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
                        pending.push([children, ref]);
                    }
                } else {
                    row.classList.add('fc-hierarchy-leaf');
                }
                row.append(link);
                content.append(item);
            }
            target.replaceChildren(content);
            target.dataset.populated = 'true';
        }
    }

    function setBranch(button, list, show) {
        button.setAttribute('aria-expanded', String(show));
        list.hidden = !show;
    }

    function hasExpandedBranch() {
        // Expanded descendants are visible only when their top-level branch is also expanded.
        return tree.querySelector(':scope > li > .fc-hierarchy-row > [aria-expanded="true"]') !== null;
    }

    function updateToggleAll() {
        toggleAll.hidden = !tree.querySelector('.fc-hierarchy-branch');
        toggleAll.textContent = hasExpandedBranch() ? config.collapseAll : config.expandAll;
    }

    async function load() {
        if (hierarchy) {
            return;
        }
        status.textContent = config.loading;
        try {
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
            try {
                const {data, parents} = await cache.request;
                hierarchy = data;
                expandCurrentPath(parents);
            } catch (requestError) {
                if (featuredCollectionHierarchyCache === cache) {
                    featuredCollectionHierarchyCache = undefined;
                }
                throw requestError;
            }
            if (!layout.isConnected) {
                return;
            }
            populate(tree, config.root);
            updateToggleAll();
            status.textContent = hierarchy[config.root] ? '' : config.empty;
        } catch (loadError) {
            status.textContent = config.error;
        }
    }

    function showPanel(show) {
        open = show;
        panel.hidden = !show;
        layout.classList.toggle('is-open', show);
        toggle.setAttribute('aria-expanded', String(show));
        toggle.querySelector('span').textContent = show ? config.hide : config.show;
        if (show) {
            load();
        }
    }

    toggle.addEventListener('click', async () => {
        const show = !open;
        toggle.disabled = true;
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
            toggle.disabled = false;
        }
    });

    panel.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            CentralSpaceLoad(link, true);
            return;
        }
        const button = event.target.closest('button');
        if (!button || !hierarchy) {
            return;
        }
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
            } else {
                expanded.add(ref);
                setBranch(button, list, true);
                if (!list.dataset.populated) {
                    populate(list, ref);
                }
            }
        }
        updateToggleAll();
        saveBranches();
    });

    showPanel(open);
}
