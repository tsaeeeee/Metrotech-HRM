"""Private staged punch evidence, distinct from Horilla payroll/attendance.

No file uploads to /media/. Selfie bytes are Fernet-encrypted before being
stored in PostgreSQL. Delete/retention policies must also cover backups.
"""
from django.conf import settings
from django.db import models
from django.db.models import Q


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
        "employee.Employee", on_delete=models.PROTECT,
        related_name="metrotech_punch_sessions",
    )
    company = models.ForeignKey("base.Company", on_delete=models.PROTECT)
    shift = models.ForeignKey(
        "base.EmployeeShift", on_delete=models.SET_NULL, null=True, blank=True,
    )
    clock_in_at = models.DateTimeField()
    clock_out_at = models.DateTimeField(null=True, blank=True)
    # Encrypted JPEG, NEVER put in public/static MEDIA_ROOT.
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

    class Meta:
        ordering = ["-clock_in_at", "-pk"]
        indexes = [
            models.Index(fields=["employee", "clock_in_at"], name="mtp_emp_clock_idx"),
            models.Index(fields=["company", "clock_in_at"], name="mtp_company_clock_idx"),
        ]
        constraints = [
            models.UniqueConstraint(
                fields=["employee"],
                condition=Q(clock_out_at__isnull=True),
                name="mtp_one_open_punch_per_employee",
            )
        ]
