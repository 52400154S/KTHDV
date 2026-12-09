# OTP & Notification Service (C#, ASP.NET Core) - cổng 3005

Sinh mã OTP, xác thực OTP và gửi email cho hệ thống PawPay. Không dùng thư viện NuGet ngoài.

## Chạy

Cần .NET SDK 8 trở lên (`dotnet --version`).

```
cd otp-service
dotnet run
```

Hoặc dùng `start-all.bat` ở thư mục gốc (tự dùng service này nếu máy có `dotnet`, nếu không thì dùng OTP giả `otp-service-mock`).
Lần chạy đầu `dotnet run` cần Internet để tải gói runtime.

## Gửi email

Mặc định (chưa cấu hình SMTP) service **không gửi email thật**: nội dung email, kèm mã OTP, được in ra cửa sổ chạy
và ghi vào `data/last_mail.txt`. Cách này dùng để demo và test.

Muốn gửi email thật, đặt các biến môi trường trước khi chạy:

| Biến        | Ý nghĩa                                                                                                               | Ví dụ            |
| ----------- | --------------------------------------------------------------------------------------------------------------------- | ---------------- |
| `SMTP_HOST` | Máy chủ SMTP                                                                                                          | `smtp.gmail.com` |
| `SMTP_PORT` | Cổng (mặc định 587)                                                                                                   | `587`            |
| `SMTP_USER` | Tài khoản gửi                                                                                                         | `ten@gmail.com`  |
| `SMTP_PASS` | Mật khẩu. Với Gmail dùng **Mật khẩu ứng dụng** (App password, cần bật xác minh 2 bước), không dùng mật khẩu đăng nhập |                  |
| `SMTP_FROM` | Địa chỉ người gửi (mặc định = `SMTP_USER`)                                                                            |                  |
| `SMTP_SSL`  | `false` để tắt SSL (mặc định bật)                                                                                     |                  |

Gửi email thất bại thì API `/otp/generate` trả 502 và mã OTP vừa sinh bị hủy.

Biến khác: `JWT_SECRET` (khóa dùng chung của nhóm, mặc định `pawpay_dev_secret_2026`), `OTP_PORT` (mặc định 3005),
`OTP_TTL_SECONDS` (mặc định và tối đa 300 giây = 5 phút), `DATA_DIR` (mặc định `data`).

## API (đúng `API_CONTRACT.md`)

Mọi API cần header `Authorization: Bearer <token>` với role `admin` (token nội bộ do Payment Service tạo, hoặc token admin).

| API                           | Request                                      | Response                                                                  |
| ----------------------------- | -------------------------------------------- | ------------------------------------------------------------------------- |
| `POST /otp/generate`          | `{ transaction_id, email }`                  | 200 `{ message, expires_at }`. Không trả mã OTP                           |
| `POST /otp/verify`            | `{ transaction_id, code }`                   | 200 nếu đúng; sai, hết hạn hoặc đã dùng: 400 `{ message }`                |
| `POST /notifications/success` | `{ email, transaction_id, bill_id, amount }` | 200                                                                       |
| `GET /admin/otp-logs`         |                                              | 200 mảng `{ id, transaction_id, code, expires_at, used }`, mới nhất trước |
| `GET /health`                 |                                              | 200                                                                       |

Lỗi luôn dạng `{ "message": "..." }`: 400 dữ liệu sai, 401 chưa đăng nhập/token sai/hết hạn, 403 không phải admin.

## Quy tắc OTP (theo đề)

- 6 chữ số, sinh bằng bộ sinh số ngẫu nhiên mật mã.
- Gắn với một giao dịch cụ thể (`transaction_id`). Sinh mã mới cho cùng giao dịch thì mã cũ hết hiệu lực ngay.
- Không trùng với OTP đang còn hiệu lực của giao dịch khác.
- Hiệu lực tối đa 5 phút.
- Chỉ xác thực thành công một lần (verify lần hai trả 400 "đã được sử dụng"), kể cả khi hai request đến cùng lúc (xử lý trong một khóa).

## Lưu trữ

Dạng tài liệu JSON (NoSQL) trong `data/otp-store.json`, ghi lại sau mỗi thay đổi nên không mất dữ liệu khi tắt service.

## Cấu trúc

`Program.cs` (các API) · `JwtVerifier.cs` (kiểm tra JWT HS256) · `OtpStore.cs` (sinh, xác thực, lưu OTP) · `EmailSender.cs` (SMTP hoặc chế độ in ra màn hình)
