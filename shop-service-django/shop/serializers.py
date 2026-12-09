"""DRF Serializer: kiểm tra dữ liệu tự động (tương đương Pydantic bên FastAPI)."""
import base64
import binascii
import re

from rest_framework import serializers

from .models import Order, OrderItem, Product

_IMG_RE = re.compile(r"^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$")
_PATH_RE = re.compile(r"^/assets/products/[A-Za-z0-9_\-]+\.(svg|png|jpg|jpeg|webp)$")
MAX_IMAGE_CHARS = 400_000


class ProductSerializer(serializers.ModelSerializer):
    """Dùng cho cả đọc và ghi. PUT chỉ cập nhật các trường được gửi lên (không gửi image thì giữ ảnh cũ)."""

    description = serializers.CharField(max_length=300, required=False, allow_null=True, allow_blank=True)
    emoji = serializers.CharField(max_length=8, required=False, allow_null=True, allow_blank=True)
    image = serializers.CharField(required=False, allow_null=True, allow_blank=True,
                                  help_text="Ảnh sản phẩm: đường dẫn /assets/products/... hoặc data URL")
    price = serializers.IntegerField(min_value=1, max_value=100_000_000)
    stock = serializers.IntegerField(min_value=0, max_value=100_000)

    class Meta:
        model = Product
        fields = ["id", "name", "description", "category", "emoji", "image", "price", "stock", "active"]

    def validate_image(self, v):
        if v is None or v == "":
            return None
        if _PATH_RE.match(v):
            return v
        if len(v) > MAX_IMAGE_CHARS:
            raise serializers.ValidationError("Ảnh quá lớn")
        m = _IMG_RE.match(v)
        if not m:
            raise serializers.ValidationError("Ảnh phải là JPEG, PNG hoặc WEBP")
        try:
            base64.b64decode(m.group(2), validate=True)
        except (binascii.Error, ValueError):
            raise serializers.ValidationError("Ảnh không hợp lệ")
        return v


class CartAddSerializer(serializers.Serializer):
    product_id = serializers.IntegerField()
    quantity = serializers.IntegerField(min_value=1, max_value=99, default=1)


class CartSetSerializer(serializers.Serializer):
    quantity = serializers.IntegerField(min_value=1, max_value=99)


class CheckoutSerializer(serializers.Serializer):
    pet_profile_id = serializers.IntegerField(min_value=1)


# ----- Các serializer dưới đây chỉ để drf-yasg mô tả kết quả trả về trong /swagger/ -----

class CartLineSerializer(serializers.Serializer):
    product = ProductSerializer()
    quantity = serializers.IntegerField()
    subtotal = serializers.IntegerField()


class CartSerializer(serializers.Serializer):
    items = CartLineSerializer(many=True)
    total = serializers.IntegerField()
    count = serializers.IntegerField()


class OrderItemSerializer(serializers.ModelSerializer):
    class Meta:
        model = OrderItem
        fields = ["product_id", "name", "unit_price", "quantity"]


class OrderSerializer(serializers.Serializer):
    id = serializers.IntegerField()
    pet_profile_id = serializers.IntegerField()
    bill_id = serializers.IntegerField()
    total = serializers.IntegerField()
    created_at = serializers.CharField()
    status = serializers.CharField(help_text="unpaid | paid | unknown (lấy từ hóa đơn Billing)")
    items = OrderItemSerializer(many=True)