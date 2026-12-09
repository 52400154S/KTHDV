# Thịnh - OTP Service (FastAPI gọi sang service thật C# cổng 3005)
# Chạy (đứng ở thư mục pawpay): python -m uvicorn main_thinh:app --port 8004 --reload
# Mở: http://localhost:8004/docs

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
SERVICE_URL = "http://localhost:3005"  # OTP Service thật

app = FastAPI(title="OTP Service - Thịnh", description="Gọi sang OTP Service thật (C#, cổng 3005). Bấm Authorize, đăng nhập admin / admin123.")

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


class OtpGenerate(BaseModel):
    transaction_id: str
    email: str


class OtpVerify(BaseModel):
    transaction_id: str
    code: str


class SuccessMail(BaseModel):
    email: str
    transaction_id: str
    bill_id: Optional[str] = None
    amount: Optional[int] = None


@app.get("/health", tags=["OTP"], summary="Trạng thái OTP Service (gửi email thật hay in ra màn hình)")
def health():
    return forward("GET", SERVICE_URL + "/health")


@app.post("/otp/generate", tags=["OTP"], summary="Sinh mã OTP 6 số và gửi email (admin)")
def generate(body: OtpGenerate, token: str = Depends(oauth2)):
    return forward("POST", SERVICE_URL + "/otp/generate", token, body.model_dump())


@app.post("/otp/verify", tags=["OTP"], summary="Kiểm tra mã OTP (admin)")
def verify(body: OtpVerify, token: str = Depends(oauth2)):
    return forward("POST", SERVICE_URL + "/otp/verify", token, body.model_dump())


@app.post("/notifications/success", tags=["Thông báo"], summary="Gửi email báo thanh toán thành công (admin)")
def success_mail(body: SuccessMail, token: str = Depends(oauth2)):
    return forward("POST", SERVICE_URL + "/notifications/success", token, body.model_dump(exclude_none=True))


@app.get("/admin/otp-logs", tags=["OTP"], summary="Xem các mã OTP đã sinh (admin)")
def otp_logs(token: str = Depends(oauth2)):
    return forward("GET", SERVICE_URL + "/admin/otp-logs", token)