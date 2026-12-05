ResourceSpace.Modules.Header = (() => {
    const header = document.querySelector('header');
    const uiCenter = document.getElementById('UICenter');
    const primaryNavOverflowThreshold = 6;
    let stickyHeaderLastScrollTop = 0;
    const updateCssHeaderVarsObserver = new ResizeObserver(updateCssHeaderVars);
    let updateCssHeaderVarsInProgress = false;
    let adminMenuLastSectionTrigger = null;
    const isiOS = /iPad|iPhone|iPod/.test(navigator.userAgent);

    function init() {
        if (!header) return;

        bindEvents();
    }

    function bindEvents() {
        // For mobile devices, make only the header search be "sticky"
        const mq_mobile = ResourceSpace.media.max('tablet');
        mq_mobile.addEventListener('change', makeStickyHeader);
        mq_mobile.addEventListener('change', handleAdminMenuViewportChange);
        document.getElementById('menu-overlay')?.addEventListener('click', closeAdminMenu);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeAdminMenu();
                closeSearchPanel(true);
                return;
            }
            trapAdminMenuFocus(e);
        });
        makeStickyHeader(mq_mobile);

        updateCssHeaderVars();

        if (isiOS && uiCenter) {
            let uiCenterResizeTimer;

            function updateUiCenterHeight() {
                const { bottom } = header.getBoundingClientRect();
                uiCenter.style.setProperty('--uicenter-height', `calc(100% - ${bottom}px)`);
            }

            const headerResizeObserver = new ResizeObserver(() => {
                clearTimeout(uiCenterResizeTimer);
                uiCenterResizeTimer = setTimeout(updateUiCenterHeight, 80);
            });

            updateUiCenterHeight();
            headerResizeObserver.observe(header);
        }

        header.addEventListener('click', (e) => {

            const adminMenuToggle = e.target.closest('#admin-menu-toggle');
            const adminMenuClose = e.target.closest('#admin-menu-close');
            const background = e.target.matches('#search-panel-background');
            const adminMenuSectionTitle = e.target.closest('.admin-menu-section-title');
            const adminMenuBack = e.target.closest('#admin-menu-back');
            const adminMenuSectionTrigger = e.target.closest('.admin-menu-section-trigger');

            if (adminMenuSectionTitle) {
                e.preventDefault();
                CentralSpaceLoad(adminMenuSectionTitle, true);
                return;
            }

            if (adminMenuSectionTrigger) {
                e.preventDefault();

                const section = adminMenuSectionTrigger.closest('.admin-menu-section');

                adminMenuLastSectionTrigger = adminMenuSectionTrigger;

                const sectionLabel = document.getElementById('admin-menu-section-label');
                if (sectionLabel) {
                    sectionLabel.textContent = adminMenuSectionTrigger.getAttribute('aria-label');
                    sectionLabel.hidden = false;
                }

                document
                    .querySelectorAll('#admin-menu-content .admin-menu-section')
                    .forEach((item) => {
                        item.classList.remove('admin-menu-section-active');
                    });

                section.classList.add('admin-menu-section-active');

                document
                    .getElementById('admin-menu-panel')
                    ?.classList.add('admin-menu-mobile-section-open');

                document
                    .getElementById('admin-menu-back')
                    ?.removeAttribute('hidden');

                document.getElementById('admin-menu-close')?.focus();

                return;
            }            

            if (adminMenuBack) {
                e.preventDefault();
                resetAdminMenuMobileState();
                adminMenuLastSectionTrigger?.focus();
                return;
            }

            if (adminMenuToggle) {
                e.preventDefault();
                toggleAdminMenu(e);
                return;
            }

            if (adminMenuClose) {
                e.preventDefault();
                closeAdminMenu();
                return;
            }

            if (background) {
                ResourceSpace.Modules.MenuOverlay?.closeOpenMenu();
                closeAdminMenu();
                closeSearchPanel();
                return;
            }

            // The search container is being replaced in the DOM as part of the reloadSearchBar()
            const headerSearch = e.target.closest('.header-search-field');
            if (!headerSearch && !background) return;

            if (
                // The open/close buttons for the search (filter) panel
                e.target.matches('.input-wrapper > button:last-of-type')
                || e.target.matches('section > button')
                
                // Clicking on the search (filter) panel links (except the "Clear filters" one), or on the search button
                // will close the panel
                || e.target.closest('#simplesearchbuttons .search-actions-secondary')
                || (
                    e.target.matches('#simplesearchbuttons .search-actions-primary > input')
                    // Using e.detail to avoid trigger being called when the form is submitted on Enter (which seems to
                    // call click on the submit input virtually)
                    && e.detail > 0
                )
                || (e.target.matches('#search-panel-background'))
            ) {
                toggleSearchPanel(e);
            } else if (e.target.matches('.input-wrapper > button[type="submit"]')) {
                closeSearchPanel();
            }
        });

        jQuery('#CentralSpace')?.on('CentralSpaceLoaded', closeAdminMenu);
        jQuery('#modal')?.on('CentralSpaceLoaded', closeAdminMenu);

        jQuery('#CentralSpace')?.on('CentralSpaceLoaded', closeSearchPanel);
        jQuery('#modal')?.on('CentralSpaceLoaded', closeSearchPanel);

        // Overflow primary navigation links on smaller desktop sizes (e.g. 1366 - 1500px) since there won't be enough
        // space for maximum six links (see render_header_links()).
        window.addEventListener('resize', handlePrimaryNavigationOverflow);
        handlePrimaryNavigationOverflow();

        handleResourceTypesFilter();
    }

    function makeStickyHeader(e) {
        if (e.matches) {
            uiCenter.addEventListener('scroll', handleStickyHeaderScroll);
            updateCssHeaderVarsObserver.observe(header);
        } else {
            uiCenter.removeEventListener('scroll', handleStickyHeaderScroll);
            resetStickyHeader();
            updateCssHeaderVarsObserver.disconnect();
        }
    }

    function handleStickyHeaderScroll() {
        const maxScroll = uiCenter.scrollHeight - uiCenter.clientHeight;
        const currentScroll = Math.max(0, Math.min(uiCenter.scrollTop, maxScroll));
        const scrollThreshold = 10; // avoid jittering
        const logo = header.querySelector('.logo');
        const actions = header.querySelector('.actions');

        if (updateCssHeaderVarsInProgress) return;

        if (currentScroll > 0 && Math.abs(currentScroll - stickyHeaderLastScrollTop) <= scrollThreshold) return;

        if (currentScroll > stickyHeaderLastScrollTop + scrollThreshold) {
            logo.classList.add('is-collapsed');
            actions.classList.add('is-collapsed');
            header.classList.add('is-compact');
        } else if (currentScroll < stickyHeaderLastScrollTop - scrollThreshold) {
            resetStickyHeader();
        }

        stickyHeaderLastScrollTop = currentScroll;
    }

    function resetStickyHeader() {
        const logo = header.querySelector('.logo');
        const actions = header.querySelector('.actions');

        logo?.classList.remove('is-collapsed');
        actions?.classList.remove('is-collapsed');
        header?.classList.remove('is-compact');
    }

    function updateCssHeaderVars() {
        updateCssHeaderVarsInProgress = true;
        requestAnimationFrame(() => {
            // reset before the next repaint (rendering cycle)
            updateCssHeaderVarsInProgress = false;
        });

        const headerBB = header.getBoundingClientRect();
        const actions = header.querySelector('.actions');

        document.documentElement.style.setProperty('--js-header-container-bottom', `${headerBB.bottom}px`);

        if (actions) {
            const actionsBB = actions.getBoundingClientRect();

            document.documentElement.style.setProperty(
                '--js-header-actions-bottom',
                `${actionsBB.bottom}px`
            );
        }
    }

    // Wait for the current CSS transitions, including a transition reversed by a rapid second click.
    function hideAfterTransition(panel, isClosed) {
        const transitions = panel.getAnimations().map(animation => animation.finished);
        Promise.allSettled(transitions).then(() => {
            if (isClosed()) panel.hidden = true;
        });
    }

    function toggleSearchPanel(e) {
        const isEvent = e?.target;

        if (isEvent) {
            e.stopPropagation();
        }

        const is_small_screen = ResourceSpace.media.max('desktop').matches;
        const target = isEvent ? e.target : e;
        const form = header.querySelector('form');
        const panel = document.getElementById('search-filters-panel');
        const isOpen = !form.classList.contains('filters-open');
        if (isOpen) {
            panel.hidden = false;
            panel.getBoundingClientRect();
        }
        panel.inert = !isOpen;
        form.classList.toggle('filters-open', isOpen);
        form.querySelector('.input-wrapper > button:last-of-type')
            .setAttribute('aria-expanded', String(isOpen));

        if (isOpen) {
            ResourceSpace.Modules.MenuOverlay?.closeOpenMenu();
            closeAdminMenu();
            updateMenuOverlay(false, true);

            if (is_small_screen) {
                target.classList.replace('icon-sliders-horizontal', 'icon-circle-x');
            }
        } else {
            updateMenuOverlay(false, false);
            hideAfterTransition(panel, () => !form.classList.contains('filters-open'));
            if (is_small_screen) target.classList.replace('icon-circle-x', 'icon-sliders-horizontal');
        }
    }

    function closeSearchPanel(restoreFocus = false) {
        const openPanel = header.querySelector('.header-search-field .input-wrapper > button[aria-expanded="true"]');

        if (openPanel) {
            toggleSearchPanel(openPanel);
            if (restoreFocus === true) openPanel.focus();
        }
    }


    function toggleAdminMenu(e) {
        if (e?.stopPropagation) {
            e.stopPropagation();
        }

        const toggle = document.getElementById('admin-menu-toggle');
        const panel = document.getElementById('admin-menu-panel');
        const closeButton = document.getElementById('admin-menu-close');
        const isMobile = ResourceSpace.media.max('tablet').matches;

        if (!toggle || !panel) {
            return;
        }

        const isOpen = toggle.getAttribute('aria-expanded') !== 'true';
        panel.inert = !isOpen;

        if (isOpen) {
            ResourceSpace.Modules.MenuOverlay?.closeOpenMenu();
            closeSearchPanel();

            toggle.setAttribute('aria-expanded', 'true');
            panel.hidden = false;

            if (closeButton) {
                closeButton.hidden = false;
            }

            panel.getBoundingClientRect();
            panel.classList.add('admin-menu-open');
            if (isMobile) closeButton?.focus();

            updateMenuOverlay(isMobile, true);

        } else {
            toggle.setAttribute('aria-expanded', 'false');
            panel.classList.remove('admin-menu-open');

            if (closeButton) {
                closeButton.hidden = true;
            }

            updateMenuOverlay(isMobile, false);

            hideAfterTransition(panel, () => toggle.getAttribute('aria-expanded') !== 'true');
        }
    }

    function closeAdminMenu() {
        const toggle = document.getElementById('admin-menu-toggle');

        if (toggle?.getAttribute('aria-expanded') === 'true') {
            toggleAdminMenu(toggle);
            toggle.focus();
        }

        resetAdminMenuMobileState();
    }

    function resetAdminMenuMobileState() {
        const panel = document.getElementById('admin-menu-panel');

        if (!panel) {
            return;
        }

        panel.classList.remove('admin-menu-mobile-section-open');

        panel
            .querySelectorAll('.admin-menu-section-active')
            .forEach((section) => {
                section.classList.remove('admin-menu-section-active');
            });

        document
            .getElementById('admin-menu-back')
            ?.setAttribute('hidden', '');

        const sectionLabel = document.getElementById('admin-menu-section-label');
        if (sectionLabel) {
            sectionLabel.hidden = true;
            sectionLabel.textContent = '';
        }
    }

    function handleAdminMenuViewportChange(e) {
        const toggle = document.getElementById('admin-menu-toggle');
        const isOpen = toggle?.getAttribute('aria-expanded') === 'true';

        if (isOpen) {
            updateMenuOverlay(e.matches, true);
        }

        if (!e.matches) {
            resetAdminMenuMobileState();
        }
    }

    function updateMenuOverlay(isMobile, isOpen) {
        const menuOverlay = document.getElementById('menu-overlay');
        const searchBackground = jQuery('#search-panel-background');

        if (!isOpen) {
            if (menuOverlay) {
                menuOverlay.hidden = true;
            }

            searchBackground.stop(true, true).hide();
            return;
        }

        if (isMobile) {
            searchBackground.stop(true, true).hide();

            if (menuOverlay) {
                menuOverlay.hidden = false;
            }
        } else {
            if (menuOverlay) {
                menuOverlay.hidden = true;
            }

            searchBackground.stop(true, true).show();
        }
    }

    function trapAdminMenuFocus(e) {
        if (
            e.key !== 'Tab'
            || !ResourceSpace.media.max('tablet').matches
            || document.getElementById('admin-menu-toggle')?.getAttribute('aria-expanded') !== 'true'
        ) {
            return;
        }

        const panel = document.getElementById('admin-menu-panel');
        const closeButton = document.getElementById('admin-menu-close');

        const focusable = [
            ...panel.querySelectorAll('a[href], button:not([hidden])'),
            closeButton,
        ].filter((element) => element && element.getClientRects().length > 0);

        if (focusable.length === 0) {
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }


    function reloadSearchBar() {
        console.debug('Reloading the search (filter) panel container...');
        const searchBar_jq = jQuery('search#SearchBox');
        const url = `${baseurl_short}pages/ajax/reload_searchbar.php?ajax=true&pagename=${encodeURIComponent(pagename)}`;

        jQuery.get(url, function(response) {
            const response_jq = jQuery(response);
            const newSearchBar_jq = response_jq.is('search#SearchBox')
                ? response_jq
                : response_jq.find('search#SearchBox').first();

            if (!newSearchBar_jq.length) {
                console.warn('Invalid response content received (no search#SearchBox)! Unable to reload the search (filter) panel container.');
                return;
            }

            searchBar_jq.replaceWith(newSearchBar_jq);

            handleResourceTypesFilter();
        });

        return;
    }

    const nav = header?.querySelector('nav.primary-navigation');
    let list = nav?.querySelector(':scope > ul');
    let panel = nav?.querySelector('ul.menu-panel');

    let navigationRequest;

    function reloadNavigation() {
        const menus = header?.querySelectorAll('nav.primary-navigation');
        if (menus?.length !== 2) return;

        navigationRequest?.abort();
        navigationRequest = jQuery.get(baseurl_short + 'pages/ajax/reload_navigation.php', {ajax: true}, (html) => {
            const fragment = new DOMParser().parseFromString(html, 'text/html');
            const updated = fragment.querySelectorAll('body > nav.primary-navigation');
            if (updated.length !== menus.length) return;

            for (const [index, menu] of menus.entries()) {
                if (menu.querySelector('[data-menu-trigger][aria-expanded="true"]')) {
                    ResourceSpace.Modules.MenuOverlay.closeOpenMenu();
                }
                menu.replaceChildren(...updated[index].children);
            }
            list = nav.querySelector(':scope > ul');
            panel = nav.querySelector('ul.menu-panel');
            handlePrimaryNavigationOverflow();
        }, 'html');
    }

    function handlePrimaryNavigationOverflow() {
        // Add the missing <li class="menu-overflow"><ul class="menu-panel" data-menu-panel role="menu" hidden></ul></li>
        // that render_header_links() would create otherwise
        if (list && !panel && getPrimaryNavigationLinkItems().length <= primaryNavOverflowThreshold) {
            const li = document.createElement('li');
            li.className = 'menu-overflow';

            const ul = document.createElement('ul');
            ul.className = 'menu-panel';
            ul.setAttribute('data-menu-panel', '');
            ul.setAttribute('role', 'menu');
            ul.hidden = true;

            li.appendChild(ul);

            list.appendChild(li);
            panel = nav?.querySelector('ul.menu-panel');
        }

        if (!list || !panel || ResourceSpace.media.max('desktop').matches) return;

        restorePrimaryNavOverflowItems();

        const items = getPrimaryNavigationLinkItems();
        const maxNavWidth = getAvailableNavWidth();

        while (
            items.length
            && (
                items.length > primaryNavOverflowThreshold
                || nav.getBoundingClientRect().width > maxNavWidth
            )
        ) {
            const lastItem = items.pop();
            moveToPanel(lastItem);
        }
    }

    function getAvailableNavWidth() {
        const headerBB = header.getBoundingClientRect();
        const headerStyle = getComputedStyle(header);
        const gap = parseFloat(headerStyle.columnGap || headerStyle.gap || 0);
        const totalGapWidth = gap * (header.children.length - 1);

        const siblingWidths = [...header.children]
            .filter((el) => el !== nav)
            .reduce((total, el) => {
                let elWidth = el.getBoundingClientRect().width; 

                if (el.classList.contains('logo')) {
                    elWidth = parseInt(getComputedStyle(el).width, 10);
                } else if(el.classList.contains('header-search-field')) {
                    // Same as CSS clamp rule for `#header-container .header-search-field`
                    elWidth = Math.min(Math.max(320, headerBB.width * 0.38), 400);
                }

                return total + elWidth;
            }, 0);

        return headerBB.width - totalGapWidth - siblingWidths;
    }

    function getPrimaryNavigationLinkItems() {
        return [...list.children].filter(
            (el) => el.matches('li') && !el.classList.contains('menu-overflow') && !el.closest('.menu-panel')
        );
    }

    function moveToPanel(item) {
        item.classList.add('menu-item');
        item.querySelector('a')?.setAttribute('role', 'menuitem');
        panel.prepend(item);
    }

    function restorePrimaryNavOverflowItems() {
        const items = [...panel.children];
        const listItemMenuOverflow = panel.closest('li.menu-overflow');

        items.forEach((item) => {
            const listItems = getPrimaryNavigationLinkItems();
            if (listItems.length && listItems.length < primaryNavOverflowThreshold) {
                item.classList.remove('menu-item');
                item.querySelector('a')?.removeAttribute('role');
                list.insertBefore(item, listItemMenuOverflow);
            }
        });
    }

    function handleResourceTypesFilter() {
        const resource_type_selector = jQuery('#restypes\\[\\]');

        resource_type_selector.select2({
            closeOnSelect: false,
        });

        bindResourceTypeSelectorEvents(resource_type_selector);
    }

    /**
     * @see https://select2.org/programmatic-control/events
     */
    function bindResourceTypeSelectorEvents(resource_type_selector) {
        // When clearing the search filters on the panel, select only the "All resource types" (default behaviour). 
        resource_type_selector.on('select2:clear', function (e, options = {}) {
            console.debug('[bindResourceTypeSelectorEvents] select2:clear', e);

            let default_restypes = jQuery(this).attr('data-default-restypes').split(',');
            const all_resource_types_option = jQuery(this).find('option').first().val();

            let selected_options = options.clearSelection !== true 
                && default_restypes != ""
                && default_restypes[0] !== all_resource_types_option
                    ? default_restypes
                    : all_resource_types_option;

            jQuery(this).val(selected_options).trigger('change');

            // Temporary solution: https://github.com/select2/select2/issues/6255
            if (options.suppressReopen === true) {
                resource_type_selector.select2('close');
            } else {
                resource_type_selector.select2('close').select2('open');
            }
        });

        resource_type_selector.on('select2:select', function (e) {
            console.debug('[bindResourceTypeSelectorEvents] select2:select - e.params.data = %o', e.params.data);

            const all_resource_types_option = jQuery(this).find('option').first().val();

            // If the user selects the "All resource types" option then any manually selected resource types are cleared 
            if (e.params.data.id === all_resource_types_option) {
                // This event clears all selections (default) and our bind (see above) will reselect the all RTs option
                jQuery(this).trigger('select2:clear', {suppressReopen: true, clearSelection: true});
                return;
            }

            // Selecting a resource type will remove the "All resource types" option to only show your manually selected
            // resource types
            jQuery(this)
                .val(jQuery(this).val().filter(v => v !== all_resource_types_option))
                .trigger('change');

            // closeOnSelect: false is causing the selected results to lag behind the actual changes. This code is
            // simply trying to force it recalculate it (may be more of a hack)  
            // Temporary solution: https://github.com/select2/select2/issues/6255
            resource_type_selector.select2('close').select2('open');
        });

        // Triggered whenever an option is selected or removed. Note that clearing can end up running this twice
        // depending on the selectors' state (once for the selected event and once for the removal one).
        resource_type_selector.on('change', function (e) {
            console.debug("[bindResourceTypeSelectorEvents] select2:onchange", e);

            SimpleSearchFieldsHideOrShow(true);
        });
    }

    return {
        hideAfterTransition,
        updateMenuOverlay,
        closeSearchPanel,
        init: init,
        reloadSearchBar: reloadSearchBar,
        reloadNavigation,
        closeAdminMenu: closeAdminMenu,
    };
})();