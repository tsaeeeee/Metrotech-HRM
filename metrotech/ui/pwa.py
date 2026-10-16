"""Installable PWA assets. Never cache authenticated employee pages."""
import json
from django.http import HttpResponse
from django.views.decorators.http import require_GET


@require_GET
def manifest(request):
    data = {
        "name": "Metrotech HRM", "short_name": "Metrotech HRM",
        "start_url": "/metrotech/", "scope": "/metrotech/",
        "display": "standalone", "background_color": "#f3f6fb",
        "theme_color": "#102c51",
        "icons": [
            {"src": "/metrotech/pwa/icon.svg", "type": "image/svg+xml",
             "sizes": "any", "purpose": "any"}
        ],
    }
    res = HttpResponse(json.dumps(data), content_type="application/manifest+json")
    res["Cache-Control"] = "public, max-age=3600"
    return res


@require_GET
def service_worker(request):
    # Do NOT intercept/copy GET pages, AJAX, attendance responses, or uploads.
    javascript = """self.addEventListener('install', event => { self.skipWaiting(); });
self.addEventListener('activate', event => { event.waitUntil(self.clients.claim()); });
// No fetch handler: all authenticated HR pages remain network-only.
"""
    res = HttpResponse(javascript, content_type="application/javascript")
    res["Service-Worker-Allowed"] = "/metrotech/"
    res["Cache-Control"] = "no-cache"
    return res


@require_GET
def icon_svg(request):
    svg = """<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" rx="112" fill="#102c51"/><path d="M96 366V146h57l103 133 103-133h57v220h-62V246l-98 125-98-125v120z" fill="#fff"/></svg>"""
    response = HttpResponse(svg, content_type="image/svg+xml")
    response["Cache-Control"] = "public, max-age=86400"
    return response
