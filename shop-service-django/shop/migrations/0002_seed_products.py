"""Nạp 9 sản phẩm mẫu ở lần migrate đầu (giống bản FastAPI nạp khi khởi động)."""
from django.db import migrations

SEED_PRODUCTS = [
    # tên, mô tả, nhóm, emoji dự phòng, giá, tồn kho, ảnh
    ("Hạt khô cho chó 1kg", "Dinh dưỡng đầy đủ cho chó trưởng thành", "food", "🍖", 125000, 40, "/assets/products/kibble.svg"),
    ("Pate cho mèo", "Vị cá ngừ, hộp 85g", "food", "🐟", 22000, 120, "/assets/products/pate.svg"),
    ("Xương gặm sạch răng", "Gói 5 que, cho chó", "food", "🦴", 45000, 60, "/assets/products/bone.svg"),
    ("Bóng cao su", "Đồ chơi nảy, bền", "toy", "🎾", 35000, 80, "/assets/products/ball.svg"),
    ("Cần câu mèo", "Có lông vũ và chuông", "toy", "🪶", 30000, 50, "/assets/products/wand.svg"),
    ("Sữa tắm thảo dược", "Dịu nhẹ, chai 300ml", "care", "🧴", 85000, 30, "/assets/products/shampoo.svg"),
    ("Lược chải lông", "Giảm rụng lông", "care", "🪮", 55000, 45, "/assets/products/brush.svg"),
    ("Vòng cổ có chuông", "Nhiều màu, điều chỉnh size", "accessory", "🔔", 40000, 70, "/assets/products/collar.svg"),
    ("Ổ nằm êm", "Size M, giặt được", "accessory", "🛏️", 220000, 15, "/assets/products/bed.svg"),
]


def seed(apps, schema_editor):
    Product = apps.get_model("shop", "Product")
    if Product.objects.exists():
        return
    Product.objects.bulk_create(
        Product(name=n, description=d, category=c, emoji=e, price=p, stock=s, image=i)
        for n, d, c, e, p, s, i in SEED_PRODUCTS
    )


class Migration(migrations.Migration):
    dependencies = [("shop", "0001_initial")]
    operations = [migrations.RunPython(seed, migrations.RunPython.noop)]