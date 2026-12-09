# Nhã - Payment Service (FastAPI gọi sang service thật Go cổng 3004)
# Chạy (đứng ở thư mục pawpay): python -m uvicorn main_nha:app --port 8003 --reload
# Mở: http://localhost:8003/docs

import json
import urllib.error
import urllib.parse
import urllib.request

from fastapi import Depends, FastAPI, HTTPException
from fastapi.responses import JSONResponse
from fastapi.security import OAuth2PasswordBearer, OAuth2PasswordRequestForm
from pydantic import BaseModel

USER_URL = "http://localhost:3001"   # User Service thật (Trâm) - dùng để đăng nhập lấy vé
SERVICE_URL = "http://localhost:3004"  # Payment Service thật

app = FastAPI(title="Payment Service - Nhã", description="Gọi sang Payment Service thật (Go, cổng 3004). Dữ liệu khớp với web PawPay. Bấm Authorize, đăng nhập tram / 123456 để thanh toán; admin / admin123 để xem tất cả giao dịch.")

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


class PaymentCreate(BaseModel):
    bill_id: int
    pet_profile_id: int


class PaymentConfirm(BaseModel):
    otp: str


@app.get("/health", tags=["Thanh toán"], summary="Kiểm tra Payment Service còn chạy")
def health():
    return forward("GET", SERVICE_URL + "/health")


@app.post("/payments", tags=["Thanh toán"], summary="Tạo giao dịch (đang chờ) và gửi OTP qua email")
def create_payment(body: PaymentCreate, token: str = Depends(oauth2)):
    return forward("POST", SERVICE_URL + "/payments", token, body.model_dump())


@app.post("/payments/{transaction_id}/confirm", tags=["Thanh toán"], summary="Nhập OTP để xác nhận: trừ tiền + đánh dấu hóa đơn đã trả")
def confirm_payment(transaction_id: int, body: PaymentConfirm, token: str = Depends(oauth2)):
    return forward("POST", f"{SERVICE_URL}/payments/{transaction_id}/confirm", token, body.model_dump())


@app.get("/transactions", tags=["Lịch sử"], summary="Lịch sử giao dịch của người đang đăng nhập")
def my_transactions(token: str = Depends(oauth2)):
    return forward("GET", SERVICE_URL + "/transactions", token)


@app.get("/admin/transactions", tags=["Lịch sử"], summary="Tất cả giao dịch (admin)")
def all_transactions(token: str = Depends(oauth2)):
    return forward("GET", SERVICE_URL + "/admin/transactions", token)