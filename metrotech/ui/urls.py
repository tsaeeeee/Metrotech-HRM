"""Metrotech-specific URL namespace; all views have server-side controls."""
from django.urls import path
from metrotech.ui import views, organization, attendance_preflight, pwa, shift_management
from metrotech.punch import views as punch_views, worksites as site_views

urlpatterns = [
    path("", views.section, {"key": "dashboard"}, name="metrotech-dashboard"),
    path("employees/", views.section, {"key": "employees"}, name="metrotech-employees"),
    path("organization/", organization.organization_index, name="metrotech-organization"),
    path("organization/<str:kind>/new/", organization.organization_create, name="metrotech-org-create"),
    path("organization/<str:kind>/<int:object_id>/edit/", organization.organization_edit, name="metrotech-org-edit"),
    path("employees/new/", views.employee_create, name="metrotech-employee-create"),
    path("employees/<int:employee_id>/edit/", views.employee_edit, name="metrotech-employee-edit"),
    path("employees/<int:employee_id>/", views.employee_detail, name="metrotech-employee-detail"),
    path("attendance/preflight/", attendance_preflight.attendance_preflight, name="metrotech-attendance-preflight"),
    path("attendance/capture/", punch_views.capture, name="metrotech-punch-capture"),
    path("worksites/", site_views.worksite_index, name="metrotech-worksites"),
    path("worksites/new/", site_views.worksite_editor, name="metrotech-worksite-create"),
    path("worksites/<int:site_id>/edit/", site_views.worksite_editor, name="metrotech-worksite-edit"),
    path("attendance/evidence/<int:session_id>/<str:side>/", punch_views.private_photo, name="metrotech-punch-evidence"),
    path("attendance/review/<int:session_id>/", punch_views.review, name="metrotech-punch-review"),
    path("attendance/", views.section, {"key": "attendance"}, name="metrotech-attendance"),
    path("pwa/manifest.webmanifest", pwa.manifest, name="metrotech-pwa-manifest"),
    path("pwa/sw.js", pwa.service_worker, name="metrotech-pwa-sw"),
    path("pwa/icon-192.png", pwa.icon_png, {"size": 192}, name="metrotech-pwa-icon-192"),
    path("pwa/icon-512.png", pwa.icon_png, {"size": 512}, name="metrotech-pwa-icon-512"),
    path("pwa/icon.svg", pwa.icon_svg, name="metrotech-pwa-icon"),
    path("leave/", views.section, {"key": "leave"}, name="metrotech-leave"),
    path("schedules/new/", shift_management.shift_editor, name="metrotech-shift-create"),
    path("schedules/<int:shift_id>/edit/", shift_management.shift_editor, name="metrotech-shift-edit"),
    path("schedules/", views.section, {"key": "schedules"}, name="metrotech-schedules"),
    path("timesheets/", views.section, {"key": "timesheets"}, name="metrotech-timesheets"),
    path("payroll/", views.section, {"key": "payroll"}, name="metrotech-payroll"),
    path("reports/", views.section, {"key": "reports"}, name="metrotech-reports"),
    path("settings/", views.section, {"key": "settings"}, name="metrotech-settings"),
    path("logout/", views.sign_out, name="metrotech-logout"),
]
