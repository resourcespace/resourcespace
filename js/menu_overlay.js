/**
 * A general menu overlay module.
 *
 * The menu overlay requires the following HTML attibutes to function correctly:
 * - data-menu;
 * - data-menu-panel role="menu" hidden - the actual menu that pops up;
 * - data-menu-trigger aria-haspopup="menu" aria-expanded="false" - (usually) the button which triggers the menu panel
 * - role="menuitem" - to help keyboard users focus on the first item (and navigate through them) when the menu opens;
 *
 * The generic styling is done using the following elements: #menu-overlay, .menu-panel, .menu.is-open .menu-panel, .menu-item. 
 * The li.menu-overflow is used purely to create valid HTML.
 *
 * Example HTML structure used for the primary navigation overflown links:
* ```html
* <nav class="primary-navigation menu" aria-label="Main menu" data-menu>
*     <ul>
*         <li>
*             <a href="/pages/collections_featured.php" onclick="return CentralSpaceLoad(this, true);">Collections</a>
*         </li>
*         <li>
*             <a href="/pages/search.php?search=%21last1000&amp;order_by=resourceid&amp;sort=desc" onclick="return CentralSpaceLoad(this, true);">Browse</a>
*         </li>
*         <li class="menu-overflow">
*             <ul class="menu-panel" data-menu-panel role="menu" hidden>
*                 <li class="menu-item">
*                     <a href="https://example.com" target="_blank" rel="noopener noreferrer" role="menuitem">Example external link</a>
*                 </li>
*                 <li class="menu-item">
*                     <a href="/pages/contact.php" onclick="return CentralSpaceLoad(this, true);" role="menuitem">Contact us</a>
*                 </li>
*             </ul>
*         </li>
*     </ul>
*     <button type="button" class="icon-ellipsis-vertical" data-menu-trigger aria-haspopup="menu" aria-expanded="false"></button>
* </nav>
* ```
 */
ResourceSpace.Modules.MenuOverlay = (() => {
    const overlay = document.getElementById('menu-overlay');
    const templateMenuCloseBtn = document.getElementById('menu-overlay-close-button');
    let openMenu = null;
    let contentRequest = null;
    const mq_mobile = ResourceSpace.media.max('tablet');

    function init() {
        if (!overlay) return;

        bindEvents();
    }

    function bindEvents() {
        document.addEventListener('click', (e) => {
            const menu = e.target.closest('[data-menu]');
            if (!menu) return;

            const trigger = e.target.closest('[data-menu-trigger]');
            if (trigger) {
                if (trigger.matches('a') && (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey)) return;
                e.preventDefault();
                toggle(menu);
            } else if (e.target.closest('[data-menu-trigger-close]')) {
                close(menu);
                menu.querySelector('[data-menu-trigger]')?.focus();
            } else if (e.target.closest('[data-menu-panel] a[href]:not([href="#"])')) {
                close(menu);
            }
        });

        // Close on Escape
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && openMenu) {
                const trigger = openMenu.querySelector('[data-menu-trigger]');
                close(openMenu);
                trigger?.focus();
            }
        });

        // Close when clicking on the overlay
        overlay.addEventListener('click', () => {
            if (openMenu) close(openMenu);
        });

        mq_mobile.addEventListener('change', () => {
            if (!openMenu) return;
            ResourceSpace.Modules.Header.updateMenuOverlay(mq_mobile.matches, true);
            openMenu.querySelector('[data-menu-trigger-close]')?.remove();
            if (mq_mobile.matches) openMenu.appendChild(templateMenuCloseBtn.content.cloneNode(true));
        });

        // Reposition on resize/scroll
        window.addEventListener('resize', () => {
            if (!openMenu) return;
            const trigger = openMenu.querySelector('[data-menu-trigger]');
            const panel = openMenu.querySelector('[data-menu-panel]');
            if (trigger && panel && !panel.hidden) positionPanel(trigger, panel);
        });

        window.addEventListener('scroll', () => {
            if (!openMenu) return;
            const trigger = openMenu.querySelector('[data-menu-trigger]');
            const panel = openMenu.querySelector('[data-menu-panel]');
            if (trigger && panel && !panel.hidden) positionPanel(trigger, panel);
        }, true);
    }

    function setExpanded(menu, expanded) {
        const trigger = menu.querySelector('[data-menu-trigger]');
        if (trigger) {
            trigger.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }
    }

    function positionPanel(trigger, panel) {
        const r = trigger.getBoundingClientRect();

        // Centre below the trigger where the viewport allows.
        const gap = 6;
        let top = r.bottom + gap;
        let left = r.left + (r.width - panel.offsetWidth) / 2;

        // Clamp into viewport with a small margin
        const margin = 16;
        const vw = document.documentElement.clientWidth;
        const vh = window.innerHeight;

        left = Math.max(margin, Math.min(left, vw - panel.offsetWidth - margin));

        // If it would go off the bottom, flip it above
        if (top + panel.offsetHeight + margin > vh) {
            top = r.top - panel.offsetHeight - gap;
        }
        top = Math.max(margin, Math.min(top, vh - panel.offsetHeight - margin));

        panel.style.setProperty('--menu-panel-top', `${top}px`);
        panel.style.setProperty('--menu-panel-left', `${left}px`);
    }

    function open(menu) {
        console.debug('Open menu (%o)', menu);

        ResourceSpace.Modules.Header?.closeSearchPanel?.();

        if (openMenu && openMenu !== menu) {
            close(openMenu);
        }

        const trigger = menu.querySelector('[data-menu-trigger]');
        const panel = menu.querySelector('[data-menu-panel]');
        if (!trigger || !panel) return;

        openMenu = menu;
        ResourceSpace.Modules.Header.updateMenuOverlay(mq_mobile.matches, true);
        setExpanded(menu, true);
        if (mq_mobile.matches) {
            menu.appendChild(templateMenuCloseBtn.content.cloneNode(true));
        }

        function reveal() {
            panel.hidden = false;
            panel.inert = false;
            positionPanel(trigger, panel);
            // Measure the closed style before applying the opening transition.
            panel.getBoundingClientRect();
            menu.classList.add('is-open');
            panel.querySelector('[role="tab"][aria-selected="true"], [role="menuitem"], a[href]')?.focus({preventScroll: true});
        }

        if (panel.hasAttribute('data-menu-load')) {
            panel.setAttribute('aria-busy', 'true');
            contentRequest = jQuery.get(trigger.href, {menu_only: 'true'})
                .done(content => {
                    jQuery(panel).html(content);
                    reveal();
                    if (typeof update_count_pills === 'function') update_count_pills();
                })
                .fail((xhr, status) => {
                    if (status !== 'abort') window.location.assign(trigger.href);
                })
                .always(() => panel.removeAttribute('aria-busy'));
        } else {
            reveal();
        }
    }

    function close(menu) {
        console.debug('Close menu (%o)', menu);

        const panel = menu.querySelector('[data-menu-panel]');
        contentRequest?.abort();
        contentRequest = null;
        if (panel) {
            jQuery(panel).trigger('menuclosing');
            panel.inert = true;
        }

        menu.classList.remove('is-open');
        if (panel) {
            ResourceSpace.Modules.Header.hideAfterTransition(panel, () => !menu.classList.contains('is-open'));
        }
        ResourceSpace.Modules.Header.updateMenuOverlay(mq_mobile.matches, false);
        setExpanded(menu, false);

        menu.querySelector('[data-menu-trigger-close]')?.remove();

        if (openMenu === menu) {
            openMenu = null;
        }
    }

    function toggle(menu) {
        if (openMenu === menu) {
            close(menu);
        } else {
            open(menu);
        }
    }

    function closeOpenMenu() {
        if (openMenu) {
            close(openMenu);
        }
    }

    return {
        init: init,
        closeOpenMenu: closeOpenMenu
    };
})();
