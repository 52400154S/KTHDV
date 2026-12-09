"""Trang Admin có sẵn của Django: chỉ cần khai báo, không phải viết HTML hay route nào."""
from django.contrib import admin
from django.utils.html import format_html

from .models import PetProfile

admin.site.site_header = "PawPay - Quản trị hồ sơ thú cưng"
admin.site.site_title = "PawPay Admin"
admin.site.index_title = "Quản lý dữ liệu"


@admin.register(PetProfile)
class PetProfileAdmin(admin.ModelAdmin):
    list_display = ("id", "avatar", "name", "species", "breed", "user_id", "weight_kg", "next_checkup")
    list_display_links = ("id", "name")
    list_filter = ("species", "gender")
    search_fields = ("name", "breed", "color")
    ordering = ("id",)
    readonly_fields = ("photo_preview",)
    fieldsets = (
        ("Thông tin chung", {"fields": ("name", "user_id", "species", "photo_preview", "photo")}),
        ("Hồ sơ chi tiết", {"fields": ("breed", "gender", "color", "birth_date", "weight_kg")}),
        ("Sức khỏe", {"fields": ("health_notes", "last_vaccination", "next_checkup")}),
    )

    @admin.display(description="Ảnh")
    def avatar(self, obj):
        if obj.photo:
            return format_html('<img src="{}" width="36" height="36" style="border-radius:50%;object-fit:cover">', obj.photo)
        return "-"

    @admin.display(description="Xem trước ảnh")
    def photo_preview(self, obj):
        if obj.photo:
            return format_html('<img src="{}" width="120" style="border-radius:16px">', obj.photo)
        return "Chưa có ảnh"