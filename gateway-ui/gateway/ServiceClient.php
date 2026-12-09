<?php
// Gọi HTTP sang các service bằng cURL.
class ServiceClient
{
    private array $services;

    public function __construct()
    {
        $this->services = require __DIR__ . '/../config/services.php';
    }

    /**
     * @param string $service  tên service: user | pet | billing | payment | otp
     * @param string $method   GET | POST | PUT | DELETE
     * @param string $path     ví dụ: /users/1
     * @param array|null $body dữ liệu gửi đi (JSON)
     * @param string|null $token token đăng nhập (nếu có)
     * @return array ['status' => int, 'data' => mixed]
     */
    public function call(string $service, string $method, string $path, ?array $body = null, ?string $token = null): array
    {
        if (!isset($this->services[$service])) {
            return ['status' => 500, 'data' => ['message' => "Service '$service' không tồn tại"]];
        }

        $url = $this->services[$service] . $path;
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($token) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 10,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $response = curl_exec($ch);
        $status   = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        // Service tắt hoặc không kết nối được
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            return ['status' => 503, 'data' => ['message' => "Không kết nối được service '$service': $error"]];
        }
        curl_close($ch);

        return ['status' => $status, 'data' => json_decode($response, true)];
    }
}