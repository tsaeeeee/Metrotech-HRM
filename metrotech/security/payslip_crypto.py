"""Isolated AES-256 encrypted PDF helper. Not wired into Horilla yet.

Do not log, persist or email source plaintext. Deliver password out-of-band.
"""
from __future__ import annotations

from io import BytesIO
import secrets
from pypdf import PdfReader, PdfWriter


def new_document_secret() -> str:
    return secrets.token_urlsafe(18)


def encrypt_pdf(pdf_bytes: bytes, password: str) -> bytes:
    if not isinstance(pdf_bytes, bytes) or not pdf_bytes.startswith(b"%PDF-"):
        raise ValueError("Expected PDF bytes")
    if not isinstance(password, str) or len(password) < 12:
        raise ValueError("Use a high-entropy password at least 12 characters long")
    reader = PdfReader(BytesIO(pdf_bytes), strict=True)
    if reader.is_encrypted:
        raise ValueError("Input PDF must be unencrypted")
    writer = PdfWriter()
    writer.append_pages_from_reader(reader)
    writer.encrypt(
        user_password=password,
        owner_password=secrets.token_urlsafe(32),
        algorithm="AES-256",
    )
    output = BytesIO()
    writer.write(output)
    encrypted = output.getvalue()
    if not PdfReader(BytesIO(encrypted)).is_encrypted:
        raise RuntimeError("Encrypted output verification failed")
    return encrypted
