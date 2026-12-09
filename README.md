# PawPay – Hệ thống thanh toán dịch vụ chăm sóc thú cưng (Microservices)

Dự án giữa kỳ và cuối kỳ: mô phỏng phân hệ thanh toán, người dùng dùng số dư tài khoản để thanh toán hóa đơn dịch vụ thú cưng,
xác thực giao dịch bằng OTP qua email, đảm bảo nhất quán dữ liệu khi có nhiều giao dịch đồng thời.

**Phần mở rộng sau giữa kỳ:**

- Hồ sơ thú cưng chi tiết (giống, giới tính, màu lông, ngày sinh, cân nặng, ghi chú sức khỏe, tiêm phòng, lịch khám) và ảnh đại diện do chủ nuôi tải lên.
- Cửa hàng vật phẩm, giỏ hàng và đặt hàng (Shop Service, cổng 3006): đơn hàng tạo hóa đơn Billing, trả tiền bằng luồng thanh toán và OTP có sẵn.
- **Bài cuối kỳ:** viết lại Pet Service bằng Django + Django REST Framework (`pet-service-django`), chạy thay được bản FastAPI ở cùng cổng 3002,
  kèm bảng so sánh FastAPI và Django (xem báo cáo và mục 3.5 bên dưới).

## 1. Kiến trúc

```
Trình duyệt ──► Gateway + Web UI (PHP, 8000) ──┬──► User Service     (Node.js, 3001)  SQLite
                                               ├──► Pet Service      (Python, 3002)   SQLite  [FastAPI hoặc Django]
                                               ├──► Shop Service     (Python, 3006)   SQLite
                                               ├──► Billing Service  (Java,   3003)   H2 file / MySQL
                                               └──► Payment Service  (Go,     3004)   PostgreSQL
                                                         │ gọi nội bộ
                                                         ├──► User  (trừ / hoàn số dư)
                                                         ├──► Billing (xem / đánh dấu đã thanh toán)
                                                         │      (Shop Service cũng gọi Billing để tạo hóa đơn đơn hàng,
                                                         │       và gọi Pet Service để kiểm tra bé thuộc người mua)
                                                         └──► OTP Service (C#, 3005)  sinh / xác thực OTP, gửi email
```

| Thư mục              | Service                                              | Người phụ trách | Công nghệ                                                 | Cổng |
| -------------------- | ---------------------------------------------------- | --------------- | --------------------------------------------------------- | ---- |
| `gateway-ui`         | API Gateway + Web UI                                 | Hương           | PHP                                                       | 8000 |
| `user-service`       | User Service                                         | Trâm            | Node.js, Express, SQLite                                  | 3001 |
| `pet-service`        | Pet Profile Service (bản giữa kỳ)                    | Nhung           | Python, FastAPI (async), SQLAlchemy, SQLite               | 3002 |
| `pet-service-django` | Pet Profile Service (bản cuối kỳ, thay thế bản trên) | Nhung           | Python, Django 5, Django REST Framework, drf-yasg, SQLite | 3002 |
| `shop-service`       | Shop Service (cửa hàng, giỏ hàng)                    | Hương           | Python, FastAPI (async), SQLAlchemy, SQLite               | 3006 |
| `billing-service`    | Billing Service                                      | Sang            | Java, Spring Boot, H2/MySQL                               | 3003 |
| `payment-service`    | Payment/Transaction Service                          | Nhã             | Go, PostgreSQL                                            | 3004 |
| `otp-service`        | OTP & Notification Service                           | Thịnh           | C#, ASP.NET Core                                          | 3005 |
| `otp-service-mock`   | OTP giả, chỉ dùng khi máy không có .NET              | -               | PHP                                                       | 3005 |

Quy ước API giữa các service: xem `API_CONTRACT.md`. Mỗi service có README riêng trong thư mục của mình (`shop-service`, `pet-service-django`, ...).

## 2. Yêu cầu cài đặt

Node.js 20+, Python 3.10+ (đã thử với 3.13), JDK 17+ (đã thử với JDK 25), Go 1.22+, PostgreSQL, PHP 8+ (có bật `curl`), .NET SDK 8+ (cho OTP Service). Cần Internet ở lần chạy đầu để tải thư viện.

## 3. Cách chạy

### 3.0 Cấu trúc thư mục (đặt các thư mục này cạnh nhau trong cùng một thư mục gốc)

```
pawpay/                    ← thư mục gốc, mở PowerShell/cmd tại đây
├── start-all.bat          chạy cả hệ thống
├── stop-all.bat           tắt cả hệ thống
├── reset-data.bat         xóa sạch dữ liệu demo của cả 5 service
├── smtp-config.bat        cấu hình gửi OTP qua Gmail
├── seed.js                nạp thú cưng và hóa đơn mẫu
├── API_CONTRACT.md, README.md
├── tools/                 benchmark_pet.py: đo tốc độ Pet Service (so sánh FastAPI và Django)
├── gateway-ui/            PHP: gateway/ (router) và public/ (trang web, assets/)
├── user-service/          Node.js
├── pet-service/           Python FastAPI (main.py, database.py, auth.py, models.py, schemas.py, templates/)
├── pet-service-django/    Python Django (manage.py, config/, pets/), thay thế pet-service khi chọn "django"
├── shop-service/          Python FastAPI (main.py, database.py, auth.py, models.py, schemas.py)
├── billing-service/       Java Spring Boot (pom.xml, mvnw.cmd, src/)
├── payment-service/       Go (main.go, go.mod, schema.sql)
├── otp-service/           C# (Program.cs, OtpService.csproj...)
└── otp-service-mock/      PHP, chỉ dùng khi máy không có .NET
```

### 3.1 Chạy lần đầu

1. Bật PostgreSQL và tạo CSDL cho Payment Service (một lần): `createdb pawpay_payment`
   (hoặc tạo bằng pgAdmin).
2. Mở **PowerShell** tại thư mục gốc và chạy `.\start-all.bat` (trong PowerShell phải có `.\` ở đầu; trong cmd thì gõ `start-all.bat`).
   File hỏi mật khẩu PostgreSQL, rồi hỏi **Pet Service dùng framework nào** (gõ `django` hoặc `fastapi`, Enter = `fastapi`),
   sau đó mở 7 cửa sổ (User, Pet, Shop, Billing, Payment, OTP, Gateway), mỗi cửa sổ một service, và đặt chung `JWT_SECRET`.
3. Đợi các service khởi động xong (Billing lâu nhất, khoảng 30-60 giây; lần đầu có thể vài phút do tải thư viện).
   Khi cửa sổ Billing hiện `Started BillingServiceApplication` là xong.
4. Chạy `node seed.js` để nạp hồ sơ thú cưng và hóa đơn mẫu.
5. Mở http://localhost:8000 và đăng nhập bằng một trong các tài khoản mẫu bên dưới.

### 3.2 Chạy lại những lần sau

1. `.\stop-all.bat` để tắt các service cũ (tránh lỗi "address already in use").
2. `.\start-all.bat`. Dữ liệu cũ vẫn còn, **không cần** chạy lại `seed.js`.
3. Muốn xóa hết dữ liệu để demo lại từ đầu: `.\stop-all.bat`, `.\reset-data.bat`, `.\start-all.bat`, rồi `node seed.js`.
4. Kết thúc: `.\stop-all.bat`.

### 3.3 Kiểm tra từng service

| Địa chỉ                            | Dùng để                                                                                                             |
| ---------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| http://localhost:8000              | Trang web (Gateway)                                                                                                 |
| http://localhost:3002/docs         | Bản **FastAPI**: Swagger UI của Pet Service (tự sinh, thử API trực tiếp: gõ `Bearer <token>` vào ô `authorization`) |
| http://localhost:3002/redoc        | Bản FastAPI: trang tài liệu ReDoc; cần Internet để tải giao diện, nếu trắng trang thì dùng `/docs`                  |
| http://localhost:3002/openapi.json | Bản FastAPI: đặc tả OpenAPI của Pet Service                                                                         |
| http://localhost:3002/admin/pets   | Bản FastAPI: trang quản lý thú cưng nội bộ                                                                          |
| http://localhost:3002/swagger/     | Bản **Django**: Swagger UI do drf-yasg sinh (nút Authorize nhập `Bearer <token>`, có chữ Bearer)                    |
| http://localhost:3002/redoc/       | Bản Django: ReDoc                                                                                                   |
| http://localhost:3002/admin/       | Bản Django: trang Django Admin, tài khoản `admin` / `admin123` (riêng của Django, không phải tài khoản PawPay)      |
| http://localhost:3006/docs         | Swagger UI của Shop Service (nút Authorize dán JWT)                                                                 |
| http://localhost:3005/health       | Trạng thái OTP Service (xem đang gửi email thật hay chỉ in ra màn hình)                                             |

### 3.4 Gặp lỗi thường gặp

| Hiện tượng                                                                     | Cách xử lý                                                                                                                                           |
| ------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| `start-all.bat` báo không nhận ra lệnh (PowerShell)                            | Gõ `.\start-all.bat`                                                                                                                                 |
| `address already in use`                                                       | Chạy `.\stop-all.bat` rồi `.\start-all.bat`                                                                                                          |
| `node seed.js` báo `fetch failed`                                              | Các service chưa chạy xong; đợi Billing khởi động rồi chạy lại                                                                                       |
| Billing báo `ClassFormatError ... Code length 0`                               | File biên dịch cũ bị hỏng: chạy `.\mvnw.cmd clean` trong `billing-service` (hoặc xóa thư mục `billing-service\target`) rồi chạy lại                  |
| Pet Service báo `No module named 'aiosqlite'`                                  | Trong `pet-service`: `venv\Scripts\activate` rồi `pip install -r requirements.txt`                                                                   |
| Pet Django báo `No module named 'pkg_resources'`                               | Trong `pet-service-django` (đã `activate`): `pip install "setuptools<81"` (file `requirements.txt` mới đã ghim sẵn)                                  |
| Pet Django báo `no such table: pet_profiles`                                   | Thiếu `pets/migrations/__init__.py` hoặc `0001_initial.py`; thêm file rồi chạy `python manage.py migrate` (hoặc `makemigrations pets` rồi `migrate`) |
| Trang Thú cưng trống sau khi đổi sang bản Django                               | Bản Django dùng CSDL riêng; nhập dữ liệu cũ: `python manage.py import_petprofile ..\pet-service\petprofile.db` hoặc chạy `node seed.js`              |
| `start-all.bat` báo `start was unexpected at this time` và chỉ mở User Service | File `.bat` bị sửa sai cú pháp; dùng lại bản gốc của nhóm                                                                                            |
| Trang Cửa hàng báo "Connection refused" (cổng 3006)                            | Shop Service còn đang cài thư viện (`pip install`); đợi dòng `Uvicorn running on ...3006`                                                            |
| Trang Hồ sơ thú cưng báo "Không tải được hồ sơ thú cưng"                       | Pet Service đang chạy bản cũ thiếu `GET /pets/mine/{id}`; kiểm tra `localhost:3002/docs` (hoặc `/swagger/`) và chạy lại Pet Service                  |
| Thanh toán báo "Hóa đơn đã được người khác thanh toán" dù nhập đúng OTP        | Dữ liệu bị lệch giữa các service, xem mục bên dưới và dùng `reset-data.bat`                                                                          |

Chạy từng service thủ công: xem README trong thư mục của từng service. Nhớ đặt **cùng một `JWT_SECRET`** cho mọi service
(nếu không đặt, tất cả đều mặc định dùng `pawpay_dev_secret_2026`).

### 3.5 Chọn Pet Service: FastAPI hay Django (bài cuối kỳ)

Hai bản Pet Service dùng **cùng hợp đồng API và cùng cổng 3002**, nên Gateway, Shop Service và giao diện web không phải sửa gì. Mỗi lần chỉ chạy một bản:

|                               | FastAPI (`pet-service`)                                | Django (`pet-service-django`)                          |
| ----------------------------- | ------------------------------------------------------ | ------------------------------------------------------ |
| Chọn khi chạy `start-all.bat` | Enter hoặc gõ `fastapi`                                | gõ `django`                                            |
| CSDL                          | `pet-service/petprofile.db`                            | `pet-service-django/petprofile_django.db` (tách riêng) |
| Tài liệu API                  | `/docs`, `/redoc`                                      | `/swagger/`, `/redoc/`                                 |
| Trang quản trị                | Tự viết (`/admin/pets`, và trang Quản trị của Gateway) | Django Admin `/admin/` có sẵn                          |

- Đổi bản: tắt dịch vụ cổng 3002 (`stop-all.bat`), chạy lại `start-all.bat` và chọn bản kia.
- Lần đầu dùng bản Django, nhập dữ liệu cũ một lần (trong `pet-service-django`, đã `venv\Scripts\activate`): `python manage.py import_petprofile ..\pet-service\petprofile.db`.
- Đo tốc độ so sánh: chạy **một** bản, rồi `python tools\benchmark_pet.py 2000 16 <id hồ sơ có thật>`; tắt bản đó, chạy bản còn lại và đo lại với cùng tham số. Kết quả phụ thuộc máy nên chỉ so sánh trên cùng một máy.
- Bảng so sánh 7 tiêu chí (đầy đủ tính năng, hiệu năng, bất đồng bộ, kiểm tra dữ liệu, tài liệu API, ORM, trang quản trị) nằm ở mục 3.2 của báo cáo; cách bản Django thể hiện từng tiêu chí nằm trong `pet-service-django/README.md`.

### Tài khoản mẫu

| Tài khoản | Mật khẩu | Vai trò                         | Số dư   |
| --------- | -------- | ------------------------------- | ------- |
| admin     | admin123 | admin (vào được trang Quản trị) | 0       |
| tram      | 123456   | user                            | 500.000 |
| vana      | 123456   | user                            | 100.000 |

### Vì sao mỗi hồ sơ có các dịch vụ khác nhau, và tra cứu được thú cưng của người khác

- Mỗi hồ sơ thú cưng có danh sách hóa đơn riêng, và trang thanh toán chỉ hiện các hóa đơn **chưa trả**. Khi thanh toán xong một dịch vụ thì nó biến mất khỏi danh sách.
  `node seed.js` tạo 4 dịch vụ cho mỗi bé (Mochi, Bông, Lu); chạy lại sẽ bổ sung hóa đơn còn thiếu mà không tạo trùng. Thêm dịch vụ khác ở trang Quản trị, tab Hóa đơn.
- Tra cứu được hồ sơ của người khác là **đúng theo đề**: một người dùng có thể thanh toán cho chính mình hoặc cho người khác, chỉ cần biết mã hồ sơ.
  Trang chỉ hiện tên thú cưng và dịch vụ, không hiện thông tin cá nhân của chủ nuôi.
- Hình con vật trên trang thanh toán lấy từ trường `species` (loài) của hồ sơ; hồ sơ chưa có loài hiện hình dấu chân. Đặt loài ở trang Quản trị, tab Hồ sơ thú cưng.

### Nạp tiền

Hết số dư thì vào mục **Nạp tiền** trên thanh menu (trang `topup.php`): chọn nhanh 50.000 đến 1.000.000 đ hoặc nhập số tiền khác
(mỗi lần từ 10.000 đến 10.000.000 đ). Đây là nạp tiền **mô phỏng** cho bài tập: tiền được cộng ngay vào số dư, không qua cổng thanh toán thật.
Trang cũng hiện lịch sử 20 lần nạp gần nhất. Khi số dư không đủ ở bước xác nhận thanh toán, trang có liên kết "Nạp thêm tiền".

### Hồ sơ thú cưng chi tiết và ảnh

Trang **Thú cưng** (`mypets.php`) liệt kê các bé của người đăng nhập; bấm vào một bé để mở hồ sơ chi tiết (`petprofile.php`): giống, giới tính, màu lông, ngày sinh, cân nặng,
ghi chú sức khỏe, lần tiêm phòng gần nhất, lần khám tiếp theo và ảnh đại diện (tải lên từ máy, trình duyệt tự thu nhỏ về 480px, lưu dạng data URL).
Chỉ chủ nuôi và admin xem hoặc sửa được; tra cứu bằng mã hồ sơ ở trang Thanh toán chỉ trả tên, loài và ảnh (không lộ thông tin chi tiết).
Bé chưa có ảnh thì hiện hình minh họa theo loài (`gateway-ui/assets/pets/`).

### Cửa hàng và giỏ hàng

1. Vào **Cửa hàng** (`shop.php`): xem sản phẩm, lọc theo nhóm, thêm vào giỏ (số lượng không vượt quá tồn kho).
2. Vào **Giỏ hàng** (`cart.php`): đổi số lượng, xóa, chọn bé cần nhận hàng, bấm **Đặt hàng và tạo hóa đơn**.
3. Đặt hàng sẽ kiểm tra bé thuộc về bạn, trừ kho, rồi tạo một hóa đơn bên Billing với tổng tiền đơn hàng. Đơn xuất hiện ở trang **Đơn hàng** (`orders.php`) với trạng thái chưa thanh toán.
4. Trả tiền hóa đơn đó ở trang **Thanh toán** như mọi hóa đơn khác (mã hồ sơ của bé, chọn hóa đơn, OTP). Thanh toán xong, đơn chuyển sang đã thanh toán.
5. Admin quản lý sản phẩm (thêm, sửa, xóa, đổi giá, tồn kho, ảnh) ở **Quản trị → Sản phẩm**. Sản phẩm mẫu và ảnh minh họa nằm ở `shop-service` và `gateway-ui/assets/products/`.

### Thử luồng thanh toán

1. Đăng nhập bằng `tram`.
2. Nhập mã hồ sơ thú cưng (sau `seed.js`: 1 = Mochi, 2 = Bông, 3 = Lu), chọn hóa đơn, bấm Tiếp tục.
3. Tích đồng ý điều khoản, bấm **Xác nhận giao dịch**.
4. Lấy mã OTP: mặc định OTP Service **không gửi email thật**. Mã được in ra cửa sổ "OTP Service 3005" và ghi vào
   `otp-service/data/last_mail.txt`. Nhập mã đó vào trang web (hiệu lực 5 phút, dùng được một lần).
   Muốn gửi email thật, cấu hình SMTP (xem `otp-service/README.md` và các dòng `rem set SMTP_...` trong `start-all.bat`).
5. Thanh toán thành công thì số dư bị trừ, hóa đơn chuyển sang `paid`, giao dịch xuất hiện ở trang Lịch sử.

Nếu máy không có `dotnet`, `start-all.bat` tự dùng OTP giả `otp-service-mock` (chỉ in mã OTP ra cửa sổ, không gửi email).

### Dữ liệu bị lệch giữa các service

Mỗi service giữ dữ liệu riêng nên không được xóa dữ liệu của một service mà bỏ qua các service còn lại. Ví dụ nếu Billing tạo lại hóa đơn
(mã bắt đầu lại từ 1) trong khi Payment vẫn nhớ giao dịch `success` của hóa đơn cũ cùng mã, thanh toán sẽ báo
"Hóa đơn đã được người khác thanh toán" dù nhập đúng OTP. Cách xử lý: chạy `reset-data.bat` (xóa sạch dữ liệu demo của cả 5 service),
rồi `start-all.bat` và `node seed.js`.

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

| Service                  | Thay đổi                                                                                                                                                                                                                                                                                                                                                                                   |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| User (Trâm)              | Thêm `POST /auth/login` (JWT), `GET /users/me`, `POST /users/{id}/deduct` và `/refund`; thêm `username`, `password` (băm bcrypt), `role`; đổi `fullName` thành `full_name`; các route `/admin/users` yêu cầu token admin; thay mảng trong bộ nhớ bằng SQLite; lỗi luôn trả `{ message }`. Trang `index.html` cũ bỏ vì đã có trang Quản trị trong Gateway. Giữ nguyên route "quên mật khẩu" |
| Pet (Nhung), bản giữa kỳ | Chuyển sang async (SQLAlchemy async + `aiosqlite`, route `async def`); thêm trường `species`; khóa JWT mặc định đổi sang giá trị chung của nhóm; thêm `templates/admin.html` và `edit.html` (trước đó thiếu) cho trang admin nội bộ                                                                                                                                                        |
| Billing (Sang)           | Xếp lại thành cấu trúc Maven chuẩn (`src/main/java/...`); `java.version` từ 25 xuống 17 (chạy được trên JDK 17 trở lên); H2 chuyển từ bộ nhớ sang file `data/billingdb` (không mất dữ liệu khi tắt); khóa JWT mặc định đổi sang giá trị chung                                                                                                                                              |
| Payment (Nhã)            | Thêm `go.mod` (thiếu); khóa JWT mặc định thay vì thoát chương trình; lấy hóa đơn bằng `GET /bills/{id}` thay vì tải cả danh sách; giao dịch `pending` quá 5 phút tự chuyển `failed` khi xem danh sách                                                                                                                                                                                      |

Bổ sung sau giữa kỳ (do Hương làm, trên nền bài của nhóm):

| Phần                  | Thay đổi                                                                                                                                                                                                                                                             |
| --------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Pet Service (FastAPI) | Thêm các trường chi tiết và `photo`; thêm `GET /pets/mine`, `GET, PUT /pets/mine/{id}`; `GET /pets/{code}` chỉ trả thông tin công khai; xóa trả 200 kèm `message`; tự thêm cột còn thiếu khi khởi động (`database.py`); lỗi 404 của Starlette cũng trả `{ message }` |
| Pet Service (Django)  | Bản mới `pet-service-django`, cùng hợp đồng API với bản FastAPI (xem mục 3.5)                                                                                                                                                                                        |
| Shop Service          | Dịch vụ mới (cổng 3006): sản phẩm, giỏ hàng, checkout, đơn hàng                                                                                                                                                                                                      |
| Gateway + Web UI      | Thêm route `/api/my-pets/{id}`, `/api/shop/products`, `/api/cart`, `/api/checkout`, `/api/orders`, `/api/admin/products`; trang mới `mypets`, `petprofile`, `shop`, `cart`, `orders`; giao diện xanh mint và vàng kem, hình thú cưng và sản phẩm                     |

Các file khác của từng bạn giữ nguyên.

## 5. Lưu ý và hạn chế

- Các service chỉ nên được truy cập qua Gateway; API nội bộ (`deduct`, `refund`, `pay`) không được Gateway mở ra ngoài.
- Mỗi service dùng CSDL riêng, các khóa ngoại (`user_id`, `bill_id`...) chỉ là tham chiếu logic giữa các service.
- Lần chạy đầu, `billing-service` tự tải Maven và thư viện nên cần có Internet (có thể mất vài phút).
- Ảnh thú cưng và ảnh sản phẩm tải lên được lưu thẳng trong CSDL dạng data URL (đã giới hạn khoảng 400.000 ký tự); hợp với bài tập, không dùng cho hệ thống lớn.
- Shop Service tạo hóa đơn Billing bằng token nội bộ role `admin`. Bản Billing nào cũng được, miễn đúng `API_CONTRACT.md`.
- Trước khi nộp: xóa mật khẩu ứng dụng Gmail trong `smtp-config.bat` (nếu đã điền), và chạy lại toàn bộ luồng bằng cả hai bản Pet Service.
- OTP Service (`otp-service`) đã được viết theo `API_CONTRACT.md`. Nếu Thịnh có bản riêng, thay thư mục `otp-service` bằng bản đó, miễn đúng các API trong hợp đồng.
