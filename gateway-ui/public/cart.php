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
  <title>Giỏ hàng - PawPay</title>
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
    .line { display: flex; align-items: center; gap: 12px; padding: 12px 0; border-bottom: 1px solid #e3eeec; }
    .line .pic { font-size: 30px; width: 64px; height: 64px; display: flex; align-items: center; justify-content: center; background: var(--mint-light); border-radius: 16px; overflow: hidden; flex-shrink: 0; }
    .line .pic img { width: 100%; height: 100%; object-fit: cover; }
    .line .info { flex: 1; min-width: 120px; }
    .line .nm { font-weight: 700; }
    .line .un { font-size: 13px; color: var(--muted); }
    .line input { width: 64px; padding: 8px; border: 2px solid #d9ebe6; border-radius: 12px; font: inherit; text-align: center; }
    .line .sub { width: 100px; text-align: right; font-weight: 700; }
    .line .rm { background: none; border: none; font-size: 18px; cursor: pointer; }
    .total { display: flex; justify-content: space-between; font-size: 18px; font-weight: 800; padding: 14px 0 4px; }
    .field select { width: 100%; padding: 12px 14px; border: 2px solid #d9ebe6; border-radius: 14px; background: #fbfefd; font: inherit; box-sizing: border-box; }
    .done { text-align: center; }
    .done .big { font-size: 48px; }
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
      <a href="/public/cart.php" class="on">🛒 Giỏ hàng <span class="badge cnt hidden" id="cartCount">0</span></a>
      <a href="/public/orders.php" class="">📦 Đơn hàng</a>
    </div>
    <div id="alert" class="alert"></div>
    <div id="cartBox" class="card">
      <h2>Giỏ hàng của bạn</h2>
      <div id="lines"></div>
      <div class="empty" id="empty">Đang tải...</div>
      <div id="totalRow" class="total hidden"><span>Tổng cộng</span><span id="total">0 đ</span></div>
    </div>
    <div id="payBox" class="card hidden">
      <h2>Mua cho bé nào?</h2>
      <div class="field">
        <label for="pet">Hóa đơn sẽ được ghi vào hồ sơ thú cưng</label>
        <select id="pet"></select>
      </div>
      <button class="btn" id="checkoutBtn">Đặt hàng và tạo hóa đơn</button>
      <p style="color:var(--muted);font-size:13px;margin:10px 0 0">Sau khi đặt hàng, hóa đơn xuất hiện ở trang Thanh toán và bạn trả bằng mã OTP như các dịch vụ khác.</p>
    </div>
    <div id="doneBox" class="card done hidden">
      <div class="big">🎉</div>
      <h2>Đặt hàng thành công</h2>
      <p id="doneText"></p>
      <a class="btn" id="payLink" href="#">Thanh toán ngay</a>
    </div>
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
    let cart = null, pets = [];

    function render() {
      $('lines').innerHTML = '';
      const items = cart.items || [];
      $('empty').textContent = items.length ? '' : 'Giỏ hàng đang trống. Hãy ghé Cửa hàng nhé!';
      $('totalRow').classList.toggle('hidden', !items.length);
      $('payBox').classList.toggle('hidden', !items.length);
      $('total').textContent = money(cart.total);
      setCount(cart.count);
      items.forEach(l => {
        const p = l.product, row = el('div', 'line');
        const info = el('div', 'info'); info.append(el('div', 'nm', p.name), el('div', 'un', money(p.price) + ' / sản phẩm'));
        const qty = el('input'); qty.type = 'number'; qty.min = 1; qty.max = p.stock; qty.value = l.quantity;
        qty.onchange = async () => {
          const r = await api('/api/cart/items/' + p.id, { method: 'PUT', body: JSON.stringify({ quantity: Math.max(1, parseInt(qty.value) || 1) }) });
          if (r && r.ok) { cart = r.data; render(); } else if (r) { showAlert(r.data.message || 'Không cập nhật được.', 'error'); qty.value = l.quantity; }
        };
        const rm = el('button', 'rm', '🗑️'); rm.title = 'Xóa khỏi giỏ';
        rm.onclick = async () => { const r = await api('/api/cart/items/' + p.id, { method: 'DELETE' }); if (r && r.ok) { cart = r.data; render(); } };
        const pic = el('div', 'pic'); pic.append(PawPay.productEl(p, ''));
        row.append(pic, info, qty, el('div', 'sub', money(l.subtotal)), rm);
        $('lines').append(row);
      });
    }

    $('checkoutBtn').onclick = async () => {
      if (!$('pet').value) { showAlert('Bạn cần có hồ sơ thú cưng để đặt hàng.', 'error'); return; }
      $('checkoutBtn').disabled = true;
      const r = await api('/api/checkout', { method: 'POST', body: JSON.stringify({ pet_profile_id: parseInt($('pet').value) }) });
      $('checkoutBtn').disabled = false;
      if (!r) return;
      if (!r.ok) { showAlert(r.data.message || 'Không đặt hàng được.', 'error'); load(); return; }
      const o = unwrap(r.data);
      $('cartBox').classList.add('hidden'); $('payBox').classList.add('hidden'); $('doneBox').classList.remove('hidden');
      $('doneText').textContent = 'Đơn #' + o.id + ' - tổng ' + money(o.total) + '. Hóa đơn đang chờ bạn thanh toán.';
      $('payLink').href = '/public/payment.php?pet_code=' + encodeURIComponent(o.pet_profile_id);
      setCount(0);
    };

    async function load() {
      const [c, p] = await Promise.all([api('/api/cart'), api('/api/my-pets')]);
      if (!c) return;
      if (!c.ok) { $('empty').textContent = ''; showAlert(c.data.message || 'Không tải được giỏ hàng.', 'error'); return; }
      cart = unwrap(c.data);
      pets = (p && p.ok && Array.isArray(unwrap(p.data))) ? unwrap(p.data) : [];
      $('pet').innerHTML = '';
      pets.forEach(x => { const o = el('option', null, x.name + ' (mã ' + x.id + ')'); o.value = x.id; $('pet').append(o); });
      render();
    }
    load();
  </script>
</body>
</html>