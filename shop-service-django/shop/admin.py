"""Trang Admin có sẵn của Django: quản lý sản phẩm, đơn hàng, giỏ hàng chỉ bằng vài chục dòng khai báo."""
from django.contrib import admin
from django.utils.html import format_html

from .models import CartItem, Order, OrderItem, Product

admin.site.site_header = "PawPay - Quản trị cửa hàng"
admin.site.site_title = "PawPay Shop Admin"
admin.site.index_title = "Quản lý cửa hàng"


@admin.register(Product)
class ProductAdmin(admin.ModelAdmin):
    list_display = ("id", "thumb", "name", "category", "price", "stock", "active")
    list_display_links = ("id", "name")
    list_editable = ("price", "stock", "active")      # sửa nhanh ngay trên danh sách
    list_filter = ("category", "active")
    search_fields = ("name", "description")
    ordering = ("id",)
    readonly_fields = ("image_preview",)
    fieldsets = (
        ("Thông tin", {"fields": ("name", "description", "category", "emoji")}),
        ("Ảnh", {"fields": ("image_preview", "image")}),
        ("Bán hàng", {"fields": ("price", "stock", "active")}),
    )

    @admin.display(description="Ảnh")
    def thumb(self, obj):
        if obj.image:
            return format_html('<img src="{}" width="36" height="36" style="border-radius:8px;object-fit:cover">', obj.image)
        return obj.emoji or "-"

    @admin.display(description="Xem trước ảnh")
    def image_preview(self, obj):
        if obj.image and obj.image.startswith("data:"):
            return format_html('<img src="{}" width="120" style="border-radius:16px">', obj.image)
        return "Ảnh có sẵn của giao diện hoặc chưa có ảnh"


class OrderItemInline(admin.TabularInline):
    model = OrderItem
    extra = 0
    can_delete = False
    readonly_fields = ("product_id", "name", "unit_price", "quantity")


@admin.register(Order)
class OrderAdmin(admin.ModelAdmin):
    list_display = ("id", "user_id", "pet_profile_id", "bill_id", "total", "created_at")
    list_filter = ("created_at",)
    search_fields = ("user_id", "pet_profile_id", "bill_id")
    readonly_fields = ("user_id", "pet_profile_id", "bill_id", "total", "created_at")
    inlines = [OrderItemInline]


@admin.register(CartItem)
class CartItemAdmin(admin.ModelAdmin):
    list_display = ("id", "user_id", "product", "quantity")
    list_filter = ("user_id",)