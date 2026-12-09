import sqlite3
from datetime import datetime, timezone

from django.core.management.base import BaseCommand, CommandError
from django.db import transaction

from shop.models import CartItem, Order, OrderItem, Product


def _rows(con, table):
    cols = [r[1] for r in con.execute(f"PRAGMA table_info({table})")]
    if not cols:
        raise CommandError(f"Không thấy bảng {table} trong file này")
    return [dict(zip(cols, r)) for r in con.execute(f"SELECT * FROM {table} ORDER BY id")]


class Command(BaseCommand):
    help = "Nhập sản phẩm, giỏ hàng, đơn hàng từ shop.db của bản FastAPI sang CSDL Django"

    def add_arguments(self, parser):
        parser.add_argument("path", help="Đường dẫn shop.db, ví dụ ..\\shop-service\\shop.db")

    @transaction.atomic
    def handle(self, *args, **opts):
        try:
            con = sqlite3.connect(f"file:{opts['path']}?mode=ro", uri=True)
        except sqlite3.Error as exc:
            raise CommandError(f"Không mở được {opts['path']}: {exc}")

        for r in _rows(con, "products"):
            pid = r.pop("id")
            r["active"] = bool(r.get("active", 1))
            Product.objects.update_or_create(pk=pid, defaults=r)
        n_products = len(Product.objects.all())

        for r in _rows(con, "cart_items"):
            CartItem.objects.update_or_create(pk=r["id"], defaults={
                "user_id": r["user_id"], "product_id": r["product_id"], "quantity": r["quantity"]})

        n_orders = 0
        for r in _rows(con, "orders"):
            created = r["created_at"]
            dt = datetime.fromisoformat(str(created).replace(" ", "T")) if created else datetime.now()
            if dt.tzinfo is None:
                dt = dt.replace(tzinfo=timezone.utc)   # bản FastAPI lưu giờ UTC không kèm múi giờ
            Order.objects.update_or_create(pk=r["id"], defaults={
                "user_id": r["user_id"], "pet_profile_id": r["pet_profile_id"],
                "bill_id": r["bill_id"], "total": r["total"], "created_at": dt})
            n_orders += 1
        for r in _rows(con, "order_items"):
            OrderItem.objects.update_or_create(pk=r["id"], defaults={
                "order_id": r["order_id"], "product_id": r["product_id"], "name": r["name"],
                "unit_price": r["unit_price"], "quantity": r["quantity"]})
        self.stdout.write(self.style.SUCCESS(f"Đã nhập {n_products} sản phẩm, {n_orders} đơn hàng"))