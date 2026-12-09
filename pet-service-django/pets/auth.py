"""Xác thực JWT dùng chung khóa với các service khác trong PawPay."""
import jwt
from django.conf import settings
from rest_framework.authentication import BaseAuthentication
from rest_framework.exceptions import AuthenticationFailed


class TokenUser:
    """Người dùng lấy từ token (không có bảng user trong service này)."""

    is_authenticated = True

    def __init__(self, payload):
        self.user_id = payload.get("user_id")
        self.role = payload.get("role")

    @property
    def is_admin(self):
        return self.role == "admin"


def decode_token(auth_header: str):
    """Trả về payload, hoặc ném AuthenticationFailed với thông báo tiếng Việt."""
    if not auth_header or not auth_header.lower().startswith("bearer "):
        raise AuthenticationFailed("Chưa đăng nhập hoặc thiếu token")
    token = auth_header[7:].strip()
    try:
        return jwt.decode(token, settings.JWT_SECRET, algorithms=[settings.JWT_ALGORITHM])
    except jwt.ExpiredSignatureError:
        raise AuthenticationFailed("Token đã hết hạn")
    except jwt.InvalidTokenError:
        raise AuthenticationFailed("Token không hợp lệ")


class JWTAuthentication(BaseAuthentication):
    def authenticate(self, request):
        payload = decode_token(request.META.get("HTTP_AUTHORIZATION", ""))
        return TokenUser(payload), payload

    def authenticate_header(self, request):
        return "Bearer"   # có dòng này thì lỗi chưa đăng nhập trả 401 thay vì 403  