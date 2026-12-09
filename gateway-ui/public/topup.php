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
  <title>Nạp tiền - PawPay</title>
  <link rel="stylesheet" href="/assets/style.css">
  <style>
    .topbar { background: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 8px rgba(0,0,0,.05); }
    .topbar .logo { font-weight: 700; color: var(--mint-dark); font-size: 20px; }
    .topbar a, .topbar button { margin-left: 16px; color: var(--mint-dark); background: none; border: none; font-size: 15px; cursor: pointer; text-decoration: none; }
    .page { max-width: 640px; margin: 24px auto; padding: 0 16px; }
    .page .card { max-width: none; margin-bottom: 16px; }
    h2 { margin: 0 0 14px; font-size: 18px; color: var(--mint-dark); }
    .balance { text-align: center; padding: 8px 0 4px; }
    .balance .label { color: var(--muted); font-size: 14px; }
    .balance .value { font-size: 34px; font-weight: 700; color: var(--mint-dark); margin-top: 4px; }
    .chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; }
    .chip { padding: 9px 16px; border-radius: 20px; border: 1.5px solid #d5e5e2; background: #fff; cursor: pointer; font-size: 14px; color: var(--text); }
    .chip.active { background: var(--mint); border-color: var(--mint); color: #fff; font-weight: 600; }
    .note { font-size: 13px; color: var(--muted); background: var(--mint-light); padding: 10px; border-radius: 10px; margin: 12px 0; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    th { text-align: left; background: var(--mint-light); color: var(--mint-dark); padding: 10px; }
    td { padding: 10px; border-bottom: 1px solid #e3eeec; }
    td.amount, th.amount { text-align: right; font-weight: 600; white-space: nowrap; }
    .empty { text-align: center; color: var(--muted); padding: 20px 0; }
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
      <div class="balance">
        <div style="font-size:48px;line-height:1">🐷</div>
        <div class="label">Số dư khả dụng</div>
        <div class="value" id="balance">...</div>
      </div>
    </div>

    <div class="card">
      <h2>Nạp tiền vào tài khoản</h2>
      <div class="chips" id="chips"></div>
      <div class="field">
        <label for="amount">Hoặc nhập số tiền khác (đ)</label>
        <input type="number" id="amount" min="10000" max="10000000" step="1000" placeholder="Ví dụ 250000">
      </div>
      <div class="note">
        Nạp tiền mô phỏng cho bài tập: tiền được cộng ngay vào số dư, không qua cổng thanh toán thật.
        Mỗi lần nạp từ 10.000 đến 10.000.000 đ.
      </div>
      <button class="btn" id="topupBtn">Nạp tiền</button>
    </div>

    <div class="card">
      <h2>Lịch sử nạp tiền gần đây</h2>
      <table>
        <thead><tr><th>Thời gian</th><th class="amount">Số tiền</th></tr></thead>
        <tbody id="rows"></tbody>
      </table>
      <div id="empty" class="empty">Đang tải...</div>
    </div>
  </div>

  <script>
    const $ = id => document.getElementById(id);
    const unwrap = x => (x && x.data !== undefined ? x.data : x);
    const money = n => new Intl.NumberFormat('vi-VN').format(n) + ' đ';
    const MIN = 10000, MAX = 10000000;
    const QUICK = [50000, 100000, 200000, 500000, 1000000];

    function showAlert(msg, type) { $('alert').textContent = msg; $('alert').className = 'alert ' + type; }

    async function api(url, options = {}) {
      const res = await fetch(url, { headers: { 'Content-Type': 'application/json' }, ...options });
      if (res.status === 401) { window.location.href = '/public/login.php'; return null; }
      let data = {};
      try { data = await res.json(); } catch (e) {}
      return { ok: res.ok, status: res.status, data };
    }

    // Các nút chọn nhanh số tiền
    QUICK.forEach(v => {
      const b = document.createElement('button');
      b.className = 'chip';
      b.textContent = money(v);
      b.addEventListener('click', () => {
        $('amount').value = v;
        document.querySelectorAll('.chip').forEach(c => c.classList.remove('active'));
        b.classList.add('active');
      });
      $('chips').appendChild(b);
    });
    $('amount').addEventListener('input', () => {
      document.querySelectorAll('.chip').forEach(c => c.classList.remove('active'));
    });

    async function loadBalance() {
      const r = await api('/api/me');
      if (!r || !r.ok) { $('balance').textContent = '-'; return; }
      const me = unwrap(r.data);
      $('balance').textContent = money(me.balance ?? 0);
      if (me.role === 'admin') $('adminLink').classList.remove('hidden');
    }

    async function loadHistory() {
      const r = await api('/api/topups');
      $('rows').innerHTML = '';
      if (!r || !r.ok) { $('empty').textContent = 'Không tải được lịch sử nạp tiền.'; return; }
      const list = unwrap(r.data) || [];
      if (!Array.isArray(list) || list.length === 0) { $('empty').textContent = 'Bạn chưa nạp tiền lần nào.'; return; }
      $('empty').textContent = '';
      list.forEach(t => {
        const tr = document.createElement('tr');
        const time = document.createElement('td');
        time.textContent = new Date(t.created_at).toLocaleString('vi-VN');
        const amt = document.createElement('td');
        amt.className = 'amount';
        amt.textContent = '+' + money(t.amount);
        tr.append(time, amt);
        $('rows').appendChild(tr);
      });
    }

    async function topup() {
      const amount = Number($('amount').value);
      if (!Number.isInteger(amount) || amount < MIN || amount > MAX) {
        showAlert('Số tiền nạp phải là số nguyên từ ' + money(MIN) + ' đến ' + money(MAX) + '.', 'error');
        return;
      }
      $('topupBtn').disabled = true;
      const r = await api('/api/topup', { method: 'POST', body: JSON.stringify({ amount }) });
      $('topupBtn').disabled = false;
      if (!r) return;
      if (!r.ok) { showAlert(r.data.message || 'Nạp tiền không thành công.', 'error'); return; }

      const d = unwrap(r.data);
      showAlert('Đã nạp ' + money(d.amount) + '. Số dư mới: ' + money(d.balance) + '.', 'success');
      $('amount').value = '';
      document.querySelectorAll('.chip').forEach(c => c.classList.remove('active'));
      loadBalance();
      loadHistory();
    }

    $('topupBtn').addEventListener('click', topup);
    $('amount').addEventListener('keydown', e => { if (e.key === 'Enter') topup(); });
    $('logoutBtn').addEventListener('click', async () => {
      await api('/api/logout', { method: 'POST' });
      window.location.href = '/public/login.php';
    });

    loadBalance();
    loadHistory();
  </script>
</body>
</html>