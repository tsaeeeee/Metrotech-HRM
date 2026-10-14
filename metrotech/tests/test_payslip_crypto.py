import unittest
from io import BytesIO

from pypdf import PdfReader
from reportlab.pdfgen import canvas
from metrotech.security.payslip_crypto import encrypt_pdf, new_document_secret


class CryptoTests(unittest.TestCase):
    def sample_pdf(self):
        b = BytesIO()
        page = canvas.Canvas(b)
        page.drawString(72, 730, "TEST ONLY - NOT REAL PAYROLL")
        page.save()
        return b.getvalue()

    def test_requires_password(self):
        pw = new_document_secret()
        cipher = encrypt_pdf(self.sample_pdf(), pw)
        reader = PdfReader(BytesIO(cipher))
        self.assertTrue(reader.is_encrypted)
        self.assertEqual(reader.decrypt("incorrect"), 0)
        self.assertNotEqual(reader.decrypt(pw), 0)
        self.assertEqual(len(reader.pages), 1)

    def test_no_weak_password(self):
        with self.assertRaises(ValueError):
            encrypt_pdf(self.sample_pdf(), "12345")

    def test_no_non_pdf(self):
        with self.assertRaises(ValueError):
            encrypt_pdf(b"not a PDF", "long-and-random-password")


if __name__ == "__main__":
    unittest.main()
