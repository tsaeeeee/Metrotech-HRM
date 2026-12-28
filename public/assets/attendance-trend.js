/* SVG renders without JavaScript; enhance point inspection for pointer, touch and keyboard. */
document.querySelectorAll('[data-attendance-trend]').forEach(root => {
    const plot = root.querySelector('.attendance-trend-plot');
    const svg = root.querySelector('svg');
    const tooltip = root.querySelector('.trend-tooltip');
    const points = [...root.querySelectorAll('[data-trend-point]')];
    const toggles = [...root.querySelectorAll('[data-series-toggle]')];
    function lines(point) {
        return JSON.parse(point.dataset.minutes).flatMap((value,i) =>
            value == null || toggles[i].getAttribute('aria-pressed') === 'false'
                ? [] : [toggles[i].textContent.trim()+' · '+value+' min']);
    }
    function describe() {
        for (const point of points) if (point.hasAttribute('data-minutes')) {
            point.setAttribute('aria-label',point.dataset.label+', '+(lines(point).join(', ') || 'No recorded minutes'));
        }
    }
    describe();
    toggles.forEach((button,i)=>button.addEventListener('click',()=>{
        const hideSeries = button.getAttribute('aria-pressed')==='true';
        if (hideSeries && toggles.filter(b=>b.getAttribute('aria-pressed')==='true').length===1) return;
        button.setAttribute('aria-pressed',String(!hideSeries));
        svg.querySelector('[data-series="'+i+'"]').style.display=hideSeries?'none':'';
        hide();
        describe();
    }));

    // Scale glyphs around the actual SVG baseline. CSS transform-box on text
    // shifts the axes in iOS WebKit when the card aspect ratio changes.
    const dates = [...svg.querySelectorAll('.trend-date-axis')];
    const labels = [...svg.querySelectorAll('text')].map(text=>{
        const group=document.createElementNS(svg.namespaceURI,'g');
        text.before(group);
        group.append(text);
        const x=Number(text.getAttribute('x')), y=Number(text.getAttribute('y'));
        text.setAttribute('x',0);
        text.setAttribute('y',0);
        return {text,group,x,y};
    });
    const view = svg.viewBox.baseVal;
    svg.setAttribute('preserveAspectRatio','none');
    function layout() {
        const {width,height}=svg.getBoundingClientRect();
        if (!width || !height) return;
        const scale=width/view.width, ratio=scale*view.height/height;
        const size=width<440 ? 10 : 12;
        svg.style.setProperty('--axis-size',size/scale+'px');
        const count=Math.min(dates.length,Math.max(2,Math.floor(width/62)));
        const visible=new Set(Array.from({length:count},(_,i)=>
            Math.round(i*(dates.length-1)/Math.max(1,count-1))));
        for (const {text,group,x,y} of labels) {
            const date=dates.indexOf(text);
            const axis=text.getAttribute('text-anchor')==='end';
            const px=date>=0 ? Math.max(24,Math.min(width-22,x*scale)) : axis ? Math.max(24,x*scale) : x*scale;
            group.setAttribute('transform','translate('+(px/scale)+' '+y+') scale(1 '+ratio+')');
            if (axis) text.style.fontSize=Math.min(size,(px-1)/(text.textContent.length*.64))/scale+'px';
            if (date>=0) text.toggleAttribute('hidden',!visible.has(date));
        }
        svg.querySelectorAll('[data-series] circle').forEach(dot=>{
            const x=dot.getAttribute('cx'), y=dot.getAttribute('cy');
            dot.setAttribute('transform','translate('+x+' '+y+') scale('+(1/scale)+' '+view.height/height+') translate(-'+x+' -'+y+')');
        });
    }
    layout();
    if ('ResizeObserver' in window) new ResizeObserver(layout).observe(svg);
    else window.addEventListener('resize',layout);
    let selected = null;
    let dismissed = null;
    function hide() {
        tooltip.hidden = true;
        selected?.classList.remove('active');
        selected = null;
    }
    function show(point) {
        if (dismissed === point) return;
        selected?.classList.remove('active');
        selected = point;
        point.classList.add('active');
        const minutes = point.hasAttribute('data-minutes');
        tooltip.querySelector('strong').textContent = minutes ? point.dataset.label : point.dataset.value + ' clock-ins';
        tooltip.querySelector('span').textContent = minutes ? lines(point).join('\n') || 'No recorded minutes'
            : point.dataset.label + ' · ' + point.dataset.scheduled + ' scheduled';
        tooltip.hidden = false;
        const position = svg.createSVGPoint();
        position.x = Number(point.dataset.x);
        position.y = Number(point.dataset.y);
        const matrix = svg.getScreenCTM();
        if (!matrix) return hide();
        const screen = position.matrixTransform(matrix);
        const pointBounds = point.getBoundingClientRect();
        if (pointBounds.right < 0 || pointBounds.left > innerWidth || pointBounds.bottom < 0 || pointBounds.top > innerHeight) return hide();
        const bounds = {width: window.innerWidth};
        const half = tooltip.offsetWidth / 2;
        tooltip.style.left = Math.max(half + 4, Math.min(bounds.width - half - 4, screen.x)) + 'px';
        tooltip.style.top = Math.max(4, Math.min(innerHeight - tooltip.offsetHeight - 4, screen.y - tooltip.offsetHeight - 14)) + 'px';
    }
    points.forEach((point, index) => {
        point.addEventListener('pointerenter', () => show(point));
        point.addEventListener('pointermove', () => {
            if (dismissed === point) { dismissed = null; show(point); }
        });
        point.addEventListener('click', () => { dismissed = null; show(point); });
        point.addEventListener('focus', () => {
            dismissed = null;
            // Native focus navigation already reveals keyboard targets; avoid moving the whole page.
            show(point);
            requestAnimationFrame(() => { if (document.activeElement === point) show(point); });
        });
        point.addEventListener('blur', () => { dismissed = null; hide(); });
        point.addEventListener('keydown', event => {
            if (event.key === 'Escape') { dismissed = point; hide(); return; }
            const next = event.key === 'ArrowRight' ? index + 1 : event.key === 'ArrowLeft' ? index - 1 : null;
            if (next !== null) { event.preventDefault(); points[Math.max(0, Math.min(points.length - 1, next))].focus(); }
        });
    });
    document.addEventListener('pointerdown',event=>{ if (!plot.contains(event.target)) hide(); });
    plot.addEventListener('pointerleave', () => {
        const focused = points.find(point => point === document.activeElement);
        if (focused) show(focused); else hide();
    });
    function scroll() {
        // Keyboard focus may scroll a bar into view after the focus event.
        // Keep its tooltip aligned instead of immediately dismissing it.
        const focused = points.find(point => point === document.activeElement);
        if (focused) show(focused); else hide();
    }
    plot.addEventListener('scroll', scroll, {passive: true});
    window.addEventListener('scroll', scroll, {passive: true});
    window.addEventListener('resize', () => { if (selected) show(selected); });
});

