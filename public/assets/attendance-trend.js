/* SVG renders without JavaScript; enhance point inspection for pointer, touch and keyboard. */
document.querySelectorAll('[data-attendance-trend]').forEach(root => {
    const plot = root.querySelector('.attendance-trend-plot');
    const svg = root.querySelector('svg');
    const tooltip = root.querySelector('.trend-tooltip');
    const points = [...root.querySelectorAll('[data-trend-point]')];
    let selected = null;
    function hide() {
        tooltip.hidden = true;
        selected?.classList.remove('active');
        selected = null;
    }
    function show(point) {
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
        if (screen.x < 0 || screen.x > innerWidth || screen.y < 0 || screen.y > innerHeight) return hide();
        const bounds = {width: window.innerWidth};
        const half = tooltip.offsetWidth / 2;
        tooltip.style.left = Math.max(half + 4, Math.min(bounds.width - half - 4, screen.x)) + 'px';
        tooltip.style.top = Math.max(4, screen.y - tooltip.offsetHeight - 14) + 'px';
    }
    points.forEach((point, index) => {
        point.addEventListener('pointerenter', () => show(point));
        point.addEventListener('click', () => show(point));
        point.addEventListener('focus', () => show(point));
        point.addEventListener('blur', hide);
        point.addEventListener('keydown', event => {
            if (event.key === 'Escape') { hide(); return; }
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

