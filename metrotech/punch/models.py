"""Private staged punch evidence and company-scoped authorized worksites.

Ciphertext is kept outside /media/. Retention must account for DB WAL/backups.
"""
from django.conf import settings
from django.core.exceptions import ValidationError
from django.db import models
from django.db.models import Q

from base.horilla_company_manager import HorillaCompanyManager


class Worksite(models.Model):
    company = models.ForeignKey("base.Company", on_delete=models.PROTECT, related_name="metrotech_worksites")
    name = models.CharField(max_length=90)
    latitude = models.DecimalField(max_digits=9, decimal_places=6)
    longitude = models.DecimalField(max_digits=9, decimal_places=6)
    radius_m = models.PositiveSmallIntegerField(default=250)
    is_active = models.BooleanField(default=False)
    assigned_employees = models.ManyToManyField(
        "employee.Employee", blank=True, related_name="metrotech_authorized_worksites"
    )
    created_at = models.DateTimeField(auto_now_add=True)

    # Tenant boundary for ambient Horilla queries. Owner/admin reads must use
    # .entire() and enforce authorization explicitly in the view.
    objects = HorillaCompanyManager(related_company_field="company")

    class Meta:
        ordering = ["company_id", "name", "pk"]
        constraints = [
            models.UniqueConstraint(fields=["company", "name"], name="mtp_site_name_company_unique"),
        ]

    def clean(self):
        super().clean()
        try:
            lat, lon, radius = float(self.latitude), float(self.longitude), int(self.radius_m)
        except (TypeError, ValueError, OverflowError):
            raise ValidationError("A valid latitude, longitude, and radius are required.")
        if not (-90 <= lat <= 90 and -180 <= lon <= 180 and 25 <= radius <= 2000):
            raise ValidationError("Worksite coordinates or radius are out of range.")
        if self.pk:
            original = type(self).objects.entire().filter(pk=self.pk).values(
                "company_id", "latitude", "longitude", "radius_m"
            ).first()
            if original and any((
                original["company_id"] != self.company_id,
                original["latitude"] != self.latitude,
                original["longitude"] != self.longitude,
                original["radius_m"] != self.radius_m,
            )):
                raise ValidationError(
                    "Company, coordinates, and radius are immutable. Create a new site for changed boundaries."
                )

    def __str__(self):
        return f"{self.name} ({self.company})"


class PunchSession(models.Model):
    STATUS_OPEN = "open"
    STATUS_PENDING = "pending"
    STATUS_APPROVED = "approved"
    STATUS_REJECTED = "rejected"
    STATUS_CHOICES = [
        (STATUS_OPEN, "Open"),
        (STATUS_PENDING, "Pending Review"),
        (STATUS_APPROVED, "Reviewed / Accepted"),
        (STATUS_REJECTED, "Reviewed / Rejected"),
    ]
    employee = models.ForeignKey(
        "employee.Employee", on_delete=models.PROTECT, related_name="metrotech_punch_sessions"
    )
    company = models.ForeignKey("base.Company", on_delete=models.PROTECT)
    shift = models.ForeignKey(
        "base.EmployeeShift", on_delete=models.SET_NULL, null=True, blank=True
    )
    in_worksite = models.ForeignKey(
        Worksite, null=True, blank=True, on_delete=models.PROTECT, related_name="clock_ins"
    )
    out_worksite = models.ForeignKey(
        Worksite, null=True, blank=True, on_delete=models.PROTECT, related_name="clock_outs"
    )
    clock_in_at = models.DateTimeField()
    clock_out_at = models.DateTimeField(null=True, blank=True)
    in_photo_ciphertext = models.BinaryField()
    out_photo_ciphertext = models.BinaryField(null=True, blank=True)
    in_latitude = models.DecimalField(max_digits=9, decimal_places=6)
    in_longitude = models.DecimalField(max_digits=9, decimal_places=6)
    in_accuracy_m = models.FloatField()
    out_latitude = models.DecimalField(max_digits=9, decimal_places=6, null=True)
    out_longitude = models.DecimalField(max_digits=9, decimal_places=6, null=True)
    out_accuracy_m = models.FloatField(null=True)
    review_status = models.CharField(max_length=12, choices=STATUS_CHOICES, default=STATUS_OPEN)
    reviewed_by = models.ForeignKey(
        settings.AUTH_USER_MODEL, on_delete=models.SET_NULL,
        null=True, blank=True, related_name="metrotech_punch_reviews",
    )
    reviewed_at = models.DateTimeField(null=True, blank=True)
    review_note = models.CharField(max_length=200, blank=True, default="")
    created_at = models.DateTimeField(auto_now_add=True)

    # Scope by the explicit company FK (not the current employee's company).
    # Owner review and evidence management use .entire() after access checks.
    objects = HorillaCompanyManager(related_company_field="company")

    class Meta:
        ordering = ["-clock_in_at", "-pk"]
        indexes = [
            models.Index(fields=["employee", "clock_in_at"], name="mtp_emp_clock_idx"),
            models.Index(fields=["company", "clock_in_at"], name="mtp_company_clock_idx"),
        ]
        constraints = [
            models.UniqueConstraint(
                fields=["employee"], condition=Q(clock_out_at__isnull=True),
                name="mtp_one_open_punch_per_employee"
            )
        ]
