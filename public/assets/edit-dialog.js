/* Add/Edit dialogs use real server-rendered forms in a same-origin iframe.
 * This keeps native validation, map widgets, payroll scripts, authorization and
 * Laravel redirect handling intact. Plain links work when JavaScript is disabled.
 */
(() => {
    'use strict';
    const dialog = document.getElementById('metrotech-edit-dialog');

    // Escape inside an iframe never reaches the parent dialog, including
    // after Laravel redirects back with field validation errors.
    if (window.parent !== window && window.frameElement?.id === 'metrotech-edit-frame') {
        const dismiss = () => window.parent.postMessage({type:'metrotech-edit-close'}, location.origin);
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !event.defaultPrevented) dismiss();
        });
        document.addEventListener('click', event => {
            const link = event.target.closest('a');
            if (link && (link.classList.contains('back-link') ||
                (link.classList.contains('button-outline') && link.textContent.trim() === 'Cancel'))) {
                event.preventDefault();
                dismiss();
            }
        });
        return;
    }
    if (!dialog) return;

    const frame = document.getElementById('metrotech-edit-frame');
    const title = document.getElementById('metrotech-edit-title');
    const status = document.getElementById('metrotech-edit-status');
    const close = dialog.querySelector('[data-edit-dialog-close]');
    let trigger = null, active = false;
    let resizeObserver = null, frameWindow = null, measureQueued = false;
    function resizeToContent() {
        if (!active || !frame.contentDocument || frame.hidden) return;
        const doc = frame.contentDocument;
        const main = doc.querySelector('main.main') || doc.querySelector('.main') || doc.body;
        // Only in-flow, visible form content contributes to the dialog height.
        // Script/style nodes and fixed select/date popovers are not form content.
        const style = frame.contentWindow.getComputedStyle(main);
        const top = main.getBoundingClientRect().top;
        const children = Array.from(main.children).filter(node => {
            const css = frame.contentWindow.getComputedStyle(node);
            return node.getClientRects().length && !['fixed','absolute'].includes(css.position);
        });
        const bottom = children.length ? Math.max(...children.map(node => {
            const css = frame.contentWindow.getComputedStyle(node);
            return node.getBoundingClientRect().bottom + (parseFloat(css.marginBottom) || 0);
        })) : top;
        const desired = Math.ceil(bottom - top + (parseFloat(style.paddingBottom) || 0));
        const newHeight = Math.max(80, desired);
        if (dialog.style.getPropertyValue('--mt-edit-body-height') !== newHeight + 'px') {
            dialog.style.setProperty('--mt-edit-body-height', newHeight + 'px');
        }
    }
    function scheduleMeasure() {
        if (!active || measureQueued) return;
        measureQueued = true;
        requestAnimationFrame(() => { measureQueued = false; resizeToContent(); });
    }
    function disconnectObserver() {
        resizeObserver?.disconnect(); resizeObserver = null;
        if (frameWindow) frameWindow.removeEventListener('resize', scheduleMeasure);
        frameWindow = null;
    }

    function eligible(path) {
        return /^\/(?:management|scheduling)\/.+\/(?:create|edit)\/?$/.test(path)
            || /^\/management\/access\/[^/]+\/?$/.test(path)
            || /^\/payroll\/(?:create|[^/]+\/edit)\/?$/.test(path);
    }

    function open(link, href) {
        trigger = link;
        active = true;
        title.textContent = link.textContent.trim() || 'Edit record';
        status.textContent = 'Loading form…';
        status.hidden = false;
        frame.hidden = true;
        dialog.style.setProperty('--mt-edit-body-height','260px');
        dialog.showModal();
        href.searchParams.set('modal','1');
        frame.src = href.href;
    }

    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey
            || event.altKey || event.shiftKey) return;
        const link = event.target.closest('a[href]');
        if (!link || link.target && link.target !== '_self' || link.hasAttribute('download')
            || link.closest('#metrotech-edit-dialog') || link.hasAttribute('data-no-edit-dialog')) return;
        let url;
        try { url = new URL(link.href, location.href); } catch { return; }
        if (url.origin !== location.origin || !eligible(url.pathname)) return;
        event.preventDefault();
        open(link,url);
    });

    frame.addEventListener('load', () => {
        if (!active || frame.src === 'about:blank') return;
        let url, doc;
        try {
            url = new URL(frame.contentWindow.location.href);
            doc = frame.contentDocument;
        } catch {
            status.textContent = 'The form moved outside HRM. Open the link normally.';
            frame.hidden = false; return;
        }
        if (url.origin !== location.origin) {
            status.textContent = 'Form location changed. Close and reopen from HRM.';
            frame.hidden = false; return;
        }
        if (url.pathname === '/login') {
            window.location.assign(url.href);
            return;
        }
        // A successful form POST redirects to a non-form route; refresh the
        // listing (including its search/filter state), not the dialog iframe.
        if (!eligible(url.pathname)) {
            dialog.close();
            window.location.reload();
            return;
        }
        doc.body?.classList.add('embedded-form-view');
        const heading = doc.querySelector('.page-header h1');
        if (heading?.textContent.trim()) title.textContent = heading.textContent.trim();
        status.hidden = true;
        frame.hidden = false;
        disconnectObserver();
        const main = doc.querySelector('main.main') || doc.querySelector('.main') || doc.body;
        resizeObserver = new ResizeObserver(scheduleMeasure);
        resizeObserver.observe(main);
        frameWindow = frame.contentWindow;
        frameWindow.addEventListener('resize',scheduleMeasure);
        scheduleMeasure();
        doc.fonts?.ready.then(scheduleMeasure);
    });

    function dismiss() { if (dialog.open) dialog.close(); }
    close.addEventListener('click', dismiss);
    window.addEventListener('resize', scheduleMeasure);
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dismiss();
    });
    window.addEventListener('message', event => {
        if (event.origin === location.origin && event.source === frame.contentWindow
            && event.data?.type === 'metrotech-edit-close') dismiss();
    });
    dialog.addEventListener('close', () => {
        disconnectObserver();
        active = false;
        frame.src = 'about:blank';
        status.hidden = false;
        trigger?.focus();
        trigger = null;
    });
})();
