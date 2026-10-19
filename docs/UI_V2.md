# Metrotech HRM — UI v2 (Blue Gradient)

Based on the stakeholder-provided dashboard visual direction, with original Metrotech branding and real, role-authorized data.

## Changes
- Left sidebar with original Metrotech logo, consistent inline SVG navigation icons and visible active state.
- Compact header with live **Employee search** for HR/Executive, account avatar and working sign-out. Mobile uses an accessible native disclosure menu; no inert notifications or feature buttons.
- Blue hero gradient using Navy -> Royal Blue -> Cyan. Personalized greeting. Chips show the **actual** employee and today's scheduled-shift count.
- Four headline KPI cards for HR and Executive: total registered employees, scheduled today, teams, worksites. Followed by safe audit metadata, upcoming shifts and workspace links to departments, positions, shift templates and all scheduled records.
- HR role alone sees Add Employee and Assign Shift actions. Executive can view the same overview but no edit action.
- Team Lead and Employee retain properly restricted dashboard and minimal honest "in development" states; no simulated attendance rate or future payroll data.
- Existing management lists, forms, tables, buttons, status chips and roster inherit the revised global white/blue design system. No DB schema or role/policy changes.
- Responsive layout, fixed desktop navigation, collapsible mobile menu, keyboard focus states and reduced-motion accommodation.

## Deployment
1. On VM: backup current SQLite database and local config as usual.
2. \`cd /opt/metrotech-hrm-v1 && git fetch origin feature/hrm-v1-foundation && git merge --ff-only origin/feature/hrm-v1-foundation\`
3. \`docker compose -f compose.v1.yml build app\`
4. \`docker compose -f compose.v1.yml up -d --no-build app\`
5. Verify \`https://hrm.metrotech.tech/hr\` after sign-in; hard refresh if any CSS is cached.
6. No migration needed for UI v2. The preexisting attendance foundation migration \`000005\` is still not user-facing and has no Clock In/Out routes.

## Important limitations
- The reference illustration is *not* copied or embedded. All layout, icons and gradient use local CSS and inline vectors, no tracking CDNs.
- Recent activity shows safe metadata only and never shows the audit JSON containing email or other HR profile data.
- Clock In/Out, geo-verification and weekly timesheet are not complete; hero "scheduled" is a roster count, **not** employee presence.
- Existing HTTP dev server is still a POC, even when fronted by HTTPS. Do not onboard real HR evidence yet.
