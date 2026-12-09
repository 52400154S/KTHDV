<?php
// PawPay API Gateway - nhận request từ Web UI và chuyển sang các service.
require __DIR__ . '/ServiceClient.php';

$path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// Vào thẳng http://localhost:8000/ thì chuyển tới trang đăng nhập
if ($path === '/') {
    header('Location: /public/login.php');
    exit;
}

// Không phải /api/* thì để PHP server phục vụ file bình thường (public/*.php, assets...)
if (strpos($path, '/api/') !== 0) {
    return false;
}

session_start(); // chỉ mở session cho request /api/*

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$client = new ServiceClient();
$body   = json_decode(file_get_contents('php://input'), true);
$token  = $_SESSION['token'] ?? null;

// ---------- Route công khai ----------
if ($method === 'POST' && $path === '/api/login') {
    $res = $client->call('user', 'POST', '/auth/login', $body);
    if ($res['status'] === 200) {
        // Giả định User Service trả { data: { token: "..." } } hoặc { token: "..." }
        $_SESSION['token'] = $res['data']['data']['token'] ?? $res['data']['token'] ?? null;
        unset($_SESSION['is_admin']); // đăng nhập lại thì kiểm tra quyền admin lại từ đầu
        respond(200, ['success' => true]);
    }
    respond($res['status'], $res['data']);
}

if ($method === 'POST' && $path === '/api/logout') {
    session_destroy();
    respond(200, ['success' => true]);
}

// ---------- Từ đây trở xuống bắt buộc đã đăng nhập ----------
if (!$token) {
    respond(401, ['message' => 'Chưa đăng nhập']);
}

// Tài khoản đang đăng nhập
if ($method === 'GET' && $path === '/api/me') {
    $res = $client->call('user', 'GET', '/users/me', null, $token);
    respond($res['status'], $res['data']);
}

// Hồ sơ cá nhân: sửa họ tên, số điện thoại, email; đổi mật khẩu
if ($method === 'PUT' && $path === '/api/me') {
    $res = $client->call('user', 'PUT', '/users/me', $body, $token);
    respond($res['status'], $res['data']);
}

if ($method === 'POST' && $path === '/api/me/password') {
    $res = $client->call('user', 'POST', '/users/me/password', $body, $token);
    respond($res['status'], $res['data']);
}

// Thú cưng của tôi: gom Pet Service (hồ sơ của mình) và Billing (hóa đơn từng bé) thành 1 JSON
if ($method === 'GET' && $path === '/api/my-pets') {
    $pets = $client->call('pet', 'GET', '/pets/mine', null, $token);
    if ($pets['status'] !== 200) {
        respond($pets['status'], $pets['data']);
    }
    $list = $pets['data']['data'] ?? $pets['data'];
    $out  = [];
    foreach ((is_array($list) ? $list : []) as $pet) {
        $bills = $client->call('billing', 'GET', '/bills?pet_profile_id=' . urlencode((string)$pet['id']), null, $token);
        if ($bills['status'] !== 200) {
            $msg = $bills['data']['message'] ?? 'Không lấy được hóa đơn';
            respond($bills['status'] >= 400 ? $bills['status'] : 502, ['message' => $msg]);
        }
        $items = $bills['data']['data'] ?? $bills['data'];
        $pet['bills'] = is_array($items) ? $items : [];
        $out[] = $pet;
    }
    respond(200, $out);
}

// Hồ sơ chi tiết của một bé (chỉ chủ nuôi hoặc admin): xem kèm hóa đơn, và sửa
if (preg_match('#^/api/my-pets/(\d+)$#', $path, $m)) {
    if ($method === 'PUT') {
        $res = $client->call('pet', 'PUT', '/pets/mine/' . $m[1], $body, $token);
        respond($res['status'], $res['data']);
    }
    if ($method === 'GET') {
        $pet = $client->call('pet', 'GET', '/pets/mine/' . $m[1], null, $token);
        if ($pet['status'] !== 200) {
            respond($pet['status'], $pet['data']);
        }
        $out   = $pet['data']['data'] ?? $pet['data'];
        $bills = $client->call('billing', 'GET', '/bills?pet_profile_id=' . urlencode($m[1]), null, $token);
        $items = $bills['status'] === 200 ? ($bills['data']['data'] ?? $bills['data']) : [];
        $out['bills'] = is_array($items) ? $items : [];
        respond(200, $out);
    }
    respond(405, ['message' => 'Method không được hỗ trợ']);
}

// Cửa hàng: sản phẩm, giỏ hàng, thanh toán giỏ (tạo hóa đơn), đơn hàng
if ($method === 'GET' && $path === '/api/shop/products') {
    $res = $client->call('shop', 'GET', '/products', null, $token);
    respond($res['status'], $res['data']);
}
if ($path === '/api/cart' && $method === 'GET') {
    $res = $client->call('shop', 'GET', '/cart', null, $token);
    respond($res['status'], $res['data']);
}
if ($path === '/api/cart/items' && $method === 'POST') {
    $res = $client->call('shop', 'POST', '/cart/items', $body, $token);
    respond($res['status'], $res['data']);
}
if (preg_match('#^/api/cart/items/(\d+)$#', $path, $m) && in_array($method, ['PUT', 'DELETE'], true)) {
    $res = $client->call('shop', $method, '/cart/items/' . $m[1], $body, $token);
    respond($res['status'], $res['data']);
}
if ($method === 'POST' && $path === '/api/checkout') {
    $res = $client->call('shop', 'POST', '/checkout', $body, $token);
    respond($res['status'], $res['data']);
}
if ($method === 'GET' && $path === '/api/orders') {
    $res = $client->call('shop', 'GET', '/orders', null, $token);
    respond($res['status'], $res['data']);
}

// Nạp tiền vào tài khoản đang đăng nhập (mô phỏng) và xem lịch sử nạp
if ($method === 'POST' && $path === '/api/topup') {
    $res = $client->call('user', 'POST', '/users/me/topup', $body, $token);
    respond($res['status'], $res['data']);
}

if ($method === 'GET' && $path === '/api/topups') {
    $res = $client->call('user', 'GET', '/users/me/topups', null, $token);
    respond($res['status'], $res['data']);
}

// Trang thanh toán: gom 3 nguồn (User + Pet + Billing) thành 1 JSON
if ($method === 'GET' && $path === '/api/payment-info') {
    $petCode = $_GET['pet_code'] ?? '';
    if ($petCode === '') {
        respond(400, ['message' => 'Thiếu mã hồ sơ thú cưng (pet_code)']);
    }

    $me  = $client->call('user', 'GET', '/users/me', null, $token);
    $pet = $client->call('pet', 'GET', '/pets/' . urlencode($petCode), null, $token);
    if ($pet['status'] !== 200) {
        respond($pet['status'], $pet['data']);
    }

    $petId = $pet['data']['data']['id'] ?? $pet['data']['id'] ?? null;
    $bills = $client->call('billing', 'GET', '/bills?pet_profile_id=' . urlencode((string)$petId) . '&status=unpaid', null, $token);

    // Billing lỗi hoặc chưa chạy thì báo đúng nguyên nhân, không trả dữ liệu lỗi như thể là danh sách hóa đơn
    if ($bills['status'] !== 200) {
        $msg = $bills['data']['message'] ?? 'Không lấy được danh sách hóa đơn';
        respond($bills['status'] >= 400 ? $bills['status'] : 502, ['message' => $msg]);
    }

    respond(200, [
        'payer' => $me['data'],      // người nộp tiền (không cho sửa)
        'pet'   => $pet['data'],     // thông tin hồ sơ thú cưng
        'bills' => $bills['data'],   // hóa đơn chưa thanh toán
    ]);
}

// Tra cứu hồ sơ thú cưng theo mã
if ($method === 'GET' && preg_match('#^/api/pets/([^/]+)$#', $path, $m)) {
    $res = $client->call('pet', 'GET', '/pets/' . urlencode($m[1]), null, $token);
    respond($res['status'], $res['data']);
}

// Tạo giao dịch (Payment Service sẽ kiểm tra số dư, hóa đơn và gọi OTP Service)
if ($method === 'POST' && $path === '/api/payments') {
    $res = $client->call('payment', 'POST', '/payments', $body, $token);
    respond($res['status'], $res['data']);
}

// Xác nhận giao dịch bằng OTP
if ($method === 'POST' && preg_match('#^/api/payments/([^/]+)/confirm$#', $path, $m)) {
    $res = $client->call('payment', 'POST', '/payments/' . urlencode($m[1]) . '/confirm', $body, $token);
    respond($res['status'], $res['data']);
}

// Lịch sử giao dịch
if ($method === 'GET' && $path === '/api/transactions') {
    $res = $client->call('payment', 'GET', '/transactions', null, $token);
    respond($res['status'], $res['data']);
}

// ---------- Admin: /api/admin/{resource}[/{id}] ----------
// Mỗi resource ứng với 1 service, chỉ cho phép đúng các method được khai báo.
if (preg_match('#^/api/admin/([a-z-]+)(?:/([^/]+))?$#', $path, $m)) {
    $resources = [
        'users'        => ['service' => 'user',    'path' => '/admin/users',         'methods' => ['GET', 'POST', 'PUT', 'DELETE']],
        'pets'         => ['service' => 'pet',     'path' => '/pets',                'methods' => ['GET', 'POST', 'PUT', 'DELETE']],
        'products'     => ['service' => 'shop',    'path' => '/products',            'methods' => ['GET', 'POST', 'PUT', 'DELETE']],
        'bills'        => ['service' => 'billing', 'path' => '/bills',               'methods' => ['GET', 'POST', 'PUT', 'DELETE']],
        'transactions' => ['service' => 'payment', 'path' => '/admin/transactions',  'methods' => ['GET']],
        'otp-logs'     => ['service' => 'otp',     'path' => '/admin/otp-logs',      'methods' => ['GET']],
    ];

    $name = $m[1];
    $id   = $m[2] ?? null;
    if (!isset($resources[$name])) {
        respond(404, ['message' => 'Resource không tồn tại']);
    }

    // Kiểm tra quyền admin (hỏi User Service 1 lần rồi nhớ trong session)
    if (!isset($_SESSION['is_admin'])) {
        $me   = $client->call('user', 'GET', '/users/me', null, $token);
        $user = $me['data']['data'] ?? $me['data'] ?? [];
        $_SESSION['is_admin'] = (($user['role'] ?? '') === 'admin');
    }
    if (!$_SESSION['is_admin']) {
        respond(403, ['message' => 'Bạn không có quyền truy cập trang quản trị']);
    }

    $cfg = $resources[$name];
    if (!in_array($method, $cfg['methods'], true)) {
        respond(405, ['message' => 'Method không được hỗ trợ']);
    }

    $target = $cfg['path'] . ($id !== null ? '/' . urlencode($id) : '');
    if (!empty($_SERVER['QUERY_STRING'])) {
        $target .= '?' . $_SERVER['QUERY_STRING'];
    }
    $res = $client->call($cfg['service'], $method, $target, $body, $token);
    respond($res['status'], $res['data']);
}

respond(404, ['message' => 'Không tìm thấy route']);