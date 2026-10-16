"""Metrotech-only staged punch records; no Horilla attendance or payroll writes."""
from django.apps import AppConfig


class MetrotechPunchConfig(AppConfig):
    default_auto_field = "django.db.models.BigAutoField"
    name = "metrotech.punch"
    label = "metrotech_punch"
    verbose_name = "Metrotech Staged Attendance"
