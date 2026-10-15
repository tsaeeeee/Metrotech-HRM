"""Fail-closed legacy-route isolation for the Metrotech development shell.

When enabled, all Horilla application/API endpoints outside the small allowlist
are forbidden (including for superusers). This is a temporary POC boundary, NOT
a substitute for endpoint-level security audits before enabling real HR data.
"""
from django.conf import settings
from django.http import HttpResponseForbidden

# Exact routes permitted during read-only POC. Django root redirects to the
# Metrotech shell, login handles authentication, and health supports monitoring.
_ALLOWED_PATH_METHODS = {
    "/": frozenset({"GET", "HEAD"}),
    "/login/": frozenset({"GET", "HEAD", "POST"}),
    "/health/": frozenset({"GET", "HEAD"}),
    "/ready/": frozenset({"GET", "HEAD"}),
}

# WhiteNoise normally handles static before this guard runs. Keep GET static
# fallback for setups where static is routed through Django.
_STATIC_PREFIX = "/static/"
_METROTECH_PREFIX = "/metrotech/"


def is_permitted_path(path, method):
    """Pure function, easy to security-test without bootstrapping Django DB."""
    # Reject malformed or ambiguous paths before any prefix rule. Proxies
    # may normalize dot-segments and encoded separators differently.
    if not isinstance(path, str) or not path.startswith("/"):
        return False
    if any(segment in (".", "..") for segment in path.split("/")):
        return False
    if "\\\\" in path or "%" in path or "//" in path or "\\x00" in path:
        return False
    if path in _ALLOWED_PATH_METHODS:
        return method in _ALLOWED_PATH_METHODS[path]
    if path.startswith(_STATIC_PREFIX):
        return method in ("GET", "HEAD")
    if path.startswith(_METROTECH_PREFIX):
        # Actual view handlers enforce per-URL authentication, authorization,
        # CSRF and HTTP methods. The guard never grants a permission.
        return True
    return False


class MetrotechLegacyLockdown:
    """Hard deny for legacy Horilla routes while custom UI is in POC.

    Must run after Django AuthenticationMiddleware and before Horilla middlewares.
    """

    def __init__(self, get_response):
        self.get_response = get_response

    def __call__(self, request):
        lockdown = getattr(settings, "METROTECH_LEGACY_LOCKDOWN", False)
        if not lockdown:
            return self.get_response(request)

        # Misconfiguration should never expose legacy routes.
        if not getattr(settings, "METROTECH_UI_ENABLED", False):
            response = HttpResponseForbidden("Metrotech UI is not enabled.")
        elif not is_permitted_path(request.path_info, request.method):
            response = HttpResponseForbidden("This feature is disabled in Metrotech HRM preview.")
        else:
            return self.get_response(request)

        response["Cache-Control"] = "no-store"
        response["X-Content-Type-Options"] = "nosniff"
        return response
