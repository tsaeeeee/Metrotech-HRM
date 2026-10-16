# Metrotech staged punches: separate table, no Horilla attendance modification.
import django.db.models.deletion
from django.conf import settings
from django.db import migrations, models
from django.db.models import Q


class Migration(migrations.Migration):
    initial = True
    dependencies = [
        ("base", "0016_seed_default_export_permission"),
        ("employee", "0008_alter_employee_options"),
        migrations.swappable_dependency(settings.AUTH_USER_MODEL),
    ]

    operations = [
        migrations.CreateModel(
            name="PunchSession",
            fields=[
                ("id", models.BigAutoField(auto_created=True, primary_key=True, serialize=False, verbose_name="ID")),
                ("clock_in_at", models.DateTimeField()),
                ("clock_out_at", models.DateTimeField(blank=True, null=True)),
                ("in_photo_ciphertext", models.BinaryField()),
                ("out_photo_ciphertext", models.BinaryField(blank=True, null=True)),
                ("in_latitude", models.DecimalField(decimal_places=6, max_digits=9)),
                ("in_longitude", models.DecimalField(decimal_places=6, max_digits=9)),
                ("in_accuracy_m", models.FloatField()),
                ("out_latitude", models.DecimalField(decimal_places=6, max_digits=9, null=True)),
                ("out_longitude", models.DecimalField(decimal_places=6, max_digits=9, null=True)),
                ("out_accuracy_m", models.FloatField(null=True)),
                ("review_status", models.CharField(
                    choices=[("open", "Open"), ("pending", "Pending Review"),
                             ("approved", "Reviewed / Accepted"), ("rejected", "Reviewed / Rejected")],
                    default="open", max_length=12)),
                ("reviewed_at", models.DateTimeField(blank=True, null=True)),
                ("review_note", models.CharField(blank=True, default="", max_length=200)),
                ("created_at", models.DateTimeField(auto_now_add=True)),
                ("company", models.ForeignKey(on_delete=django.db.models.deletion.PROTECT, to="base.company")),
                ("employee", models.ForeignKey(
                    on_delete=django.db.models.deletion.PROTECT,
                    related_name="metrotech_punch_sessions", to="employee.employee")),
                ("shift", models.ForeignKey(
                    blank=True, null=True, on_delete=django.db.models.deletion.SET_NULL, to="base.employeeshift")),
                ("reviewed_by", models.ForeignKey(
                    blank=True, null=True, on_delete=django.db.models.deletion.SET_NULL,
                    related_name="metrotech_punch_reviews", to=settings.AUTH_USER_MODEL)),
            ],
            options={
                "ordering": ["-clock_in_at", "-pk"],
                "indexes": [
                    models.Index(fields=["employee", "clock_in_at"], name="mtp_emp_clock_idx"),
                    models.Index(fields=["company", "clock_in_at"], name="mtp_company_clock_idx"),
                ],
                "constraints": [
                    models.UniqueConstraint(
                        fields=("employee",), condition=Q(clock_out_at__isnull=True),
                        name="mtp_one_open_punch_per_employee")
                ],
            },
        ),
    ]
