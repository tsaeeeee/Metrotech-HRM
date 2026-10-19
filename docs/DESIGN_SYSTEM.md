# Metrotech HRM — UI/UX Direction (v1)

## Brand source of truth
Use legitimate original **Metrotech** logo/favicon and established EMS/WMS visual vocabulary, after checking asset ownership and confirming the correct master files. Existing EMS reference branch includes `public/assets/metrotech-logo.png`, `public/assets/metrotech-favicon.svg`, and `public/ems-theme.css`.

Do not create a replacement logo, copy Attendly brand assets, or infer a brand identity from an unrelated screenshot.

## Product design goals
A restrained, professional, legible enterprise UI with navy/slate navigation, clean surfaces and practical hierarchy. Optimize for daily operations, not marketing aesthetics. No excessive gradient blobs, random card shadows, decorative badges, emoji icons, large empty hero sections, or irrelevant filler explanations.

- **Executive**: global activity, exceptions, weekly approval, reports. Prioritize actionable data over decorative statistics.
- **HR/Admin**: dense but readable tables, filters, editing forms, employee/position/worksite management and approval queues.
- **Team Lead**: team schedule overview, worksite assignments, exception alerts.
- **Employee/PWA**: one-handed clock in/out and access to own schedule, timesheet, leave, and payslip. Quick access with few taps.

## Reusable components
Build one consistent collection of `Button`, `IconButton`, `Input`, `Select/Combobox`, `DatePicker`, `FormField`, `Modal`, `Tabs`, `DataTable`, `Toast`, `Badge` (meaningful states only), `Sidebar`, and `Topbar`.

Avoid browser-default dropdown *presentation*, but preserve native semantics where practical; any custom combo/listbox needs keyboard navigation, focus styling, accessible labels, ARIA and proper touch targets.

## Editorial rules
- Remove duplicated subtitle/explanation text and ornamental microcopy.
- Keep essential labels, clear validation and attendance error reasons, help text when it genuinely reduces mistakes, privacy notifications and confirmations of destructive actions.
- Design mobile narrow layouts first for Employee and desktop tables for Admin.
- Typography/spacing/table headers/actions consistent across modules.
- Explicit loading, empty, error, disabled and success states. No misleading counts or fake data displayed as real.

## UI implementation notes
- Compile Tailwind/design tokens into versioned assets, not live CDN runtime dependency.
- Favor Blade components for the first Laravel iteration; add a JS component only where interactions justify it.
- CSS tokens should be derived from the Metrotech EMS/WMS design system and tested in light and dark themes; do not guess final brand color codes.
- Icons should be one consistent icon family; localize essential assets.
- Responsive verification: phone portrait 320/375/390 widths, tablet, desktop, keyboard only, dark mode, network failure, and camera permission denied.
- Anti-slop repo is an optional **quality checklist**, not a UI component library or source of Metrotech branding.

## Review gate for every new screen
1. User task and primary action are obvious within 3 seconds.
2. Layout has consistent alignment, typography, focus/hover states, and no overflow.
3. Selects, forms, dialogs, and tables share reusable components.
4. Real copy only; remove artificial flourish.
5. Mobile interactions and accessibility checked.
6. No hardcoded demo credentials, network errors, or technical stack traces in UI.

This document provides project-specific direction, rather than copying layouts from Attendly.
