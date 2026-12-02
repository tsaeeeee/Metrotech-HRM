document.querySelectorAll('[data-open-dialog]').forEach(button => {
    button.addEventListener('click', () => document.getElementById(button.dataset.openDialog)?.showModal());
});
document.querySelectorAll('[data-close-dialog]').forEach(button => {
    button.addEventListener('click', () => button.closest('dialog').close());
});
document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => { if (!window.confirm(form.dataset.confirm)) event.preventDefault(); });
});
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
