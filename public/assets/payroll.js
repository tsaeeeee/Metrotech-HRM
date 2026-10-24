(() => {
    document.querySelectorAll('[data-payroll-filter]').forEach(form => form.addEventListener('change', () => form.requestSubmit()));
    const form = document.querySelector('[data-payroll-editor]');
    if (!form) return;
    const lines = form.querySelector('[data-payroll-lines]');
    const add = form.querySelector('[data-add-line]');
    let index = lines.children.length;
    const update = () => {
        let total = 0;
        lines.querySelectorAll('[data-payroll-line]').forEach(row => {
            const amount = Number(row.querySelector('[name$="[amount]"]').value) || 0;
            total += row.querySelector('[name$="[kind]"]').value === 'income' ? amount : -amount;
            row.querySelector('[data-remove-line]').disabled = lines.children.length === 1;
        });
        form.querySelector('[data-payroll-net]').textContent = 'Rp ' + total.toLocaleString('id-ID');
        add.disabled = lines.children.length >= 40;
    };
    add.addEventListener('click', () => {
        if (lines.children.length >= 40) return;
        const row = document.getElementById('payroll-line-template').content.cloneNode(true);
        row.querySelectorAll('[data-field]').forEach(input => { input.name = `lines[${index}][${input.dataset.field}]`; input.id = `${input.dataset.field}-${index}`; });
        row.querySelectorAll('[data-for]').forEach(label => label.htmlFor = `${label.dataset.for}-${index}`);
        index += 1;
        lines.append(row);
        lines.lastElementChild.querySelector('[data-field="label"]').focus();
        update();
    });
    lines.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-line]');
        if (button && lines.children.length > 1) { button.closest('[data-payroll-line]').remove(); update(); }
    });
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
})();
