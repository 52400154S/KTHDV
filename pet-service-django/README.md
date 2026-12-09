# Pet Service bản Django (cổng 3002) - bài cuối kì

Viết lại Pet Service của PawPay bằng **Django + Django REST Framework**, giữ **đúng hợp đồng API** của bản FastAPI
(`pet-service/`). Gateway, Shop Service và giao diện web không phải sửa gì: chỉ cần chạy một trong hai bản ở cổng 3002.

| Bảng so sánh (cột Django)                  | Cách bản này thể hiện                                                                                                         | File                                 |
| ------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------- | ------------------------------------ |
| Đầy đủ tính năng (batteries-included)      | Có sẵn ORM, migration, Admin, auth session, form, i18n; chỉ cần thêm DRF và drf-yasg cho API                                  | `config/settings.py`                 |
| Hiệu năng trung bình                       | Chạy được dưới ASGI nhưng nặng hơn FastAPI (xem số đo trong báo cáo, script `tools/benchmark_pet.py`)                         | `tools/benchmark_pet.py`             |
| Async: có hỗ trợ (qua ASGI) nhưng phức tạp | `GET /pets/{code}` là async view dùng ORM async (`afirst`); PUT, DELETE phải chuyển sang view DRF đồng bộ qua `sync_to_async` | `pets/async_views.py`                |
| Kiểm tra dữ liệu tự động (Forms/DRF)       | DRF Serializer kiểm tra kiểu, độ dài, ngày không ở tương lai, cân nặng 0 đến 100, ảnh; sai trả 400                            | `pets/serializers.py`                |
| Tài liệu API phải cài thêm (drf-yasg)      | `drf-yasg` sinh `/swagger/` và `/redoc/`; view async không tự vào tài liệu nên phải thêm route phụ                            | `config/urls.py`, `pets/urls.py`     |
| ORM cực mạnh có sẵn                        | Django ORM: model `PetProfile`, migration tự sinh, truy vấn `filter`, `aget`, không viết SQL                                  | `pets/models.py`, `pets/migrations/` |
| Trang Admin chuyên nghiệp có sẵn           | `/admin/`: tìm kiếm, lọc theo loài và giới tính, xem trước ảnh, chỉ khoảng 30 dòng khai báo                                   | `pets/admin.py`                      |

## Cách chạy

Cách nhanh nhất: chạy `start-all.bat` ở thư mục gốc, khi hỏi "Pet Service dùng framework nào?" gõ `django`.

Chạy riêng Pet Service Django (cửa sổ PowerShell hoặc CMD):

    cd pet-service-django
    python -m venv venv
    venv\Scripts\activate
    pip install -r requirements.txt
    python manage.py migrate
    python manage.py create_admin
    python manage.py collectstatic --noinput
    uvicorn config.asgi:application --port 3002

- Dữ liệu nằm trong `petprofile_django.db` (tách riêng khỏi `petprofile.db` của bản FastAPI). Muốn mang dữ liệu cũ sang (chạy một lần):

      python manage.py import_petprofile ..\pet-service\petprofile.db

  Hoặc chạy `node seed.js` ở thư mục gốc để nạp dữ liệu mẫu qua API như bình thường.

- Tài liệu API: http://localhost:3002/swagger/ và http://localhost:3002/redoc/. Nút **Authorize** nhập `Bearer <token>` (có chữ Bearer).
- Django Admin: http://localhost:3002/admin/ , tài khoản `admin` / `admin123` (đây là tài khoản riêng của Django, không phải tài khoản PawPay).
- Muốn quay về bản FastAPI: tắt dịch vụ cổng 3002 rồi chạy lại `start-all.bat`, chọn `fastapi`.

## Danh sách API (giống bản FastAPI)

| Method      | Đường dẫn       | Quyền                               | Ghi chú                                         |
| ----------- | --------------- | ----------------------------------- | ----------------------------------------------- |
| GET         | /pets/mine      | Đã đăng nhập                        | Hồ sơ của chính mình                            |
| GET, PUT    | /pets/mine/{id} | Chủ nuôi (admin xem được mọi hồ sơ) | Xem và sửa hồ sơ chi tiết, ảnh                  |
| GET         | /pets/{code}    | Đã đăng nhập                        | Tra cứu công khai: id, tên, chủ nuôi, loài, ảnh |
| GET, POST   | /pets           | Admin                               | Liệt kê, tạo (201)                              |
| PUT, DELETE | /pets/{id}      | Admin                               | Sửa, xóa (200 kèm `{"message": ...}`)           |

Mọi lỗi trả `{"message": "..."}`; dữ liệu sai trả 400 (kèm thêm `errors` chỉ rõ trường nào sai).

## Cấu trúc

    pet-service-django/
    ├── manage.py
    ├── requirements.txt
    ├── config/            settings, urls (kèm drf-yasg), asgi, wsgi
    └── pets/
        ├── models.py          Django ORM
        ├── serializers.py     kiểm tra dữ liệu (DRF)
        ├── views.py           CRUD đồng bộ bằng DRF
        ├── async_views.py     view async cho GET /pets/{code}
        ├── auth.py            JWT dùng chung khóa với các service khác
        ├── permissions.py, exceptions.py
        ├── admin.py           trang Django Admin
        ├── urls.py
        ├── migrations/
        └── management/commands/   create_admin, import_petprofile
