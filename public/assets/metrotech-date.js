/* Metrotech Date — shared progressive enhancement for native date inputs. */
(() => {
    'use strict';
    const states = new WeakMap();
    const valueProperty = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    let current = null, calendar = null, month = null, containerObserver = null;
    const iso = d => [String(d.getFullYear()).padStart(4,'0'), String(d.getMonth()+1).padStart(2,'0'), String(d.getDate()).padStart(2,'0')].join('-');
    const display = value => value ? value.split('-').reverse().join('/') : '';
    function parse(value) {
        const match = value.trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/) || value.trim().match(/^(\d{2})(\d{2})(\d{4})$/);
        if (!match) return '';
        const [,dd,mm,yyyy] = match, date = new Date(Number(yyyy), Number(mm)-1, Number(dd));
        return Number(yyyy)>=1900 && iso(date) === yyyy+'-'+mm+'-'+dd ? iso(date) : '';
    }
    const unavailable = input => input.matches(':disabled') || input.readOnly;
    function close(focus = false) {
        if (!current) return;
        const trigger = current.button;
        containerObserver?.disconnect(); containerObserver = null;
        trigger.setAttribute('aria-expanded','false');
        trigger.removeAttribute('aria-controls');
        current = null;
        calendar?.remove();
        calendar = null;
        if (focus && !trigger.disabled) trigger.focus({preventScroll:true});
    }
    function position() {
        if (!current || !calendar) return;
        const anchor = current.button.getBoundingClientRect();
        if (!current.wrapper.getClientRects().length || unavailable(current.input)) return close();
        const dialog = current.input.closest('dialog[open]');
        const bounds = dialog?.getBoundingClientRect() || {left:0,top:0,right:innerWidth,bottom:innerHeight};
        const leftEdge = Math.max(8,bounds.left+8), rightEdge = Math.min(innerWidth-8,bounds.right-8);
        const topEdge = Math.max(8,bounds.top+8), bottomEdge = Math.min(innerHeight-8,bounds.bottom-8);
        calendar.style.width = Math.max(0,Math.min(300,rightEdge-leftEdge))+'px';
        calendar.style.maxHeight = Math.max(0,Math.min(340,bottomEdge-topEdge))+'px';
        const width = calendar.offsetWidth, height = calendar.offsetHeight;
        const below = anchor.bottom+7, above = anchor.top-height-7;
        calendar.style.left = Math.round(Math.max(leftEdge,Math.min(anchor.left,rightEdge-width)))+'px';
        calendar.style.top = Math.round(below+height<=bottomEdge ? below : above>=topEdge ? above : Math.max(topEdge,Math.min(below,bottomEdge-height)))+'px';
    }
    function render() {
        if (!current || !calendar) return;
        calendar.replaceChildren();
        const button = (label, action, cls='button button-outline') => {
            const b=document.createElement('button'); b.type='button'; b.className=cls;
            b.textContent=label; b.dataset.calendarAction=action; return b;
        };
        const head=document.createElement('div'); head.className='mt-calendar-head';
        const title=document.createElement('strong');
        title.textContent=month.toLocaleDateString('en-GB',{month:'long',year:'numeric'});
        const previous=button('‹','previous'), next=button('›','next');
        previous.setAttribute('aria-label','Previous month'); next.setAttribute('aria-label','Next month');
        head.append(previous,title,next); calendar.append(head);
        const grid=document.createElement('div'); grid.className='mt-calendar-grid';
        for (const label of ['Mon','Tue','Wed','Thu','Fri','Sat','Sun']) {
            const el=document.createElement('span'); el.textContent=label; grid.append(el);
        }
        const offset=(month.getDay()+6)%7, days=new Date(month.getFullYear(),month.getMonth()+1,0).getDate();
        for(let n=0;n<offset;n++) grid.append(document.createElement('span'));
        for(let day=1;day<=days;day++) {
            const value=iso(new Date(month.getFullYear(),month.getMonth(),day));
            const b=button(String(day),'select','mt-calendar-day'); b.dataset.date=value;
            b.setAttribute('aria-label',display(value)); b.setAttribute('aria-pressed',String(value===current.input.value));
            b.disabled=Boolean((current.input.min && value<current.input.min)||(current.input.max && value>current.input.max));
            grid.append(b);
        }
        calendar.append(grid); position();
    }
    function open(state) {
        if (unavailable(state.input)) return;
        if (current===state) return close(true);
        close(); current=state;
        const date=state.input.value ? new Date(state.input.value+'T12:00:00') : new Date();
        month=new Date(date.getFullYear(),date.getMonth(),1);
        calendar=document.createElement('section'); calendar.className='mt-date-calendar'; calendar.id='mt-date-calendar';
        calendar.setAttribute('role','group'); calendar.setAttribute('aria-label','Choose a date');
        const container = state.input.closest('dialog[open]') || document.body;
        container.append(calendar);
        containerObserver = new ResizeObserver(position);
        containerObserver.observe(container);
        state.button.setAttribute('aria-expanded','true'); state.button.setAttribute('aria-controls',calendar.id);
        calendar.addEventListener('click',event=>{
            event.stopPropagation();
            const target=event.target.closest('button[data-calendar-action]');
            if (!target || !current || target.disabled) return;
            if (target.dataset.calendarAction==='select') {
                const control=current;
                control.text.value=display(target.dataset.date);
                close(true);
                control.commit();
            } else {
                const action=target.dataset.calendarAction;
                month.setMonth(month.getMonth()+(action==='next'?1:-1));
                render();
                calendar?.querySelector('[data-calendar-action="'+action+'"]')?.focus({preventScroll:true});
            }
        });
        render();
        calendar?.querySelector('[aria-pressed="true"]:not(:disabled), .mt-calendar-day:not(:disabled)')?.focus({preventScroll:true});
    }
    function enhance(input) {
        if(states.has(input) || input.dataset.nativeDate!==undefined) return;
        const label=input.getAttribute('aria-label') || input.labels?.[0]?.textContent.trim() || input.name.replaceAll('_',' ') || 'Date';
        const wrapper=document.createElement('span'); wrapper.className='mt-date-control';
        const text=document.createElement('input'); text.type='text'; text.className='mt-date-text';
        text.placeholder='DD/MM/YYYY'; text.autocomplete='off'; text.inputMode='numeric'; text.maxLength=10;
        text.setAttribute('aria-label',label);
        const button=document.createElement('button'); button.type='button'; button.className='button button-outline mt-date-trigger';
        button.setAttribute('aria-label','Choose '+label.toLowerCase()); button.setAttribute('aria-expanded','false');
        button.innerHTML='<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>';
        let committed=input.value;
        function validateText() {
            const value=parse(text.value);
            text.setCustomValidity(text.value.trim() && !value ? 'Enter a valid date in DD/MM/YYYY.' :
                value && input.min && value<input.min ? 'Choose a date on or after '+display(input.min)+'.' :
                value && input.max && value>input.max ? 'Choose a date on or before '+display(input.max)+'.' : '');
            return value;
        }
        function refresh() {
            committed=input.value; text.value=display(input.value);
            syncAttributes();
        }
        function syncAttributes() {
            text.required=input.required; text.disabled=input.matches(':disabled'); text.readOnly=input.readOnly;
            button.disabled=unavailable(input); validateText();
            if(current===state) {if(button.disabled) close();else render();}
        }
        function stage() {
            const value=validateText();
            valueProperty.set.call(input,value);
            return value;
        }
        function commit() {
            const value=stage();
            if (text.value.trim() && !value) return;
            text.value=display(value);
            if(committed!==input.value) {
                committed=input.value;
                input.dispatchEvent(new Event('input',{bubbles:true}));
                input.dispatchEvent(new Event('change',{bubbles:true}));
            }
        }
        const state={input,wrapper,text,button,commit};
        states.set(input,state);
        input.after(wrapper); wrapper.append(input,text,button);
        input.classList.add('mt-date-native'); input.tabIndex=-1;
        // Allow existing modules to assign .value without manually refreshing the custom view.
        Object.defineProperty(input,'value',{
            configurable:true, get(){return valueProperty.get.call(this);},
            set(value){valueProperty.set.call(this,value);refresh();}
        });
        text.addEventListener('input',event=>{event.stopPropagation();stage();});
        text.addEventListener('change',event=>{event.stopPropagation();commit();});
        text.addEventListener('blur',()=>{if(parse(text.value)) text.value=display(parse(text.value));});
        text.addEventListener('keydown',event=>{
            if(event.key==='ArrowDown' && event.altKey){event.preventDefault();open(state);}
            if(event.key==='Enter' && !current) commit();
        });
        input.addEventListener('focus',()=>text.focus({preventScroll:true}));
        input.addEventListener('invalid',event=>{
            event.preventDefault();
            text.setCustomValidity(input.validationMessage || 'Choose a valid date.');
            text.reportValidity();
        });
        input.addEventListener('change',()=>{if(text.value!==display(input.value)) refresh();});
        // Keep the click target still until click is dispatched. Blurring a typed
        // date on pointerdown can reveal the entitlement preview and recenter
        // the dialog between pointerdown and pointerup, losing the click.
        button.addEventListener('pointerdown',event=>{if(event.button===0)event.preventDefault();});
        button.addEventListener('click',()=>{
            document.activeElement?.blur();
            open(state);
        });
        input.form?.addEventListener('reset',()=>setTimeout(refresh,0));
        new MutationObserver(syncAttributes).observe(input,{attributes:true,attributeFilter:['min','max','required','readonly','disabled','value']});
        if(input.closest('fieldset')) new MutationObserver(syncAttributes).observe(input.closest('fieldset'),{attributes:true,attributeFilter:['disabled']});
        refresh();
    }
    document.addEventListener('pointerdown',event=>{
        if(current && !current.wrapper.contains(event.target) && !calendar?.contains(event.target)) close();
    });
    document.addEventListener('keydown',event=>{
        if(current && event.key==='Escape'){event.preventDefault();event.stopPropagation();close(true);}
    },true);
    document.addEventListener('close',event=>{if(current && event.target.contains(current.input))close();},true);
    window.addEventListener('scroll',event=>{if(current && !calendar?.contains(event.target))position();},true);
    window.addEventListener('resize',position,{passive:true});
    document.querySelectorAll('input[type="date"]').forEach(enhance);
    new MutationObserver(records=>{
        for(const record of records) for(const node of record.addedNodes) {
            if(!(node instanceof HTMLElement))continue;
            if(node.matches('input[type="date"]'))enhance(node);
            node.querySelectorAll('input[type="date"]').forEach(enhance);
        }
        if(current && !current.input.isConnected)close();
    }).observe(document.body,{childList:true,subtree:true});
})();
