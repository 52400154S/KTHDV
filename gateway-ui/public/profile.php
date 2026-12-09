<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['token'])) {
    header('Location: /public/login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Hồ sơ cá nhân - PawPay</title>
  <link rel="stylesheet" href="/assets/style.css">
  <style>
    .topbar { background: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 8px rgba(0,0,0,.05); }
    .topbar .logo { font-weight: 700; color: var(--mint-dark); font-size: 20px; }
    .topbar a, .topbar button { margin-left: 16px; color: var(--mint-dark); background: none; border: none; font-size: 15px; cursor: pointer; text-decoration: none; }
    .page { max-width: 640px; margin: 24px auto; padding: 0 16px; }
    .page .card { max-width: none; margin-bottom: 16px; }
    h2 { margin: 0 0 14px; font-size: 18px; color: var(--mint-dark); }
    .me { display: flex; align-items: center; gap: 14px; margin-bottom: 18px; }
    .me .avatar { width: 64px; height: 64px; border-radius: 50%; background: var(--yellow); display: flex; align-items: center; justify-content: center; font-size: 36px; }
    .me .name { font-size: 20px; font-weight: 800; }
    .me .sub { color: var(--muted); font-size: 13px; }
    .field input[readonly] { background: #eef3f2; color: var(--muted); }
    .hidden { display: none; }
  </style>
</head>
<body>
  <div class="topbar">
    <span class="logo">🐶 PawPay</span>
    <span>
      <a href="/public/payment.php">Thanh toán</a>
      <a href="/public/mypets.php">Thú cưng</a>
      <a href="/public/shop.php">Cửa hàng</a>
      <a href="/public/topup.php">Nạp tiền</a>
      <a href="/public/history.php">Lịch sử</a>
      <a href="/public/profile.php">Hồ sơ</a>
      <a href="/public/admin.php" id="adminLink" class="hidden">Quản trị</a>
      <button id="logoutBtn">Đăng xuất</button>
    </span>
  </div>

  <div class="page">
    <div id="alert" class="alert"></div>

    <div class="card">
      <div class="me">
        <div class="avatar">🐾</div>
        <div>
          <div class="name" id="meName">...</div>
          <div class="sub" id="meSub"></div>
        </div>
      </div>

      <h2>Thông tin cá nhân</h2>
      <div class="field">
        <label for="username">Tên đăng nhập</label>
        <input id="username" readonly>
      </div>
      <div class="field">
        <label for="fullName">Họ và tên</label>
        <input id="fullName" maxlength="100">
      </div>
      <div class="field">
        <label for="phone">Số điện thoại</label>
        <input id="phone" maxlength="15" inputmode="tel">
      </div>
      <div class="field">
        <label for="email">Email nhận mã OTP</label>
        <input id="email" type="email" maxlength="100">
      </div>
      <button class="btn" id="saveBtn">Lưu thay đổi</button>
    </div>

    <div class="card">
      <h2>Đổi mật khẩu</h2>
      <div class="field">
        <label for="oldPw">Mật khẩu hiện tại</label>
        <input id="oldPw" type="password" autocomplete="current-password">
      </div>
      <div class="field">
        <label for="newPw">Mật khẩu mới (ít nhất 6 ký tự)</label>
        <input id="newPw" type="password" autocomplete="new-password">
      </div>
      <div class="field">
        <label for="newPw2">Nhập lại mật khẩu mới</label>
        <input id="newPw2" type="password" autocomplete="new-password">
      </div>
      <button class="btn btn-orange" id="pwBtn">Đổi mật khẩu</button>
    </div>
  </div>

  <script>
    const $ = id => document.getElementById(id);
    const unwrap = x => (x && x.data !== undefined ? x.data : x);
    const money = n => new Intl.NumberFormat('vi-VN').format(n) + ' đ';

    function showAlert(msg, type) {
      $('alert').textContent = msg;
      $('alert').className = 'alert ' + type;
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    async function api(url, options = {}) {
      const res = await fetch(url, { headers: { 'Content-Type': 'application/json' }, ...options });
      if (res.status === 401 && url === '/api/me') { window.location.href = '/public/login.php'; return null; }
      let data = {};
      try { data = await res.json(); } catch (e) {}
      return { ok: res.ok, status: res.status, data };
    }

    function fill(u) {
      $('meName').textContent = u.full_name || u.username;
      $('meSub').textContent = '@' + u.username + ' · Số dư ' + money(u.balance || 0);
      $('username').value = u.username || '';
      $('fullName').value = u.full_name || '';
      $('phone').value = u.phone || '';
      $('email').value = u.email || '';
      if (u.role === 'admin') $('adminLink').classList.remove('hidden');
    }

    async function load() {
      const r = await api('/api/me');
      if (!r) return;
      if (!r.ok) { showAlert(r.data.message || 'Không tải được hồ sơ.', 'error'); return; }
      fill(unwrap(r.data));
    }

    $('saveBtn').addEventListener('click', async () => {
      $('saveBtn').disabled = true;
      const r = await api('/api/me', {
        method: 'PUT',
        body: JSON.stringify({
          full_name: $('fullName').value,
          phone: $('phone').value,
          email: $('email').value
        })
      });
      $('saveBtn').disabled = false;
      if (r && r.ok) { fill(unwrap(r.data)); showAlert('Đã lưu hồ sơ.', 'success'); }
      else showAlert((r && r.data.message) || 'Không lưu được hồ sơ.', 'error');
    });

    $('pwBtn').addEventListener('click', async () => {
      if ($('newPw').value !== $('newPw2').value) { showAlert('Hai mật khẩu mới không giống nhau.', 'error'); return; }
      $('pwBtn').disabled = true;
      const r = await api('/api/me/password', {
        method: 'POST',
        body: JSON.stringify({ old_password: $('oldPw').value, new_password: $('newPw').value })
      });
      $('pwBtn').disabled = false;
      if (r && r.ok) {
        $('oldPw').value = $('newPw').value = $('newPw2').value = '';
        showAlert('Đã đổi mật khẩu.', 'success');
      } else {
        showAlert((r && r.data.message) || 'Không đổi được mật khẩu.', 'error');
      }
    });

    $('logoutBtn').addEventListener('click', async () => {
      await fetch('/api/logout', { method: 'POST' });
      window.location.href = '/public/login.php';
    });

    load();
  </script>
</body>
</html>