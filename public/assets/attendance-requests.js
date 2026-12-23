(() => {
    const form = document.getElementById('attendance-request-form');
    if (!form) return;
    const kind = form.elements.namedItem('kind');
    const employee = form.elements.namedItem('employee_id');
    const help = document.getElementById('attendance-request-help');
    const descriptions = {
        correction:'Correct actual times on a completed record. Original GPS, photos and punch timestamps are preserved. Approval changes the effective time only.',
        hours:'Explain insufficient hours. Approval records the accepted explanation and does not add working hours.',
        missing_in:'After the Clock In window closes, enter both actual times and the unpaid break. For overnight shifts use the next date for checkout. The original shift’s Team Leader must approve this manual entry.',
        missing_out:'Use an open session with a recorded Clock In. Enter the actual checkout and unpaid break in the worksite time zone.',
        late_in:'Request an unlock for a current Shift assignment after the late threshold. You still need to Clock In with GPS and a photo after approval.',
        evidence:'Report a GPS or camera problem. This records an incident for review; it does not create a punch or invent worked hours.',
        rest_work:'Request work on an OFF or ONCALL roster date. After approval, record actual work intervals for verification.',
        oncall:'Record planned on-call work on an ONCALL roster date. Obtain approval before working unless it was an emergency.'
    };
    function update() {
        const own = employee.selectedOptions[0]?.dataset.self === 'true';
        [...kind.options].forEach(option => { option.disabled = !own && option.value !== 'rest_work'; });
        if (kind.selectedOptions[0]?.disabled) {
            kind.value = 'rest_work'; kind.dispatchEvent(new Event('change',{bubbles:true})); return;
        }
        help.textContent = descriptions[kind.value] || '';
        form.querySelectorAll('[data-case-input]').forEach(section => {
            const visible = section.dataset.caseInput.split(' ').includes(kind.value);
            section.hidden = !visible;
            section.querySelectorAll('input').forEach(input => { input.disabled = !visible; input.required = visible && input.type !== 'checkbox'; });
        });
    }
    const upload = form.querySelector('[data-file-upload]');
    const file = upload?.querySelector('input[type=file]');
    const filename = upload?.querySelector('[data-file-name]');
    file?.addEventListener('change', () => {
        const chosen = file.files?.[0];
        filename.textContent = chosen ? chosen.name : 'No file chosen';
        filename.title = chosen?.name || '';
        upload.classList.toggle('has-file', Boolean(chosen));
    });
    kind.addEventListener('change',update); employee.addEventListener('change',update); update();
})();
