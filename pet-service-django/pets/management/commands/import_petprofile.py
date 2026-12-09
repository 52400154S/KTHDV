import sqlite3

from django.core.management.base import BaseCommand, CommandError

from pets.models import PetProfile

COLUMNS = ["id", "name", "user_id", "species", "breed", "gender", "color", "birth_date",
           "weight_kg", "health_notes", "last_vaccination", "next_checkup", "photo"]


class Command(BaseCommand):
    help = "Nhập dữ liệu từ petprofile.db của bản FastAPI sang CSDL Django"

    def add_arguments(self, parser):
        parser.add_argument("path", help="Đường dẫn petprofile.db, ví dụ ../pet-service/petprofile.db")

    def handle(self, *args, **opts):
        try:
            con = sqlite3.connect(f"file:{opts['path']}?mode=ro", uri=True)
        except sqlite3.Error as exc:
            raise CommandError(f"Không mở được {opts['path']}: {exc}")
        have = {r[1] for r in con.execute("PRAGMA table_info(pet_profiles)")}
        if not have:
            raise CommandError("Không thấy bảng pet_profiles trong file này")
        cols = [c for c in COLUMNS if c in have]
        count = 0
        for row in con.execute(f"SELECT {', '.join(cols)} FROM pet_profiles ORDER BY id"):
            data = dict(zip(cols, row))
            pet_id = data.pop("id")
            PetProfile.objects.update_or_create(pk=pet_id, defaults=data)
            count += 1
        self.stdout.write(self.style.SUCCESS(f"Đã nhập {count} hồ sơ"))