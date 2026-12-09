# Sang - Billing Service (FastAPI gọi sang service thật Java cổng 3003)
# Chạy (đứng ở thư mục pawpay): python -m uvicorn main_sang:app --port 8002 --reload
# Mở: http://localhost:8002/docs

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
SERVICE_URL = "http://localhost:3003"  # Billing Service thật

app = FastAPI(title="Billing Service - Sang", description="Gọi sang Billing Service thật (Java Spring Boot, cổng 3003). Dữ liệu khớp với web PawPay. Bấm Authorize, đăng nhập admin / admin123.")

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


class BillCreate(BaseModel):
    pet_profile_id: int
    service_type: str
    amount: int
    status: Optional[str] = None   # "unpaid" hoặc "paid", bỏ trống = unpaid


class BillUpdate(BaseModel):
    pet_profile_id: Optional[int] = None
    service_type: Optional[str] = None
    amount: Optional[int] = None
    status: Optional[str] = None


@app.get("/bills", tags=["Hóa đơn"], summary="Xem hóa đơn (lọc theo mã thú cưng / trạng thái; xem tất cả cần admin)")
def list_bills(pet_profile_id: Optional[int] = None, status: Optional[str] = None, token: str = Depends(oauth2)):
    params = {k: v for k, v in {"pet_profile_id": pet_profile_id, "status": status}.items() if v is not None}
    query = ("?" + urllib.parse.urlencode(params)) if params else ""
    return forward("GET", SERVICE_URL + "/bills" + query, token)


@app.get("/bills/{bill_id}", tags=["Hóa đơn"], summary="Xem 1 hóa đơn")
def get_bill(bill_id: int, token: str = Depends(oauth2)):
    return forward("GET", f"{SERVICE_URL}/bills/{bill_id}", token)


@app.post("/bills", tags=["Hóa đơn"], summary="Thêm hóa đơn (admin)")
def create_bill(bill: BillCreate, token: str = Depends(oauth2)):
    return forward("POST", SERVICE_URL + "/bills", token, bill.model_dump(exclude_none=True))


@app.put("/bills/{bill_id}", tags=["Hóa đơn"], summary="Sửa hóa đơn (admin) - trường nào bỏ trống thì giữ nguyên")
def update_bill(bill_id: int, bill: BillUpdate, token: str = Depends(oauth2)):
    return forward("PUT", f"{SERVICE_URL}/bills/{bill_id}", token, bill.model_dump(exclude_none=True))


@app.delete("/bills/{bill_id}", tags=["Hóa đơn"], summary="Xóa hóa đơn (admin)")
def delete_bill(bill_id: int, token: str = Depends(oauth2)):
    return forward("DELETE", f"{SERVICE_URL}/bills/{bill_id}", token)


@app.put("/bills/{bill_id}/pay", tags=["Hóa đơn"], summary="Đánh dấu đã thanh toán (Payment dùng; lần 2 báo lỗi 409)")
def pay_bill(bill_id: int, token: str = Depends(oauth2)):
    return forward("PUT", f"{SERVICE_URL}/bills/{bill_id}/pay", token)