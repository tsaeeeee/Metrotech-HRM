# Metrotech HRM — Compact UI alignment audit

Status: **development branch implementation complete; browser UAT pending**.
Date: 2026-10-21. Scope: UI/Blade/CSS only; no DB changes, migrations, role/attendance backend changes, or evidence retention changes.

## Issues identified in Employee iPhone and HR desktop screenshots

- Duplicate titles, overlong explaining paragraphs and giant identity/hero cards pushed primary actions below the fold.
- Desktop table cells used `overflow-wrap:anywhere` and unrestricted last-column width, splitting names, dates and labels unexpectedly.
- Schedule month/team filters, period arrows, action buttons and secondary header labels had mismatched heights and baselines.
- Navigation and inline icon dimensions differed across controls.
- Explanations for Calendar editing and access policy were always visible despite being infrequently needed.

## Implemented improvements

1. **Global shell/components:** common control height, button/icon alignment, topbar width constraints, tighter page/card spacing, consistent headers, form grid gaps and success/error banners.
2. **HR tables:** keep narrow factual columns single-line; horizontally scroll wide tables *inside* the table region. Preserve full cell content rather than cutting it. Explicit keyboard-focusable, labeled scroll regions.
3. **Schedule:** matched month/team/period inputs and button heights, tighter matrix header and toolbar, consistent column widths, compact shift legend. Explanation and calendar rules remain keyboard-accessible through `How to edit` / `Scheduling rules` disclosure controls. Attendance lock validation is unchanged.
4. **Employee attendance:** replaced large card and repeated selfie/GPS copy with short identity strip, compact scheduled-shift rows, visible Clock In/Out button, concise attendance history and collapsible `Attendance & privacy` information. Dedicated full-screen Capture PWA is intentionally unchanged.
5. **Dashboard & Access:** removed ornamental “In development”, live-record boilerplate, and overlong role descriptions; kept operational dashboard data and role-specific links. Access role policy is collapsible, not deleted. Activation link safety notice, validation, privacy warnings and permission info stay available.
6. **Other HR screens:** table styling/spacing standardized across employees, teams, departments, positions, worksites, shift templates, schedule details, attendance records and user access. Normal pages remain scrollable and functional on phone; no global overflow lock.
7. **Regression:** new `CompactUiTest`; existing role/access, roster, attendance and security tests remain part of CI. Stylesheet query revision incremented.

## UAT before accepting

- [ ] iPhone 375/390px width: My Attendance no horizontal page overflow, readable full button label and worksite/time; no clipped name or clock status.
- [ ] 320px phone: avatar/info chip shrinks safely, shift CTA remains reachable.
- [ ] HR desktop 1280px and 1440px: Schedule toolbar month/team/filters aligned, selection tools legible, legend fits.
- [ ] Wide HR tables do not break dates/emails/codes mid-word; horizontal table scroll works when necessary, keyboard tab+arrow scrolling works.
- [ ] Schedule: single cell / drag / multi-select / OFF / ONCALL / CLEAR, locked attendance restriction unchanged.
- [ ] All navigation icons vertically aligned in buttons, nav, help labels and row actions.
- [ ] Employee and Team Lead see only their scoped menus; HR/Executive management remains read-only where required.
- [ ] Review privacy disclosures can be opened on touch, keyboard, and screen reader; text wraps naturally inside panels.
- [ ] Safari browser tab and installed PWA Capture: camera, map, GPS, Clock In/Out still functional; no-scroll applies only to Capture screen.
- [ ] Desktop narrow viewport and mobile menu/long translations do not collide with sign-out controls.
- [ ] Confirm error messages, access invitations, disabled-pilot and attendance permission rejection still clearly visible.

**No claim of visual browser verification from CI alone.** Revisit spacing after actual screenshots. Do not deploy new UI to `main` or expose pilot to real staff without user UAT approval.
