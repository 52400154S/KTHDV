# Chạy PawPay bằng Docker

## Cấu trúc thêm vào dự án

```
pawpay/
├── docker-compose.yml          (mới) chạy cả 8 container
├── .env.example                (mới) copy thành .env
├── .dockerignore               (mới) bỏ venv, node_modules, target... khi build
├── docker/                     (mới) mỗi service một Dockerfile
│   ├── user.Dockerfile
│   ├── pet-fastapi.Dockerfile       pet-django.Dockerfile
│   ├── shop-fastapi.Dockerfile      shop-django.Dockerfile
│   ├── billing.Dockerfile
│   ├── payment.Dockerfile
│   ├── otp.Dockerfile
│   └── gateway.Dockerfile
└── (6 file nguồn được sửa nhẹ, xem dưới)
```

## Cách chạy

1. Cài Docker Desktop và mở nó lên.
2. Ở thư mục gốc dự án: `copy .env.example .env`
3. Mở `.env`, chọn bản Pet và Shop ở dòng `COMPOSE_PROFILES`, ví dụ:
   - `pet-fastapi,shop-fastapi` (mặc định)
   - `pet-django,shop-django`
   - trộn tùy ý, ví dụ `pet-fastapi,shop-django`
4. `docker compose up --build` (lần đầu mất vài phút để tải ảnh nền và build).
5. Khi các container đã chạy, mở cửa sổ khác và nạp dữ liệu mẫu: `node seed.js`
6. Mở http://localhost:8000/public/login.php

Địa chỉ giống như khi chạy bằng `start-all.bat`: User 3001, Pet 3002, Billing 3003, Payment 3004, OTP 3005, Shop 3006, Gateway 8000.
(FastAPI: `/docs`; Django: `/swagger/` và `/admin/`, tài khoản `admin` / `admin123`.)

## Lệnh thường dùng

| Việc | Lệnh |
|---|---|
| Xem danh sách container | `docker compose ps` |
| Xem log một service | `docker compose logs -f payment` |
| Mã OTP khi chưa cấu hình email | `docker compose logs otp` |
| Dừng | `docker compose down` |
| Dừng và xóa luôn dữ liệu | `docker compose down -v` |
| Đổi sang Django | sửa `COMPOSE_PROFILES` rồi `docker compose up --build` |

Lưu ý: khi đã chạy Docker thì **đừng chạy `start-all.bat` cùng lúc** vì hai bên giành cổng 3001 đến 3006 và 8000.

## Điểm cần nói với thầy

- Mỗi service là một container riêng, có ảnh nền riêng đúng ngôn ngữ của nó (Node, Python, Java, Go, .NET, PHP).
- Payment dùng container PostgreSQL riêng; Docker chờ PostgreSQL sẵn sàng (healthcheck) rồi mới chạy Payment.
- Các service gọi nhau theo tên (`http://pet:3002`, `http://billing:3003`...) trong mạng Docker nội bộ.
- Pet và Shop có hai bản; chọn bản nào bằng `COMPOSE_PROFILES`, hai bản dùng chung hợp đồng API nên Gateway không đổi.
- Dữ liệu lưu trong volume nên không mất khi tắt container.

## Ba file nguồn được sửa nhẹ (chạy ngoài Docker vẫn như cũ)

| File | Sửa gì |
|---|---|
| `gateway-ui/config/services.php` | đọc địa chỉ service từ biến `*_SERVICE_URL`, không có thì dùng `localhost` như trước |
| `otp-service/Program.cs` | thêm biến `OTP_HOST` (mặc định `localhost`; Docker đặt `0.0.0.0`) |
| `pet-service/database.py`, `shop-service/database.py` | đọc đường dẫn CSDL từ `PET_DB_URL`, `SHOP_DB_URL` |
| `pet-service-django/config/settings.py`, `shop-service-django/config/settings.py` | đọc thư mục CSDL từ `DB_DIR` |
