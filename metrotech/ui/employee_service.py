"""Transactional employee provisioning with disabled accounts by default."""
from django.db import transaction

from horilla_auth.models import HorillaUser


WORK_ASSIGNMENT_FIELDS = (
    "company_id",
    "department_id",
    "job_position_id",
    "shift_id",
    "location",
    "date_joining",
)


def apply_employee_work_fields(work_info, cleaned_data):
    """Copy only user-editable fields, preserving saved instance state."""
    for field in WORK_ASSIGNMENT_FIELDS:
        if field in cleaned_data:
            setattr(work_info, field, cleaned_data[field])


@transaction.atomic
def create_employee(identity_form, assignment_form):
    """Create a disabled Horilla login and related Employee+WorkInformation.

    No credentials are emailed or printed. Account activation is a separate
    future, audited workflow with strong authentication and onboarding.
    """
    data = identity_form.cleaned_data
    user = HorillaUser.objects.create_user(
        username=data["email"],
        email=data["email"],
        first_name=data["employee_first_name"],
        last_name=data.get("employee_last_name") or "",
        password=None,
        is_active=False,
        is_staff=False,
        is_superuser=False,
        is_new_employee=True,
    )
    employee = identity_form.save(commit=False)
    employee.employee_user_id = user
    employee.save()  # Horilla creates EmployeeWorkInformation if missing.
    # Employee.save() auto-creates a WorkInformation record. Updating it by
    # copying its primary key onto a *new* unsaved assignment_form instance is
    # unsafe: Django still sees _state.adding=True, so full_clean() can reject
    # its OneToOne employee_id as a duplicate of the auto-created record.
    from employee.models import EmployeeWorkInformation

    try:
        existing = employee.employee_work_info
    except EmployeeWorkInformation.DoesNotExist:
        existing = None

    if existing is not None:
        apply_employee_work_fields(existing, assignment_form.cleaned_data)
        existing.save()
    else:
        # Compatible fallback if Horilla ever stops auto-creating work info.
        info = assignment_form.save(commit=False)
        info.employee_id = employee
        info.save()
    return employee


@transaction.atomic
def update_employee(identity_form, assignment_form):
    """Keep immutable login email and credential/role state unchanged."""
    employee = identity_form.save()
    info = assignment_form.save(commit=False)
    info.employee_id = employee
    info.save()

    user = employee.employee_user_id
    if user:
        user.first_name = employee.employee_first_name
        user.last_name = employee.employee_last_name or ""
        user.save(update_fields=["first_name", "last_name"])
    return employee
