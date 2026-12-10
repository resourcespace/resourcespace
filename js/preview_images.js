// Keep real sources out of the preload scanner; request previews only inside the viewport.
(() => {
    const selector = 'img[data-preview-src], img[data-preview-placeholder]';
    const reveal = (image) => {
        image.style.removeProperty('content');
        image.removeAttribute('data-preview-placeholder');
    };
    const load = (image) => {
        image.addEventListener('load', () => {
            image.style.removeProperty('opacity');
            reveal(image);
        }, { once: true });
        if (image.hasAttribute('data-preview-fallback')) {
            image.addEventListener('error', () => {
                const fallback = image.dataset.previewFallback;
                if (fallback) {
                    image.dataset.previewFallback = '';
                    image.src = fallback;
                } else {
                    image.hidden = true;
                    image.setAttribute('data-preview-failed', '');
                }
            });
        }
        image.loading = 'eager';
        image.src = image.dataset.previewSrc;
        image.removeAttribute('data-preview-src');
    };
    document.addEventListener('load', ({ target }) => {
        if (target instanceof HTMLImageElement && target.hasAttribute('data-preview-placeholder')) {
            reveal(target);
        }
    }, true);
    const observer = typeof IntersectionObserver === 'function'
        ? new IntersectionObserver((entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    observer.unobserve(entry.target);
                    load(entry.target);
                }
            }
        }, { rootMargin: '0px' })
        : null;
    const scan = (root, removed = false) => {
        if (root.nodeType !== Node.ELEMENT_NODE) {
            return;
        }
        const watch = (image) => {
            if (removed) {
                observer?.unobserve(image);
                return;
            }
            const lazy = image.hasAttribute('data-preview-src');
            if (image.dataset.previewPlaceholder) {
                if (!lazy && image.complete && image.naturalWidth > 0) {
                    reveal(image);
                } else {
                    image.style.content = 'url("' + image.dataset.previewPlaceholder + '")';
                    if (lazy) {
                        image.style.removeProperty('opacity');
                    }
                }
            }
            if (!lazy) {
                return;
            }
            image.style.removeProperty('display');
            if (observer) {
                observer.observe(image);
            } else {
                load(image);
            }
        };
        if (root.matches(selector)) {
            watch(root);
        }
        root.querySelectorAll(selector).forEach(watch);
    };
    scan(document.documentElement);
    // Includes streamed HTML, AJAX results, modal content and collection-bar refreshes.
    new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            mutation.removedNodes.forEach((root) => scan(root, true));
            mutation.addedNodes.forEach((root) => scan(root));
        }
    }).observe(document.documentElement, { childList: true, subtree: true });
})();
