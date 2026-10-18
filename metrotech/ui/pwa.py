"""Installable, network-only PWA using the *original* Metrotech favicon mark.

Brand SVG sourced verbatim from Metrotech EMS production assets.
"""
import json
import re
from io import BytesIO
from pathlib import Path
from xml.etree import ElementTree

from django.conf import settings
from django.http import HttpResponse
from django.views.decorators.http import require_GET
from PIL import Image, ImageDraw

_ORIGINAL_SVG_PATH = Path(settings.BASE_DIR) / "static/metrotech/metrotech-favicon.svg"


@require_GET
def manifest(request):
    data = {
        "name": "Metrotech HRM", "short_name": "Metrotech HRM",
        "start_url": "/metrotech/", "scope": "/metrotech/",
        "display": "standalone", "background_color": "#f5f7fb",
        "theme_color": "#0b3768",
        "icons": [
            {"src": "/metrotech/pwa/icon-192.png", "type": "image/png",
             "sizes": "192x192", "purpose": "any"},
            {"src": "/metrotech/pwa/icon-512.png", "type": "image/png",
             "sizes": "512x512", "purpose": "any"},
            {"src": "/metrotech/pwa/icon.svg", "type": "image/svg+xml",
             "sizes": "any", "purpose": "any"}
        ],
    }
    response = HttpResponse(json.dumps(data), content_type="application/manifest+json")
    response["Cache-Control"] = "public, max-age=3600"
    return response


@require_GET
def service_worker(request):
    # No fetch handler: DO NOT cache HR data, selfies, locations or sessions.
    script = """self.addEventListener('install', event => { self.skipWaiting(); });
self.addEventListener('activate', event => { event.waitUntil(self.clients.claim()); });
// Authenticated HRM remains strictly network-only.
"""
    response = HttpResponse(script, content_type="application/javascript")
    response["Service-Worker-Allowed"] = "/metrotech/"
    response["Cache-Control"] = "no-cache"
    return response


def _original_svg():
    return _ORIGINAL_SVG_PATH.read_text(encoding="utf-8")


@require_GET
def icon_svg(request):
    response = HttpResponse(_original_svg(), content_type="image/svg+xml")
    response["Cache-Control"] = "public, max-age=86400"
    return response


@require_GET
def icon_png(request, size):
    if size not in (192, 512):
        return HttpResponse(status=404)
    # Render only M/L/Z path coordinates from the original Metrotech SVG,
    # with 3x supersampling. No font downloads or third-party renderers.
    root = ElementTree.fromstring(_original_svg())
    scale = (size * 3) / 256
    image = Image.new("RGBA", (size * 3, size * 3), (255, 255, 255, 0))
    draw = ImageDraw.Draw(image)
    for node in root.iter():
        path = node.attrib.get("d")
        color = node.attrib.get("fill")
        if not path or not color:
            continue
        tokens = re.findall(r"[MLZ]|-?\\d+(?:\\.\\d+)?", path, flags=re.I)
        subpath = []
        pos = 0
        current = None
        while pos < len(tokens):
            token = tokens[pos]
            pos += 1
            if token.upper() == "Z":
                if len(subpath) > 2:
                    draw.polygon(subpath, fill=color)
                subpath = []
                continue
            if token.upper() in ("M", "L"):
                current = token.upper()
                continue
            if current not in ("M", "L") or pos >= len(tokens):
                continue
            x, y = float(token), float(tokens[pos])
            pos += 1
            subpath.append((round(x * scale), round(y * scale)))
        if len(subpath) > 2:
            draw.polygon(subpath, fill=color)
    image = image.resize((size, size), Image.Resampling.LANCZOS)
    stream = BytesIO()
    image.save(stream, format="PNG", optimize=True)
    response = HttpResponse(stream.getvalue(), content_type="image/png")
    response["Cache-Control"] = "public, max-age=86400"
    return response
