# Shop Service bản Django (cổng 3006) - bài cuối kì

Viết lại Shop Service (cửa hàng vật phẩm và giỏ hàng) của PawPay bằng **Django + Django REST Framework**, giữ **đúng hợp đồng API** của bản FastAPI
(`shop-service/`). Gateway và giao diện web không phải sửa gì: chỉ cần chạy một trong hai bản ở cổng 3006. Đây là service thứ hai viết hai lần (sau Pet Service) để so sánh FastAPI và Django.

| Bảng so sánh (cột Django)                  | Cách bản này thể hiện                                                                                                                                                                       | File                              |
| ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------- |
| Đầy đủ tính năng (batteries-included)      | ORM, migration, Admin, auth sẵn có; chỉ thêm DRF và drf-yasg cho API                                                                                                                        | `config/settings.py`              |
| Hiệu năng trung bình                       | Mỗi request chạy view đồng bộ trong thread pool của ASGI                                                                                                                                    | `shop/views.py`                   |
| Async: có hỗ trợ (qua ASGI) nhưng phức tạp | DRF vốn đồng bộ; `checkout` gọi Pet và Billing bằng `httpx.Client` đồng bộ, **chiếm một thread** trong lúc chờ (bản FastAPI dùng `await` nên không chiếm)                                   | `shop/views.py`                   |
| Kiểm tra dữ liệu tự động (Forms/DRF)       | DRF Serializer: giá > 0, kho 0 đến 100.000, số lượng 1 đến 99, ảnh đúng định dạng; sai trả 400                                                                                              | `shop/serializers.py`             |
| Tài liệu API phải cài thêm (drf-yasg)      | `/swagger/`, `/redoc/` (thêm gói `drf-yasg`, và `setuptools<81` vì drf-yasg cần `pkg_resources`)                                                                                            | `config/urls.py`                  |
| ORM cực mạnh có sẵn                        | 4 model, `F("stock") - qty` trừ kho nguyên tử, `select_related`, `transaction.atomic()`                                                                                                     | `shop/models.py`, `shop/views.py` |
| Trang Admin chuyên nghiệp có sẵn           | `/admin/`: sửa nhanh giá, tồn kho, bật tắt bán ngay trên danh sách; xem đơn hàng kèm từng dòng; chỉ khoảng 60 dòng khai báo (bản FastAPI phải tự viết trang quản lý sản phẩm trong Gateway) | `shop/admin.py`                   |

## Cách chạy

Cách nhanh nhất: chạy `start-all.bat` ở thư mục gốc, khi hỏi "Shop Service dùng framework nào?" gõ `django`.

Chạy riêng (CMD hoặc PowerShell):

    cd shop-service-django
    python -m venv venv
    venv\Scripts\activate
    pip install -r requirements.txt
    python manage.py migrate
    python manage.py create_admin
    uvicorn config.asgi:application --port 3006

- `migrate` tạo bảng và tự nạp 9 sản phẩm mẫu (migration `0002_seed_products`).
- Dữ liệu nằm trong `shop_django.db` (tách khỏi `shop.db` của bản FastAPI). Mang dữ liệu cũ sang (sản phẩm, giỏ hàng, đơn hàng; chạy một lần):

      python manage.py import_shop ..\shop-service\shop.db

- Tài liệu API: http://localhost:3006/swagger/ và http://localhost:3006/redoc/ (nút **Authorize** nhập `Bearer <token>`, có chữ Bearer).
- Django Admin: http://localhost:3006/admin/ , tài khoản `admin` / `admin123` (tài khoản riêng của Django, không phải tài khoản PawPay).
- Quay về bản FastAPI: `stop-all.bat`, rồi chạy lại `start-all.bat` và chọn `fastapi`.
- Muốn chạy cả hai Pet và Shop bằng Django: chọn `django` ở cả hai câu hỏi.

Biến môi trường (không bắt buộc): `JWT_SECRET` (mặc định `pawpay_dev_secret_2026`), `PET_URL` (mặc định `http://localhost:3002`), `BILLING_URL` (mặc định `http://localhost:3003`).

## Danh sách API (giống bản FastAPI)

| Method      | Đường dẫn                            | Quyền                                                    |
| ----------- | ------------------------------------ | -------------------------------------------------------- |
| GET         | /products                            | đăng nhập (người dùng thường chỉ thấy sản phẩm đang bán) |
| POST        | /products                            | admin (201)                                              |
| PUT, DELETE | /products/{id}                       | admin                                                    |
| GET         | /cart                                | đăng nhập                                                |
| POST        | /cart/items `{product_id, quantity}` | đăng nhập                                                |
| PUT, DELETE | /cart/items/{product_id}             | đăng nhập                                                |
| POST        | /checkout `{pet_profile_id}`         | đăng nhập (201)                                          |
| GET         | /orders                              | đăng nhập                                                |

Checkout: kiểm tra bé thuộc người mua (Pet Service), trừ kho nguyên tử, tạo hóa đơn Billing, rồi ghi đơn, **tất cả trong một transaction**: lỗi ở bước nào cũng hoàn lại kho.
Người dùng trả tiền hóa đơn đó bằng luồng thanh toán và OTP có sẵn. Trạng thái đơn lấy từ hóa đơn Billing.
Mọi lỗi trả `{"message": "..."}`; dữ liệu sai trả 400 (kèm thêm `errors` chỉ rõ trường sai).

## Cấu trúc

    shop-service-django/
    ├── manage.py
    ├── requirements.txt
    ├── config/            settings, urls (kèm drf-yasg), asgi, wsgi
    └── shop/
        ├── models.py          Django ORM (products, cart_items, orders, order_items)
        ├── serializers.py     kiểm tra dữ liệu (DRF)
        ├── views.py           API sản phẩm, giỏ hàng, checkout, đơn hàng
        ├── auth.py            JWT dùng chung khóa với các service khác
        ├── permissions.py, exceptions.py
        ├── admin.py           trang Django Admin
        ├── urls.py
        ├── migrations/        0001_initial, 0002_seed_products
        └── management/commands/   create_admin, import_shop
