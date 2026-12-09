# Pet Profile Service (Python, FastAPI) - cổng 3002

Chạy: `pip install -r requirements.txt` rồi `uvicorn main:app --port 3002`
(hoặc dùng `start-all.bat` ở thư mục gốc). CSDL SQLite tự tạo (`petprofile.db`).

Service dùng FastAPI bất đồng bộ (async route, SQLAlchemy async + `aiosqlite`).
Tài liệu API tự sinh: `http://localhost:3002/docs` (Swagger UI), `/redoc`, `/openapi.json`.

API đúng `API_CONTRACT.md`: `GET /pets/{code}` (user), `GET/POST /pets`, `PUT/DELETE /pets/{id}` (admin).
Dùng chung `JWT_SECRET` với cả nhóm (xem README ở thư mục gốc).
Trang `/admin/pets` chỉ để test nội bộ, không có đăng nhập, không dùng khi demo qua Gateway.
