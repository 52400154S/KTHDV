import os
import time
from collections import defaultdict
from contextlib import asynccontextmanager
from typing import List

import httpx
import jwt
from fastapi import Depends, FastAPI, HTTPException, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse
from sqlalchemy import delete, func, select, text, update
from sqlalchemy.ext.asyncio import AsyncSession

import models
import schemas
from auth import JWT_ALGORITHM, JWT_SECRET, get_current_user, require_admin
from database import Base, SessionLocal, engine, get_db

PET_URL = os.environ.get("PET_URL", "http://localhost:3002")
BILLING_URL = os.environ.get("BILLING_URL", "http://localhost:3003")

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


@asynccontextmanager
async def lifespan(app: FastAPI):
    async with engine.begin() as conn:
        await conn.run_sync(Base.metadata.create_all)
        # CSDL cũ chưa có cột image thì thêm vào, không mất dữ liệu
        cols = [row[1] for row in (await conn.execute(text("PRAGMA table_info(products)"))).all()]
        if "image" not in cols:
            await conn.execute(text("ALTER TABLE products ADD COLUMN image TEXT"))
    async with SessionLocal() as db:
        # Lần đầu chạy: nạp sản phẩm mẫu
        if (await db.scalar(select(func.count(models.Product.id)))) == 0:
            for name, desc, cat, emoji, price, stock, image in SEED_PRODUCTS:
                db.add(models.Product(name=name, description=desc, category=cat, emoji=emoji, price=price, stock=stock, image=image))
        else:
            # Sản phẩm mẫu đã có từ trước mà chưa có ảnh thì gắn ảnh minh họa
            for name, _d, _c, _e, _p, _s, image in SEED_PRODUCTS:
                await db.execute(update(models.Product).where(models.Product.name == name, models.Product.image.is_(None)).values(image=image))
        await db.commit()
    yield


app = FastAPI(title="Shop Service", version="1.0.0", lifespan=lifespan)


@app.exception_handler(HTTPException)
async def http_exception_handler(request: Request, exc: HTTPException):
    return JSONResponse(status_code=exc.status_code, content={"message": exc.detail})


@app.exception_handler(RequestValidationError)
async def validation_exception_handler(request: Request, exc: RequestValidationError):
    return JSONResponse(status_code=400, content={"message": "Dữ liệu gửi lên không hợp lệ"})


def _service_token() -> str:
    """Token nội bộ (role admin) để Shop gọi Billing tạo hóa đơn.
    Billing chỉ cho admin tạo hóa đơn, còn người dùng thường thì không. Hai service dùng chung JWT_SECRET."""
    return jwt.encode(
        {"user_id": 0, "role": "admin", "svc": "shop", "exp": int(time.time()) + 60},
        JWT_SECRET, algorithm=JWT_ALGORITHM,
    )


# ============================================================
#  Sản phẩm
# ============================================================

@app.get("/products", response_model=List[schemas.ProductOut])
async def list_products(db: AsyncSession = Depends(get_db), user: dict = Depends(get_current_user)):
    """Người dùng thường chỉ thấy sản phẩm đang bán; admin thấy tất cả."""
    q = select(models.Product).order_by(models.Product.id)
    if user.get("role") != "admin":
        q = q.where(models.Product.active.is_(True))
    return (await db.scalars(q)).all()


@app.post("/products", response_model=schemas.ProductOut, status_code=201)
async def create_product(data: schemas.ProductCreate, db: AsyncSession = Depends(get_db), user: dict = Depends(require_admin)):
    p = models.Product(**data.model_dump())
    db.add(p)
    await db.commit()
    await db.refresh(p)
    return p


@app.put("/products/{product_id}", response_model=schemas.ProductOut)
async def update_product(product_id: int, data: schemas.ProductUpdate, db: AsyncSession = Depends(get_db), user: dict = Depends(require_admin)):
    p = await db.get(models.Product, product_id)
    if not p:
        raise HTTPException(404, "Không tìm thấy sản phẩm")
    # Chỉ cập nhật các trường được gửi lên (không gửi image thì giữ nguyên ảnh cũ)
    for k in data.model_fields_set:
        setattr(p, k, getattr(data, k))
    await db.commit()
    await db.refresh(p)
    return p


@app.delete("/products/{product_id}")
async def delete_product(product_id: int, db: AsyncSession = Depends(get_db), user: dict = Depends(require_admin)):
    p = await db.get(models.Product, product_id)
    if not p:
        raise HTTPException(404, "Không tìm thấy sản phẩm")
    # Sản phẩm đã có trong đơn hàng cũ vẫn giữ tên/giá trong order_items, nên xóa được.
    await db.execute(delete(models.CartItem).where(models.CartItem.product_id == product_id))
    await db.delete(p)
    await db.commit()
    return {"message": "Đã xóa sản phẩm"}


# ============================================================
#  Giỏ hàng (lưu theo user_id trong token)
# ============================================================

async def _build_cart(db: AsyncSession, user_id: int) -> schemas.CartOut:
    rows = (await db.execute(
        select(models.CartItem, models.Product)
        .join(models.Product, models.Product.id == models.CartItem.product_id)
        .where(models.CartItem.user_id == user_id)
        .order_by(models.CartItem.id)
    )).all()
    items = [
        schemas.CartLine(product=schemas.ProductOut.model_validate(p), quantity=c.quantity, subtotal=p.price * c.quantity)
        for c, p in rows
    ]
    return schemas.CartOut(items=items, total=sum(i.subtotal for i in items), count=sum(i.quantity for i in items))


@app.get("/cart", response_model=schemas.CartOut)
async def get_cart(db: AsyncSession = Depends(get_db), user: dict = Depends(get_current_user)):
    return await _build_cart(db, user["user_id"])


@app.post("/cart/items", response_model=schemas.CartOut)
async def add_to_cart(data: schemas.CartAdd, db: AsyncSession = Depends(get_db), user: dict = Depends(get_current_user)):
    p = await db.get(models.Product, data.product_id)
    if not p or not p.active:
        raise HTTPException(404, "Sản phẩm không tồn tại hoặc đã ngừng bán")
    uid = user["user_id"]
    item = await db.scalar(select(models.CartItem).where(models.CartItem.user_id == uid, models.CartItem.product_id == p.id))
    new_qty = (item.quantity if item else 0) + data.quantity
    if new_qty > p.stock:
        raise HTTPException(409, f"Chỉ còn {p.stock} sản phẩm \"{p.name}\" trong kho")
    if item:
        item.quantity = new_qty
    else:
        db.add(models.CartItem(user_id=uid, product_id=p.id, quantity=new_qty))
    await db.commit()
    return await _build_cart(db, uid)


@app.put("/cart/items/{product_id}", response_model=schemas.CartOut)
async def set_cart_quantity(product_id: int, data: schemas.CartSet, db: AsyncSession = Depends(get_db), user: dict = Depends(get_current_user)):
    uid = user["user_id"]
    item = await db.scalar(select(models.CartItem).where(models.CartItem.user_id == uid, models.CartItem.product_id == product_id))
    if not item:
        raise HTTPException(404, "Sản phẩm không có trong giỏ")
    p = await db.get(models.Product, product_id)
    if not p or data.quantity > p.stock:
        raise HTTPException(409, f"Chỉ còn {p.stock if p else 0} sản phẩm trong kho")
    item.quantity = data.quantity
    await db.commit()
    return await _build_cart(db, uid)


@app.delete("/cart/items/{product_id}", response_model=schemas.CartOut)
async def remove_from_cart(product_id: int, db: AsyncSession = Depends(get_db), user: dict = Depends(get_current_user)):
    uid = user["user_id"]
    await db.execute(delete(models.CartItem).where(models.CartItem.user_id == uid, models.CartItem.product_id == product_id))
    await db.commit()
    return await _build_cart(db, uid)


# ============================================================
#  Thanh toán giỏ hàng: tạo đơn + hóa đơn Billing (trả tiền qua luồng OTP có sẵn)
# ============================================================

@app.post("/checkout", response_model=schemas.OrderOut, status_code=201)
async def checkout(data: schemas.CheckoutIn, request: Request, db: AsyncSession = Depends(get_db), user: dict = Depends(get_current_user)):
    uid = user["user_id"]
    auth_header = request.headers.get("Authorization", "")

    cart_rows = (await db.execute(
        select(models.CartItem, models.Product)
        .join(models.Product, models.Product.id == models.CartItem.product_id)
        .where(models.CartItem.user_id == uid)
        .order_by(models.CartItem.id)
    )).all()
    if not cart_rows:
        raise HTTPException(400, "Giỏ hàng đang trống")

    async with httpx.AsyncClient(timeout=10) as client:
        # 1. Bé phải là thú cưng CỦA CHÍNH người mua
        try:
            r = await client.get(f"{PET_URL}/pets/mine", headers={"Authorization": auth_header})
        except httpx.HTTPError:
            raise HTTPException(503, "Không kết nối được Pet Service")
        if r.status_code != 200:
            raise HTTPException(r.status_code if r.status_code < 500 else 502, "Không kiểm tra được hồ sơ thú cưng")
        if data.pet_profile_id not in {p["id"] for p in r.json()}:
            raise HTTPException(403, "Hồ sơ thú cưng này không thuộc về bạn")

        # 2. Trừ kho nguyên tử: UPDATE ... WHERE stock >= qty. Hai người mua cùng lúc thì chỉ một người thắng món cuối cùng.
        try:
            for c, p in cart_rows:
                res = await db.execute(
                    update(models.Product)
                    .where(models.Product.id == p.id, models.Product.active.is_(True), models.Product.stock >= c.quantity)
                    .values(stock=models.Product.stock - c.quantity)
                )
                if res.rowcount != 1:
                    raise HTTPException(409, f"\"{p.name}\" không đủ hàng hoặc đã ngừng bán")

            total = sum(p.price * c.quantity for c, p in cart_rows)
            summary = ", ".join(f"{p.name} x{c.quantity}" for c, p in cart_rows)
            if len(summary) > 120:
                summary = summary[:117] + "..."

            # 3. Tạo hóa đơn bên Billing (nếu lỗi thì rollback kho)
            try:
                br = await client.post(
                    f"{BILLING_URL}/bills",
                    headers={"Authorization": f"Bearer {_service_token()}"},
                    json={"pet_profile_id": data.pet_profile_id, "service_type": f"Cửa hàng: {summary}", "amount": total},
                )
            except httpx.HTTPError:
                raise HTTPException(503, "Không kết nối được Billing Service")
            if br.status_code != 201:
                raise HTTPException(502, "Billing Service không tạo được hóa đơn")
            bill_id = br.json()["id"]

            order = models.Order(user_id=uid, pet_profile_id=data.pet_profile_id, bill_id=bill_id, total=total)
            db.add(order)
            await db.flush()
            for c, p in cart_rows:
                db.add(models.OrderItem(order_id=order.id, product_id=p.id, name=p.name, unit_price=p.price, quantity=c.quantity))
            await db.execute(delete(models.CartItem).where(models.CartItem.user_id == uid))
            await db.commit()
        except HTTPException:
            await db.rollback()
            raise

    return await _order_out(order.id, db, auth_header)


# ============================================================
#  Đơn hàng của tôi (trạng thái lấy trực tiếp từ hóa đơn Billing)
# ============================================================

async def _bill_status(client: httpx.AsyncClient, bill_id: int, auth_header: str) -> str:
    try:
        r = await client.get(f"{BILLING_URL}/bills/{bill_id}", headers={"Authorization": auth_header})
        if r.status_code == 200:
            return str(r.json().get("status", "")).lower() or "unknown"
    except httpx.HTTPError:
        pass
    return "unknown"


async def _order_out(order_id: int, db: AsyncSession, auth_header: str) -> schemas.OrderOut:
    order = await db.get(models.Order, order_id)
    items = (await db.scalars(select(models.OrderItem).where(models.OrderItem.order_id == order_id))).all()
    async with httpx.AsyncClient(timeout=10) as client:
        status = await _bill_status(client, order.bill_id, auth_header)
    return schemas.OrderOut(
        id=order.id, pet_profile_id=order.pet_profile_id, bill_id=order.bill_id, total=order.total,
        created_at=order.created_at.isoformat(), status=status,
        items=[schemas.OrderItemOut.model_validate(i) for i in items],
    )


@app.get("/orders", response_model=List[schemas.OrderOut])
async def my_orders(request: Request, db: AsyncSession = Depends(get_db), user: dict = Depends(get_current_user)):
    auth_header = request.headers.get("Authorization", "")
    orders = (await db.scalars(
        select(models.Order).where(models.Order.user_id == user["user_id"]).order_by(models.Order.id.desc())
    )).all()
    by_order = defaultdict(list)
    if orders:
        rows = (await db.scalars(select(models.OrderItem).where(models.OrderItem.order_id.in_([o.id for o in orders])))).all()
        for i in rows:
            by_order[i.order_id].append(schemas.OrderItemOut.model_validate(i))
    out = []
    async with httpx.AsyncClient(timeout=10) as client:
        for o in orders:
            out.append(schemas.OrderOut(
                id=o.id, pet_profile_id=o.pet_profile_id, bill_id=o.bill_id, total=o.total,
                created_at=o.created_at.isoformat(), status=await _bill_status(client, o.bill_id, auth_header),
                items=by_order[o.id],
            ))
    return out