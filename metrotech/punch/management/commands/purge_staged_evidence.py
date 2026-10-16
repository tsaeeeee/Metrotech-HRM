"""Explicit, dry-run-by-default encrypted evidence lifecycle cleanup.

Only completed, reviewed punches are eligible. PostgreSQL backups and WAL
need their own deletion/retention governance; bytea overwrite is NOT secure
erasure of all storage copies.
"""
from datetime import timedelta
from django.core.management.base import BaseCommand, CommandError
from django.db import transaction
from django.db.models import Q
from django.utils import timezone

from metrotech.punch.models import PunchSession


class Command(BaseCommand):
    help = "Preview or apply evidence expiry for reviewed staged punches (never payroll)."

    def add_arguments(self, parser):
        parser.add_argument("--days", type=int, default=30, help="Evidence retention duration, 7-90 days.")
        parser.add_argument("--apply", action="store_true", help="Actually blank eligible encrypted evidence.")
        parser.add_argument(
            "--confirm-staged-evidence", action="store_true",
            help="A second explicit acknowledgment required with --apply.",
        )

    def handle(self, *args, **options):
        days = options["days"]
        if days < 7 or days > 90:
            raise CommandError("Retention days must be between 7 and 90.")
        if options["apply"] and not options["confirm_staged_evidence"]:
            raise CommandError("--apply also requires --confirm-staged-evidence.")

        before = timezone.now() - timedelta(days=days)
        eligible = PunchSession.objects.entire().filter(
            clock_out_at__isnull=False,
            reviewed_at__isnull=False,
            reviewed_at__lt=before,
            review_status__in=(PunchSession.STATUS_APPROVED, PunchSession.STATUS_REJECTED),
        ).filter(
            ~Q(in_photo_ciphertext=b"") | Q(out_photo_ciphertext__isnull=False)
        )
        count = eligible.count()
        self.stdout.write(
            f"Eligible reviewed staged sessions older than {days} days: {count}"
        )
        if not options["apply"]:
            self.stdout.write("DRY RUN ONLY — no evidence changed.")
            return
        updated = 0
        while True:
            ids = list(eligible.values_list("pk", flat=True)[:100])
            if not ids:
                break
            with transaction.atomic():
                updated += PunchSession.objects.entire().filter(pk__in=ids).update(
                    in_photo_ciphertext=b"", out_photo_ciphertext=None,
                )
        self.stdout.write(
            self.style.SUCCESS(f"Evidence cleared in {updated} staged sessions. "
                               "Punch metadata, Horilla attendance and payroll are unchanged.")
        )
