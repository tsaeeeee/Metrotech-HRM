"""Minimal, company-scoped Horilla employee forms for Metrotech.

Do not reuse the permissive upstream EmployeeForm (fields=__all__).
Only expose whitelisted identity and work-assignment fields.
"""
from django import forms
from django.core.exceptions import ValidationError
from django.db.models import Q

from base.models import Company, Department, JobPosition, EmployeeShift
from employee.models import Employee, EmployeeWorkInformation
from horilla_auth.models import HorillaUser


def can_manage_employee(user, action):
    """Mutations require both Employee and WorkInformation model permissions."""
    if not getattr(user, "is_authenticated", False) or not getattr(user, "is_active", False):
        return False
    if action not in ("add", "change"):
        return False
    if user.is_superuser:
        return True
    # Without view permission a successful write would redirect into a 403,
    # while inviting blind writes with no directory visibility.
    return (user.has_perm("employee.view_employee")
            and user.has_perm(f"employee.{action}_employee")
            and user.has_perm(f"employee.{action}_employeeworkinformation"))


def actor_company_id(actor):
    """Missing HR company always fails closed."""
    try:
        return actor.employee_get.employee_work_info.company_id_id
    except (AttributeError, TypeError):
        return None


class EmployeeIdentityForm(forms.ModelForm):
    """No salary, address, bank, password, superuser or active status inputs."""

    class Meta:
        model = Employee
        fields = ("employee_first_name", "employee_last_name", "email", "phone", "badge_id")
        labels = {
            "employee_first_name": "First Name",
            "employee_last_name": "Last Name",
            "email": "Login Email",
            "phone": "Phone Number",
            "badge_id": "Badge ID",
        }
        widgets = {
            "employee_first_name": forms.TextInput(attrs={"autocomplete": "given-name"}),
            "employee_last_name": forms.TextInput(attrs={"autocomplete": "family-name"}),
            "email": forms.EmailInput(attrs={"autocomplete": "off"}),
            "phone": forms.TextInput(attrs={"autocomplete": "tel"}),
        }

    def __init__(self, *args, **kwargs):
        super().__init__(*args, **kwargs)
        # Email is the immutable account identity in this first release. A
        # separate audited change-email workflow is needed before allowing it.
        if self.instance.pk:
            self.fields["email"].disabled = True
        self.fields["badge_id"].required = True
        for field in self.fields.values():
            field.widget.attrs.setdefault("class", "mt-input")

    def clean_email(self):
        # Existing email is an immutable account identifier, even when the
        # original DB value uses uppercase spelling.
        if self.instance.pk:
            return self.instance.email
        email = (self.cleaned_data["email"] or "").strip().lower()
        if HorillaUser.objects.filter(
            Q(username__iexact=email) | Q(email__iexact=email)
        ).exists():
            raise ValidationError("This email address is already associated with a Horilla account.")
        return email

    def clean_badge_id(self):
        badge = (self.cleaned_data["badge_id"] or "").strip()
        if not badge:
            raise ValidationError("Badge ID is required.")
        qs = Employee.objects.entire().filter(badge_id__iexact=badge)
        if self.instance.pk:
            qs = qs.exclude(pk=self.instance.pk)
        if qs.exists():
            raise ValidationError("This Badge ID is already in use.")
        return badge


class EmployeeAssignmentForm(forms.ModelForm):
    class Meta:
        model = EmployeeWorkInformation
        fields = ("company_id", "department_id", "job_position_id", "shift_id", "location", "date_joining")
        labels = {
            "company_id": "Company",
            "department_id": "Department",
            "job_position_id": "Job position",
            "shift_id": "Assigned Shift",
            "location": "Work location",
            "date_joining": "Joining Date",
        }
        widgets = {
            "location": forms.TextInput(),
            "date_joining": forms.DateInput(attrs={"type": "date"}),
        }

    def __init__(self, *args, actor, **kwargs):
        super().__init__(*args, **kwargs)
        if actor.is_superuser:
            companies = Company.objects.all()
        else:
            company_id = actor_company_id(actor)
            companies = Company.objects.filter(pk=company_id) if company_id else Company.objects.none()
            # Disabled ModelChoiceField reads initial/instance, not POST:
            # no tampering can move an HR-managed employee to another company.
            self.fields["company_id"].disabled = True
            if not self.instance.pk:
                self.fields["company_id"].initial = company_id

        self.fields["company_id"].queryset = companies.order_by("company")
        departments = Department.objects.filter(company_id__in=companies).distinct()
        self.fields["department_id"].queryset = departments.order_by("department")
        self.fields["job_position_id"].queryset = (
            JobPosition.objects.filter(department_id__in=departments, company_id__in=companies)
            .distinct().order_by("job_position")
        )
        self.fields["shift_id"].queryset = EmployeeShift.objects.entire().filter(company_id__in=companies).distinct().order_by("employee_shift")
        self.fields["shift_id"].required = False
        for name in ("company_id", "department_id", "job_position_id"):
            self.fields[name].required = True
        for field in self.fields.values():
            field.widget.attrs.setdefault("class", "mt-input")

    def clean(self):
        cleaned = super().clean()
        company = cleaned.get("company_id")
        department = cleaned.get("department_id")
        position = cleaned.get("job_position_id")
        shift = cleaned.get("shift_id")
        if company and department and not department.company_id.filter(pk=company.pk).exists():
            self.add_error("department_id", "This department is not assigned to the selected company.")
        if company and position and not position.company_id.filter(pk=company.pk).exists():
            self.add_error("job_position_id", "This job position is not assigned to the selected company.")
        if company and shift and not shift.company_id.filter(pk=company.pk).exists():
            self.add_error("shift_id", "This shift is not assigned to the selected company.")
        if position and department and position.department_id_id != department.pk:
            self.add_error("job_position_id", "The job position must belong to the selected department.")
        return cleaned
