"""Metrotech-specific URL namespace; all views have server-side controls."""
from django.urls import path
from metrotech.ui import views

urlpatterns = [
    path("", views.section, {"key": "dashboard"}, name="metrotech-dashboard"),
    path("employees/", views.section, {"key": "employees"}, name="metrotech-employees"),
    path("employees/new/", views.employee_create, name="metrotech-employee-create"),
    path("employees/<int:employee_id>/edit/", views.employee_edit, name="metrotech-employee-edit"),
    path("employees/<int:employee_id>/", views.employee_detail, name="metrotech-employee-detail"),
    path("attendance/", views.section, {"key": "attendance"}, name="metrotech-attendance"),
    path("leave/", views.section, {"key": "leave"}, name="metrotech-leave"),
    path("schedules/", views.section, {"key": "schedules"}, name="metrotech-schedules"),
    path("payroll/", views.section, {"key": "payroll"}, name="metrotech-payroll"),
    path("reports/", views.section, {"key": "reports"}, name="metrotech-reports"),
    path("settings/", views.section, {"key": "settings"}, name="metrotech-settings"),
    path("logout/", views.sign_out, name="metrotech-logout"),
]
