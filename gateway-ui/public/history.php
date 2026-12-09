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
  <title>Lịch sử giao dịch - PawPay</title>
  <link rel="stylesheet" href="/assets/style.css">
  <style>
    .topbar { background: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 8px rgba(0,0,0,.05); }
    .topbar .logo { font-weight: 700; color: var(--mint-dark); font-size: 20px; }
    .topbar a, .topbar button { margin-left: 16px; color: var(--mint-dark); background: none; border: none; font-size: 15px; cursor: pointer; text-decoration: none; }
    .page { max-width: 860px; margin: 24px auto; padding: 0 16px; }
    .page .card { max-width: none; padding: 20px; }
    h2 { margin: 0 0 14px; font-size: 18px; color: var(--mint-dark); }
    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    th { text-align: left; background: var(--mint-light); color: var(--mint-dark); padding: 10px; }
    td { padding: 10px; border-bottom: 1px solid #e3eeec; }
    td.amount { font-weight: 600; text-align: right; white-space: nowrap; }
    th.amount { text-align: right; }
    .badge { padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .badge.success { background: var(--mint-light); color: var(--mint-dark); }
    .badge.pending { background: #fff3e0; color: #e08a2c; }
    .badge.failed  { background: #fdecea; color: var(--danger); }
    .empty { text-align: center; color: var(--muted); padding: 32px 0; }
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
      <a href="/public/admin.php" id="adminLink" style="display:none">Quản trị</a>
      <button id="logoutBtn">Đăng xuất</button>
    </span>
  </div>

  <div class="page">
    <div id="alert" class="alert"></div>
    <div class="card">
      <h2>Lịch sử giao dịch</h2>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Mã GD</th>
              <th>Dịch vụ</th>
              <th class="amount">Số tiền</th>
              <th>Trạng thái</th>
              <th>Thời gian</th>
            </tr>
          </thead>
          <tbody id="rows"></tbody>
        </table>
      </div>
      <div id="empty" class="empty">Đang tải...</div>
    </div>
  </div>

  <script>
    const $ = id => document.getElementById(id);
    const unwrap = x => (x && x.data !== undefined ? x.data : x);
    const money = n => new Intl.NumberFormat('vi-VN').format(n) + ' đ';

    // Gom các cách đặt tên trạng thái thường gặp về 3 nhóm
    function statusInfo(s) {
      const v = String(s || '').toLowerCase();
      if (['success', 'completed', 'paid', 'done'].includes(v)) return ['success', 'Thành công'];
      if (['failed', 'fail', 'cancelled', 'canceled', 'expired'].includes(v)) return ['failed', 'Thất bại'];
      return ['pending', 'Đang xử lý'];
    }

    function cell(text, className) {
      const td = document.createElement('td');
      if (className) td.className = className;
      td.textContent = text;
      return td;
    }

    async function load() {
      const res = await fetch('/api/transactions');
      if (res.status === 401) { window.location.href = '/public/login.php'; return; }

      let data = {};
      try { data = await res.json(); } catch (e) {}
      if (!res.ok) {
        $('empty').textContent = '';
        $('alert').textContent = data.message || 'Không tải được lịch sử giao dịch.';
        $('alert').className = 'alert error';
        return;
      }

      const list = unwrap(data) || [];
      if (!Array.isArray(list) || list.length === 0) {
        $('empty').textContent = 'Bạn chưa có giao dịch nào.';
        return;
      }
      $('empty').style.display = 'none';

      list.forEach(t => {
        const tr = document.createElement('tr');
        const [cls, label] = statusInfo(t.status);

        const statusTd = document.createElement('td');
        const badge = document.createElement('span');
        badge.className = 'badge ' + cls;
        badge.textContent = label;
        statusTd.appendChild(badge);

        const time = t.created_at || t.time || t.timestamp;
        tr.append(
          cell('#' + (t.id ?? '')),
          cell(t.service_type || t.service_name || ('Hóa đơn ' + (t.bill_id ?? t.service_id ?? ''))),
          cell(money(t.amount), 'amount'),
          statusTd,
          cell(time ? new Date(time).toLocaleString('vi-VN') : '')
        );
        $('rows').appendChild(tr);
      });
    }

    $('logoutBtn').addEventListener('click', async () => {
      await fetch('/api/logout', { method: 'POST' });
      window.location.href = '/public/login.php';
    });

    // Chỉ hiện liên kết Quản trị với tài khoản admin
    fetch('/api/me').then(r => r.json()).then(d => {
      const u = unwrap(d);
      if (u && u.role === 'admin') $('adminLink').style.display = '';
    }).catch(() => {});

    load();
  </script>
</body>
</html>