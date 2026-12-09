from contextlib import asynccontextmanager
from typing import List

from fastapi import Depends, FastAPI, Form, HTTPException, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import HTMLResponse, JSONResponse, RedirectResponse
from fastapi.templating import Jinja2Templates
from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession
from starlette.exceptions import HTTPException as StarletteHTTPException

import models
import schemas
from auth import get_current_user, require_admin
from database import get_db, init_db


@asynccontextmanager
async def lifespan(app: FastAPI):
    await init_db()
    yield


app = FastAPI(title="Pet Profile Service", version="1.0.0", lifespan=lifespan)
templates = Jinja2Templates(directory="templates")


# ============================================================
#  Chuẩn hóa lỗi: LUÔN trả {"message": "..."} theo quy ước chung
# ============================================================

@app.exception_handler(StarletteHTTPException)   # bắt cả lỗi 404/405 do không có route, để luôn trả {"message": ...}
async def http_exception_handler(request: Request, exc: StarletteHTTPException):
    return JSONResponse(status_code=exc.status_code, content={"message": exc.detail})


@app.exception_handler(RequestValidationError)
async def validation_exception_handler(request: Request, exc: RequestValidationError):
    return JSONResponse(status_code=400, content={"message": "Dữ liệu gửi lên không hợp lệ"})


# ============================================================
#  REST API — port 3002, dùng cho Gateway và các service khác gọi
#  Theo đúng hợp đồng API: /pets/{code}, /pets, /pets/{id}
# ============================================================

async def _owned_pet(db: AsyncSession, pet_id: int, user: dict) -> models.PetProfile:
    """Lấy hồ sơ của bé; chỉ chủ nuôi hoặc admin được dùng (khác thì 403)."""
    pet = await db.get(models.PetProfile, pet_id)
    if not pet:
        raise HTTPException(status_code=404, detail="Không tìm thấy hồ sơ thú cưng")
    if user.get("role") != "admin" and pet.user_id != user.get("user_id"):
        raise HTTPException(status_code=403, detail="Bạn không phải chủ nuôi của bé này")
    return pet


# Các route /pets/mine... phải khai báo TRƯỚC /pets/{code}, nếu không "mine" bị hiểu là một mã hồ sơ.

@app.get("/pets/mine", response_model=List[schemas.PetProfileFull])
async def my_pets(db: AsyncSession = Depends(get_db), user: dict = Depends(get_current_user)):
    """Hồ sơ đầy đủ các bé của chính người đang đăng nhập (lọc theo user_id trong token)."""
    result = await db.scalars(
        select(models.PetProfile).where(models.PetProfile.user_id == user.get("user_id")).order_by(models.PetProfile.id)
    )
    return result.all()


@app.get("/pets/mine/{pet_id}", response_model=schemas.PetProfileFull)
async def my_pet_detail(pet_id: int, db: AsyncSession = Depends(get_db), user: dict = Depends(get_current_user)):
    """Hồ sơ chi tiết của một bé: chỉ chủ nuôi hoặc admin xem được."""
    return await _owned_pet(db, pet_id, user)


@app.put("/pets/mine/{pet_id}", response_model=schemas.PetProfileFull)
async def update_my_pet(pet_id: int, data: schemas.PetSelfUpdate, db: AsyncSession = Depends(get_db),
                        user: dict = Depends(get_current_user)):
    """Chủ nuôi (hoặc admin) sửa hồ sơ bé: tên, loài và các trường chi tiết. Không đổi được chủ nuôi."""
    pet = await _owned_pet(db, pet_id, user)
    # Trường nào client gửi lên (kể cả null = xóa) thì cập nhật; trường không gửi thì giữ nguyên
    for field in data.model_fields_set:
        setattr(pet, field, getattr(data, field))
    await db.commit()
    await db.refresh(pet)
    return pet


@app.get("/pets/{code}", response_model=schemas.PetProfileOut)
async def get_pet_by_code(code: str, db: AsyncSession = Depends(get_db), user: dict = Depends(get_current_user)):
    """Tra cứu 1 hồ sơ theo mã (hiện dùng id làm code). Cần token hợp lệ, không cần admin."""
    try:
        pet_id = int(code)
    except ValueError:
        raise HTTPException(status_code=404, detail="Không tìm thấy hồ sơ thú cưng")

    pet = await db.get(models.PetProfile, pet_id)
    if not pet:
        raise HTTPException(status_code=404, detail="Không tìm thấy hồ sơ thú cưng")
    return pet


@app.get("/pets", response_model=List[schemas.PetProfileFull])
async def list_pets(db: AsyncSession = Depends(get_db), user: dict = Depends(require_admin)):
    """Danh sách toàn bộ hồ sơ thú cưng — chỉ admin."""
    return (await db.scalars(select(models.PetProfile))).all()


@app.post("/pets", response_model=schemas.PetProfileFull, status_code=201)
async def create_pet(pet: schemas.PetProfileCreate, db: AsyncSession = Depends(get_db), user: dict = Depends(require_admin)):
    """Tạo mới hồ sơ thú cưng — chỉ admin."""
    db_pet = models.PetProfile(**pet.model_dump())
    db.add(db_pet)
    await db.commit()
    await db.refresh(db_pet)
    return db_pet


@app.put("/pets/{pet_id}", response_model=schemas.PetProfileFull)
async def update_pet(pet_id: int, pet_update: schemas.PetProfileUpdate, db: AsyncSession = Depends(get_db), user: dict = Depends(require_admin)):
    """Cập nhật hồ sơ thú cưng — chỉ admin."""
    pet = await db.get(models.PetProfile, pet_id)
    if not pet:
        raise HTTPException(status_code=404, detail="Không tìm thấy hồ sơ thú cưng")
    pet.name = pet_update.name
    pet.user_id = pet_update.user_id
    if pet_update.species is not None:
        pet.species = pet_update.species
    # Các trường chi tiết: trường nào gửi lên thì cập nhật (null = xóa)
    for field in pet_update.model_fields_set - {"name", "user_id", "species"}:
        setattr(pet, field, getattr(pet_update, field))
    await db.commit()
    await db.refresh(pet)
    return pet


@app.delete("/pets/{pet_id}", status_code=200)
async def delete_pet(pet_id: int, db: AsyncSession = Depends(get_db), user: dict = Depends(require_admin)):
    """Xóa hồ sơ thú cưng — chỉ admin. Trả 200 theo đúng hợp đồng (không phải 204)."""
    pet = await db.get(models.PetProfile, pet_id)
    if not pet:
        raise HTTPException(status_code=404, detail="Không tìm thấy hồ sơ thú cưng")
    await db.delete(pet)
    await db.commit()
    return {"message": "Đã xóa hồ sơ thú cưng"}


# ============================================================
#  Trang Admin web — công cụ riêng để Nhung tự quản lý/test dữ liệu
#  (không nằm trong hợp đồng API, không cần JWT, chỉ chạy nội bộ)
# ============================================================

@app.get("/admin/pets", response_class=HTMLResponse)
async def admin_list(request: Request, db: AsyncSession = Depends(get_db)):
    pets = (await db.scalars(select(models.PetProfile).order_by(models.PetProfile.id.desc()))).all()
    return templates.TemplateResponse("admin.html", {"request": request, "pets": pets})


@app.post("/admin/pets")
async def admin_create(name: str = Form(...), user_id: int = Form(...), db: AsyncSession = Depends(get_db)):
    db_pet = models.PetProfile(name=name, user_id=user_id)
    db.add(db_pet)
    await db.commit()
    return RedirectResponse(url="/admin/pets", status_code=303)


@app.get("/admin/pets/{pet_id}/edit", response_class=HTMLResponse)
async def admin_edit_form(pet_id: int, request: Request, db: AsyncSession = Depends(get_db)):
    pet = await db.get(models.PetProfile, pet_id)
    if not pet:
        raise HTTPException(status_code=404, detail="Không tìm thấy hồ sơ thú cưng")
    return templates.TemplateResponse("edit.html", {"request": request, "pet": pet})


@app.post("/admin/pets/{pet_id}/edit")
async def admin_edit(pet_id: int, name: str = Form(...), user_id: int = Form(...), db: AsyncSession = Depends(get_db)):
    pet = await db.get(models.PetProfile, pet_id)
    if not pet:
        raise HTTPException(status_code=404, detail="Không tìm thấy hồ sơ thú cưng")
    pet.name = name
    pet.user_id = user_id
    await db.commit()
    return RedirectResponse(url="/admin/pets", status_code=303)


@app.post("/admin/pets/{pet_id}/delete")
async def admin_delete(pet_id: int, db: AsyncSession = Depends(get_db)):
    pet = await db.get(models.PetProfile, pet_id)
    if pet:
        await db.delete(pet)
        await db.commit()
    return RedirectResponse(url="/admin/pets", status_code=303)