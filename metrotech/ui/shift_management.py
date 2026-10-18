"""Owner-only Horilla shift management, no payroll or attendance mutations."""
from datetime import datetime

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
from django.views.decorators.http import require_http_methods

from base.models import (
    Company, EmployeeShift, EmployeeShiftDay, EmployeeShiftSchedule,
)
from employee.models import EmployeeWorkInformation
from attendance.models import Attendance

DAYS = ("monday", "tuesday", "wednesday", "thursday", "friday", "saturday", "sunday")
DAY_CHOICES = [(day, day.capitalize()) for day in DAYS]


def can_manage_shifts(user):
    if not (getattr(user, "is_authenticated", False)
            and getattr(user, "is_active", False)):
        return False
    if user.is_superuser:
        return True
    from metrotech.ui.employee_forms import actor_company_id
    return bool(
        user.has_perm("employee.view_employee")
        and user.has_perm("base.add_employeeshift")
        and user.has_perm("base.change_employeeshift")
        and actor_company_id(user)
    )


def shift_weekdays(shift):
    return {
        row.day.day: row for row in
        EmployeeShiftSchedule.objects.entire().select_related("day")
        .filter(shift_id=shift)
    }


class ShiftForm(forms.Form):
    name = forms.CharField(label="Shift Name", max_length=50)
    companies = forms.ModelMultipleChoiceField(
        label="Assigned Companies",
        queryset=Company.objects.none(),
        widget=forms.CheckboxSelectMultiple,
        required=True,
    )
    days = forms.MultipleChoiceField(
        label="Scheduled Days", choices=DAY_CHOICES,
        widget=forms.CheckboxSelectMultiple, required=True,
    )
    start_time = forms.TimeField(
        label="Start Time", input_formats=["%H:%M"],
        widget=forms.TimeInput(format="%H:%M", attrs={"type": "time"}),
    )
    end_time = forms.TimeField(
        label="End Time", input_formats=["%H:%M"],
        widget=forms.TimeInput(format="%H:%M", attrs={"type": "time"}),
    )
    minimum_working_hour = forms.RegexField(
        label="Minimum Working Hours", regex=r"^([01][0-9]|2[0-3]):[0-5][0-9]$",
        max_length=5, initial="08:00",
        help_text="HH:MM, such as 08:00.",
    )

    def __init__(self, *args, instance=None, actor=None, **kwargs):
        self.instance = instance
        self.actor = actor
        if instance is not None and (not args or args[0] is None) and "initial" not in kwargs:
            schedules = shift_weekdays(instance)
            companies = list(instance.company_id.values_list("pk", flat=True))
            first = next(iter(schedules.values()), None)
            kwargs["initial"] = {
                "name": instance.employee_shift,
                "companies": companies,
                "days": list(schedules),
                "start_time": first.start_time if first else "09:00",
                "end_time": first.end_time if first else "17:00",
                "minimum_working_hour": first.minimum_working_hour if first else "08:00",
            }
        elif instance is None and (not args or args[0] is None) and "initial" not in kwargs:
            kwargs["initial"] = {
                "days": list(DAYS[:5]), "start_time": "09:00",
                "end_time": "17:00", "minimum_working_hour": "08:00",
            }
        super().__init__(*args, **kwargs)
        if actor is not None and not actor.is_superuser:
            from metrotech.ui.employee_forms import actor_company_id
            company = actor_company_id(actor)
            self.fields["companies"].queryset = Company.objects.filter(pk=company)
            self.fields["companies"].disabled = True
            if instance is None:
                self.initial["companies"] = [company] if company else []
        else:
            self.fields["companies"].queryset = Company.objects.order_by("company")
        for field in self.fields.values():
            if not isinstance(field.widget, forms.CheckboxSelectMultiple):
                field.widget.attrs.setdefault("class", "mt-input")

    def clean_name(self):
        return self.cleaned_data["name"].strip()

    def clean(self):
        data = super().clean()
        companies = data.get("companies")
        name = data.get("name")
        start = data.get("start_time")
        end = data.get("end_time")
        minimum = data.get("minimum_working_hour")
        chosen_days = set(data.get("days") or [])
        if start and end:
            if start == end:
                self.add_error("end_time", "Start and end times must differ.")
            if minimum:
                min_minutes = int(minimum[:2]) * 60 + int(minimum[3:])
                span = (
                    datetime.combine(datetime.min.date(), end)
                    - datetime.combine(datetime.min.date(), start)
                ).total_seconds() / 60
                if span <= 0:
                    span += 24 * 60
                if min_minutes > span:
                    self.add_error("minimum_working_hour", "Minimum hours cannot exceed shift duration.")
        if companies is not None and name:
            qs = EmployeeShift.objects.entire().filter(
                employee_shift__iexact=name, company_id__in=companies
            )
            if self.instance:
                qs = qs.exclude(pk=self.instance.pk)
            if qs.exists():
                self.add_error("name", "A shift with this name already exists in a selected company.")
        if self.instance is not None:
            previous = shift_weekdays(self.instance)
            distinct_hours = {
                (item.start_time, item.end_time, item.minimum_working_hour)
                for item in previous.values()
            }
            if len(distinct_hours) > 1:
                self.add_error(
                    None, "This shift uses different hours per weekday. "
                    "This simple editor cannot safely overwrite it. Create a new shift.",
                )
            old_companies = set(self.instance.company_id.values_list("pk", flat=True))
            new_companies = {company.pk for company in companies} if companies is not None else set()
            if old_companies - new_companies:
                if EmployeeWorkInformation.objects.entire().filter(
                    shift_id=self.instance, company_id_id__in=(old_companies - new_companies)
                ).exists():
                    self.add_error("companies", "Cannot unassign a company while its employees use this shift.")
            # Existing Horilla Attendance.save() recomputes overtime from
            # shift rules. Require a new shift for changed historical rules.
            if Attendance.objects.entire().filter(shift_id=self.instance).exists():
                prior = next(iter(previous.values()), None)
                if (
                    name != self.instance.employee_shift
                    or old_companies != new_companies
                    or set(previous) != chosen_days
                    or (prior is not None and (
                        prior.start_time != start or prior.end_time != end
                        or prior.minimum_working_hour != minimum
                    ))
                ):
                    self.add_error(
                        None, "This shift has attendance history. Create a new shift instead of changing its policy.",
                    )
            old_days = set(shift_weekdays(self.instance))
            if old_days - chosen_days:
                self.add_error(
                    "days", "Existing scheduled days cannot be removed. Change hours or add new days instead.",
                )
        return data


@transaction.atomic
def save_shift(form):
    """Create/edit shift and weekday schedule atomically, retaining history."""
    fields = form.cleaned_data
    instance = form.instance or EmployeeShift()
    instance.employee_shift = fields["name"]
    instance.save()
    instance.company_id.set(fields["companies"])
    for day in fields["days"]:
        day_record = EmployeeShiftDay.objects.entire().filter(day=day).first()
        if day_record is None:
            day_record = EmployeeShiftDay.objects.create(day=day)
        day_record.company_id.add(*fields["companies"])
        row = EmployeeShiftSchedule.objects.entire().filter(
            shift_id=instance, day=day_record
        ).first()
        if row is None:
            row = EmployeeShiftSchedule(shift_id=instance, day=day_record)
        row.start_time = fields["start_time"]
        row.end_time = fields["end_time"]
        row.minimum_working_hour = fields["minimum_working_hour"]
        row.is_night_shift = fields["end_time"] < fields["start_time"]
        row.save()
        row.company_id.set(fields["companies"])
    return instance


@login_required
@require_http_methods(["GET", "POST"])
@csrf_protect
@never_cache
@xframe_options_deny
def shift_editor(request, shift_id=None):
    if not can_manage_shifts(request.user):
        raise PermissionDenied
    shift = None
    if shift_id is not None:
        shift = EmployeeShift.objects.entire().filter(pk=shift_id).first()
        if shift is None:
            raise Http404
        if not request.user.is_superuser:
            from metrotech.ui.employee_forms import actor_company_id
            own_company = actor_company_id(request.user)
            assigned = set(shift.company_id.values_list("pk", flat=True))
            if assigned != {own_company}:
                raise PermissionDenied
    form = ShiftForm(
        request.POST if request.method == "POST" else None,
        instance=shift, actor=request.user,
    )
    if request.method == "POST" and form.is_valid():
        try:
            save_shift(form)
        except (IntegrityError, ValidationError):
            form.add_error(None, "Unable to save shift. Check conflicting schedules or company membership.")
        else:
            return HttpResponseRedirect(reverse("metrotech-schedules"))
    from metrotech.ui.views import build_shell_context
    context = build_shell_context(request, "schedules")
    title = "Edit Shift" if shift else "Add Shift"
    context.update({
        "record_kind": "shift_form", "shift_form": form,
        "section_title": title, "shift_title": title, "shift_record": shift,
        "section_description": "Configure recurring work schedules in Horilla.",
    })
    response = render(request, "metrotech/shell.html", context)
    response["Cache-Control"] = "private, no-store"
    return response


def schedule_page_context(user, employee):
    """Only own shift for employees; owner gets shift directory, no payroll."""
    context = {"can_manage_shifts": can_manage_shifts(user),
               "my_shift": None, "my_shift_days": [], "shift_list": []}
    try:
        work = employee.employee_work_info
        shift = work.shift_id
    except (AttributeError, EmployeeWorkInformation.DoesNotExist):
        shift = None
    if shift:
        context["my_shift"] = shift
        context["my_shift_days"] = [
            {"day": day.capitalize(), "record": shift_weekdays(shift).get(day)}
            for day in DAYS
        ]
    if can_manage_shifts(user):
        shifts = EmployeeShift.objects.entire().prefetch_related(
            "company_id", "employeeshiftschedule_set__day"
        ).order_by("employee_shift", "pk")
        if not user.is_superuser:
            from metrotech.ui.employee_forms import actor_company_id
            shifts = shifts.filter(company_id=actor_company_id(user)).distinct()
        shifts = shifts[:100]
        context["shift_list"] = [{
            "shift": item,
            "days": ", ".join(
                day[:3].capitalize() for day in DAYS
                if day in {schedule.day.day for schedule in item.employeeshiftschedule_set.all()}
            ),
            "companies": ", ".join(c.company for c in item.company_id.all()),
        } for item in shifts]
    return context
