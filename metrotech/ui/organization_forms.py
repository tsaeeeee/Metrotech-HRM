"""Owner-only, allowlisted organization forms for Horilla models."""
from django import forms
from base.models import Company, Department, JobPosition
from employee.models import EmployeeWorkInformation


def style_form(form):
    for field in form.fields.values():
        if not isinstance(field.widget, forms.CheckboxSelectMultiple):
            field.widget.attrs.setdefault("class", "mt-input")


class CompanyForm(forms.ModelForm):
    class Meta:
        model = Company
        fields = ("company", "address", "country", "state", "city", "zip")
        labels = {"company": "Company Name", "address": "Address", "country": "Country",
                  "state": "Province / State", "city": "City", "zip": "Postal Code"}
        widgets = {"address": forms.Textarea(attrs={"rows": 3})}

    def __init__(self, *args, **kwargs):
        super().__init__(*args, **kwargs)
        style_form(self)

    def clean_company(self):
        name = self.cleaned_data["company"].strip()
        if Company.objects.filter(company__iexact=name).exclude(pk=self.instance.pk).exists():
            raise forms.ValidationError("This company name is already registered.")
        return name


class DepartmentForm(forms.ModelForm):
    class Meta:
        model = Department
        fields = ("department", "company_id")
        labels = {"department": "Department Name", "company_id": "Assigned Companies"}
        widgets = {"company_id": forms.CheckboxSelectMultiple()}

    def __init__(self, *args, **kwargs):
        super().__init__(*args, **kwargs)
        self.fields["company_id"].queryset = Company.objects.order_by("company")
        self.fields["company_id"].required = True
        style_form(self)

    def clean(self):
        values = super().clean()
        name = (values.get("department") or "").strip()
        companies = values.get("company_id")
        if name and companies is not None and Department.objects.entire().filter(
            department__iexact=name, company_id__in=companies
        ).exclude(pk=self.instance.pk).exists():
            self.add_error("department", "This department already exists in a selected company.")
        if self.instance.pk and companies is not None:
            old_ids = set(self.instance.company_id.values_list("pk", flat=True))
            removed_ids = old_ids - {c.pk for c in companies}
            if removed_ids and (
                EmployeeWorkInformation.objects.entire().filter(
                    department_id=self.instance, company_id_id__in=removed_ids
                ).exists()
                or JobPosition.objects.entire().filter(
                    department_id=self.instance, company_id__in=removed_ids
                ).exists()
            ):
                self.add_error(
                    "company_id",
                    "Cannot remove a company while employees or positions use this department.",
                )
        return values


class JobPositionForm(forms.ModelForm):
    class Meta:
        model = JobPosition
        fields = ("job_position", "department_id", "company_id")
        labels = {"job_position": "Job Position Name",
                  "department_id": "Department", "company_id": "Assigned Companies"}
        widgets = {"company_id": forms.CheckboxSelectMultiple()}

    def __init__(self, *args, **kwargs):
        super().__init__(*args, **kwargs)
        self.fields["department_id"].queryset = Department.objects.entire().order_by("department")
        self.fields["company_id"].queryset = Company.objects.order_by("company")
        self.fields["company_id"].required = True
        style_form(self)

    def clean(self):
        values = super().clean()
        title = (values.get("job_position") or "").strip()
        department = values.get("department_id")
        companies = values.get("company_id")
        if department and companies is not None:
            company_ids = [company.pk for company in companies]
            linked = set(department.company_id.filter(
                pk__in=company_ids
            ).values_list("pk", flat=True))
            if linked != set(company_ids):
                self.add_error("company_id", "Selected companies must belong to the department.")
            if title and JobPosition.objects.entire().filter(
                job_position__iexact=title, department_id=department,
                company_id__in=companies
            ).exclude(pk=self.instance.pk).exists():
                self.add_error("job_position", "This position already exists in the selected department and company.")
        if self.instance.pk:
            current_ids = set(self.instance.company_id.values_list("pk", flat=True))
            incoming_ids = {c.pk for c in companies} if companies is not None else set()
            removed_ids = current_ids - incoming_ids
            if removed_ids and EmployeeWorkInformation.objects.entire().filter(
                job_position_id=self.instance, company_id_id__in=removed_ids
            ).exists():
                self.add_error(
                    "company_id",
                    "Cannot remove a company while employees have this position.",
                )
            if department and department.pk != self.instance.department_id_id:
                if EmployeeWorkInformation.objects.entire().filter(
                    job_position_id=self.instance
                ).exists():
                    self.add_error(
                        "department_id",
                        "Cannot move a job position while employees are assigned to it.",
                    )
        return values
