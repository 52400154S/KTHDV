from django.contrib.auth import get_user_model
from django.core.management.base import BaseCommand


class Command(BaseCommand):
    help = "Tạo tài khoản đăng nhập trang Django Admin (mặc định admin / admin123)"

    def add_arguments(self, parser):
        parser.add_argument("--username", default="admin")
        parser.add_argument("--password", default="admin123")

    def handle(self, *args, **opts):
        User = get_user_model()
        user, created = User.objects.get_or_create(username=opts["username"], defaults={"is_staff": True, "is_superuser": True})
        user.is_staff = user.is_superuser = True
        user.set_password(opts["password"])
        user.save()
        self.stdout.write(self.style.SUCCESS(f"{'Đã tạo' if created else 'Đã cập nhật'} tài khoản {opts['username']}"))