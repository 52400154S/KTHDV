# PawPay – Quy ước API giữa Gateway và các service

Tài liệu này do Hương (Gateway + Web UI) soạn. Mỗi service làm đúng các API dưới đây thì Gateway và giao diện chạy được mà không phải sửa code.

## 1. Quy ước chung (ai cũng phải theo)

| Mục         | Quy ước                                                                                                                                                                                             |
| ----------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Port        | User 3001, Pet 3002, Billing 3003, Payment 3004, OTP 3005, Shop 3006 (Gateway: 8000)                                                                                                                |
| Định dạng   | Nhận và trả JSON, header `Content-Type: application/json`                                                                                                                                           |
| Xác thực    | Gateway gửi header `Authorization: Bearer <JWT>`. Service tự kiểm tra token, không tin Gateway                                                                                                      |
| JWT         | Cả nhóm dùng chung một `JWT_SECRET` (đặt bằng biến môi trường; nếu không đặt, mọi service đều mặc định dùng `pawpay_dev_secret_2026`). HS256, payload gồm `user_id` và `role` (`admin` hoặc `user`) |
| Thành công  | Trả dữ liệu trực tiếp, hoặc bọc trong `{ "data": ... }` (Gateway nhận cả hai)                                                                                                                       |
| Lỗi         | **Luôn** trả `{ "message": "nội dung lỗi tiếng Việt" }` kèm đúng HTTP status. Giao diện hiển thị trực tiếp `message` này                                                                            |
| Tên trường  | snake_case, đúng như bảng bên dưới, không tự đổi tên                                                                                                                                                |
| Quyền admin | Các API thêm/sửa/xóa và `/admin/*` phải tự kiểm tra `role = admin` (trả 403 nếu không phải)                                                                                                         |

Mã lỗi dùng chung: 400 dữ liệu sai, 401 chưa đăng nhập/token sai, 403 không đủ quyền, 404 không tìm thấy, 409 xung đột (ví dụ hóa đơn đã thanh toán), 422 không đủ điều kiện (ví dụ không đủ số dư).

## 2. Trâm – User Service (Node.js, port 3001)

Bảng `users`: `id`, `username`, `password` (lưu dạng băm, ví dụ bcrypt), `full_name`, `phone`, `email`, `balance`, `role`.

| API                        | Request                                                    | Response                                                                                          |
| -------------------------- | ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| `POST /auth/login`         | `{ username, password }`                                   | 200 `{ "data": { "token": "..." } }`. Sai thông tin: 401 `{ message }`                            |
| `GET /users/me`            | token                                                      | 200 `{ id, full_name, phone, email, balance, role }` (không trả `password`)                       |
| `POST /users/me/topup`     | `{ amount }` (số nguyên từ 10.000 đến 10.000.000)          | 200 `{ amount, balance }`. Nạp mô phỏng, cộng ngay vào số dư của người đăng nhập; sai số tiền 400 |
| `GET /users/me/topups`     | token                                                      | 200 mảng 20 lần nạp gần nhất `{ id, amount, created_at }`                                         |
| `GET /admin/users`         | token admin                                                | 200 danh sách user                                                                                |
| `POST /admin/users`        | `{ username, password, full_name, phone, email, balance }` | 201 user vừa tạo                                                                                  |
| `PUT /admin/users/{id}`    | các trường cần sửa (không có `password` = giữ nguyên)      | 200 user sau khi sửa                                                                              |
| `DELETE /admin/users/{id}` |                                                            | 200                                                                                               |

Cần có sẵn ít nhất một tài khoản `role = admin` để thử trang quản trị.
API **nội bộ** cho Payment Service (cần token role `admin`):

| API                       | Request                        | Response                                            |
| ------------------------- | ------------------------------ | --------------------------------------------------- |
| `POST /users/{id}/deduct` | `{ amount }` (số nguyên dương) | 200 `{ id, balance }`. Trừ atomic, thiếu số dư: 422 |
| `POST /users/{id}/refund` | `{ amount }`                   | 200 `{ id, balance }` (cộng lại khi bù trừ)         |

## 3. Nhung – Pet Profile Service (Python, port 3002)

Có **hai bản cài đặt cùng một hợp đồng API**, chạy ở cùng cổng 3002 (chỉ chạy một bản mỗi lần, chọn khi chạy `start-all.bat`):
`pet-service/` (FastAPI, bài giữa kì) và `pet-service-django/` (Django REST Framework, bài cuối kì). Gateway và Shop Service không cần biết đang dùng bản nào.

Bảng `pet_profiles`:

| Nhóm                                       | Trường                                                                                                                                                      |
| ------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Công khai (ai đăng nhập cũng tra cứu được) | `id`, `name`, `user_id`, `species` (`dog`, `cat`, `rabbit`, `hamster`, `bird`, `other`), `photo`                                                            |
| Chi tiết (chỉ chủ nuôi và admin)           | `breed` (giống), `gender` (`male`, `female`, `unknown`), `color`, `birth_date`, `weight_kg` (0 đến 100), `health_notes`, `last_vaccination`, `next_checkup` |

Ngày dùng định dạng `YYYY-MM-DD`; `birth_date` và `last_vaccination` không được ở tương lai. Mọi trường chi tiết đều không bắt buộc.
`photo` là **data URL** (`data:image/jpeg|png|webp;base64,...`), tối đa khoảng 400.000 ký tự (trình duyệt đã thu nhỏ ảnh về 480px trước khi gửi); gửi `null` để xóa ảnh.

| API                   | Quyền               | Request                                                                                                                                                        | Response                                                                                                |
| --------------------- | ------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| `GET /pets/mine`      | đăng nhập           |                                                                                                                                                                | 200 mảng hồ sơ **đầy đủ** của chính người gọi                                                           |
| `GET /pets/mine/{id}` | chủ nuôi hoặc admin |                                                                                                                                                                | 200 hồ sơ đầy đủ. Hồ sơ của người khác: 403. Không có: 404                                              |
| `PUT /pets/mine/{id}` | chủ nuôi hoặc admin | `{ name, species?, photo?, breed?, gender?, color?, birth_date?, weight_kg?, health_notes?, last_vaccination?, next_checkup? }` (**không** được đổi `user_id`) | 200 hồ sơ sau khi sửa. Dữ liệu sai: 400                                                                 |
| `GET /pets/{code}`    | đăng nhập           | `code` là mã hồ sơ người dùng nhập (dùng `id`)                                                                                                                 | 200 `{ id, name, user_id, species, photo }`. **Không** trả thông tin chi tiết (riêng tư). Không có: 404 |
| `GET /pets`           | admin               |                                                                                                                                                                | 200 danh sách hồ sơ đầy đủ                                                                              |
| `POST /pets`          | admin               | `{ name, user_id, species?, ...chi tiết }`                                                                                                                     | 201                                                                                                     |
| `PUT /pets/{id}`      | admin               | `{ name, user_id, species?, ...chi tiết }`                                                                                                                     | 200                                                                                                     |
| `DELETE /pets/{id}`   | admin               |                                                                                                                                                                | 200 `{ "message": "Đã xóa hồ sơ thú cưng" }`                                                            |

Thứ tự route: `/pets/mine` và `/pets/mine/{id}` phải được xử lý **trước** `/pets/{code}` để `mine` không bị hiểu là mã hồ sơ.

Tài liệu API tự sinh: bản FastAPI ở `/docs`, `/redoc`; bản Django ở `/swagger/`, `/redoc/` (drf-yasg). Bản Django có thêm trang quản trị `/admin/` (tài khoản `admin` / `admin123`, riêng của Django).

## 4. Sang – Billing Service (Java, port 3003)

Bảng `bills`: `id`, `pet_profile_id`, `service_type` (spa, khám bệnh...), `amount`, `status` (`unpaid` hoặc `paid`).

| API                                         | Request                                            | Response                                                                                                      |
| ------------------------------------------- | -------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `GET /bills?pet_profile_id=1&status=unpaid` | query                                              | 200 **mảng** `[ { id, pet_profile_id, service_type, amount, status } ]`. Không có kết quả: trả mảng rỗng `[]` |
| `GET /bills`                                | token admin                                        | 200 danh sách                                                                                                 |
| `POST /bills`                               | `{ pet_profile_id, service_type, amount, status }` | 201                                                                                                           |
| `PUT /bills/{id}`                           | các trường cần sửa                                 | 200                                                                                                           |
| `DELETE /bills/{id}`                        |                                                    | 200                                                                                                           |

API **nội bộ** cho Payment: `GET /bills/{id}` (xem 1 hóa đơn) và `PUT /bills/{id}/pay` (đánh dấu đã thanh toán). API `pay` chỉ thành công **một lần**: gọi lần hai khi đã `paid` thì trả 409.

## 5. Nhã – Payment/Transaction Service (Go, port 3004)

Bảng `transactions`: `id`, `user_id`, `bill_id`, `amount`, `status` (`pending`, `success`, `failed`), `created_at`.
Lưu ý tên trường là `bill_id` (không phải `service_id`).

| API                           | Request                       | Response                                                                                                                                                               |
| ----------------------------- | ----------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `POST /payments`              | `{ bill_id, pet_profile_id }` | 201 `{ "transaction_id": 12 }` (hoặc `id`). Kiểm tra: hóa đơn tồn tại, chưa thanh toán, số dư đủ. Sai thì 404/409/422 kèm `message`. Sau đó gọi OTP Service để gửi OTP |
| `POST /payments/{id}/confirm` | `{ otp }`                     | 200 khi thành công. OTP sai/hết hạn: 400. Hóa đơn đã bị người khác trả: 409. Không đủ số dư: 422                                                                       |
| `GET /transactions`           | token                         | 200 mảng giao dịch **của người đang đăng nhập**                                                                                                                        |
| `GET /admin/transactions`     | token admin                   | 200 mảng toàn bộ giao dịch                                                                                                                                             |

Khi confirm thành công, Payment làm theo thứ tự: kiểm tra lại hóa đơn và số dư, trừ số dư (User Service), đánh dấu hóa đơn `paid` (Billing Service), cập nhật `status = success`, rồi gọi OTP Service gửi email xác nhận.
Phần xử lý đồng thời (đề mục 5 và yêu cầu 6) là của Nhã: dùng DB transaction kèm khóa dòng (ví dụ `SELECT ... FOR UPDATE`) trên số dư và trên hóa đơn.

## 6. Thịnh – OTP & Notification Service (C#, port 3005)

Bảng `otp_codes`: `id`, `transaction_id`, `code`, `expires_at`, `used`.

| API                                              | Ai gọi               | Mô tả                                                                                                           |
| ------------------------------------------------ | -------------------- | --------------------------------------------------------------------------------------------------------------- |
| `POST /otp/generate` `{ transaction_id, email }` | Payment (nội bộ)     | Sinh mã 6 số, hiệu lực tối đa 5 phút, gắn với 1 giao dịch, không trùng với OTP còn hiệu lực khác, gửi qua email |
| `POST /otp/verify` `{ transaction_id, code }`    | Payment (nội bộ)     | Đúng và còn hạn thì đánh dấu `used = true` (chỉ dùng được một lần), trả 200. Ngược lại 400                      |
| `POST /notifications/success` `{ email, ... }`   | Payment (nội bộ)     | Gửi email xác nhận giao dịch thành công                                                                         |
| `GET /admin/otp-logs`                            | Gateway, token admin | 200 mảng `[ { id, transaction_id, code, expires_at, used } ]`                                                   |

Các API trên (trừ `/admin/otp-logs`) do Payment gọi bằng token nội bộ role `admin`. Gateway chỉ gọi `GET /admin/otp-logs`. Bản cài đặt tham chiếu nằm ở thư mục `otp-service`.

## 7. Hương – Shop Service (Python FastAPI, port 3006)

Cửa hàng vật phẩm thú cưng và giỏ hàng. CSDL riêng `shop.db`, tự nạp 9 sản phẩm mẫu ở lần chạy đầu.

Bảng `products`: `id`, `name`, `description`, `category` (`food`, `toy`, `care`, `accessory`, `other`), `emoji`, `image`, `price` (số nguyên dương, đồng), `stock`, `active`.
`image` là đường dẫn `/assets/products/xxx.svg|png|jpg|jpeg|webp` (ảnh có sẵn của giao diện) hoặc data URL base64 (tối đa khoảng 400.000 ký tự); null thì giao diện hiện `emoji`.
Giỏ hàng lưu theo `user_id` lấy từ token. Bảng `orders` và `order_items` lưu đơn đã đặt.

| API                               | Quyền     | Request                                                                  | Response                                                                                                                                            |
| --------------------------------- | --------- | ------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /products`                   | đăng nhập |                                                                          | 200 mảng sản phẩm (người dùng thường chỉ thấy `active = true`)                                                                                      |
| `POST /products`                  | admin     | `{ name, description?, category, emoji?, image?, price, stock, active }` | 201 sản phẩm                                                                                                                                        |
| `PUT /products/{id}`              | admin     | như trên                                                                 | 200                                                                                                                                                 |
| `DELETE /products/{id}`           | admin     |                                                                          | 200 `{ message }`                                                                                                                                   |
| `GET /cart`                       | đăng nhập |                                                                          | 200 `{ items: [ { product, quantity, subtotal } ], total, count }`                                                                                  |
| `POST /cart/items`                | đăng nhập | `{ product_id, quantity }` (1 đến 99)                                    | 200 giỏ hàng mới. Sản phẩm không có hoặc hết hàng: 404/409                                                                                          |
| `PUT /cart/items/{product_id}`    | đăng nhập | `{ quantity }`                                                           | 200 giỏ hàng mới                                                                                                                                    |
| `DELETE /cart/items/{product_id}` | đăng nhập |                                                                          | 200 giỏ hàng mới                                                                                                                                    |
| `POST /checkout`                  | đăng nhập | `{ pet_profile_id }`                                                     | 201 đơn hàng `{ id, pet_profile_id, bill_id, total, created_at, status, items }`. Giỏ trống: 400. Bé không thuộc người mua: 403. Không đủ hàng: 409 |
| `GET /orders`                     | đăng nhập |                                                                          | 200 mảng đơn hàng của người gọi. `status` lấy từ hóa đơn Billing: `unpaid`, `paid` hoặc `unknown` (không hỏi được Billing)                          |

**Luồng checkout** (Shop gọi các service khác, người dùng không thấy):

1. Kiểm tra bé thuộc người mua: `GET /pets/mine` của Pet Service (dùng token của người mua).
2. Trừ kho **nguyên tử** bằng `UPDATE products SET stock = stock - qty WHERE id = ? AND stock >= qty`; thiếu hàng thì hoàn lại những dòng đã trừ và trả 409.
3. Tạo hóa đơn bên Billing: `POST /bills` với `pet_profile_id`, `service_type` (tên đơn hàng), `amount = tổng tiền`, `status = unpaid`, dùng token nội bộ role `admin`.
4. Ghi đơn hàng. Người dùng trả tiền hóa đơn đó bằng luồng thanh toán và OTP có sẵn (mục 5 và 6), nên Payment và OTP **không phải sửa gì**.

## 8. Các API Gateway mở ra cho trình duyệt (tham khảo)

Trình duyệt chỉ gọi Gateway (`/api/...`); Gateway giữ JWT trong session rồi chuyển tiếp. Các route thêm sau bài giữa kì:

| API Gateway                                                                         | Chuyển tiếp tới                                                   |
| ----------------------------------------------------------------------------------- | ----------------------------------------------------------------- |
| `GET /api/my-pets`                                                                  | Pet `GET /pets/mine`, kèm hóa đơn từ Billing cho từng bé          |
| `GET, PUT /api/my-pets/{id}`                                                        | Pet `GET, PUT /pets/mine/{id}` (GET kèm danh sách hóa đơn của bé) |
| `GET /api/shop/products`                                                            | Shop `GET /products`                                              |
| `GET /api/cart`, `POST /api/cart/items`, `PUT, DELETE /api/cart/items/{product_id}` | Shop `/cart`, `/cart/items`                                       |
| `POST /api/checkout`                                                                | Shop `POST /checkout`                                             |
| `GET /api/orders`                                                                   | Shop `GET /orders`                                                |
| `GET, POST, PUT, DELETE /api/admin/products[/{id}]`                                 | Shop `/products` (cần role admin)                                 |

## 9. Cách chạy cả hệ thống

Xem `README.md` ở thư mục gốc (thứ tự khởi động, chọn bản Pet Service FastAPI hoặc Django, tài khoản mẫu, `start-all.bat`).
Có thể test từng service riêng bằng Postman trước khi ghép: gọi thẳng `http://localhost:300x/...` kèm header `Authorization: Bearer <token>`.
