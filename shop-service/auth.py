import os

import jwt
from fastapi import Depends, HTTPException
from fastapi.security import HTTPAuthorizationCredentials, HTTPBearer

JWT_SECRET = os.environ.get("JWT_SECRET", "pawpay_dev_secret_2026")
JWT_ALGORITHM = "HS256"

# HTTPBearer giúp trang /docs có nút "Authorize" để dán token
bearer_scheme = HTTPBearer(auto_error=False)


async def get_current_user(credentials: HTTPAuthorizationCredentials = Depends(bearer_scheme)):
    """Dependency: bắt buộc có Bearer token hợp lệ. Trả về payload {user_id, role}."""
    if credentials is None:
        raise HTTPException(status_code=401, detail="Chưa đăng nhập hoặc thiếu token")

    token = credentials.credentials
    try:
        payload = jwt.decode(token, JWT_SECRET, algorithms=[JWT_ALGORITHM])
    except jwt.ExpiredSignatureError:
        raise HTTPException(status_code=401, detail="Token đã hết hạn")
    except jwt.InvalidTokenError:
        raise HTTPException(status_code=401, detail="Token không hợp lệ")

    return payload


async def require_admin(user: dict = Depends(get_current_user)):
    """Dependency: bắt buộc role = admin, dùng cho API thêm/sửa/xóa/liệt kê."""
    if user.get("role") != "admin":
        raise HTTPException(status_code=403, detail="Không đủ quyền truy cập (cần role admin)")
    return user