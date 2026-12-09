import base64
import binascii
import re
from datetime import date
from typing import Literal, Optional

from pydantic import BaseModel, Field, field_validator

Species = Literal["dog", "cat", "rabbit", "hamster", "bird", "other"]
Gender = Literal["male", "female", "unknown"]


def _not_future(value: Optional[date], label: str) -> Optional[date]:
    if value is not None and value > date.today():
        raise ValueError(f"{label} không được ở tương lai")
    return value


class PetProfileBase(BaseModel):
    """Thông tin CÔNG KHAI: ai đã đăng nhập cũng tra cứu được (tên, loài)."""

    name: str = Field(..., min_length=1, max_length=100, description="Tên thú cưng")
    user_id: int = Field(..., description="ID chủ nuôi (bên User Service)")
    species: Optional[Species] = Field(
        None, description="Loài thú cưng (không bắt buộc), dùng để hiển thị hình minh họa"
    )


class PetDetail(BaseModel):
    """Hồ sơ chi tiết, chỉ chủ nuôi và admin xem hoặc sửa. Tất cả đều không bắt buộc."""

    breed: Optional[str] = Field(None, max_length=60, description="Giống")
    gender: Optional[Gender] = Field(None, description="Giới tính: male, female, unknown")
    color: Optional[str] = Field(None, max_length=40, description="Màu lông")
    birth_date: Optional[date] = Field(None, description="Ngày sinh (YYYY-MM-DD)")
    weight_kg: Optional[float] = Field(None, ge=0, le=100, description="Cân nặng (kg), từ 0 đến 100")
    health_notes: Optional[str] = Field(None, max_length=500, description="Ghi chú sức khỏe, dị ứng")
    last_vaccination: Optional[date] = Field(None, description="Lần tiêm phòng gần nhất")
    next_checkup: Optional[date] = Field(None, description="Lần khám tiếp theo")

    @field_validator("birth_date")
    @classmethod
    def _birth_not_future(cls, v):
        return _not_future(v, "Ngày sinh")

    @field_validator("last_vaccination")
    @classmethod
    def _vaccination_not_future(cls, v):
        return _not_future(v, "Ngày tiêm phòng gần nhất")


class PetProfileCreate(PetProfileBase, PetDetail):
    pass


class PetProfileUpdate(PetDetail):
    """Admin sửa: tên, chủ nuôi, loài và các trường chi tiết (trường nào gửi lên thì cập nhật)."""

    name: str
    user_id: int
    species: Optional[Species] = None


_PHOTO_RE = re.compile(r"^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$")
MAX_PHOTO_CHARS = 400_000  # khoảng 300KB, trình duyệt đã thu nhỏ ảnh về 480px trước khi gửi


class PetSelfUpdate(PetDetail):
    """Chủ nuôi sửa hồ sơ bé của mình: không được đổi chủ nuôi (user_id)."""

    name: str = Field(..., min_length=1, max_length=100)
    species: Optional[Species] = None
    photo: Optional[str] = Field(None, description="Ảnh dạng data URL (jpeg/png/webp), null để xóa ảnh")

    @field_validator("photo")
    @classmethod
    def _photo_ok(cls, v):
        if v is None or v == "":
            return None
        if len(v) > MAX_PHOTO_CHARS:
            raise ValueError("Ảnh quá lớn")
        m = _PHOTO_RE.match(v)
        if not m:
            raise ValueError("Ảnh phải là JPEG, PNG hoặc WEBP")
        try:
            base64.b64decode(m.group(2), validate=True)
        except (binascii.Error, ValueError):
            raise ValueError("Ảnh không hợp lệ")
        return v


class PetProfileOut(PetProfileBase):
    """Kết quả tra cứu công khai: id, tên, loài, chủ nuôi và ảnh đại diện."""

    id: int
    photo: Optional[str] = None

    class Config:
        from_attributes = True


class PetProfileFull(PetProfileOut, PetDetail):
    """Hồ sơ đầy đủ, trả cho chủ nuôi và admin."""

    class Config:
        from_attributes = True