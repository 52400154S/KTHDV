import base64
import binascii
import re
from typing import List, Literal, Optional

from pydantic import BaseModel, ConfigDict, Field, field_validator

Category = Literal["food", "toy", "care", "accessory", "other"]


_IMG_RE = re.compile(r"^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$")
_PATH_RE = re.compile(r"^/assets/products/[A-Za-z0-9_\-]+\.(svg|png|jpg|jpeg|webp)$")


class ProductBase(BaseModel):
    name: str = Field(min_length=1, max_length=120)
    description: Optional[str] = Field(default=None, max_length=300)
    category: Category = "other"
    emoji: Optional[str] = Field(default=None, max_length=8)
    image: Optional[str] = Field(default=None, description="Ảnh sản phẩm: đường dẫn /assets/products/... hoặc data URL")
    price: int = Field(gt=0, le=100_000_000)
    stock: int = Field(ge=0, le=100_000)
    active: bool = True


    @field_validator("image")
    @classmethod
    def _image_ok(cls, v):
        if v is None or v == "":
            return None
        if _PATH_RE.match(v):
            return v
        if len(v) > 400_000:
            raise ValueError("Ảnh quá lớn")
        m = _IMG_RE.match(v)
        if not m:
            raise ValueError("Ảnh phải là JPEG, PNG hoặc WEBP")
        try:
            base64.b64decode(m.group(2), validate=True)
        except (binascii.Error, ValueError):
            raise ValueError("Ảnh không hợp lệ")
        return v


class ProductCreate(ProductBase):
    pass


class ProductUpdate(ProductBase):
    pass


class ProductOut(ProductBase):
    model_config = ConfigDict(from_attributes=True)
    id: int


class CartAdd(BaseModel):
    product_id: int
    quantity: int = Field(default=1, ge=1, le=99)


class CartSet(BaseModel):
    quantity: int = Field(ge=1, le=99)


class CartLine(BaseModel):
    product: ProductOut
    quantity: int
    subtotal: int


class CartOut(BaseModel):
    items: List[CartLine]
    total: int
    count: int


class CheckoutIn(BaseModel):
    pet_profile_id: int = Field(gt=0)


class OrderItemOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    product_id: int
    name: str
    unit_price: int
    quantity: int


class OrderOut(BaseModel):
    id: int
    pet_profile_id: int
    bill_id: int
    total: int
    created_at: str
    status: str   # unpaid | paid | unknown
    items: List[OrderItemOut]