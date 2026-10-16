"""Isolated at-rest encryption for JPEG evidence stored in the DB.

For the dev POC, a stable key is derived from the persisted Django SECRET_KEY
with a domain separator. Rotating SECRET_KEY requires re-encrypting evidence.
Do not log/serialize ciphertext or raw images.
"""
import base64
import hashlib

from cryptography.fernet import Fernet
from django.conf import settings


def evidence_cipher():
    secret = settings.SECRET_KEY
    if not secret or secret.startswith("django-insecure-") or secret == "dev-secret-key-change-in-production":
        raise RuntimeError("A persistent, non-default secret is required for private evidence")
    digest = hashlib.sha256(("metrotech-hrm-evidence-v1:" + secret).encode("utf-8")).digest()
    return Fernet(base64.urlsafe_b64encode(digest))


def seal_jpeg(image_bytes):
    return evidence_cipher().encrypt(image_bytes)


def open_jpeg(ciphertext):
    return evidence_cipher().decrypt(bytes(ciphertext))
