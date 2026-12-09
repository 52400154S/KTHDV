# Trâm - User Service (FastAPI gọi sang service thật Node.js cổng 3001)
# Chạy (đứng ở thư mục pawpay): python -m uvicorn main_tram:app --port 8001 --reload
# Mở: http://localhost:8001/docs

import json
import urllib.error
import urllib.parse
import urllib.request
from typing import Optional

from fastapi import Depends, FastAPI, HTTPException
from fastapi.responses import JSONResponse
from fastapi.security import OAuth2PasswordBearer, OAuth2PasswordRequestForm
from pydantic import BaseModel

USER_URL = "http://localhost:3001"   # User Service thật (Trâm) - dùng để đăng nhập lấy vé
SERVICE_URL = "http://localhost:3001"  # User Service thật

app = FastAPI(title="User Service - Trâm", description="Gọi sang User Service thật (Node.js, cổng 3001). Dữ liệu khớp với web PawPay. Bấm Authorize, đăng nhập admin / admin123.")

# Nút Authorize trên trang /docs: nhập username + password, FastAPI tự gọi /login để lấy vé
oauth2 = OAuth2PasswordBearer(tokenUrl="login")

# Không dùng proxy hệ thống khi gọi localhost
_opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))


def send(method, url, token=None, body=None):
    """Gọi sang service thật, trả về (mã trạng thái, nội dung JSON)."""
    data = None if body is None else json.dumps(body).encode("utf-8")
    req = urllib.request.Request(url, data=data, method=method)
    req.add_header("Content-Type", "application/json")
    if token:
        req.add_header("Authorization", "Bearer " + token)
    try:
        with _opener.open(req, timeout=15) as r:
            status, raw = r.status, r.read()
    except urllib.error.HTTPError as e:
        status, raw = e.code, e.read()
    except urllib.error.URLError:
        raise HTTPException(503, "Không kết nối được " + url + " - service thật chưa chạy")
    try:
        content = json.loads(raw) if raw else None
    except ValueError:
        content = {"message": raw.decode("utf-8", "replace")}
    return status, content


def forward(method, url, token=None, body=None):
    """Gọi service thật và trả nguyên kết quả (mã trạng thái + dữ liệu) ra trang /docs."""
    status, content = send(method, url, token, body)
    return JSONResponse(status_code=status, content=content)


@app.post("/login", tags=["Đăng nhập"], summary="Đăng nhập lấy vé (nút Authorize dùng API này)")
def login(form: OAuth2PasswordRequestForm = Depends()):
    status, content = send("POST", USER_URL + "/auth/login",
                           body={"username": form.username, "password": form.password})
    if status != 200:
        raise HTTPException(status, (content or {}).get("message", "Đăng nhập thất bại"))
    return {"access_token": content["data"]["token"], "token_type": "bearer"}


class UserCreate(BaseModel):
    username: str
    password: str
    full_name: str
    phone: Optional[str] = None
    email: Optional[str] = None
    balance: int = 0
    role: str = "user"


class UserUpdate(BaseModel):
    username: Optional[str] = None
    password: Optional[str] = None
    full_name: Optional[str] = None
    phone: Optional[str] = None
    email: Optional[str] = None
    balance: Optional[int] = None
    role: Optional[str] = None


class Amount(BaseModel):
    amount: int


@app.get("/users/me", tags=["Người dùng"], summary="Thông tin người đang đăng nhập")
def me(token: str = Depends(oauth2)):
    return forward("GET", SERVICE_URL + "/users/me", token)


@app.get("/admin/users", tags=["Người dùng"], summary="Xem danh sách người dùng (admin)")
def list_users(token: str = Depends(oauth2)):
    return forward("GET", SERVICE_URL + "/admin/users", token)


@app.get("/admin/users/{user_id}", tags=["Người dùng"], summary="Xem 1 người dùng (admin)")
def get_user(user_id: int, token: str = Depends(oauth2)):
    return forward("GET", f"{SERVICE_URL}/admin/users/{user_id}", token)


@app.post("/admin/users", tags=["Người dùng"], summary="Thêm người dùng (admin)")
def create_user(user: UserCreate, token: str = Depends(oauth2)):
    return forward("POST", SERVICE_URL + "/admin/users", token, user.model_dump(exclude_none=True))


@app.put("/admin/users/{user_id}", tags=["Người dùng"], summary="Sửa người dùng (admin) - trường nào bỏ trống thì giữ nguyên")
def update_user(user_id: int, user: UserUpdate, token: str = Depends(oauth2)):
    return forward("PUT", f"{SERVICE_URL}/admin/users/{user_id}", token, user.model_dump(exclude_none=True))


@app.delete("/admin/users/{user_id}", tags=["Người dùng"], summary="Xóa người dùng (admin)")
def delete_user(user_id: int, token: str = Depends(oauth2)):
    return forward("DELETE", f"{SERVICE_URL}/admin/users/{user_id}", token)


@app.post("/users/{user_id}/deduct", tags=["Số dư"], summary="Trừ số dư (admin, Payment dùng khi thanh toán)")
def deduct(user_id: int, body: Amount, token: str = Depends(oauth2)):
    return forward("POST", f"{SERVICE_URL}/users/{user_id}/deduct", token, body.model_dump())


@app.post("/users/{user_id}/refund", tags=["Số dư"], summary="Hoàn số dư (admin, dùng khi thanh toán lỗi)")
def refund(user_id: int, body: Amount, token: str = Depends(oauth2)):
    return forward("POST", f"{SERVICE_URL}/users/{user_id}/refund", token, body.model_dump())