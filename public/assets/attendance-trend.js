/* SVG renders without JavaScript; enhance point inspection for pointer, touch and keyboard. */
document.querySelectorAll('[data-attendance-trend]').forEach(root => {
    const plot = root.querySelector('.attendance-trend-plot');
    const svg = root.querySelector('svg');
    const tooltip = root.querySelector('.trend-tooltip');
    const points = [...root.querySelectorAll('[data-trend-point]')];
    // Fill the available plot, compensating for the SVG stretch on text only.
    // Keep both end dates, reducing intermediate ticks on narrow screens.
    if ('ResizeObserver' in window) {
        const dates = [...svg.querySelectorAll('.trend-date-axis')];
        const view = svg.viewBox.baseVal;
        new ResizeObserver(([{contentRect: {width, height}}]) => {
            if (!width || !height) return;
            const scale = width / view.width;
            svg.setAttribute('preserveAspectRatio', 'none');
            svg.style.setProperty('--label-scale', scale * view.height / height);
            svg.style.setProperty('--axis-size', Math.min(32, (width < 440 ? 10 : 12) / scale) + 'px');
            const count = Math.min(dates.length, Math.max(2, Math.floor(width / 60)));
            const visible = new Set(Array.from({length: count}, (_, i) =>
                Math.round(i * (dates.length - 1) / Math.max(1, count - 1))));
            dates.forEach((date, i) => date.toggleAttribute('hidden', !visible.has(i)));
        }).observe(svg);
    }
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
        tooltip.querySelector('strong').textContent = point.dataset.value + ' completed';
        tooltip.querySelector('span').textContent = point.dataset.label + ' · ' + point.dataset.scheduled + ' scheduled';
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

