<?php
// Địa chỉ của từng service. Cả nhóm thống nhất xong thì chỉ cần sửa ở đây. Khi chạy bằng Docker, docker-compose.yml đặt các biến môi trường *_SERVICE_URL.
return [
    'user'    => getenv('USER_SERVICE_URL') ?: 'http://localhost:3001',  // Trâm  - Node.js
    'pet'     => getenv('PET_SERVICE_URL') ?: 'http://localhost:3002',  // Nhung - Python
    'billing' => getenv('BILLING_SERVICE_URL') ?: 'http://localhost:3003',  // Sang  - Java
    'payment' => getenv('PAYMENT_SERVICE_URL') ?: 'http://localhost:3004',  // Nhã   - Go
    'otp'     => getenv('OTP_SERVICE_URL') ?: 'http://localhost:3005',  // Thịnh - C#
    'shop'    => getenv('SHOP_SERVICE_URL') ?: 'http://localhost:3006',  // Cửa hàng - Python (FastAPI)
];