"""Safe provisioning of a single synthetic HR/Admin tester, never real HR.

Owner creates the QA-HR-* @example.invalid employee in UI after Organization,
then this command can check readiness and (explicitly) activate with a TTY.
Permissions are finite, tenant scoping remains enforced in views/backend.
"""
import getpass
import sys

from django.contrib.auth.models import Permission
from django.contrib.auth.password_validation import validate_password
from django.core.exceptions import ValidationError
from django.core.management.base import BaseCommand, CommandError
from django.db import transaction

from employee.models import Employee

HR_PERMISSIONS = (
    "employee.view_employee",
    "employee.add_employee",
    "employee.change_employee",
    "employee.view_employeeworkinformation",
    "employee.add_employeeworkinformation",
    "employee.change_employeeworkinformation",
    "base.view_employeeshift",
    "base.add_employeeshift",
    "base.change_employeeshift",
    "metrotech_punch.view_worksite",
    "metrotech_punch.add_worksite",
    "metrotech_punch.change_worksite",
    "attendance.view_attendanceactivity",
)


def is_qa_hr(employee, user):
    badge = (getattr(employee, "badge_id", "") or "").upper()
    email = (getattr(employee, "email", "") or "").lower()
    return bool(
        badge.startswith("QA-HR-")
        and email.endswith("@example.invalid")
        and (getattr(user, "email", "") or "").lower() == email
        and (getattr(user, "username", "") or "").lower() == email
        and getattr(employee, "employee_user_id_id", None) == getattr(user, "pk", None)
        and not getattr(user, "is_superuser", False)
        and not getattr(user, "is_staff", False)
    )


class Command(BaseCommand):
    help = "Inspect/activate/deactivate a synthetic QA-HR-* HR/Admin account."

    def add_arguments(self, parser):
        parser.add_argument("--employee-id", required=True, type=int)
        action = parser.add_mutually_exclusive_group()
        action.add_argument("--activate", action="store_true")
        action.add_argument("--deactivate", action="store_true")
        parser.add_argument("--confirm-synthetic-hr", action="store_true")

    def handle(self, *args, **opts):
        pk = opts["employee_id"]
        if pk <= 0:
            raise CommandError("Positive employee ID required.")
        employee = Employee.objects.entire().select_related(
            "employee_user_id", "employee_work_info__company_id"
        ).filter(pk=pk).first()
        if employee is None or employee.employee_user_id is None:
            raise CommandError("QA HR employee/account not found.")
        user = employee.employee_user_id
        if not is_qa_hr(employee, user):
            raise CommandError("Refused: only nonprivileged QA-HR-* @example.invalid accounts.")
        company_id = employee.employee_work_info.company_id_id
        if not company_id:
            raise CommandError("QA HR must be assigned to a real test company first.")
        if not employee.is_active:
            raise CommandError("QA HR employee profile is inactive.")
        self.stdout.write(f"QA HR employee ID: {employee.pk}")
        self.stdout.write(f"Company ID: {company_id}")
        self.stdout.write(f"Account active: {user.is_active}")
        self.stdout.write(f"User permissions: {user.user_permissions.count()}")
        if not (opts["activate"] or opts["deactivate"]):
            self.stdout.write("READ ONLY — no credentials or permissions changed.")
            return

        if not opts["confirm_synthetic_hr"]:
            raise CommandError("--confirm-synthetic-hr is required for changes.")
        if opts["deactivate"]:
            with transaction.atomic():
                user = type(user).objects.select_for_update().get(pk=user.pk)
                user.is_active = False
                user.set_unusable_password()
                user.user_permissions.clear()
                user.groups.clear()
                user.save(update_fields=["is_active", "password"])
            self.stdout.write(self.style.SUCCESS("QA HR login disabled and privileges cleared."))
            return

        if user.is_active or user.groups.exists() or user.user_permissions.exists():
            raise CommandError("Activation requires an inactive QA HR user with no prior grants.")
        if not sys.stdin.isatty():
            raise CommandError("Interactive TTY is required for safe password input.")
        passwords = (
            getpass.getpass("New QA HR password: "),
            getpass.getpass("Confirm QA HR password: "),
        )
        if not passwords[0] or passwords[0] != passwords[1]:
            raise CommandError("Password missing or mismatch.")
        try:
            validate_password(passwords[0], user=user)
        except ValidationError as exc:
            raise CommandError("Django rejected the password.") from exc

        codes = []
        for item in HR_PERMISSIONS:
            app_label, codename = item.split(".", 1)
            codes.append((app_label, codename))
        from django.db.models import Q
        conditions = Q(pk__in=[])
        for app_label, codename in codes:
            conditions |= Q(content_type__app_label=app_label, codename=codename)
        permissions = list(Permission.objects.filter(conditions).distinct())
        found = {(p.content_type.app_label, p.codename) for p in permissions}
        if set(codes) != found:
            raise CommandError("Required HR permission rows are missing; run migrations first.")

        with transaction.atomic():
            user = type(user).objects.select_for_update().get(pk=user.pk)
            if user.is_active or user.is_staff or user.is_superuser:
                raise CommandError("QA HR account changed since readiness check.")
            user.set_password(passwords[0])
            user.is_active = True
            user.is_new_employee = False
            user.user_permissions.set(permissions)
            user.save(update_fields=["password", "is_active", "is_new_employee"])
        self.stdout.write(self.style.SUCCESS("QA HR activated. No superuser/staff privileges."))
