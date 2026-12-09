<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Đã đăng nhập rồi thì chuyển thẳng sang trang thanh toán
if (!empty($_SESSION['token'])) {
    header('Location: /public/payment.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Đăng nhập - PawPay</title>
  <link rel="stylesheet" href="/assets/style.css">
</head>
<body class="login">
  <div class="auth-wrap">
    <div class="card">
      <div class="brand">
        <div class="animals"><span>🐶</span><span>🐱</span><span>🐰</span><span>🐹</span><span>🐦</span></div>
        <h1>PawPay</h1>
        <p>Thanh toán dịch vụ chăm sóc thú cưng</p>
      </div>

      <div id="alert" class="alert"></div>

      <div class="field">
        <label for="username">Tên đăng nhập</label>
        <input type="text" id="username" autocomplete="username" autofocus>
      </div>
      <div class="field">
        <label for="password">Mật khẩu</label>
        <input type="password" id="password" autocomplete="current-password">
      </div>

      <button class="btn" id="loginBtn">Đăng nhập</button>
    </div>
  </div>

  <script>
    const alertBox = document.getElementById('alert');
    const btn = document.getElementById('loginBtn');

    function showError(msg) {
      alertBox.textContent = msg;
      alertBox.className = 'alert error';
    }

    async function login() {
      const username = document.getElementById('username').value.trim();
      const password = document.getElementById('password').value;

      if (!username || !password) {
        showError('Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.');
        return;
      }

      btn.disabled = true;
      btn.textContent = 'Đang đăng nhập...';

      try {
        const res = await fetch('/api/login', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ username, password })
        });
        const data = await res.json();

        if (res.ok) {
          window.location.href = '/public/payment.php';
          return;
        }
        showError(data.message || 'Sai tên đăng nhập hoặc mật khẩu.');
      } catch (e) {
        showError('Không kết nối được máy chủ. Vui lòng thử lại.');
      }

      btn.disabled = false;
      btn.textContent = 'Đăng nhập';
    }

    btn.addEventListener('click', login);
    document.addEventListener('keydown', e => { if (e.key === 'Enter') login(); });
  </script>
</body>
</html>