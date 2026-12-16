document.querySelectorAll('[data-date-filter]').forEach(form => {
    const select = form.querySelector('[data-range-select]');
    const dates = form.querySelector('[data-custom-dates]');
    const from = form.elements.from;
    const to = form.elements.to;
    function validate() {
        to.min = from.value;
        const days = (Date.parse(to.value) - Date.parse(from.value)) / 86400000;
        to.setCustomValidity(Number.isFinite(days) && days > 365 ? 'Choose at most 366 days.' : '');
        return from.value && to.value && form.reportValidity();
    }
    select?.addEventListener('change', () => {
        dates.hidden = select.value !== 'custom';
        if (select.value !== 'custom') form.requestSubmit();
    });
    form.querySelectorAll('[data-range-date]').forEach(input => input.addEventListener('change', () => {
        select.value = 'custom';
        if (validate()) form.requestSubmit();
    }));
});

// Enhance only the calendar panel. Native links/forms remain available without JS.
(() => {
    'use strict';
    if (!window.fetch || !window.AbortController) return;
    const headers = {'Accept':'application/json','X-Requested-With':'XMLHttpRequest'};
    function notice(container, message, error = false) {
        if (container.matches('form') && !container.closest('dialog')) container = container.closest('[data-calendar-panel]');
        let status = container.matches('form') ? container.querySelector('[data-calendar-form-status]') : container.querySelector('[data-calendar-status]');
        if (!status) {
            status = document.createElement('div'); status.dataset.calendarFormStatus = '';
            container.append(status);
        }
        status.hidden = false;
        status.setAttribute('role', error ? 'alert' : 'status');
        status.textContent = message;
        return status;
    }
    async function responseData(response) {
        const json = (response.headers.get('Content-Type') || '').includes('application/json');
        const data = json ? await response.json() : {};
        if (!response.ok || !json || typeof data.html !== 'string') {
            const message = response.status === 401 || response.status === 419
                ? 'Your session expired. Sign in again in another tab, then reload this calendar.'
                : response.status === 429 ? 'Too many requests. Wait a moment before trying again.'
                : response.status === 422 ? Object.values(data.errors || {}).flat().join(' ') || 'Check the note details.'
                : response.status === 404 ? 'This note is no longer available. Reload the calendar.'
                : 'Could not confirm the result. Reload the calendar to check before trying again.';
            const error = new Error(message);
            error.uncertain = !json || response.status >= 500 || response.ok;
            throw error;
        }
        return data;
    }
    function bind(panel) {
        let navigation = null, writing = false;
        // Keep dashboard chart filters in fallback links/forms without changing its chart.
        function panelUrl(link) {
            const target = new URL(panel.dataset.calendarEndpoint, location.href);
            const source = new URL(link || panel.querySelector('[data-calendar-day][aria-current]')?.href || location.href);
            for (const key of ['month','day','range','from','to','birthday_preview']) {
                if (source.searchParams.has(key)) target.searchParams.set(key, source.searchParams.get(key));
            }
            target.searchParams.set('calendar_context', panel.dataset.calendarContext);
            return target;
        }
        function replace(data, focusSelector, keepAgenda = false) {
            const template = document.createElement('template');
            template.innerHTML = data.html;
            const next = template.content.querySelector('[data-calendar-panel]');
            if (!next) throw new Error('Calendar response is incomplete. Reload the calendar.');
            const scroll = {x:window.scrollX,y:window.scrollY};
            const agendaScroll = panel.querySelector('.ops-calendar-detail')?.scrollTop || 0;
            panel.querySelectorAll('dialog[open]').forEach(dialog => dialog.close());
            panel.replaceWith(next);
            bind(next);
            if (keepAgenda) next.querySelector('.ops-calendar-detail').scrollTop = agendaScroll;
            if (data.message) notice(next, data.message);
            next.querySelector(focusSelector)?.focus({preventScroll:true});
            window.scrollTo({left:scroll.x,top:scroll.y,behavior:'instant'});
        }
        async function navigate(url, focusSelector, reload = false) {
            navigation?.abort();
            const controller = new AbortController(); navigation = controller;
            const timeout = setTimeout(() => controller.abort(), 20000);
            panel.setAttribute('aria-busy','true');
            notice(panel, 'Loading calendar…');
            try {
                const response = await fetch(url, {headers,credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal});
                const data = await responseData(response);
                if (navigation !== controller) return;
                replace(data, focusSelector, reload);
            } catch (error) {
                if (navigation !== controller) return;
                const message = error.name === 'AbortError' ? 'Calendar request timed out. Please try again.' : error instanceof TypeError ? 'Calendar could not load. Check your connection and try again.' : error.message;
                notice(panel, message, true);
                if (reload) {
                    // A write may already have succeeded; never automatically submit it twice.
                    panel.querySelectorAll('[data-calendar-form-status]').forEach(status => { status.firstChild.textContent = message+' '; });
                }
            } finally {
                clearTimeout(timeout);
                if (navigation === controller) { navigation = null; panel.removeAttribute('aria-busy'); }
            }
        }
        panel.addEventListener('click', event => {
            const link = event.target.closest('a[data-calendar-nav]');
            if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            if (new URL(link.href).origin !== location.origin) return;
            event.preventDefault();
            if (writing) return;
            const focus = link.dataset.calendarNav === 'day'
                ? `[data-calendar-day="${link.dataset.calendarDay}"]`
                : `[data-calendar-nav="${link.dataset.calendarNav}"]`;
            navigate(panelUrl(link.href), focus);
        });
        panel.addEventListener('submit', async event => {
            const form = event.target.closest('form[data-calendar-form]');
            if (!form || new URL(form.action).origin !== location.origin) return;
            event.preventDefault();
            if (writing || form.dataset.uncertain === 'true') return;
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
            if (!form.reportValidity()) return;
            const payload = new FormData(form);
            if (event.submitter?.name) payload.append(event.submitter.name,event.submitter.value);
            navigation?.abort(); navigation = null;
            panel.removeAttribute('aria-busy');
            const buttons = [...form.querySelectorAll('button:not([type=button]),input[type=submit]')];
            const states = buttons.map(button => button.disabled);
            buttons.forEach(button => { button.disabled = true; });
            writing = true;
            form.setAttribute('aria-busy','true');
            notice(form, 'Saving…');
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 20000);
            let uncertain = false;
            try {
                const response = await fetch(form.action, {method:'POST',body:payload,headers,credentials:'same-origin',redirect:'error',signal:controller.signal});
                const data = await responseData(response);
                replace(data, '[data-open-dialog="new-calendar-note"]', true);
            } catch (error) {
                uncertain = error.uncertain ?? true;
                const status = notice(form, error.name === 'AbortError' || error instanceof TypeError
                    ? 'Could not confirm whether the note was saved. Reload this calendar to check before trying again.' : error.message, true);
                if (uncertain) {
                    form.dataset.uncertain = 'true';
                    const reload = document.createElement('button');
                    reload.type = 'button'; reload.className = 'button button-outline'; reload.textContent = 'Reload calendar';
                    reload.addEventListener('click', () => navigate(panelUrl(), '[data-open-dialog="new-calendar-note"]', true));
                    status.append(' ',reload);
                }
            } finally {
                clearTimeout(timeout);
                writing = false;
                form.removeAttribute('aria-busy');
                if (!uncertain) buttons.forEach((button,index) => { button.disabled = states[index]; });
            }
        });
    }
    document.querySelectorAll('[data-calendar-panel]').forEach(bind);
})();
