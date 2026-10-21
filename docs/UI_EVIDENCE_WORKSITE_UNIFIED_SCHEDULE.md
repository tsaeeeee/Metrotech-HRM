# Focused HRM UI batch — 21 October 2026

- Dashboard: remove decorative KPI subtitles and report explanatory paragraph; retain actual counts, chart metric, empty states and expandable data tables.
- Arrows: use consistent SVG arrows in navigation/calendar and the custom select; geometric disclosure indicators no longer depend on font baselines.
- Attendance Records: one Evidence button per session opens a private photo/map viewer with Clock In and Clock Out selection. Expired photos and unavailable maps have explicit states. The existing evidence endpoint, permission scopes and no-store behavior are unchanged.
- Worksites: click a map, drag its pin, or use map centre/current location to fill coordinates. Existing values and manual entry remain supported; default map centre is never saved until selected. Uses the existing MapLibre/OpenFreeMap provider and keeps attribution.
- Schedule: All teams is now the default shared matrix; optional team filter remains. Every submitted cell carries its team, checked against current active membership. Mixed MS/Mobile bulk saves stay atomic; only MS cells receive the chosen worksite. Existing MS geofence and Mobile duration policies, attendance locks, audit and role access remain in force.

No migrations or new permissions. CSS v10 and select JS v2 require rebuilding the app image and clearing compiled views after pulling.

Validation added: mixed-team rendering/save, MS worksite and Mobile duration rollback, stale/missing/inactive team rejection, scoped evidence payload. Browser acceptance on the VM: check arrow centering, modal IN/OUT/photos/map/Escape, pin selection and saved coordinates, and mixed-team schedule editing. Runtime UAT must be reported separately from automated checks.
