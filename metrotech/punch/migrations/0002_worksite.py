# Worksite-bound staged capture; existing sessions preserved without assigned site.
import django.db.models.deletion
from django.db import migrations, models


class Migration(migrations.Migration):
    dependencies = [("metrotech_punch", "0001_initial")]

    operations = [
        migrations.CreateModel(
            name="Worksite",
            fields=[
                ("id", models.BigAutoField(auto_created=True, primary_key=True, serialize=False, verbose_name="ID")),
                ("name", models.CharField(max_length=90)),
                ("latitude", models.DecimalField(decimal_places=6, max_digits=9)),
                ("longitude", models.DecimalField(decimal_places=6, max_digits=9)),
                ("radius_m", models.PositiveSmallIntegerField(default=250)),
                ("is_active", models.BooleanField(default=False)),
                ("created_at", models.DateTimeField(auto_now_add=True)),
                ("company", models.ForeignKey(
                    on_delete=django.db.models.deletion.PROTECT,
                    related_name="metrotech_worksites", to="base.company")),
                ("assigned_employees", models.ManyToManyField(
                    blank=True, related_name="metrotech_authorized_worksites", to="employee.employee")),
            ],
            options={
                "ordering": ["company_id", "name", "pk"],
                "constraints": [
                    models.UniqueConstraint(fields=("company", "name"), name="mtp_site_name_company_unique"),
                ],
            },
        ),
        migrations.AddField(
            model_name="punchsession", name="in_worksite",
            field=models.ForeignKey(
                blank=True, null=True, on_delete=django.db.models.deletion.PROTECT,
                related_name="clock_ins", to="metrotech_punch.worksite",
            ),
        ),
        migrations.AddField(
            model_name="punchsession", name="out_worksite",
            field=models.ForeignKey(
                blank=True, null=True, on_delete=django.db.models.deletion.PROTECT,
                related_name="clock_outs", to="metrotech_punch.worksite",
            ),
        ),
    ]
