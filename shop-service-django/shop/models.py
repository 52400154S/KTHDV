"""Django ORM: bốn bảng giống hệt bản FastAPI (products, cart_items, orders, order_items)."""
from django.db import models
from django.utils import timezone


class Product(models.Model):
    class Category(models.TextChoices):
        FOOD = "food", "Thức ăn"
        TOY = "toy", "Đồ chơi"
        CARE = "care", "Chăm sóc"
        ACCESSORY = "accessory", "Phụ kiện"
        OTHER = "other", "Khác"

    name = models.CharField("Tên sản phẩm", max_length=120)
    description = models.CharField("Mô tả", max_length=300, null=True, blank=True)
    category = models.CharField("Nhóm", max_length=30, choices=Category.choices, default=Category.OTHER)
    emoji = models.CharField("Emoji dự phòng", max_length=8, null=True, blank=True)
    image = models.TextField("Ảnh (đường dẫn hoặc data URL)", null=True, blank=True)
    price = models.IntegerField("Giá (đ)")
    stock = models.IntegerField("Tồn kho", default=0)
    active = models.BooleanField("Đang bán", default=True)

    class Meta:
        db_table = "products"
        ordering = ["id"]
        verbose_name = "Sản phẩm"
        verbose_name_plural = "Sản phẩm"

    def __str__(self):
        return self.name


class CartItem(models.Model):
    user_id = models.IntegerField("ID người dùng", db_index=True)
    product = models.ForeignKey(Product, on_delete=models.CASCADE, verbose_name="Sản phẩm")
    quantity = models.IntegerField("Số lượng")

    class Meta:
        db_table = "cart_items"
        ordering = ["id"]
        constraints = [models.UniqueConstraint(fields=["user_id", "product"], name="uq_cart_user_product")]
        verbose_name = "Dòng giỏ hàng"
        verbose_name_plural = "Giỏ hàng"


class Order(models.Model):
    user_id = models.IntegerField("ID người mua", db_index=True)
    pet_profile_id = models.IntegerField("Mã hồ sơ thú cưng")
    bill_id = models.IntegerField("Mã hóa đơn Billing")   # hóa đơn tạo bên Billing Service
    total = models.IntegerField("Tổng tiền (đ)")
    created_at = models.DateTimeField("Thời điểm đặt", default=timezone.now)

    class Meta:
        db_table = "orders"
        ordering = ["-id"]
        verbose_name = "Đơn hàng"
        verbose_name_plural = "Đơn hàng"

    def __str__(self):
        return f"Đơn #{self.pk}"


class OrderItem(models.Model):
    order = models.ForeignKey(Order, on_delete=models.CASCADE, related_name="items")
    product_id = models.IntegerField()
    name = models.CharField("Tên lúc mua", max_length=120)   # lưu lại tên và giá lúc mua
    unit_price = models.IntegerField("Đơn giá lúc mua (đ)")
    quantity = models.IntegerField("Số lượng")

    class Meta:
        db_table = "order_items"
        ordering = ["id"]
        verbose_name = "Dòng đơn hàng"
        verbose_name_plural = "Dòng đơn hàng"