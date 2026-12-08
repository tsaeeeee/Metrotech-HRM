(() => {
    'use strict';
    const show = id => document.getElementById(id)?.showModal();
    document.querySelectorAll('[data-wf-open]').forEach(b => b.addEventListener('click', () => show(b.dataset.wfOpen)));
    document.querySelectorAll('[data-wf-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
    document.querySelectorAll('.wf-dialog').forEach(dialog => {
        dialog.addEventListener('invalid', e => {
            for (let detail = e.target.closest('details'); detail; detail = detail.parentElement.closest('details')) detail.open = true;
        }, true);
        dialog.addEventListener('click', e => {
            if (e.target !== dialog) return;
            const r = dialog.getBoundingClientRect();
            if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) dialog.close();
        });
        if (dialog.dataset.reopen === 'true') dialog.showModal();
    });
    const allowance = document.getElementById('leave-allowance-form');
    if (allowance && allowance.elements.namedItem('employee_id')?.options.length) {
        const field = name => allowance.elements.namedItem(name);
        const feedback = document.getElementById('allowance-feedback');
        const opening = document.getElementById('allowance-opening');
        const support = document.getElementById('allowance-support');
        const showOpening = needed => { opening.open = Boolean(needed || Number(field('carryover').value) || Number(field('opening_used').value) || field('legacy_reviewed').checked); };
        let filling = false, lookup;
        const set = data => {
            filling = true;
            Object.entries(data).forEach(([name, value]) => {
                const input = field(name); if (!input) return;
                if (input.type === 'checkbox') input.checked = Boolean(value); else input.value = value ?? '';
                if (input.tagName === 'SELECT') input.dispatchEvent(new Event('change', {bubbles: true}));
            });
            filling = false;
        };
        function layout() {
            const type = field('type').value, annual = type === 'annual', option = field('type').selectedOptions[0];
            allowance.querySelectorAll('[data-annual-only]').forEach(el => {
                el.hidden = !annual; el.querySelectorAll('input').forEach(input => input.disabled = !annual);
            });
            allowance.querySelectorAll('[data-case-field]').forEach(el => {
                el.hidden = annual; el.querySelectorAll('input').forEach(input => input.disabled = annual);
            });
            field('event_date').required = !annual;
            const medical = ['maternity', 'miscarriage'].includes(type);
            ['period_from', 'period_to'].forEach(name => {
                field(name).required = annual || medical;
                field(name).readOnly = annual && Number(field('version').value) > 0;
            });
            field('entitlement').min = annual ? 12 : option.dataset.fixed || 1;
            field('supporting_reference').required = type === 'miscarriage';
            if (!annual && (medical || field('supporting_reference').value)) support.open = true;
            document.getElementById('allowance-reference-optional').hidden = type === 'miscarriage';
            document.getElementById('allowance-days-label').textContent = `Allowance · ${annual ? 'working' : option.dataset.unit} days`;
            document.getElementById('allowance-rule').textContent = option.dataset.rule;
        }
        async function load() {
            if (filling) return;
            lookup?.abort(); lookup = new AbortController(); const signal = lookup.signal;
            allowance.querySelector('[type=submit]').disabled = false;
            feedback.hidden = true; opening.open = false; support.open = false;
            field('version').value = 0;
            const type = field('type').value;
            set({entitlement: type === 'annual' ? 12 : field('type').selectedOptions[0].dataset.fixed || '', opening_used: 0, carryover: 0, legacy_reviewed: false, evaluation_ref: '', advance_ref: '', carryover_ref: '', supporting_reference: ''});
            if (type !== 'annual') set({period_from: '', period_to: ''});
            layout();
            if (!(type === 'annual' ? field('period_from').value : field('event_date').value)) return;
            const url = new URL(allowance.dataset.lookup, document.baseURI);
            ['employee_id', 'type', 'event_date', 'period_from'].forEach(name => {if (field(name).value) url.searchParams.set(name, field(name).value);});
            allowance.querySelector('[type=submit]').disabled = true;
            const timeout = setTimeout(() => lookup?.signal === signal && lookup.abort(), 12000);
            let loaded = false;
            try {
                const response = await fetch(url, {headers: {'Accept': 'application/json'}, signal});
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (!signal.aborted && data.allowance) set(data.allowance);
                if (!signal.aborted) { layout(); showOpening(false); loaded = true; }
            } catch (e) {
                if (lookup?.signal === signal) { feedback.textContent = 'Unable to load existing allowance. Close and reopen this form before saving.'; feedback.hidden = false; }
                return;
            } finally {
                clearTimeout(timeout);
                if (lookup?.signal === signal) allowance.querySelector('[type=submit]').disabled = !loaded;
            }
        }
        function open(data) {
            lookup?.abort(); allowance.reset(); allowance.querySelector('[type=submit]').disabled = false;
            feedback.hidden = true; allowance.querySelectorAll('details').forEach(detail => detail.open = false);
            set({version: 0, period_from: '', period_to: '', event_date: '', opening_used: 0, carryover: 0, legacy_reviewed: false, evaluation_ref: '', advance_ref: '', carryover_ref: '', reason: '', supporting_reference: '', ...data});
            if (!('entitlement' in data)) field('entitlement').value = data.type === 'annual' ? 12 : field('type').selectedOptions[0].dataset.fixed || '';
            layout(); showOpening(data.reconcile_required); show('leave-allowance');
        }
        document.querySelectorAll('[data-allowance]').forEach(b => b.addEventListener('click', () => open(JSON.parse(b.dataset.allowance))));
        document.querySelectorAll('[data-new-allowance]').forEach(b => b.addEventListener('click', () => open({type: b.dataset.newAllowance})));
        field('type').addEventListener('change', () => {
            if (filling) return;
            lookup?.abort(); allowance.querySelector('[type=submit]').disabled = false;
            feedback.hidden = true; opening.open = false; support.open = false;
            set({version: 0, period_from: '', period_to: '', event_date: '', opening_used: 0, carryover: 0, legacy_reviewed: false, evaluation_ref: '', advance_ref: '', carryover_ref: '', supporting_reference: '',
                entitlement: field('type').value === 'annual' ? 12 : field('type').selectedOptions[0].dataset.fixed || ''});
            layout();
        });
        ['employee_id', 'event_date'].forEach(name => field(name).addEventListener('change', load));
        field('period_from').addEventListener('change', () => {
            const from = field('period_from');
            if (field('type').value === 'annual' && !from.readOnly) {
                if (from.value) {
                    const [y, m, d] = from.value.split('-').map(Number);
                    const end = new Date(Date.UTC(y + 1, m - 1, Math.min(d, new Date(Date.UTC(y + 1, m, 0)).getUTCDate())));
                    end.setUTCDate(end.getUTCDate() - 1); field('period_to').value = end.toISOString().slice(0, 10);
                } else field('period_to').value = '';
                load();
            }
        });
        ['period_from', 'period_to'].forEach(name => field(name).addEventListener('change', () => {
            if (['maternity', 'miscarriage'].includes(field('type').value) && field('period_from').value && field('period_to').value) {
                field('entitlement').value = Math.round((new Date(field('period_to').value) - new Date(field('period_from').value)) / 86400000) + 1;
            }
        }));
        layout();
    }
    const form = document.getElementById('leave-request-form');
    if (!form || !form.elements.namedItem('employee_id')?.options.length) return;
    const field = name => form.elements.namedItem(name);
    const preview = document.getElementById('leave-preview');
    const submit = document.getElementById('leave-submit');
    // Keep ISO submission values separate from freely editable DD/MM/YYYY inputs.
    const dateControls = new Map();
    const calendar = document.createElement('section');
    calendar.className = 'mt-leave-calendar';
    calendar.id = 'mt-leave-calendar';
    calendar.hidden = true;
    calendar.setAttribute('aria-label', 'Choose a date');
    const requestDialog = form.closest('dialog');
    requestDialog.append(calendar); // Portal outside the scrolling form: no layout shift or clipping.
    // One delegated handler survives month changes without re-registering day listeners.
    let current = null, month = null;
    const iso = d => [d.getFullYear(), String(d.getMonth()+1).padStart(2,'0'), String(d.getDate()).padStart(2,'0')].join('-');
    const display = value => value ? value.split('-').reverse().join('/') : '';
    const parse = value => {
        const match = value.trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/) || value.trim().match(/^(\d{2})(\d{2})(\d{4})$/);
        if (!match) return '';
        const [,dd,mm,yyyy] = match, date = new Date(Number(yyyy),Number(mm)-1,Number(dd));
        return Number(yyyy)>=1900 && iso(date) === yyyy+'-'+mm+'-'+dd ? iso(date) : '';
    };
    function closeCalendar(focus = false) {
        const trigger = current?.button;
        if (trigger) trigger.setAttribute('aria-expanded','false');
        current = null;
        calendar.hidden = true;
        if (focus) trigger?.focus();
    }
    function positionCalendar() {
        if (!current || calendar.hidden) return;
        const anchor = current.button.getBoundingClientRect();
        const bounds = requestDialog.getBoundingClientRect();
        const width = calendar.offsetWidth, height = calendar.offsetHeight;
        const margin = 10;
        // Stay in the modal horizontally, and flip above when the bottom has no room.
        const left = Math.max(bounds.left + margin, Math.min(anchor.left, bounds.right - width - margin));
        const below = anchor.bottom + 7;
        const above = anchor.top - height - 7;
        const top = below + height <= bounds.bottom - margin ? below
            : above >= bounds.top + margin ? above
            : Math.max(bounds.top + margin, Math.min(below, bounds.bottom - height - margin));
        calendar.style.left = Math.round(left) + 'px';
        calendar.style.top = Math.round(top) + 'px';
    }
    function renderCalendar() {
        calendar.replaceChildren();
        const button = (label, action, cls = 'button button-outline') => {
            const b = document.createElement('button'); b.type='button'; b.className=cls; b.textContent=label; b.dataset.calendarAction=action; return b;
        };
        const head = document.createElement('div'); head.className='mt-calendar-head';
        const title = document.createElement('strong');
        title.textContent=month.toLocaleDateString('en-GB',{month:'long',year:'numeric'});
        const previous = button('‹','previous');
        previous.setAttribute('aria-label','Previous month');
        const next = button('›','next');
        next.setAttribute('aria-label','Next month');
        head.append(previous,title,next); calendar.append(head);
        const grid = document.createElement('div'); grid.className='mt-calendar-grid';
        for (const label of ['Mon','Tue','Wed','Thu','Fri','Sat','Sun']) {const el=document.createElement('span');el.textContent=label;grid.append(el);}
        const offset=(month.getDay()+6)%7, days=new Date(month.getFullYear(),month.getMonth()+1,0).getDate();
        for(let n=0;n<offset;n++) grid.append(document.createElement('span'));
        for(let day=1;day<=days;day++) {
            const value=iso(new Date(month.getFullYear(),month.getMonth(),day));
            const b=button(String(day),'select','mt-calendar-day');
            b.dataset.date=value;
            b.setAttribute('aria-label',display(value)); b.setAttribute('aria-pressed',String(value===current.input.value));
            b.disabled=Boolean(current.input.min && value<current.input.min); grid.append(b);
        }
        calendar.append(grid);
        positionCalendar();
    }
    calendar.addEventListener('click', event => {
        event.stopPropagation();
        const target = event.target.closest('button[data-calendar-action]');
        if (!target || !current) return;
        if (target.dataset.calendarAction === 'select') {
            const control = current;
            control.text.value = display(target.dataset.date);
            control.sync();
            closeCalendar(true);
        } else {
            month.setMonth(month.getMonth() + (target.dataset.calendarAction === 'next' ? 1 : -1));
            renderCalendar();
        }
    });
    for (const name of ['date_from','date_to','event_date']) {
        const input=field(name), text=document.createElement('input'), button=document.createElement('button'), wrapper=document.createElement('div');
        wrapper.className='mt-date-control'; text.type='text'; text.id=input.id; text.placeholder='DD/MM/YYYY';
        text.autocomplete='off'; text.maxLength=10; text.required=input.required; text.value=display(input.value);
        input.id += '-iso'; input.type='hidden'; input.required=false;
        button.type='button'; button.className='button button-outline mt-date-trigger'; button.setAttribute('aria-label','Choose '+(name==='date_from'?'start':name==='date_to'?'end':'event')+' date'); button.setAttribute('aria-expanded','false');
        button.innerHTML='<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>';
        input.after(wrapper); wrapper.append(text,button);
        button.setAttribute('aria-controls', calendar.id);
        const c={input,text,button,sync(){
            const value=parse(text.value);
            text.setCustomValidity(text.value && !value ? 'Enter a valid date in DD/MM/YYYY.' : value && input.min && value<input.min ? 'Choose a date on or after the start date.' : '');
            if(input.value!==value){input.value=value;input.dispatchEvent(new Event('change',{bubbles:true}));}
        }};
        dateControls.set(name,c);
        text.addEventListener('input',()=>c.sync());
        text.addEventListener('blur',()=>{if(parse(text.value))text.value=display(parse(text.value));});
        button.addEventListener('click',()=>{
            if(current===c){closeCalendar();return;}
            closeCalendar(); current=c; button.setAttribute('aria-expanded','true');
            const initial=input.value ? new Date(input.value+'T12:00:00') : new Date();
            month=new Date(initial.getFullYear(),initial.getMonth(),1);
            calendar.hidden=false;
            renderCalendar();
        });
    }
    requestDialog.addEventListener('keydown', e => {
        if (e.key === 'Escape' && current) {
            e.preventDefault(); e.stopPropagation(); closeCalendar(true);
        }
    }, true);
    requestDialog.addEventListener('close', () => closeCalendar());
    requestDialog.addEventListener('click', e => {
        if (current && !calendar.contains(e.target) && !e.target.closest('.mt-date-control')) closeCalendar();
    });
    form.addEventListener('scroll', positionCalendar, {passive:true});
    window.addEventListener('resize', positionCalendar, {passive:true});

    let controller, referenceType;
    async function update() {
        controller?.abort(); submit.disabled = false;
        const type = field('type').value, annual = type === 'annual';
        const rule = JSON.parse(field('type').selectedOptions[0].dataset.rule);
        form.querySelector('[data-event-field]').hidden = !rule.event;
        document.getElementById('leave-document-label').textContent = type === 'sick' ? 'Supporting reference · upload file (optional)' : 'Supporting document (optional)';
        field('event_date').disabled = !rule.event;
        const eventControl = dateControls.get('event_date');
        eventControl.text.required = rule.event; eventControl.text.disabled = !rule.event; eventControl.button.disabled = !rule.event;
        const reference = form.querySelector('[data-reference-field]');
        reference.hidden = annual || type === 'sick';
        if (referenceType !== type) reference.open = type === 'miscarriage' || Boolean(field('supporting_reference').value);
        referenceType = type;
        form.querySelector('[data-reference-optional]').hidden = type === 'miscarriage';
        field('supporting_reference').disabled = annual || type === 'sick'; field('supporting_reference').required = type === 'miscarriage';
        field('date_to').min = field('date_from').value;
        const endControl = dateControls.get('date_to');
        endControl.text.setCustomValidity(endControl.text.value && !parse(endControl.text.value) ? 'Enter a valid date in DD/MM/YYYY.' : field('date_to').value && field('date_to').value < field('date_from').value ? 'Choose a date on or after the start date.' : '');
        preview.hidden = false;
        if (!field('date_from').value || !field('date_to').value || field('date_to').value < field('date_from').value || (rule.event && !field('event_date').value)) {
            preview.hidden = true; preview.textContent = ''; return;
        }
        preview.hidden = Boolean(form.querySelector('.message.error')); preview.textContent = 'Checking entitlement…'; submit.disabled = true;
        controller = new AbortController(); const signal = controller.signal;
        const timeout = setTimeout(() => controller?.signal === signal && controller.abort(), 12000);
        const url = new URL(form.dataset.preview, document.baseURI);
        ['employee_id', 'type', 'date_from', 'date_to', 'event_date'].forEach(name => {if (field(name).value && !field(name).disabled) url.searchParams.set(name, field(name).value);});
        try {
            const response = await fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin', signal});
            const data = await response.json(); if (signal.aborted) return;
            submit.disabled = false;
            preview.hidden = !response.ok && Boolean(form.querySelector('.message.error'));
            preview.textContent = response.ok
                ? data.requires_confirmation ? `${data.days} ${data.unit} days requested · Duration will be confirmed during review; no fixed statutory quota.`
                    : `${data.days} ${data.unit} days · ${data.available} available · ${data.available - data.days} after this request${annual ? '' : ' for this event'}`
                : Object.values(data.errors || {}).flat().join(' ') || 'Unable to check entitlement. You can submit to validate the request again.';
        } catch (e) {
            if (controller?.signal === signal) preview.textContent = 'Unable to check entitlement. Submission will validate the request again.';
        } finally {
            clearTimeout(timeout);
            if (controller?.signal === signal) submit.disabled = false;
        }
    }
    ['employee_id', 'type', 'date_from', 'date_to', 'event_date'].forEach(name => field(name).addEventListener('change', update));
    update();
})();
