(() => {
    'use strict';
    const show = id => document.getElementById(id)?.showModal();
    document.querySelectorAll('[data-wf-open]').forEach(button => button.addEventListener('click', () => show(button.dataset.wfOpen)));
    document.querySelectorAll('[data-wf-close]').forEach(button => button.addEventListener('click', () => button.closest('dialog').close()));
    document.querySelectorAll('.wf-dialog').forEach(dialog => {
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const r = dialog.getBoundingClientRect();
            if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) dialog.close();
        });
        if (dialog.dataset.reopen === 'true') dialog.showModal();
    });
    const allowance = document.getElementById('leave-allowance-form');
    document.querySelectorAll('[data-allowance]').forEach(button => button.addEventListener('click', () => {
        allowance.reset();
        const data = JSON.parse(button.dataset.allowance);
        Object.entries(data).forEach(([name, value]) => {
            const input = allowance.elements.namedItem(name);
            if (input.type === 'checkbox') input.checked = Boolean(value); else input.value = value;
        });
        allowance.elements.namedItem('reason').value = '';
        ['period_from', 'period_to'].forEach(name => { allowance.elements.namedItem(name).readOnly = data.version > 0; });
        show('leave-allowance');
    }));
    if (allowance) {
        const from = allowance.elements.namedItem('period_from');
        from.addEventListener('change', () => {
            if (!from.value || from.readOnly) return;
            const [year, month, day] = from.value.split('-').map(Number);
            // Match Carbon addYearNoOverflow, then subtract one day.
            const lastDay = new Date(Date.UTC(year + 1, month, 0)).getUTCDate();
            const end = new Date(Date.UTC(year + 1, month - 1, Math.min(day, lastDay)));
            end.setUTCDate(end.getUTCDate() - 1);
            allowance.elements.namedItem('period_to').value = end.toISOString().slice(0, 10);
        });
    }
    const form = document.getElementById('leave-request-form');
    if (!form) return;
    const type = form.elements.namedItem('type');
    const from = form.elements.namedItem('date_from');
    const to = form.elements.namedItem('date_to');
    const preview = document.getElementById('leave-preview');
    let controller;
    async function update() {
        controller?.abort();
        const rule = JSON.parse(type.selectedOptions[0].dataset.rule);
        document.getElementById('leave-rule').textContent = rule.rule;
        form.querySelector('[data-event-field]').hidden = !rule.event;
        form.elements.namedItem('event_date').required = rule.event;
        form.elements.namedItem('event_date').disabled = !rule.event;
        const reference = type.value !== 'annual' && type.value !== 'unpaid';
        form.querySelector('[data-reference-field]').hidden = !reference;
        form.elements.namedItem('supporting_reference').disabled = !reference;
        form.elements.namedItem('supporting_reference').required = type.value === 'miscarriage';
        to.min = from.value;
        preview.hidden = type.value !== 'annual';
        if (preview.hidden) return;
        if (!from.value || !to.value || to.value < from.value) {
            preview.textContent = 'Select dates to calculate working days and remaining balance.';
            return;
        }
        preview.textContent = 'Checking working days and balance…';
        controller = new AbortController();
        const signal = controller.signal;
        const url = new URL(form.dataset.preview, location.origin);
        ['employee_id', 'date_from', 'date_to'].forEach(name => url.searchParams.set(name, form.elements.namedItem(name).value));
        try {
            const response = await fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin', signal});
            const data = await response.json();
            if (signal.aborted) return;
            preview.textContent = response.ok
                ? `${data.days} working day${data.days === 1 ? '' : 's'} · ${data.available} available · ${data.available - data.days} after this request`
                : Object.values(data.errors || {}).flat().join(' ') || 'Unable to calculate the balance. Refresh and try again.';
        } catch (error) {
            if (error.name !== 'AbortError') preview.textContent = 'Unable to check the balance. Your request will be validated when submitted.';
        }
    }
    ['employee_id', 'type', 'date_from', 'date_to'].forEach(name => form.elements.namedItem(name).addEventListener('change', update));
    update();
})();
