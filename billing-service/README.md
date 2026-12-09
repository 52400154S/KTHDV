# PawPay – Hệ thống thanh toán dịch vụ chăm sóc thú cưng (Microservices)

Dự án giữa kỳ: mô phỏng phân hệ thanh toán, người dùng dùng số dư tài khoản để thanh toán hóa đơn dịch vụ thú cưng,
xác thực giao dịch bằng OTP qua email, đảm bảo nhất quán dữ liệu khi có nhiều giao dịch đồng thời.

## 1. Kiến trúc

```
Trình duyệt ──► Gateway + Web UI (PHP, 8000) ──┬──► User Service     (Node.js, 3001)  SQLite
                                               ├──► Pet Service      (Python, 3002)   SQLite
                                               ├──► Billing Service  (Java,   3003)   H2 file / MySQL
                                               └──► Payment Service  (Go,     3004)   PostgreSQL
                                                         │ gọi nội bộ
                                                         ├──► User  (trừ / hoàn số dư)
                                                         ├──► Billing (xem / đánh dấu đã thanh toán)
                                                         └──► OTP Service (C#, 3005)  sinh / xác thực OTP, gửi email
```

| Thư mục            | Service                                 | Người phụ trách | Công nghệ                   | Cổng |
| ------------------ | --------------------------------------- | --------------- | --------------------------- | ---- |
| `gateway-ui`       | API Gateway + Web UI                    | Hương           | PHP                         | 8000 |
| `user-service`     | User Service                            | Trâm            | Node.js, Express, SQLite    | 3001 |
| `pet-service`      | Pet Profile Service                     | Nhung           | Python, FastAPI, SQLite     | 3002 |
| `billing-service`  | Billing Service                         | Sang            | Java, Spring Boot, H2/MySQL | 3003 |
| `payment-service`  | Payment/Transaction Service             | Nhã             | Go, PostgreSQL              | 3004 |
| `otp-service`      | OTP & Notification Service              | Thịnh           | C#, ASP.NET Core            | 3005 |
| `otp-service-mock` | OTP giả, chỉ dùng khi máy không có .NET | -               | PHP                         | 3005 |

Quy ước API giữa các service: xem `API_CONTRACT.md`.

## 2. Yêu cầu cài đặt

Node.js 20+, Python 3.10+, JDK 17+, Go 1.22+, PostgreSQL, PHP 8+ (có bật `curl`), .NET SDK 8+ (cho OTP Service).

## 3. Cách chạy

1. Tạo CSDL cho Payment Service (một lần): `createdb pawpay_payment`
   (khi chạy `start-all.bat` sẽ hỏi mật khẩu PostgreSQL, bấm Enter nếu là `postgres`).
2. Chạy `start-all.bat`. File sẽ mở 6 cửa sổ, mỗi cửa sổ một service, và đặt chung `JWT_SECRET`.
3. Đợi các service khởi động xong (Billing lâu nhất), rồi chạy `node seed.js` để nạp hồ sơ thú cưng và hóa đơn mẫu.
4. Mở http://localhost:8000/public/login.php

Chạy từng service thủ công: xem README trong thư mục của từng service. Nhớ đặt **cùng một `JWT_SECRET`** cho mọi service
(nếu không đặt, tất cả đều mặc định dùng `pawpay_dev_secret_2026`).

### Tài khoản mẫu

| Tài khoản | Mật khẩu | Vai trò                         | Số dư   |
| --------- | -------- | ------------------------------- | ------- |
| admin     | admin123 | admin (vào được trang Quản trị) | 0       |
| tram      | 123456   | user                            | 500.000 |
| vana      | 123456   | user                            | 100.000 |

### Thử luồng thanh toán

1. Đăng nhập bằng `tram`.
2. Nhập mã hồ sơ thú cưng (sau `seed.js`: 1 = Mochi, 2 = Bông, 3 = Lu), chọn hóa đơn, bấm Tiếp tục.
3. Tích đồng ý điều khoản, bấm **Xác nhận giao dịch**.
4. Lấy mã OTP: mặc định OTP Service **không gửi email thật**. Mã được in ra cửa sổ "OTP Service 3005" và ghi vào
   `otp-service/data/last_mail.txt`. Nhập mã đó vào trang web (hiệu lực 5 phút, dùng được một lần).
   Muốn gửi email thật, cấu hình SMTP (xem `otp-service/README.md` và các dòng `rem set SMTP_...` trong `start-all.bat`).
5. Thanh toán thành công thì số dư bị trừ, hóa đơn chuyển sang `paid`, giao dịch xuất hiện ở trang Lịch sử.

Nếu máy không có `dotnet`, `start-all.bat` tự dùng OTP giả `otp-service-mock` (chỉ in mã OTP ra cửa sổ, không gửi email).

### Gửi OTP qua email thật

Mặc định OTP Service không gửi email thật (mã in ra cửa sổ "OTP Service 3005"). Muốn gửi qua Gmail:

1. Đăng nhập `admin`, vào **Quản trị → Người dùng**, sửa email của `tram` thành địa chỉ Gmail của bạn (để nhận thư).
2. Tạo **Mật khẩu ứng dụng** cho Gmail dùng để gửi: Tài khoản Google → Bảo mật → bật Xác minh 2 bước → vào
   https://myaccount.google.com/apppasswords → đặt tên "PawPay" → Google hiện mật khẩu 16 ký tự (bỏ dấu cách khi dán).
   Đây không phải mật khẩu đăng nhập Gmail.
3. Mở `smtp-config.bat` bằng VS Code, xóa chữ `rem` ở 3 dòng `set SMTP_...` và điền Gmail gửi cùng mật khẩu ứng dụng.
4. Chạy lại `start-all.bat`. Mở http://localhost:3005/health, dòng `mail` phải là `SMTP (smtp.gmail.com...)`.

Nếu báo "Không gửi được mã OTP", xem cửa sổ "OTP Service 3005" để biết lý do (sai mật khẩu ứng dụng, chưa bật xác minh 2 bước, mạng...).
Gặp lỗi "address already in use": chạy `stop-all.bat` rồi `start-all.bat` (file này đã tự gọi `stop-all.bat`).

## 4. Những gì đã chỉnh trong bài của từng bạn khi ghép

| Service        | Thay đổi                                                                                                                                                                                                                                                                                                                                                                                   |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| User (Trâm)    | Thêm `POST /auth/login` (JWT), `GET /users/me`, `POST /users/{id}/deduct` và `/refund`; thêm `username`, `password` (băm bcrypt), `role`; đổi `fullName` thành `full_name`; các route `/admin/users` yêu cầu token admin; thay mảng trong bộ nhớ bằng SQLite; lỗi luôn trả `{ message }`. Trang `index.html` cũ bỏ vì đã có trang Quản trị trong Gateway. Giữ nguyên route "quên mật khẩu" |
| Pet (Nhung)    | Khóa JWT mặc định đổi sang giá trị chung của nhóm; thêm `templates/admin.html` và `edit.html` (trước đó thiếu) cho trang admin nội bộ                                                                                                                                                                                                                                                      |
| Billing (Sang) | Xếp lại thành cấu trúc Maven chuẩn (`src/main/java/...`); `java.version` từ 25 xuống 21; H2 chuyển từ bộ nhớ sang file `data/billingdb` (không mất dữ liệu khi tắt); khóa JWT mặc định đổi sang giá trị chung                                                                                                                                                                              |
| Payment (Nhã)  | Thêm `go.mod` (thiếu); khóa JWT mặc định thay vì thoát chương trình; lấy hóa đơn bằng `GET /bills/{id}` thay vì tải cả danh sách; giao dịch `pending` quá 5 phút tự chuyển `failed` khi xem danh sách                                                                                                                                                                                      |

Các file khác của từng bạn giữ nguyên.

## 5. Lưu ý và hạn chế

- Các service chỉ nên được truy cập qua Gateway; API nội bộ (`deduct`, `refund`, `pay`) không được Gateway mở ra ngoài.
- Mỗi service dùng CSDL riêng, các khóa ngoại (`user_id`, `bill_id`...) chỉ là tham chiếu logic giữa các service.
- Lần chạy đầu, `billing-service` tự tải Maven và thư viện nên cần có Internet (có thể mất vài phút).
- OTP Service (`otp-service`) đã được viết theo `API_CONTRACT.md`. Nếu Thịnh có bản riêng, thay thư mục `otp-service` bằng bản đó, miễn đúng các API trong hợp đồng.
