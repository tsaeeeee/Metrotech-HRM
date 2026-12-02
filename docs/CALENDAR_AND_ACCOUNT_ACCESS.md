# Calendar, dashboard and account access

This update does not reset data or change `HRM_COMPANY_POLICY_ENABLED`.

## User flow

- All active roles have My Calendar, also available from the dashboard. Daily personal notes belong to their author; HR/Admin and Executive cannot read another user's notes. Existing shared office notes remain separate, visible only to HR/Admin and Executive.
- National holidays and joint leave have separate labels. Daily synchronization uses the public Indonesian Holidays API (https://github.com/ahrulsyamil/indonesian-holidays), which provides government source references. This is a third-party feed, not a government-operated API. Missing future-year data is shown as unavailable; no holiday dates are invented. Last successful data survives outages. Holiday markers do not change shift assignments, attendance classification, or leave balances.
- Google Calendar needs one-time office-account consent. Only an existing active HRM user with the same verified office email can sign in/connect; this never creates accounts or changes roles. Employee profiles marked inactive also remain blocked. Password login remains available.
- The application creates a separate **Metrotech HRM — Personal notes** Google calendar. Notes in that calendar synchronize in both directions, including edits and deletions. Selected office calendars (up to five) are shown privately in HRM; their meeting invitations remain managed in Google. Calendar event access does not grant any attendance or approval permissions.
- Simple notes are all-day events. Imported timed/multi-day notes retain their original Google dates/times when text is edited in HRM; their dates are edited in Google. Recurring series are managed in Google, not converted into individual HRM notes.
- Simultaneous edits on both copies create a visible conflict: choose Keep HRM or Keep Google. Neither copy is silently overwritten. Google calendar removal, revoked permission, provider outage, or timeout leaves saved notes available and shows a generic sync warning.
- Sync runs approximately every five minutes, plus after note changes and when viewing another month. Events for the selected month are refreshed, including recurring office event instances. Sync Now queues an immediate refresh; reload afterwards. Queue latency is not a real-time push guarantee.
- Disconnect stops future sync and removes cached office meetings from HRM. Personal notes and existing events in Google remain. Reconnecting the same account resumes the same notes calendar.
- User Access → Password Reset lists every account, including standalone HR accounts. HR/Admin confirms their own current password, creates a single-use 60-minute reset link, and can optionally email it. The target chooses a password; HR never sees it. The current password remains valid until completion. Completion invalidates existing sessions/remember-me, consumes the token and leaves active/disabled status unchanged. Reissuing invalidates the previous link. Passwords and tokens are not written to audit details.
- Management dashboard Attendance Report is a bar chart. Presets remain; Custom dates accepts an inclusive range of up to 366 days. Valid date changes submit automatically. Calendar month navigation preserves the chart filter. Future dates are not drawn as observed zero completions. Longer plots scroll horizontally and include keyboard focus/tooltips and an accessible data table.

## Google Workspace setup (once)

Use a dedicated OAuth client for HRM; the EMS Apps Script mail gateway is unrelated.

1. In the company Google Cloud project, enable **Google Calendar API**.
2. Configure the OAuth consent screen for the Workspace organization (Internal where available). Set the application name to Metrotech HRM and configure the organization contact details.
3. Create an OAuth **Web application** client. Register the exact authorized redirect URI:
   `https://hrm.metrotech.tech/auth/google/callback`
4. Request `openid`, `email`, `https://www.googleapis.com/auth/calendar.readonly`, and `https://www.googleapis.com/auth/calendar.app.created`. The write scope covers calendars created by this application; arbitrary company calendars are not writable by HRM.
5. Put these in the VM's `.env` (never in Git or chat):

   ```dotenv
   HRM_HOLIDAYS_ENABLED=true
   GOOGLE_CALENDAR_CLIENT_ID=your-web-client-id
   GOOGLE_CALENDAR_CLIENT_SECRET=your-web-client-secret
   GOOGLE_CALENDAR_REDIRECT_URI=https://hrm.metrotech.tech/auth/google/callback
   GOOGLE_CALENDAR_DOMAINS=metrotech.id
   ```

6. Deploy the application and recreate `app`, `payroll-worker`, and `calendar-scheduler` so all use the same environment. `deploy/batch34.sh` now handles all three. The migration adds calendar storage and leaves existing data intact.
7. Sign in to HRM, open My Calendar, and Connect Office Account. Existing active users may also use Sign in with Office Google Account from the login page after configuration.

OAuth consent may require approval from your organization's Workspace administrator. Existing EMS email settings remain unchanged. Do not paste OAuth client secrets or tokens into support output.

Official API guidance:
- https://developers.google.com/identity/protocols/oauth2/web-server
- https://developers.google.com/workspace/calendar/api/auth

## Runtime and verification

The new `calendar-scheduler` container runs `php artisan hrm:calendar-dispatch --loop`. It dispatches jobs to the existing database-backed `payroll` connection, `notifications` queue, consumed by `payroll-worker`. It pauses dispatch in maintenance. It does not start unrelated scheduled jobs. The queue worker uses bounded jobs and per-user cache locks. Tokens are encrypted with the existing APP_KEY; preserve that key and restrict backup access.

Safe checks on the VM:

```bash
cd /opt/metrotech-hrm-v1
sudo docker compose -f compose.v1.yml ps app payroll-worker calendar-scheduler
sudo docker compose -f compose.v1.yml exec -T app php artisan migrate:status
```

Smoke test with two separate accounts:
1. Create a note as employee A; confirm employee B and HR cannot see or edit it.
2. Connect A's matching office Google account. Verify a new note appears once in the HRM Google calendar. Change its title in Google; verify the change in HRM after sync. Delete a test note in each direction and verify no reappearance.
3. Change both copies before syncing. Confirm a conflict is shown and both contents remain available until the owner chooses.
4. Select a shared office calendar the user already has access to; verify meetings show in the correct Jakarta dates, including all-day and overnight events. Confirm disconnect removes only cached events from HRM.
5. Check a known holiday and joint-leave date; verify labels and refresh timestamp. No roster changes should occur.
6. Generate a reset for a test user. Verify old password remains valid until the link is completed, new password works, old sessions stop, and the link cannot be reused. Verify non-HR users cannot issue resets.
7. Use a one-day and cross-month chart filter on desktop/PWA. Check bars, tooltip, empty dates, scroll, and the detailed table.

Data reset scripts must stop `calendar-scheduler` as well as `payroll-worker`. The reset service recognizes the new calendar tables. This update itself never performs a reset.
