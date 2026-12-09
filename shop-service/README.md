# Shop Service (FastAPI, cổng 3006)

Cửa hàng vật phẩm thú cưng và giỏ hàng. Dữ liệu trong `shop.db` (SQLite), tự tạo và nạp 9 sản phẩm mẫu ở lần chạy đầu.

    cd shop-service
    python -m venv venv
    venv\Scripts\activate
    pip install -r requirements.txt
    uvicorn main:app --port 3006

Tài liệu API: http://localhost:3006/docs (nút Authorize dán JWT).

| Method              | Đường dẫn                          | Quyền     |
| ------------------- | ---------------------------------- | --------- |
| GET                 | /products                          | đăng nhập |
| POST / PUT / DELETE | /products, /products/{id}          | admin     |
| GET                 | /cart                              | đăng nhập |
| POST                | /cart/items {product_id, quantity} | đăng nhập |
| PUT / DELETE        | /cart/items/{product_id}           | đăng nhập |
| POST                | /checkout {pet_profile_id}         | đăng nhập |
| GET                 | /orders                            | đăng nhập |

Checkout: kiểm tra bé thuộc người mua (Pet Service), trừ kho nguyên tử, tạo hóa đơn Billing, rồi ghi đơn.
Người dùng trả tiền hóa đơn đó bằng luồng thanh toán + OTP có sẵn. Trạng thái đơn lấy từ hóa đơn Billing.
