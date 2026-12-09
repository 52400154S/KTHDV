"""Cấu hình Django cho Shop Service (bản cuối kì, thay bản FastAPI cổng 3006)."""
import os
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent.parent

SECRET_KEY = os.environ.get("DJANGO_SECRET_KEY", "pawpay-django-dev-key-khong-dung-cho-production")
DEBUG = os.environ.get("DJANGO_DEBUG", "1") == "1"
ALLOWED_HOSTS = ["*"]

# Khóa JWT dùng chung với mọi service khác trong PawPay
JWT_SECRET = os.environ.get("JWT_SECRET", "pawpay_dev_secret_2026")
JWT_ALGORITHM = "HS256"

# Địa chỉ các service mà Shop gọi khi checkout
PET_URL = os.environ.get("PET_URL", "http://localhost:3002")
BILLING_URL = os.environ.get("BILLING_URL", "http://localhost:3003")

INSTALLED_APPS = [
    "django.contrib.admin",          # trang Admin có sẵn
    "django.contrib.auth",
    "django.contrib.contenttypes",
    "django.contrib.sessions",
    "django.contrib.messages",
    "django.contrib.staticfiles",
    "rest_framework",                # DRF: serializer, validation, view API
    "drf_yasg",                      # sinh tài liệu Swagger/ReDoc (phải cài thêm)
    "shop",
]

MIDDLEWARE = [
    "django.middleware.security.SecurityMiddleware",
    "whitenoise.middleware.WhiteNoiseMiddleware",   # phục vụ CSS của Admin khi chạy bằng uvicorn
    "django.contrib.sessions.middleware.SessionMiddleware",
    "django.middleware.common.CommonMiddleware",
    "django.middleware.csrf.CsrfViewMiddleware",
    "django.contrib.auth.middleware.AuthenticationMiddleware",
    "django.contrib.messages.middleware.MessageMiddleware",
]

ROOT_URLCONF = "config.urls"
APPEND_SLASH = False   # giữ đúng đường dẫn của hợp đồng API: /products, /cart/items (không có dấu / cuối)

TEMPLATES = [
    {
        "BACKEND": "django.template.backends.django.DjangoTemplates",
        "DIRS": [],
        "APP_DIRS": True,
        "OPTIONS": {
            "context_processors": [
                "django.template.context_processors.request",
                "django.contrib.auth.context_processors.auth",
                "django.contrib.messages.context_processors.messages",
            ]
        },
    }
]

WSGI_APPLICATION = "config.wsgi.application"
ASGI_APPLICATION = "config.asgi.application"

DATABASES = {
    "default": {
        "ENGINE": "django.db.backends.sqlite3",
        "NAME": Path(os.environ.get("DB_DIR", BASE_DIR)) / "shop_django.db",
        # Checkout giữ giao dịch trong lúc gọi Billing nên cho chờ khóa lâu hơn mặc định (5 giây)
        "OPTIONS": {"timeout": 20},
    }
}

LANGUAGE_CODE = "vi"
TIME_ZONE = "Asia/Ho_Chi_Minh"
USE_I18N = True
USE_TZ = True

STATIC_URL = "static/"
STATIC_ROOT = BASE_DIR / "staticfiles"
DEFAULT_AUTO_FIELD = "django.db.models.BigAutoField"

REST_FRAMEWORK = {
    "DEFAULT_AUTHENTICATION_CLASSES": ["shop.auth.JWTAuthentication"],
    "DEFAULT_PERMISSION_CLASSES": ["rest_framework.permissions.IsAuthenticated"],
    "DEFAULT_RENDERER_CLASSES": ["rest_framework.renderers.JSONRenderer"],
    "DEFAULT_PARSER_CLASSES": ["rest_framework.parsers.JSONParser"],
    "EXCEPTION_HANDLER": "shop.exceptions.api_exception_handler",   # luôn trả {"message": ...}
    "UNAUTHENTICATED_USER": None,
}

SWAGGER_SETTINGS = {
    "SECURITY_DEFINITIONS": {
        "Bearer": {
            "type": "apiKey",
            "name": "Authorization",
            "in": "header",
            "description": "Nhập: Bearer <JWT lấy từ /api/login hoặc /auth/login>",
        }
    },
    "USE_SESSION_AUTH": False,
}