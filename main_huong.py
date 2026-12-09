# Hương - Gateway (FastAPI gom dữ liệu từ các service thật)
# Chạy (đứng ở thư mục pawpay): python -m uvicorn main_huong:app --port 8005 --reload
# Mở: http://localhost:8005/docs

import json
import urllib.error
import urllib.parse
import urllib.request

from fastapi import Depends, FastAPI, HTTPException
from fastapi.responses import JSONResponse
from fastapi.security import OAuth2PasswordBearer, OAuth2PasswordRequestForm
from pydantic import BaseModel

USER_URL = "http://localhost:3001"   # User Service thật (Trâm) - dùng để đăng nhập lấy vé
PET_URL = "http://localhost:3002"      # Nhung
BILLING_URL = "http://localhost:3003"  # Sang
PAYMENT_URL = "http://localhost:3004"  # Nhã
OTP_URL = "http://localhost:3005"      # Thịnh
WEB_URL = "http://localhost:8000"      # Gateway PHP + trang web

app = FastAPI(title="Gateway - Hương", description="Làm việc như Gateway: gom dữ liệu từ các service thật. Dữ liệu khớp với web PawPay. Bấm Authorize, đăng nhập tram / 123456.")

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


class Amount(BaseModel):
    amount: int


def unwrap(content):
    """User Service trả {success, data}; lấy phần data."""
    if isinstance(content, dict) and "data" in content:
        return content["data"]
    return content


@app.get("/services/status", tags=["Gateway"], summary="Kiểm tra 6 phần của hệ thống đang bật hay tắt")
def services_status():
    checks = {
        "Gateway + Web (Hương) 8000": WEB_URL + "/",
        "User (Trâm) 3001": USER_URL + "/users/me",
        "Pet (Nhung) 3002": PET_URL + "/openapi.json",
        "Billing (Sang) 3003": BILLING_URL + "/bills",
        "Payment (Nhã) 3004": PAYMENT_URL + "/health",
        "OTP (Thịnh) 3005": OTP_URL + "/health",
    }
    result = {}
    for name, url in checks.items():
        try:
            send("GET", url)
            result[name] = "đang chạy"
        except HTTPException:
            result[name] = "đang tắt"
    return result


@app.get("/lookup/{pet_code}", tags=["Gateway"], summary="Tra cứu: gom người nộp (User) + thú cưng (Pet) + hóa đơn chưa trả (Billing)")
def lookup(pet_code: int, token: str = Depends(oauth2)):
    st, payer = send("GET", USER_URL + "/users/me", token)
    if st != 200:
        return JSONResponse(status_code=st, content=payer)
    st, pet = send("GET", f"{PET_URL}/pets/{pet_code}", token)
    if st != 200:
        return JSONResponse(status_code=st, content=pet)
    query = urllib.parse.urlencode({"pet_profile_id": pet_code, "status": "unpaid"})
    st, bills = send("GET", BILLING_URL + "/bills?" + query, token)
    if st != 200:
        return JSONResponse(status_code=st, content=bills)
    payer = unwrap(payer)
    return {
        "nguoi_nop": {k: payer.get(k) for k in ("full_name", "phone", "email", "balance")},
        "thu_cung": pet,
        "hoa_don_chua_tra": bills,
    }


@app.post("/topup", tags=["Nạp tiền"], summary="Nạp tiền mô phỏng (10.000 đến 10.000.000 đ)")
def topup(body: Amount, token: str = Depends(oauth2)):
    return forward("POST", USER_URL + "/users/me/topup", token, body.model_dump())


@app.get("/topups", tags=["Nạp tiền"], summary="Lịch sử 20 lần nạp gần nhất")
def topups(token: str = Depends(oauth2)):
    return forward("GET", USER_URL + "/users/me/topups", token)


@app.get("/history", tags=["Lịch sử"], summary="Lịch sử giao dịch thanh toán (lấy từ Payment)")
def history(token: str = Depends(oauth2)):
    return forward("GET", PAYMENT_URL + "/transactions", token)