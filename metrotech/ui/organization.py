"""Owner-only organization admin built on existing Horilla models."""
from django.contrib.auth.decorators import login_required
from django.core.exceptions import PermissionDenied, ValidationError
from django.db import transaction, IntegrityError
from django.http import Http404, HttpResponseRedirect
from django.shortcuts import render
from django.urls import reverse
from django.views.decorators.cache import never_cache
from django.views.decorators.clickjacking import xframe_options_deny
from django.views.decorators.csrf import csrf_protect
from django.views.decorators.http import require_GET, require_http_methods

from base.models import Company, Department, JobPosition
from metrotech.ui.organization_forms import CompanyForm, DepartmentForm, JobPositionForm

ORGANIZATION_TYPES = {
    "companies": (Company, CompanyForm, "Company"),
    "departments": (Department, DepartmentForm, "Department"),
    "positions": (JobPosition, JobPositionForm, "Job Position"),
}


def ensure_organization_admin(user):
    if (not getattr(user, "is_authenticated", False)
            or not getattr(user, "is_active", False)
            or not getattr(user, "is_superuser", False)):
        raise PermissionDenied


def organization_context(request):
    from metrotech.ui.views import build_shell_context
    return build_shell_context(request, "organization")


def respond(request, context):
    response = render(request, "metrotech/shell.html", context)
    response["Cache-Control"] = "private, no-store"
    return response


@login_required
@require_GET
@never_cache
@xframe_options_deny
def organization_index(request):
    ensure_organization_admin(request.user)
    context = organization_context(request)
    context.update({
        "record_kind": "organization_index",
        "org_companies": Company.objects.order_by("company")[:100],
        "org_departments": Department.objects.entire()
            .prefetch_related("company_id").order_by("department", "pk")[:100],
        "org_positions": JobPosition.objects.entire()
            .select_related("department_id").prefetch_related("company_id")
            .order_by("job_position", "pk")[:100],
    })
    return respond(request, context)


def organization_editor(request, kind, object_id=None):
    ensure_organization_admin(request.user)
    try:
        model, form_class, label = ORGANIZATION_TYPES[kind]
    except KeyError:
        raise Http404

    instance = None
    if object_id is not None:
        manager = model.objects if model is Company else model.objects.entire()
        instance = manager.filter(pk=object_id).first()
        if instance is None:
            raise Http404
    form = form_class(request.POST if request.method == "POST" else None, instance=instance)
    if request.method == "POST" and form.is_valid():
        try:
            with transaction.atomic():
                form.save()
        except (IntegrityError, ValidationError):
            form.add_error(None, "Horilla could not save this record. Check for conflicting assignments.")
        else:
            return HttpResponseRedirect(reverse("metrotech-organization"))

    mode = "edit" if object_id is not None else "create"
    context = organization_context(request)
    title = ("Edit " if mode == "edit" else "Add ") + label
    context.update({
        "record_kind": "organization_form",
        "org_form": form,
        "org_kind": kind,
        "org_mode": mode,
        "org_title": title,
        "section_title": title,
        "section_description": "Manage organization structure with validated Horilla records.",
    })
    return respond(request, context)


@login_required
@require_http_methods(["GET", "POST"])
@csrf_protect
@never_cache
@xframe_options_deny
def organization_create(request, kind):
    return organization_editor(request, kind)


@login_required
@require_http_methods(["GET", "POST"])
@csrf_protect
@never_cache
@xframe_options_deny
def organization_edit(request, kind, object_id):
    return organization_editor(request, kind, object_id=object_id)
