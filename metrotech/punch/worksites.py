"""Owner-only authorized worksite inventory and employee assignment.

Coordinates/radius/company are immutable after creation so historical punch
interpretation cannot be silently changed. Inactive sites cannot accept punches.
"""
from django import forms
from django.contrib.auth.decorators import login_required
from django.core.exceptions import PermissionDenied, ValidationError
from django.db import IntegrityError, transaction
from django.http import Http404, HttpResponseRedirect
from django.shortcuts import render
from django.urls import reverse
from django.views.decorators.cache import never_cache
from django.views.decorators.clickjacking import xframe_options_deny
from django.views.decorators.csrf import csrf_protect
from django.views.decorators.http import require_GET, require_http_methods

from base.models import Company
from employee.models import Employee
from metrotech.punch.models import PunchSession, Worksite


def worksite_admin(user):
    if not (getattr(user, "is_authenticated", False)
            and getattr(user, "is_active", False)):
        return False
    if user.is_superuser:
        return True
    from metrotech.ui.employee_forms import actor_company_id
    return bool(
        actor_company_id(user)
        and user.has_perm("employee.view_employee")
        and user.has_perm("metrotech_punch.view_worksite")
        and user.has_perm("metrotech_punch.add_worksite")
        and user.has_perm("metrotech_punch.change_worksite")
    )


class WorksiteForm(forms.ModelForm):
    assigned_employees = forms.ModelMultipleChoiceField(
        label="Authorized Employees",
        queryset=Employee.objects.none(),
        required=False,
        widget=forms.CheckboxSelectMultiple,
        help_text="Only employees of this site company may be authorized.",
    )

    class Meta:
        model = Worksite
        fields = (
            "name", "company", "latitude", "longitude",
            "radius_m", "is_active", "assigned_employees",
        )
        labels = {
            "name": "Worksite Name", "company": "Company",
            "latitude": "Latitude", "longitude": "Longitude",
            "radius_m": "Allowed Radius (meters)",
            "is_active": "Allow Attendance at This Site",
        }
        widgets = {
            "latitude": forms.NumberInput(attrs={"step": "0.000001"}),
            "longitude": forms.NumberInput(attrs={"step": "0.000001"}),
            "radius_m": forms.NumberInput(attrs={"min": 25, "max": 2000}),
        }

    def __init__(self, *args, actor=None, **kwargs):
        self.actor = actor
        super().__init__(*args, **kwargs)
        if actor is not None and not actor.is_superuser:
            from metrotech.ui.employee_forms import actor_company_id
            allowed_company = actor_company_id(actor)
            self.fields["company"].queryset = Company.objects.filter(pk=allowed_company)
            self.fields["company"].disabled = True
            if not self.instance.pk:
                self.initial["company"] = allowed_company
        else:
            self.fields["company"].queryset = Company.objects.order_by("company")
        # Existing records have immutable boundaries and company.
        if self.instance.pk:
            for field_name in ("company", "latitude", "longitude", "radius_m"):
                self.fields[field_name].disabled = True
        company_pk = None
        if self.is_bound and not self.instance.pk:
            company_pk = self.data.get(self.add_prefix("company"))
        elif self.instance.pk:
            company_pk = self.instance.company_id
        if company_pk:
            self.fields["assigned_employees"].queryset = Employee.objects.entire().filter(
                employee_work_info__company_id_id=company_pk,
                employee_user_id__is_superuser=False,
            ).order_by("employee_first_name", "pk")
        for field in self.fields.values():
            if not isinstance(field.widget, forms.CheckboxSelectMultiple):
                field.widget.attrs.setdefault("class", "mt-input")

    def clean(self):
        data = super().clean()
        company = data.get("company")
        people = data.get("assigned_employees")
        if company and people is not None:
            for person in people:
                work_company = getattr(
                    getattr(person, "employee_work_info", None), "company_id_id", None
                )
                if work_company != company.pk:
                    self.add_error("assigned_employees", "Employees must belong to the selected company.")
                    break
        if self.instance.pk:
            currently_assigned = set(self.instance.assigned_employees.values_list("pk", flat=True))
            future_assigned = {person.pk for person in people} if people is not None else set()
            removed = currently_assigned - future_assigned
            # Prevent a running Clock In from becoming impossible to Clock Out.
            if PunchSession.objects.entire().filter(
                in_worksite=self.instance, clock_out_at__isnull=True
            ).filter(employee_id__in=removed).exists():
                self.add_error("assigned_employees", "Cannot revoke access while this employee has an open session.")
            if not data.get("is_active") and PunchSession.objects.entire().filter(
                in_worksite=self.instance, clock_out_at__isnull=True
            ).exists():
                self.add_error("is_active", "Cannot disable a site with open punch sessions.")
        return data


def response(request, context):
    out = render(request, "metrotech/shell.html", context)
    out["Cache-Control"] = "private, no-store"
    return out


@login_required
@require_GET
@never_cache
@xframe_options_deny
def worksite_index(request):
    if not worksite_admin(request.user):
        raise PermissionDenied
    from metrotech.ui.views import build_shell_context
    ctx = build_shell_context(request, "worksites")
    qs = Worksite.objects.entire().select_related("company").prefetch_related(
        "assigned_employees"
    )
    if not request.user.is_superuser:
        from metrotech.ui.employee_forms import actor_company_id
        qs = qs.filter(company_id=actor_company_id(request.user))
    ctx.update({
        "record_kind": "worksite_index",
        "worksite_rows": qs.order_by("company__company", "name")[:100],
    })
    return response(request, ctx)


@login_required
@require_http_methods(["GET", "POST"])
@csrf_protect
@never_cache
@xframe_options_deny
def worksite_editor(request, site_id=None):
    if not worksite_admin(request.user):
        raise PermissionDenied
    record = Worksite.objects.entire().filter(pk=site_id).first() if site_id is not None else None
    if site_id is not None and record is None:
        raise Http404
    if record is not None and not request.user.is_superuser:
        from metrotech.ui.employee_forms import actor_company_id
        if record.company_id != actor_company_id(request.user):
            raise Http404
    form = WorksiteForm(
        request.POST if request.method == "POST" else None,
        instance=record, actor=request.user,
    )
    if request.method == "POST" and form.is_valid():
        try:
            with transaction.atomic():
                site = form.save(commit=False)
                site.full_clean()
                site.save()
                form.save_m2m()
        except IntegrityError:
            form.add_error(None, "This worksite name already exists within the company.")
        except ValidationError:
            form.add_error(None, "Worksite validation failed. Verify the company and immutable boundaries.")
        else:
            return HttpResponseRedirect(reverse("metrotech-worksites"))

    from metrotech.ui.views import build_shell_context
    ctx = build_shell_context(request, "worksites")
    ctx.update({
        "record_kind": "worksite_form",
        "worksite_form": form,
        "site_record": record,
        "section_title": "Edit Worksite" if record else "Add Worksite",
        "section_description": "Owner-approved sites and employees only.",
    })
    return response(request, ctx)


def employee_worksites(user):
    """Only active, explicitly authorized sites for the signed-in employee."""
    if not getattr(user, "is_active", False):
        return []
    employee = getattr(user, "employee_get", None)
    if employee is None or not employee.is_active:
        return []
    company = getattr(
        getattr(employee, "employee_work_info", None), "company_id_id", None
    )
    if not company:
        return []
    return list(Worksite.objects.entire().filter(
        is_active=True, company_id=company, assigned_employees=employee
    ).order_by("name", "pk")[:40])
