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
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !event.defaultPrevented)
                window.parent.postMessage({type:'metrotech-edit-close'}, location.origin);
        });
        return;
    }
    if (!dialog) return;

    const frame = document.getElementById('metrotech-edit-frame');
    const title = document.getElementById('metrotech-edit-title');
    const status = document.getElementById('metrotech-edit-status');
    const close = dialog.querySelector('[data-edit-dialog-close]');
    let trigger = null, active = false;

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
    });

    function dismiss() { if (dialog.open) dialog.close(); }
    close.addEventListener('click', dismiss);
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dismiss();
    });
    window.addEventListener('message', event => {
        if (event.origin === location.origin && event.source === frame.contentWindow
            && event.data?.type === 'metrotech-edit-close') dismiss();
    });
    dialog.addEventListener('close', () => {
        active = false;
        frame.src = 'about:blank';
        status.hidden = false;
        trigger?.focus();
        trigger = null;
    });
})();
