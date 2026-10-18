"""Dedicated synthetic QA login provisioning. NO normal employee activation.

Default command is read-only. Activating/deactivating requires a second CLI
confirmation; activation also requires a real interactive TTY password prompt.
Never pass passwords as process arguments or print them to command logs.
"""
import getpass
import sys

from django.contrib.auth.password_validation import validate_password
from django.core.exceptions import ValidationError
from django.core.management.base import BaseCommand, CommandError
from django.db import transaction

from employee.models import Employee
from metrotech.punch.models import PunchSession, Worksite


def is_synthetic_qa_identity(employee, user):
    """Fail closed: only deliberately synthetic accounts can be touched."""
    badge = getattr(employee, "badge_id", "") or ""
    email = (getattr(employee, "email", "") or "").lower()
    username = (getattr(user, "username", "") or "").lower()
    user_email = (getattr(user, "email", "") or "").lower()
    return bool(
        badge.startswith("QA-")
        and email.endswith("@example.invalid")
        and username == email and user_email == email
        and not getattr(user, "is_superuser", False)
        and not getattr(user, "is_staff", False)
        and getattr(user, "employee_get_id", None) in (None, employee.pk)
    )


def qa_readiness(employee, user, *, site_count=0, group_count=0, permission_count=0):
    """Pure, fail-closed checks; all arguments are pre-resolved by the command."""
    problems = []
    if not is_synthetic_qa_identity(employee, user):
        problems.append("Identity must be QA-* with an @example.invalid email and no privileged role.")
    if not getattr(employee, "is_active", False):
        problems.append("Employee profile is inactive.")
    if getattr(employee, "employee_user_id_id", None) != getattr(user, "pk", None):
        problems.append("User must be linked to this employee.")
    if group_count or permission_count:
        problems.append("QA user must not have any groups or direct permissions.")
    try:
        work = employee.employee_work_info
        company = work.company_id
        shift = work.shift_id
    except (AttributeError, TypeError):
        company = shift = None
    if not company or not shift:
        problems.append("Assign a company and work shift first.")
    if site_count < 1:
        problems.append("Assign at least one enabled worksite to this employee.")
    return problems


class Command(BaseCommand):
    help = "Inspect or explicitly provision a synthetic QA-* @example.invalid login."

    def add_arguments(self, parser):
        parser.add_argument("--employee-id", type=int, required=True)
        choice = parser.add_mutually_exclusive_group()
        choice.add_argument("--activate", action="store_true")
        choice.add_argument("--deactivate", action="store_true")
        parser.add_argument("--confirm-synthetic-qa", action="store_true")

    def handle(self, *args, **options):
        pk = options["employee_id"]
        if pk < 1:
            raise CommandError("A valid employee ID is required.")
        activating = bool(options["activate"])
        deactivating = bool(options["deactivate"])
        mutating = activating or deactivating
        if mutating and not options["confirm_synthetic_qa"]:
            raise CommandError("Mutating actions require --confirm-synthetic-qa.")

        employee = Employee.objects.entire().select_related(
            "employee_user_id", "employee_work_info__company_id",
            "employee_work_info__shift_id",
        ).filter(pk=pk).first()
        if employee is None or employee.employee_user_id is None:
            raise CommandError("Employee/account not found.")
        user = employee.employee_user_id
        if not is_synthetic_qa_identity(employee, user):
            raise CommandError(
                "Refusing: only QA-* / @example.invalid / nonprivileged employee accounts are supported."
            )

        work = employee.employee_work_info
        sites = 0
        shift_ok = False
        if work.company_id_id:
            sites = Worksite.objects.entire().filter(
                is_active=True,
                company_id=work.company_id_id,
                assigned_employees=employee,
            ).count()
        if work.shift_id_id and work.company_id_id:
            shift_ok = work.shift_id.company_id.filter(pk=work.company_id_id).exists()
        problems = qa_readiness(
            employee, user, site_count=sites,
            group_count=user.groups.count(),
            permission_count=user.user_permissions.count(),
        )
        if not shift_ok:
            problems.append("The shift must be assigned to the employee's company.")

        self.stdout.write(f"QA employee ID: {employee.pk}")
        self.stdout.write(f"Badge: {employee.badge_id}")
        self.stdout.write(f"Linked account active: {user.is_active}")
        self.stdout.write(f"Usable password: {user.has_usable_password()}")
        self.stdout.write(f"Authorized active worksites: {sites}")
        if problems:
            for problem in problems:
                self.stdout.write("NOT READY: " + problem)
        else:
            self.stdout.write("QA identity and worksite readiness: READY")

        if not mutating:
            self.stdout.write("READ ONLY — no account or punch data changed.")
            return

        if activating and problems:
            raise CommandError("QA account is not ready. No changes made.")
        # Deactivation must remain possible even if the employee lost a
        # worksite/shift after initial provisioning, provided the identity
        # remains strictly synthetic and no open staged punch exists.
        if deactivating and PunchSession.objects.entire().filter(
            employee=employee, clock_out_at__isnull=True
        ).exists():
            raise CommandError("Close the open staged punch before disabling this QA login.")

        if activating:
            if user.is_active:
                raise CommandError("QA account is already active; no changes made.")
            if not sys.stdin.isatty():
                raise CommandError("An interactive terminal is required to set the QA password.")
            password = getpass.getpass("New synthetic QA login password: ")
            confirmation = getpass.getpass("Confirm synthetic QA password: ")
            if not password or password != confirmation:
                raise CommandError("Password missing or confirmation mismatch.")
            try:
                validate_password(password, user=user)
            except ValidationError as exc:
                raise CommandError("Password rejected by Django's password policy.") from exc
            with transaction.atomic():
                updated = type(user).objects.select_for_update().get(pk=user.pk)
                if updated.is_active or updated.is_superuser or updated.is_staff:
                    raise CommandError("QA user eligibility changed; refusing activation.")
                updated.set_password(password)
                updated.is_active = True
                # Skip Horilla legacy first-login onboarding for synthetic QA only;
                # legacy routes remain blocked by Metrotech lockdown middleware.
                updated.is_new_employee = False
                updated.save(update_fields=["password", "is_active", "is_new_employee"])
            self.stdout.write(self.style.SUCCESS("Synthetic QA login activated. Password was not displayed."))
        elif deactivating:
            with transaction.atomic():
                updated = type(user).objects.select_for_update().get(pk=user.pk)
                updated.set_unusable_password()
                updated.is_active = False
                updated.save(update_fields=["password", "is_active"])
            self.stdout.write(self.style.SUCCESS("Synthetic QA login disabled; password is unusable."))
