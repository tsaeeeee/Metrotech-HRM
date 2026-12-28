# Attendance reporting from 28 December 2026

The chart counts sessions on local clock-in dates, including open sessions and approved manual entries. A second shift starting on the same local date adds a clock-in but does not add another attendance day. The roster, late unlock and request routing keep the original assignment date. For a Monday-to-Sunday reconciliation select the employee and any date in that week in Attendance Records. An empty schedule cell does not establish an absence or create an assignment.

## Historical dashboard design

Scope: the two existing HR/Executive insight panels only, based on the user's supplied school-dashboard reference (21 October 2026).

- Replace horizontal team bars with a daily completed-shift area chart across all teams: blue-to-purple curve, translucent fill, vertical date grid, integer count axis and pointer/touch/keyboard point inspection.
- Retain Today / Last 7 days / Selected month. The chart metric is **completed valid sessions**, not scheduled headcount or an approval rate. Aggregate by roster work_date, including overnight sessions. Future dates are null/unplotted, empty historical days are zero, and single-day ranges show a single point. No fabricated trend.
- Keep every status and team total in expandable Report details with semantic tables; no loss of review/missing/upcoming information.
- Calendar: centered title and month navigation, Sunday-first short weekday labels, circular blue selected day, red weekend text. Weekend color is visual only and never marks a roster worker absent. Existing shift/issue/note dots, date detail and HR-only note editing remain.
- CSS is scoped to the two panels. Existing hero, KPI cards, sidebar, evidence controls, capture flow, permissions and database schema remain unchanged. CSS revision v9.
- No new migration. Existing dashboard_notes migration 000008 must already be deployed.

Validation: meaningful backend tests cover cross-team daily aggregation, empty days, future dates, cancellations and overnight work_date. Existing authorization and calendar note tests remain in CI. Physical phone UAT and actual VM rendering must be checked after deployment; do not infer those from CI alone.
