/*
 * Metrotech Select — progressive enhancement for single-value native HTML select.
 * Original select keeps its name/value/required behavior and remains the form source
 * of truth. Custom popup uses real buttons/keyboard focus, never innerHTML from data.
 * On script failure normal native selects continue working.
 */
(() => {
    'use strict';
    let openControl = null;
    let popup = null;
    let index = -1;
    let options = [];
    let anchor = null;
    let backing = null;
    let selectButton = null;
    let label = null;
    let unique = 0;
    const enhanced = new WeakMap();

    const currentOptions = select => Array.from(select.options)
        .filter(option => !option.disabled && !option.closest('optgroup[disabled]'));

    function close({ restoreFocus = false } = {}) {
        if (!openControl) return;
        const target = selectButton;
        if (popup) popup.remove();
        if (target) target.setAttribute('aria-expanded', 'false');
        popup = null; openControl = null; backing = null; anchor = null;
        selectButton = null; index = -1; options = [];
        if (restoreFocus && target) target.focus();
    }

    function updateButton(select) {
        const state = enhanced.get(select);
        if (!state) return;
        const selected = select.selectedOptions[0];
        state.value.textContent = selected?.textContent?.trim() || 'Select an option';
        state.button.disabled = select.disabled;
        state.button.classList.toggle('placeholder', !select.value);
        if (openControl === select) {
            popup.querySelectorAll('[role="option"]').forEach((el, i) => {
                const isSelected = options[i]?.value === select.value;
                el.setAttribute('aria-selected', String(isSelected));
                el.classList.toggle('selected', isSelected);
            });
        }
    }

    function choose(option) {
        if (!backing || option.disabled) return;
        const select = backing;
        const changed = select.value !== option.value;
        select.value = option.value;
        updateButton(select);
        close({restoreFocus:true});
        if (changed) select.dispatchEvent(new Event('change', {bubbles:true}));
    }

    function highlight(newIndex, scrollIntoView = true) {
        if (!popup || !options.length) return;
        index = Math.min(options.length-1, Math.max(0,newIndex));
        const elements = popup.querySelectorAll('[role="option"]');
        elements.forEach((el,i) => {
            el.classList.toggle('active', i === index);
        });
        const item = elements[index];
        if (item) {
            selectButton.setAttribute('aria-activedescendant',item.id);
            if (scrollIntoView) {
                // Scroll the list itself, never the modal or page beneath it.
                const top = item.offsetTop, bottom = top + item.offsetHeight;
                if (top < popup.scrollTop) popup.scrollTop = top;
                else if (bottom > popup.scrollTop + popup.clientHeight) popup.scrollTop = bottom - popup.clientHeight;
            }
        }
    }

    function position() {
        if (!popup || !anchor) return;
        const rect = anchor.getBoundingClientRect();
        const dialog = backing?.closest('dialog[open]');
        const bounds = dialog ? dialog.getBoundingClientRect() : {left:0,top:0,right:innerWidth,bottom:innerHeight};
        const top = Math.max(8,bounds.top+8), bottom = Math.min(innerHeight-8,bounds.bottom-8);
        const leftEdge = Math.max(8,bounds.left+8), rightEdge = Math.min(innerWidth-8,bounds.right-8);
        const width = Math.min(rightEdge-leftEdge, Math.max(210,rect.width));
        popup.style.width = width+'px';
        popup.style.left = Math.max(leftEdge,Math.min(rightEdge-width,rect.left))+'px';
        const below = Math.max(0,bottom-rect.bottom-5), above = Math.max(0,rect.top-top-5);
        const upward = below < 160 && above > below;
        const height = Math.min(280,upward ? above : below);
        popup.style.maxHeight = height+'px';
        popup.style.bottom = 'auto';
        popup.style.top = (upward ? rect.top-5-Math.min(height,popup.scrollHeight) : rect.bottom+5)+'px';
    }

    function open(select) {
        if (select.disabled) return;
        if (openControl === select) return close({restoreFocus:true});
        close();
        const state = enhanced.get(select);
        if (!state) return;
        backing = select; openControl = select;
        anchor = state.anchor; selectButton = state.button;
        options = currentOptions(select);
        if (!options.length) {close();return;}
        label = state.label;
        popup = document.createElement('div');
        popup.className = 'mt-select-menu';
        popup.id = 'mt-select-menu-'+(++unique);
        popup.setAttribute('role','listbox');
        popup.setAttribute('aria-label', label);
        popup.tabIndex = -1;
        options.forEach((option,i) => {
            const item = document.createElement('button');
            item.type='button';
            item.id=popup.id+'-item-'+i;
            item.className='mt-select-option';
            item.setAttribute('role','option');
            item.setAttribute('aria-selected', String(option.selected));
            const value = document.createElement('span');
            value.className='mt-select-option-text';
            value.textContent=option.textContent.trim();
            const check = document.createElement('span');
            check.className='mt-select-check';
            check.setAttribute('aria-hidden','true');
            check.textContent = option.selected ? '✓' : '';
            item.append(value,check);
            item.addEventListener('pointerdown',event=>event.preventDefault());
            item.addEventListener('click',()=>choose(option));
            popup.appendChild(item);
        });
        // A modal dialog is the active top-layer/focus scope; render its menu
        // inside that dialog rather than behind the modal backdrop.
        const dialog = select.closest('dialog[open]');
        (dialog || document.body).appendChild(popup);
        selectButton.setAttribute('aria-expanded','true');
        selectButton.setAttribute('aria-controls',popup.id);
        position();
        const current = options.findIndex(x=>x.value===select.value);
        highlight(Math.max(0,current));
    }

    function keyboard(event,select) {
        const active = openControl === select;
        if (event.key === 'Escape' && active) {
            event.preventDefault();event.stopPropagation();close({restoreFocus:true});return;
        }
        if (event.key === 'Tab' && active) {close();return;}
        if (event.key === 'ArrowDown'||event.key === 'ArrowUp') {
            event.preventDefault();
            if (!active) {open(select);return;}
            highlight(index+(event.key==='ArrowDown'?1:-1));
            return;
        }
        if (event.key === 'Home' && active) {event.preventDefault();highlight(0);return;}
        if (event.key === 'End' && active) {event.preventDefault();highlight(options.length-1);return;}
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            if (active) choose(options[index] || options[0]);
            else open(select);
            return;
        }
        if (active && event.key.length===1 && !event.altKey && !event.metaKey && !event.ctrlKey) {
            const needle = event.key.toLocaleLowerCase();
            const offset=options.findIndex((item,i)=>i>index&&item.textContent.trim().toLocaleLowerCase().startsWith(needle));
            const first=offset>=0?offset:options.findIndex(item=>item.textContent.trim().toLocaleLowerCase().startsWith(needle));
            if (first>=0) highlight(first);
        }
    }

    function enhance(select) {
        if (enhanced.has(select) || select.multiple || select.size > 1 || select.dataset.nativeSelect !== undefined)
            return;
        const wrapper=document.createElement('span');
        wrapper.className='mt-select-anchor';
        const button=document.createElement('button');
        button.type='button';
        button.className='mt-select-button';
        button.setAttribute('aria-haspopup','listbox');
        button.setAttribute('aria-expanded','false');
        const value=document.createElement('span');
        value.className='mt-select-value';
        const chevron=document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        chevron.setAttribute('class', 'mt-select-chevron');
        chevron.setAttribute('viewBox', '0 0 24 24');
        chevron.setAttribute('fill', 'none');
        chevron.setAttribute('stroke', 'currentColor');
        chevron.setAttribute('stroke-width', '2');
        chevron.setAttribute('stroke-linecap', 'round');
        chevron.setAttribute('stroke-linejoin', 'round');
        chevron.setAttribute('aria-hidden','true');
        const chevronPath=document.createElementNS('http://www.w3.org/2000/svg', 'path');
        chevronPath.setAttribute('d', 'm6 9 6 6 6-6');
        chevron.appendChild(chevronPath);
        button.append(value,chevron);
        wrapper.append(button);
        select.parentNode.insertBefore(wrapper,select.nextSibling);
        select.closest('.select-wrap')?.classList.add('mt-select-ready');
        const attachedLabel = select.labels?.[0]?.textContent?.trim();
        const description = select.getAttribute('aria-label') || attachedLabel ||
            select.getAttribute('name')?.replaceAll('_',' ') || 'Choose option';
        button.setAttribute('aria-label',description);
        if (select.required) button.setAttribute('aria-required','true');
        enhanced.set(select,{button,value,anchor:wrapper,label:description});
        select.classList.add('mt-select-native');
        // Keep original control accessible for form values and required validation.
        select.tabIndex=-1;
        select.addEventListener('change',()=>updateButton(select));
        select.addEventListener('invalid',()=>button.focus());
        const observer=new MutationObserver(()=>{updateButton(select);if(openControl===select)close();});
        observer.observe(select,{childList:true,subtree:true,attributes:true,attributeFilter:['disabled','selected','label']});
        button.addEventListener('click',()=>{updateButton(select);open(select);});
        button.addEventListener('keydown',event=>keyboard(event,select));
        const form=select.closest('form');
        if(form) form.addEventListener('reset',()=>setTimeout(()=>updateButton(select),0));
        updateButton(select);
    }

    document.addEventListener('pointerdown',event=>{
        if (openControl && popup && !popup.contains(event.target)
            && !anchor?.contains(event.target)) close();
    });
    window.addEventListener('scroll',event=>{
        if (openControl && popup && event.target !== popup && !popup.contains(event.target)) close();
    },true);
    document.addEventListener('close',event=>{
        if (backing && event.target.contains(backing)) close();
    },true);
    window.addEventListener('resize',()=>{if(openControl)position();});
    document.querySelectorAll('select').forEach(enhance);
    // Forms added dynamically inherit the same behavior.
    const rootObserver=new MutationObserver(records=>{
        for(const record of records) {
            for(const node of record.addedNodes) {
                if (!(node instanceof HTMLElement) || node.classList.contains('mt-select-menu')) continue;
                if (node.matches('select')) enhance(node);
                node.querySelectorAll('select').forEach(enhance);
            }
        }
    });
    rootObserver.observe(document.body,{childList:true,subtree:true});
})();
