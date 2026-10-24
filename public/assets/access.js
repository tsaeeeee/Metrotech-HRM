(() => {
    'use strict';
    document.querySelectorAll('[data-access-role]').forEach(role => {
        const teams = role.form.querySelector('[data-access-teams]');
        if (!teams) return;
        const sync = () => {
            teams.hidden = role.value !== 'team_lead';
            teams.disabled = teams.hidden;
        };
        role.addEventListener('change', sync);
        window.addEventListener('pageshow', sync);
        sync();
    });
})();
