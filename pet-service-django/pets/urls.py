from django.urls import path

from . import async_views, views

# Thứ tự quan trọng: /pets/mine phải đứng TRƯỚC /pets/<code>, nếu không "mine" bị hiểu là một mã hồ sơ.
urlpatterns = [
    path("pets/mine", views.MyPetsView.as_view()),
    path("pets/mine/<int:pet_id>", views.MyPetDetailView.as_view()),
    path("pets", views.AdminPetListView.as_view()),
    path("pets/<str:code>", async_views.pet_by_code),   # xử lý thật: GET async, PUT/DELETE chuyển sang view DRF
    # Dòng dưới không bao giờ được chạm tới khi chạy (dòng trên khớp trước). Nó chỉ để drf-yasg thấy view DRF và sinh tài liệu.
    path("pets/<int:pet_id>", views.PetByIdView.as_view()),
]