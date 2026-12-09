<?php
// ============================================================
//  MOCK OTP SERVICE (cổng 3005) - CHỈ DÙNG ĐỂ TEST
//  Giả lập OTP Service của Thịnh trong lúc chờ bản thật.
//  Không kiểm tra JWT, không gửi email thật. Mã OTP được in ra
//  cửa sổ terminal đang chạy và ghi vào otp-service-mock/last_otp.txt.
//
//  Chạy:  php -S localhost:3005 otp-service-mock/index.php
//  Khi có service thật của Thịnh thì tắt mock này đi.
// ============================================================

$store = __DIR__ . '/otp-store.json';

header('Content-Type: application/json; charset=utf-8');

function out(int $status, $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function load_store(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function save_store(string $file, array $data): void
{
    file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}

$path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$body   = json_decode(file_get_contents('php://input'), true) ?: [];

if ($method === 'GET' && $path === '/health') {
    out(200, ['status' => 'ok', 'service' => 'MOCK otp']);
}

// Sinh OTP: 6 số, hiệu lực 5 phút, không trùng với OTP còn hiệu lực của giao dịch khác
if ($method === 'POST' && $path === '/otp/generate') {
    $txId  = $body['transaction_id'] ?? null;
    $email = $body['email'] ?? '';
    if (!$txId) {
        out(400, ['message' => 'Thiếu transaction_id']);
    }

    $rows = load_store($store);
    $now  = time();

    $active = [];
    foreach ($rows as $r) {
        if (!$r['used'] && strtotime($r['expires_at']) > $now) {
            $active[] = $r['code'];
        }
    }
    do {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    } while (in_array($code, $active, true));

    $ids = array_column($rows, 'id');
    $rows[] = [
        'id'             => $ids ? max($ids) + 1 : 1,
        'transaction_id' => $txId,
        'code'           => $code,
        'expires_at'     => date('c', $now + 300),
        'used'           => false,
        'email'          => $email,
    ];
    save_store($store, $rows);

    $line = "[MOCK OTP] giao dịch $txId, gửi tới $email, mã OTP: $code (hiệu lực 5 phút)";
    error_log($line);
    file_put_contents(__DIR__ . '/last_otp.txt', $line . PHP_EOL, LOCK_EX);

    out(200, ['message' => 'Đã gửi OTP']);
}

// Xác thực OTP: đúng, còn hạn, chưa dùng -> đánh dấu đã dùng (chỉ dùng được một lần)
if ($method === 'POST' && $path === '/otp/verify') {
    $txId = $body['transaction_id'] ?? null;
    $code = trim((string) ($body['code'] ?? ''));
    if (!$txId || $code === '') {
        out(400, ['message' => 'Thiếu transaction_id hoặc code']);
    }

    $rows = load_store($store);
    $now  = time();
    foreach ($rows as $i => $r) {
        if ((string) $r['transaction_id'] !== (string) $txId || $r['code'] !== $code) {
            continue;
        }
        if ($r['used']) {
            out(400, ['message' => 'Mã OTP đã được sử dụng']);
        }
        if (strtotime($r['expires_at']) <= $now) {
            out(400, ['message' => 'Mã OTP đã hết hạn']);
        }
        $rows[$i]['used'] = true;
        save_store($store, $rows);
        out(200, ['message' => 'OTP hợp lệ']);
    }
    out(400, ['message' => 'Mã OTP không đúng']);
}

// Email xác nhận giao dịch thành công (mock: chỉ ghi log)
if ($method === 'POST' && $path === '/notifications/success') {
    error_log('[MOCK OTP] email xác nhận tới ' . ($body['email'] ?? '?') . ' - giao dịch ' . ($body['transaction_id'] ?? '?'));
    out(200, ['message' => 'Đã gửi email xác nhận']);
}

// Log OTP cho trang admin
if ($method === 'GET' && $path === '/admin/otp-logs') {
    $logs = array_map(fn($r) => [
        'id'             => $r['id'],
        'transaction_id' => $r['transaction_id'],
        'code'           => $r['code'],
        'expires_at'     => $r['expires_at'],
        'used'           => $r['used'],
    ], array_reverse(load_store($store)));
    out(200, $logs);
}

out(404, ['message' => 'Không tìm thấy route']);