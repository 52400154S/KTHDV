"""Serializer của DRF vừa chuyển đổi dữ liệu vừa kiểm tra hợp lệ (tương đương Pydantic bên FastAPI)."""
import base64
import binascii
import re
from datetime import date

from rest_framework import serializers

from .models import PetProfile

DETAIL_FIELDS = ["breed", "gender", "color", "birth_date", "weight_kg", "health_notes", "last_vaccination", "next_checkup"]
_PHOTO_RE = re.compile(r"^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$")
MAX_PHOTO_CHARS = 400_000


def _not_future(value):
    if value is not None and value > date.today():
        raise serializers.ValidationError("Ngày không được ở tương lai")
    return value


class PetPublicSerializer(serializers.ModelSerializer):
    """Tra cứu công khai theo mã: chỉ id, tên, loài, chủ nuôi, ảnh."""

    class Meta:
        model = PetProfile
        fields = ["id", "name", "user_id", "species", "photo"]


class PetFullSerializer(serializers.ModelSerializer):
    """Hồ sơ đầy đủ, chỉ chủ nuôi và admin xem."""

    class Meta:
        model = PetProfile
        fields = ["id", "name", "user_id", "species", *DETAIL_FIELDS, "photo"]


class _DetailMixin(serializers.ModelSerializer):
    """Các trường chi tiết đều không bắt buộc, gửi null để xóa giá trị cũ."""

    def validate_birth_date(self, v):
        return _not_future(v)

    def validate_last_vaccination(self, v):
        return _not_future(v)

    def validate_weight_kg(self, v):
        if v is not None and not (0 <= v <= 100):
            raise serializers.ValidationError("Cân nặng phải từ 0 đến 100 kg")
        return v

    def validate_photo(self, v):
        if v in (None, ""):
            return None
        if len(v) > MAX_PHOTO_CHARS:
            raise serializers.ValidationError("Ảnh quá lớn")
        m = _PHOTO_RE.match(v)
        if not m:
            raise serializers.ValidationError("Ảnh phải là JPEG, PNG hoặc WEBP")
        try:
            base64.b64decode(m.group(2), validate=True)
        except (binascii.Error, ValueError):
            raise serializers.ValidationError("Ảnh không hợp lệ")
        return v

_EXAMPLE = {
    "name": "Bông",
    "user_id": 1,
    "species": "rabbit",
    "breed": "Netherland Dwarf",
    "gender": "female",
    "color": "trắng",
    "birth_date": "2025-06-01",
    "weight_kg": 1.5,
    "health_notes": "Khỏe mạnh",
    "last_vaccination": "2026-10-01",
    "next_checkup": "2027-04-01",
}

_OPTIONAL = {f: {"required": False, "allow_null": True} for f in DETAIL_FIELDS + ["species", "photo"]}


class PetOwnerUpdateSerializer(_DetailMixin):
    """Chủ nuôi sửa hồ sơ bé của mình: không đổi được user_id."""

    class Meta:
        model = PetProfile
        fields = ["id", "name", "user_id", "species", *DETAIL_FIELDS, "photo"]
        read_only_fields = ["id", "user_id"]
        extra_kwargs = _OPTIONAL
        swagger_schema_fields = {"example": {k: v for k, v in _EXAMPLE.items() if k != "user_id"}}


class PetAdminSerializer(_DetailMixin):
    """Admin tạo hoặc sửa: bắt buộc name và user_id."""

    class Meta:
        model = PetProfile
        fields = ["id", "name", "user_id", "species", *DETAIL_FIELDS, "photo"]
        read_only_fields = ["id"]
        extra_kwargs = _OPTIONAL
        swagger_schema_fields = {"example": _EXAMPLE}