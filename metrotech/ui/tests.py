"""No database needed: fail-closed access and role navigation regression tests."""
from unittest.mock import Mock

from django.test import SimpleTestCase
from django.urls import reverse

from metrotech.ui.navigation import allowed_sections, resolve_role


def sample_user(*, authenticated=True, active=True, superuser=False, perms=()):
    u = Mock()
    u.is_authenticated = authenticated
    u.is_active = active
    u.is_superuser = superuser
    u.has_perm.side_effect = lambda value: value in perms
    return u


class MetrotechNavigationTests(SimpleTestCase):
    def test_anonymous_and_inactive_are_denied(self):
        self.assertEqual(allowed_sections(sample_user(authenticated=False)), ())
        self.assertEqual(allowed_sections(sample_user(active=False)), ())

    def test_employee_has_no_directory_reports_or_settings(self):
        user = sample_user()
        sections = allowed_sections(user)
        self.assertIn("dashboard", sections)
        self.assertIn("attendance", sections)
        self.assertIn("leave", sections)
        self.assertNotIn("employees", sections)
        self.assertNotIn("reports", sections)
        self.assertNotIn("settings", sections)
        self.assertEqual(resolve_role(user), "Employee")

    def test_employee_view_permission_does_not_grant_settings(self):
        user = sample_user(perms=("employee.view_employee",))
        self.assertIn("employees", allowed_sections(user))
        self.assertNotIn("settings", allowed_sections(user))
        self.assertEqual(resolve_role(user), "HR Administrator")

    def test_attendance_view_only_grants_reports_not_employee_directory(self):
        user = sample_user(perms=("attendance.view_attendance",))
        self.assertIn("reports", allowed_sections(user))
        self.assertNotIn("employees", allowed_sections(user))
        self.assertNotIn("settings", allowed_sections(user))

    def test_superuser_has_all_sections(self):
        self.assertEqual(len(allowed_sections(sample_user(superuser=True))), 8)

    def test_routes_are_named_and_stable(self):
        self.assertEqual(reverse("metrotech-dashboard"), "/metrotech/")
        self.assertEqual(reverse("metrotech-employees"), "/metrotech/employees/")
        self.assertEqual(reverse("metrotech-logout"), "/metrotech/logout/")
