# Attendance pilot on Dev 1

The standard deploy leaves the face service off. Photo attendance continues until a participant enrolls. Deploy with the normal SQLite backup procedure in deploy/batch34.sh. The standard deploy does not need the model downloads. On an installation with the pilot already enabled, rebuild the face service and refresh assets with the pilot command after updates.

## Before inviting a participant

Use a dedicated test account with a willing adult. Complete the privacy impact review, confirm the lawful basis and retention plan and review the model licenses first. Do not make pilot results a payroll decision. HR must check the identity in person during enrollment and offer photo attendance without penalty.

The application uses OpenCV Zoo revision 48b10fa505aeb51fbd127fc60a5c660040e823b7. The build verifies the SHA-256 digests of YuNet 2023mar and SFace 2021dec and includes the two license files (MIT and Apache 2.0 respectively). The provenance of the SFace training data remains a review item. See https://github.com/opencv/opencv_zoo/issues/318 . The browser assets use MediaPipe Tasks Vision 0.10.14 and Face Landmarker float16 version 1. The Docker build uses Debian libraries with additional transitive licenses. A strict MIT/Apache-only dependency audit has not been completed.

## Enable or stop

Run on metrotech-dev in /opt/metrotech-hrm-v1. The command installs static assets on the VM, builds the isolated CPU service and restarts the app. Keep the generated key separate from database backups. Do not paste .env or dump the container environment.

    sudo bash deploy/face/pilot.sh on

1. HR opens Employees → Edit → Authorize for 15 minutes. Only one active or unexpired registration is allowed.
2. The participant uses My Profile → Register face. Follow the on-screen instructions, including a slow blink and head tilts toward each indicated shoulder.
3. Test both punches on an authorized test shift. Review Attendance Records → Evidence for the GPS and Face verified message. Confirm ordinary accounts still use photo evidence. Check CPU and memory under load with docker stats.
4. End pilot in Edit Employee removes the template from the active database and restores photo attendance. Backup copies remain subject to the company backup lifecycle. Check that the user can resume photo attendance.
5. Disable the service with the command below. This switch alone preserves the enrollment for recovery. Delete the template with End pilot first when the trial ends.

    sudo bash deploy/face/pilot.sh off

Camera frames are submitted to HRM and the internal service for the current operation. PHP uploads use a tmpfs. Do not enable request-body logging or disk buffering on upstream proxies. The enrollment template is encrypted with a dedicated key. The probe and reference are never returned to the browser. Successful checks link to a punch. The calendar worker removes unattached attempts after 30 days. Linked verification metadata follows the attendance record retention policy.

The browser checks blinks and landmark geometry. The server checks face count, lighting, focus, roll sequence and similarity on all seven frames. This is an experimental challenge, with no certified presentation attack detection. Calibrate the provisional threshold with authorized samples across devices and lighting before wider use. A service failure must not create a punch. Use End pilot to return to photo attendance or the existing missed-shift workflow when appropriate. Changing the model or preprocessing version requires fresh enrollment.

## Roster changes

Sync team applies to all eligible current and future assignments of the selected employee. Started sessions, passed deadlines, leave and pending cases stay protected. Transfers to a site-based team without a suitable site require manual selection. Shift Roster deletion archives the template for history. Future assignments convert to ONCALL, subject to the existing schedule approval policy. Resolve pending conflicts before retrying a blocked deletion. Review the approval queue after bulk changes.

For installations without a host cron, the calendar worker can run the 30-day legacy photo policy after 03.00 WIB. First preview the count with the command below. Set HRM_PRUNE_PHOTOS=true in .env and recreate the calendar-scheduler service to opt in. Leave this flag off when using the existing Laravel scheduler on the host.

    sudo docker exec metrotech-hrm-v1 php artisan hrm:prune-attendance-evidence --dry-run
