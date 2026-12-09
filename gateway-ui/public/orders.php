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
  <title>Đơn hàng - PawPay</title>
  <link rel="stylesheet" href="/assets/style.css">
  <style>
    .topbar { background: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 8px rgba(0,0,0,.05); flex-wrap: wrap; gap: 6px; }
    .topbar .logo { font-weight: 700; color: var(--mint-dark); font-size: 20px; }
    .topbar a, .topbar button { margin-left: 16px; color: var(--mint-dark); background: none; border: none; font-size: 15px; cursor: pointer; text-decoration: none; }
    .page { max-width: 900px; margin: 24px auto; padding: 0 16px; }
    .page .card { max-width: none; margin-bottom: 16px; }
    h2 { margin: 0 0 14px; font-size: 18px; color: var(--mint-dark); }
    .subnav { display: flex; gap: 8px; margin-bottom: 16px; flex-wrap: wrap; align-items: center; }
    .subnav a, .chip { padding: 8px 16px; border-radius: 20px; background: #fff; color: var(--mint-dark); text-decoration: none; font-size: 14px; font-weight: 600; border: 2px solid #d9ebe6; cursor: pointer; font-family: inherit; }
    .subnav a.on, .chip.on { background: var(--mint); color: #fff; border-color: var(--mint); }
    .badge { padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .badge.paid { background: var(--mint-light); color: var(--mint-dark); }
    .badge.unpaid { background: #fff3e0; color: #e08a2c; }
    .badge.cnt { background: var(--danger, #e5484d); color: #fff; margin-left: 4px; }
    .empty { text-align: center; color: var(--muted); padding: 28px 0; }
    .hidden { display: none; }
    a.btn, button.btn { text-decoration: none; display: inline-block; text-align: center; box-sizing: border-box; }
    .order { margin-bottom: 14px; }
    .order .hd { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
    .order .hd .id { font-weight: 800; }
    .order .hd .dt { color: var(--muted); font-size: 13px; flex: 1; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    td { padding: 8px 6px; border-bottom: 1px solid #e3eeec; }
    td.num { text-align: right; white-space: nowrap; }
    .ft { display: flex; justify-content: space-between; align-items: center; margin-top: 10px; font-weight: 800; }
    .ft .btn { padding: 10px 18px; }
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
    <div class="subnav">
      <a href="/public/shop.php" class="">🛍️ Sản phẩm</a>
      <a href="/public/cart.php" class="">🛒 Giỏ hàng <span class="badge cnt hidden" id="cartCount">0</span></a>
      <a href="/public/orders.php" class="on">📦 Đơn hàng</a>
    </div>
    <div id="alert" class="alert"></div>
    <div id="list"></div>
    <div class="empty" id="empty">Đang tải...</div>
  </div>
  <script src="/assets/pawpay.js"></script>
  <script>
    const $ = id => document.getElementById(id);
    const unwrap = x => (x && x.data !== undefined ? x.data : x);
    const money = n => new Intl.NumberFormat('vi-VN').format(n) + ' đ';
    function el(tag, className, text) { const e = document.createElement(tag); if (className) e.className = className; if (text !== undefined) e.textContent = text; return e; }
    function showAlert(msg, type) { $('alert').textContent = msg; $('alert').className = 'alert ' + type; window.scrollTo({ top: 0, behavior: 'smooth' }); }
    async function api(url, options = {}) {
      const res = await fetch(url, { headers: { 'Content-Type': 'application/json' }, ...options });
      if (res.status === 401) { window.location.href = '/public/login.php'; return null; }
      let data = {};
      try { data = await res.json(); } catch (e) {}
      return { ok: res.ok, status: res.status, data };
    }
    function setCount(n) { $('cartCount').textContent = n; $('cartCount').classList.toggle('hidden', !n); }
    async function refreshCount() { const r = await api('/api/cart'); if (r && r.ok) setCount(r.data.count || 0); }
    $('logoutBtn').addEventListener('click', async () => { await fetch('/api/logout', { method: 'POST' }); window.location.href = '/public/login.php'; });
    fetch('/api/me').then(r => r.json()).then(d => { const u = unwrap(d); if (u && u.role === 'admin') $('adminLink').classList.remove('hidden'); }).catch(() => {});
    (async () => {
      const r = await api('/api/orders');
      if (!r) return;
      if (!r.ok) { $('empty').textContent = ''; showAlert(r.data.message || 'Không tải được đơn hàng.', 'error'); return; }
      const orders = unwrap(r.data) || [];
      $('empty').textContent = orders.length ? '' : 'Bạn chưa có đơn hàng nào.';
      orders.forEach(o => {
        const paid = o.status === 'paid';
        const card = el('div', 'card order');
        const hd = el('div', 'hd');
        hd.append(el('span', 'id', 'Đơn #' + o.id), el('span', 'dt', new Date(o.created_at + 'Z').toLocaleString('vi-VN') + ' · cho bé mã ' + o.pet_profile_id),
          el('span', 'badge ' + (paid ? 'paid' : 'unpaid'), paid ? 'Đã thanh toán' : (o.status === 'unpaid' ? 'Chưa thanh toán' : 'Không rõ')));
        const t = el('table');
        o.items.forEach(i => { const tr = el('tr'); tr.append(el('td', null, i.name + ' × ' + i.quantity), el('td', 'num', money(i.unit_price * i.quantity))); t.append(tr); });
        const ft = el('div', 'ft'); ft.append(el('span', null, 'Tổng ' + money(o.total)));
        if (o.status === 'unpaid') { const a = el('a', 'btn', 'Thanh toán'); a.href = '/public/payment.php?pet_code=' + encodeURIComponent(o.pet_profile_id); ft.append(a); }
        card.append(hd, t, ft); $('list').append(card);
      });
      refreshCount();
    })();
  </script>
</body>
</html>