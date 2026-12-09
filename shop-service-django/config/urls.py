from django.contrib import admin
from django.urls import include, path, re_path
from drf_yasg import openapi
from drf_yasg.views import get_schema_view
from rest_framework import permissions

schema_view = get_schema_view(
    openapi.Info(
        title="Shop Service (Django)",
        default_version="2.0.0",
        description="Cửa hàng vật phẩm thú cưng và giỏ hàng của PawPay, viết lại bằng Django + DRF cho bài cuối kì.",
    ),
    public=True,
    permission_classes=[permissions.AllowAny],
    authentication_classes=[],   # trang tài liệu mở công khai, không cần token (nút Authorize dùng để thử API)
)

urlpatterns = [
    path("admin/", admin.site.urls),                                              # Django Admin có sẵn
    path("swagger/", schema_view.with_ui("swagger", cache_timeout=0), name="swagger"),   # tương đương /docs của FastAPI
    path("redoc/", schema_view.with_ui("redoc", cache_timeout=0), name="redoc"),
    re_path(r"^swagger(?P<format>\.json|\.yaml)$", schema_view.without_ui(cache_timeout=0), name="schema-json"),
    path("", include("shop.urls")),
]