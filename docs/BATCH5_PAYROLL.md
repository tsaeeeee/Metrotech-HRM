# Batch 5 — Payroll

Monthly payroll with manually entered IDR components. HR creates a draft per employee/month, submits to Executive, and confirms payment after approval. Every Executive account has full Payroll visibility and approval access, per the owner's October 24 decision. Team leads and employees only see their own paid slips. No bank transfer, automatic statutory calculation, or attendance deduction is performed.

## Workflow

1. HR opens Payroll → Create payroll. Choose employee/month and add income/deduction rows. Only whole positive rupiah amounts are accepted; deductions cannot exceed income. One record per employee/month prevents accidental duplicates.
2. Save and review the draft; submit to Executive. Approved weekly timesheet references are captured, clipped to the month's logical work dates, using accepted correction minutes. They do not alter salary. Missing approved weeks do not block manually prepared payroll.
3. Executive approves or returns with a reason. Self approval is blocked, including when the preparer changes roles. All actions reject stale form versions.
4. HR confirms actual payment date/reference and checks the payment confirmation box. This operation releases the slip to the employee and is final. Paid amounts cannot be edited/voided. Corrections to a paid salary must be handled as clearly labelled adjustments in a later period.
5. HR may explicitly email the slip after payment. Employee can independently download the password-protected PDF and view its random password in their signed-in Payroll page. The email includes the matching PDF password immediately below the PRF reference. HR/Admin and Executive detail pages do not display the password.

Unpaid drafts/approved records may be voided with a reason. Reopening clears approval and requires a new submission/approval. Submitted records may be withdrawn to draft. Payroll history is retained in its own table; confidential notes are encrypted.

## SMTP setup

Email stays off until approved SMTP is configured. In the VM's existing `.env`, configure `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, and `MAIL_SCHEME` as required by the provider; the provider must authorize `noreply@metrotech.id`. Set `PAYROLL_EMAIL_ENABLED=true` only after validating that configuration. Do not paste credentials into chat or commit them. Recreate the app container using the normal deployment script when changing environment variables.

Payroll uses a dedicated SMTP mailer with a 20-second timeout, regardless of `MAIL_MAILER`. It never falls back to the log transport. Sending is synchronous and needs no queue worker. The database reserves an attempt before SMTP. A successful return means SMTP accepted the message, not that the recipient read it. Unknown/failed delivery remains `uncertain`; a process crash can leave `sending`. Check the SMTP server before a retry. After five minutes, HR may mark delivery confirmed with a note or explicitly acknowledge a potentially duplicate retry. Sent records cannot be resent through the UI. The employee portal remains available if email is disabled or the approved recipient is invalid.

The recipient is the employee work email captured at submission. The detail page shows it before sending. Review it before approval; master employee changes do not silently change an approved payroll.

## Data and PDF

Payloads (identity, amounts, payment reference, random PDF password) and audit notes are encrypted using Laravel's application key. Back up **both** SQLite and `APP_KEY` securely; losing the key makes payroll unreadable. Version/status/employee relationship metadata remains queryable. Payroll responses send `Cache-Control: private, no-store`; validation does not flash salary inputs to sessions. There are no public PDF URLs or stored public exports.

PDF generation uses the EMS-style vector template with selectable Helvetica text, GD/DejaVu for Unicode fallback, and qpdf AES-256 protection. A mode-0600 anonymous temporary file is deleted on completion; passwords are passed over stdin, not shell arguments. Docker installs qpdf, the font and FreeType. No extra Composer dependency is needed.

## Deploy

```bash
cd /opt/metrotech-hrm-v1
git pull --ff-only origin feature/hrm-v1-foundation
bash deploy/batch34.sh
```

The shared deployment script builds/verifies PHP before maintenance, backs up SQLite, recreates only the HRM app, migrates, caches views, and checks HTTP health. The existing PHP 8.4.27 security baseline remains pinned.

## Acceptance checks

- HR: draft/create/edit, duplicate period, submit, stale tab, withdraw/void/reopen.
- Executive: all Payroll entries visible; approve/return; cannot edit/pay/email or approve own record.
- Employee/team lead: no drafts or another employee's entries/downloads; own paid slip visible on web and PWA.
- Payment: approval/date/reference/confirmation required; paid record immutable; no automatic email or bank transfer.
- PDF: opening requires the password provided in the email or employee portal; amounts and long component labels readable over multiple pages.
- Email: disabled until configured; after paid only; recipient verified; success sends once; uncertain attempt handled manually.
- UI: month/status filters apply automatically; components fit a narrow mobile screen; shared select controls and sidebar Payroll link work.

Run `php artisan test`. Payroll tests cover permissions, state transitions, amounts, duplicate records, stale versions, encryption at rest, PDF AES-256/password verification, approved corrected-timesheet snapshots, SMTP opt-in/idempotency and uncertain delivery reconciliation. CI also builds the image with required PDF tools and retains the existing PHP/HTTP checks.

## PRF document template — 2026-10-24

The download and email attachment use the same English A4 payslip titled **PAYSLIP**, retaining the EMS logo/header, issued-date/reference box, employee information block, and navy/yellow footer. The reference is `PRF-YYYY-MMDD-NNNN`, using the record's creation date in Asia/Jakarta and unique database ID (minimum four digits). It stays the same across edits, approval, payment and resend. The email subject is `PRF-... · Payslip · Month Year`; the PDF attachment retains the PRF filename.

The salary breakdown uses two unboxed lists, Earnings and Deductions, with amounts aligned right, currency headings in IDR, and English thousands separators. Payment Date appears once above the breakdown. Long labels wrap and stay with their amount; each list continues across pages as needed. Total Earnings, Total Deductions and Net Pay appear on the final page. Empty filler rows and Prepared/Reviewed/Approved sign-off blocks are removed. Approval actions and frozen actor snapshots remain in the encrypted payroll record and internal History.

The employee information contains Name, Employee ID, Department, Position and Payroll Period, using the approved snapshot. Custom component labels and employee master data are preserved verbatim; this presentation change does not translate or mutate approved salary data. Selectable Helvetica text and the Unicode font fallback remain. qpdf AES-256 protection and paid-only release still apply.

At the owner's request on October 30, each employee's email contains their own PDF password directly below Reference. The employee portal continues to expose only the owner's password as a fallback. HR/Admin and Executive pages omit the password entirely from HTML. Queue payloads still contain only IDs and version, and the password is passed to the mailable at send time. Tests check the correct recipient/password pairing, no other employee's password in a message, and no password in the PDF body or subject.

The PRF prefix remains the requested document reference; it does not mean a payroll request. The document is a paid salary slip. Email wording, document title and component labels use payslip terminology.


## Bulk payslip email — 2026-10-28

HR/Admin opens Payroll, selects a month, then **Email payslips**. The preview lists the frozen approved recipient and PRF reference for every eligible slip in that month, across pagination (maximum 500 per batch). Confirming queues exactly that preview, which expires after 30 minutes and is bound to the administrator. A changed record rejects the entire enqueue transaction; refresh the preview. New records are not silently added. No new migration is required.

Eligibility remains Executive-approved **and paid**. Confirm payment in each approved record first. Bulk email does not approve records, confirm payments, or transfer money. Executive, Employee and Team Lead cannot start a bulk send. Each job sends exactly one employee's own password-protected PRF PDF, with no CC/BCC. Sender: **Metrotech HRM <noreply@metrotech.id>**. The matching PDF password is included in each employee email and is also available in that employee's Payroll portal.

The Email column shows Ready / Queued / Sending / Sent / Uncertain. Sent means SMTP accepted the message, not proof of inbox delivery. Sent and uncertain records are excluded from batches. An SMTP timeout may have occurred after acceptance: check the provider log and use the existing individual reconciliation/retry action, never blindly repeat a batch. Queued records cannot be sent using the individual action. Pre-send failures return to Ready and record `email_queue_failed`; inspect the individual history, fix SMTP/PDF configuration, and deliberately queue again. A process killed during SMTP leaves Sending or Uncertain for manual review. Do not run `queue:retry all` for payroll.

### SMTP setup on the VM

Edit `/opt/metrotech-hrm-v1/.env` locally. Reuse the SMTP host/port/authentication method approved for EMS, with permission to send as `noreply@metrotech.id`; do not paste credentials into chat, commit them, or copy another app's APP_KEY. Keep the existing HRM APP_KEY, APP_URL and all unrelated settings.

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=your-approved-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-approved-smtp-user
MAIL_PASSWORD="your-smtp-secret"
MAIL_FROM_ADDRESS=noreply@metrotech.id
MAIL_FROM_NAME="Metrotech HRM"
PAYROLL_EMAIL_ENABLED=true
```

For implicit TLS on port 465 use `MAIL_SCHEME=smtps` and `MAIL_PORT=465`. For 587, SMTP uses STARTTLS when offered. Remove a stale MAIL_URL if individual settings are used; MAIL_URL overrides them. A relay that authenticates by source IP may not need username/password. Confirm that this VM is permitted to relay and the sender is authorized. Use the actual EMS provider settings rather than guessing Gmail or another service. Correct public HTTPS APP_URL is required for the email's Payroll link. Payroll always uses its dedicated SMTP transport and never falls back to a log mailer.

Deploy using `bash deploy/batch34.sh` after changing env. It stops the worker before maintenance/backup and recreates it after migration and HTTP health checks. `docker compose -f compose.v1.yml ps app payroll-worker` should show both running. The worker uses the same application database and storage, no published ports; jobs contain only payroll ID, actor ID and version, never salary payloads or PDF passwords. One worker processes mail sequentially, pausing one second between jobs. Do not start a worker before migrating a fresh installation.

Keep PAYROLL_EMAIL_ENABLED=false during ordinary penetration testing so tests cannot mail real salary data. To verify real SMTP, deliberately send one test employee's paid slip to an authorized test mailbox first, then confirm the sender, PRF attachment, PDF password protection and portal link before a live batch. No real email is sent by automated tests.

Queue configuration follows Laravel's timeout/retry guidance: https://laravel.com/framework/docs/13.x/queues (90-second worker timeout, 300-second retry interval, one attempt; PCNTL included). The application claim additionally blocks replay after SMTP starts.

## Role-specific workflow notifications — 2026-10-28

Set `WORKFLOW_EMAIL_ENABLED=true` alongside the existing SMTP settings to enable future event notifications. This switch is separate from PAYROLL_EMAIL_ENABLED. No historical email backfill. Deploy normally; the script migrates the workflow_mail outbox and restarts the worker, which now consumes payroll and notifications queues.

- Employee / Team Lead: their own schedule changes by HR/Admin, and updates to their own leave/weekly review decisions or requested corrections.
- HR/Admin and the assigned Team Lead: new leave submissions, weekly submissions and correction proposals they can review; never another team's lead or the request owner as reviewer.
- HR/Admin: payroll approval/return updates.
- Executive: **no workflow email**. HR-to-Executive handoffs remain in Task Review only, per the agreed preference.

Messages use Metrotech HRM <noreply@metrotech.id>, contain a short update and authenticated portal link, and no salary amounts, evidence, medical reasons, passwords or attachments. Updates in a two-minute window are grouped per recipient/category. Schedule updates include shift creation/change/cancellation and OFF/ONCALL/CLEAR edits; unchanged schedule fields do not notify. Schedule email asks the employee to check the latest schedule rather than embedding a potentially outdated roster. Review permissions and account activity are rechecked before sending. Requests already past the review stage are skipped. Roles are never changed by notifications.

Outbox and queue insertions occur within the source transaction; rolled-back changes cannot email. Statuses are pending/sending/sent/skipped/uncertain. Sent means SMTP accepted. No automatic resend after SMTP uncertainty or a crash during sending. Inspect SMTP and outbox records for reconciliation; do not blindly retry jobs. Disabled notifications are not queued; disabling the switch before a queued job runs marks its pending entries skipped. Ordinary penetration tests should keep both mail switches false or use an isolated test SMTP sink. Tests never contact a real mail server.

## EMS Apps Script gateway — 2026-10-29

The HRM gateway transport matches the supplied EMS `src/mailer.js` contract: POST JSON
`secret`, `to`, `cc`, `subject`, `text`, `html`, and `attachments` containing
`filename`, `mimeType`, `base64`. Each HRM message has one recipient and no CC/BCC.
Payslip attachments remain password-encrypted PDFs. There is no automatic resend
or SMTP fallback after a gateway attempt. An ambiguous response retains the existing
uncertain/sending reconciliation rules. Never log the gateway secret or response body.

On the HRM VM, edit the existing `.env` mail block:

```dotenv
MAIL_MAILER=gateway
MAIL_GATEWAY_URL="https://script.google.com/macros/s/YOUR_DEPLOYMENT_ID/exec"
MAIL_GATEWAY_SECRET="COPY_THE_EXISTING_EMS_GATEWAY_SECRET"
MAIL_FROM_ADDRESS=noreply@metrotech.id
MAIL_FROM_NAME="Metrotech HRM"
WORKFLOW_EMAIL_ENABLED=true
PAYROLL_EMAIL_ENABLED=true
```

Copy the complete MAIL_GATEWAY_URL and MAIL_GATEWAY_SECRET values from EMS, privately.
The URL must be its HTTPS `/exec` deployment URL, not just script.google.com.
No SMTP username, password or port is needed when MAIL_MAILER=gateway.
The old SMTP settings can be removed. Keep APP_URL set to the public HRM HTTPS URL.
Deploy with `bash deploy/batch34.sh`; this recreates the app and worker with the new env.

Run `docker compose -f compose.v1.yml exec -T app php artisan hrm:mail-check` to
validate configuration without sending. Add `--to=YOUR_TEST_EMAIL` to deliberately
send one generic test message with no employee/payroll data. A success response means
the gateway acknowledged the request; check the inbox/spam and sender identity too.
Automated tests fake HTTP and never send real mail. For an isolated mail test, leave
both feature switches false until the test arrives, then enable and recreate services.

The supplied EMS client does not include a sender-name/from field in its gateway
payload. Actual From address and display name are controlled by the Apps Script server.
HRM renders its own branded subject/body, but MAIL_FROM_NAME cannot override a gateway
that hardcodes EMS as the sender. Inspect the gateway's doPost/sendEmail implementation
before changing this; do not change the shared sender globally just to rename HRM.
Sharing the gateway also shares its existing account quota; this integration does not
edit the EMS app or its Apps Script deployment.

Only Apps Script's documented 302/303 result redirect to
https://script.googleusercontent.com/macros/echo is followed, using GET with no POST
body or secret. Other redirects, non-JSON replies, non-2xx responses or anything
other than JSON boolean `ok: true` are not treated as confirmed delivery. Attachments
have a local HRM cap of 10 MiB total before base64 encoding.

References: https://developers.google.com/apps-script/guides/content#redirects
and https://laravel.com/docs/13.x/mail#custom-transports .
