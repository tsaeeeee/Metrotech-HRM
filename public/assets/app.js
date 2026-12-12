/* Shared form behavior. Native POST forms remain the submission source of truth. */
(() => {
    'use strict';

    const menus = document.querySelectorAll('.product-bar > details');
    function dismissMenus(event) {
        for (const menu of menus) {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        }
    }
    document.addEventListener('click', dismissMenus);
    document.addEventListener('focusin', dismissMenus);
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented) return;
        for (const menu of menus) {
            if (!menu.open) continue;
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
    document.querySelector('.staff-search')?.addEventListener('toggle', event => {
        if (event.target.open) event.target.querySelector('input').focus();
    });
    for (const heading of document.querySelectorAll('button.nav-label')) {
        heading.addEventListener('click', () => {
            const collapse = heading.getAttribute('aria-expanded') === 'true';
            heading.setAttribute('aria-expanded', String(!collapse));
            for (let link = heading.nextElementSibling; link?.matches('.nav-link'); link = link.nextElementSibling) {
                link.hidden = collapse;
            }
        });
    }

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-open-dialog]');
        const dialog = button && document.getElementById(button.dataset.openDialog);
        if (dialog && !dialog.open) dialog.showModal();
        event.target.closest('[data-close-dialog]')?.closest('dialog')?.close();
    });
    document.querySelectorAll('dialog[data-reopen="true"]').forEach(dialog => { if (!dialog.open) dialog.showModal(); });
    document.addEventListener('change' , event => {
        const control = event.target;
        const form = control.closest('form');
        if (!form || !(control.matches('[data-auto-submit]') || form.matches('[data-auto-submit]'))) return;
        if (form.reportValidity()) form.requestSubmit();
    });
    document.addEventListener('invalid', event => {
        const field = event.target;
        for (let detail = field.closest('details'); detail; detail = detail.parentElement?.closest('details')) detail.open = true;
        const dialog = field.closest('dialog');
        if (dialog && !dialog.open) dialog.showModal();
    }, true);
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
            event.preventDefault(); return;
        }
        // Keep button name/value in the native request (disabling it would drop action).
        const button = event.submitter;
        if (button && !event.defaultPrevented) {
            button.setAttribute('aria-busy','true');
            const status = document.createElement('span');
            status.className = 'form-submit-status'; status.setAttribute('role','status');
            status.textContent = form.method.toLowerCase() === 'get' ? 'Loading…' : 'Saving…';
            form.querySelector('.form-submit-status')?.remove(); form.append(status);
            setTimeout(() => {
                if (!status.isConnected) return;
                status.textContent = 'Still waiting for the server. Check your connection before retrying.';
                button.removeAttribute('aria-busy');
            }, 15000);
        }
    });
    document.querySelectorAll('input[type="file"][name="document"]').forEach(input => input.addEventListener('change', () => {
        input.setCustomValidity(input.files[0]?.size > 5 * 1024 * 1024 ? 'Choose a file up to 5 MB.' : '');
        if (!input.validity.valid) input.reportValidity();
    }));
})();
