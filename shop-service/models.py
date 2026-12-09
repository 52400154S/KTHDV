from datetime import datetime

from sqlalchemy import Boolean, Column, DateTime, ForeignKey, Integer, String, Text, UniqueConstraint

from database import Base


class Product(Base):
    __tablename__ = "products"
    id = Column(Integer, primary_key=True, index=True)
    name = Column(String(120), nullable=False)
    description = Column(String(300), nullable=True)
    category = Column(String(30), nullable=False, default="other")  # food | toy | care | accessory | other
    emoji = Column(String(8), nullable=True)
    image = Column(Text, nullable=True)       # đường dẫn /assets/products/... hoặc data URL do admin tải lên
    price = Column(Integer, nullable=False)   # đồng (VND), số nguyên
    stock = Column(Integer, nullable=False, default=0)
    active = Column(Boolean, nullable=False, default=True)


class CartItem(Base):
    __tablename__ = "cart_items"
    __table_args__ = (UniqueConstraint("user_id", "product_id", name="uq_cart_user_product"),)
    id = Column(Integer, primary_key=True)
    user_id = Column(Integer, nullable=False, index=True)
    product_id = Column(Integer, ForeignKey("products.id"), nullable=False)
    quantity = Column(Integer, nullable=False)


class Order(Base):
    __tablename__ = "orders"
    id = Column(Integer, primary_key=True)
    user_id = Column(Integer, nullable=False, index=True)
    pet_profile_id = Column(Integer, nullable=False)
    bill_id = Column(Integer, nullable=False)   # hóa đơn tạo bên Billing Service
    total = Column(Integer, nullable=False)
    created_at = Column(DateTime, nullable=False, default=datetime.utcnow)


class OrderItem(Base):
    __tablename__ = "order_items"
    id = Column(Integer, primary_key=True)
    order_id = Column(Integer, ForeignKey("orders.id"), nullable=False, index=True)
    product_id = Column(Integer, nullable=False)
    name = Column(String(120), nullable=False)   # lưu lại tên/giá lúc mua
    unit_price = Column(Integer, nullable=False)
    quantity = Column(Integer, nullable=False)