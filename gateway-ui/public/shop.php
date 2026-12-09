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
  <title>Cửa hàng - PawPay</title>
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
    .filters { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 14px; }
    .prod { background: #fff; border-radius: 24px; padding: 12px 12px 16px; border: 2px solid rgba(92,196,168,.15); box-shadow: 0 6px 18px rgba(255,154,98,.10); display: flex; flex-direction: column; gap: 6px; transition: transform .2s, box-shadow .2s; }
    .prod:hover { transform: translateY(-5px); box-shadow: 0 14px 28px rgba(255,154,98,.22); }
    .prod .pic { position: relative; aspect-ratio: 1; border-radius: 18px; overflow: hidden; background: var(--mint-light); display: flex; align-items: center; justify-content: center; margin-bottom: 4px; }
    .prod .pic img { width: 100%; height: 100%; object-fit: cover; transition: transform .35s; }
    .prod:hover .pic img { transform: scale(1.07); }
    .prod .pic .emoji { font-size: 64px; }
    .prod .tag { position: absolute; left: 8px; top: 8px; background: rgba(255,255,255,.92); color: var(--mint-dark); font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 999px; }
    .prod .tag.out { background: #ffe9ec; color: var(--danger); }
    .prod .nm, .prod .ds, .prod .pr, .prod .st, .prod .row { padding: 0 4px; }
    .toast { position: fixed; left: 50%; bottom: 28px; transform: translate(-50%, 30px); background: #3a3a4a; color: #fff; padding: 12px 22px; border-radius: 999px; font-weight: 700; font-size: 14px; opacity: 0; pointer-events: none; transition: all .25s; z-index: 50; }
    .toast.show { opacity: 1; transform: translate(-50%, 0); }
    .prod .nm { font-weight: 700; }
    .prod .ds { font-size: 13px; color: var(--muted); flex: 1; }
    .prod .pr { font-weight: 800; color: var(--mint-dark); font-size: 17px; }
    .prod .st { font-size: 12px; color: var(--muted); }
    .prod .st.low { color: #e08a2c; }
    .prod .row { display: flex; align-items: center; gap: 8px; margin-top: 6px; }
    .prod .row input { width: 56px; padding: 8px; border: 2px solid #d9ebe6; border-radius: 12px; font: inherit; text-align: center; }
    .prod .row .btn { flex: 1; padding: 10px 6px; font-size: 14px; white-space: nowrap; }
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
      <a href="/public/shop.php" class="on">🛍️ Sản phẩm</a>
      <a href="/public/cart.php" class="">🛒 Giỏ hàng <span class="badge cnt hidden" id="cartCount">0</span></a>
      <a href="/public/orders.php" class="">📦 Đơn hàng</a>
    </div>
    <div id="alert" class="alert"></div>
    <div class="filters" id="filters"></div>
    <div class="grid" id="grid"></div>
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
    const CATS = { all: 'Tất cả', food: '🍖 Thức ăn', toy: '🎾 Đồ chơi', care: '🧴 Chăm sóc', accessory: '🔔 Phụ kiện', other: 'Khác' };
    let products = [], cat = 'all';

    function toast(msg) {
      let t = $('toast');
      if (!t) { t = el('div', 'toast'); t.id = 'toast'; document.body.append(t); }
      t.textContent = msg; t.classList.add('show');
      clearTimeout(toast.h); toast.h = setTimeout(() => t.classList.remove('show'), 2200);
    }

    function renderFilters() {
      $('filters').innerHTML = '';
      Object.entries(CATS).forEach(([k, v]) => {
        const b = el('button', 'chip' + (k === cat ? ' on' : ''), v);
        b.onclick = () => { cat = k; renderFilters(); renderGrid(); };
        $('filters').append(b);
      });
    }

    function renderGrid() {
      $('grid').innerHTML = '';
      const list = products.filter(p => p.active && (cat === 'all' || p.category === cat));
      $('empty').textContent = list.length ? '' : 'Chưa có sản phẩm nào.';
      list.forEach(p => {
        const c = el('div', 'prod');
        const out = p.stock <= 0;
        const st = el('div', 'st' + (p.stock > 0 && p.stock <= 5 ? ' low' : ''), out ? 'Hết hàng' : (p.stock <= 5 ? 'Chỉ còn ' + p.stock : 'Còn hàng'));
        const pic = el('div', 'pic');
        pic.append(PawPay.productEl(p, ''));
        pic.append(el('span', 'tag' + (out ? ' out' : ''), out ? 'Hết hàng' : (CATS[p.category] || '').replace(/^\S+\s/, '')));
        c.append(pic, el('div', 'nm', p.name), el('div', 'ds', p.description || ''), el('div', 'pr', money(p.price)), st);
        const row = el('div', 'row');
        const qty = el('input'); qty.type = 'number'; qty.min = 1; qty.max = Math.max(p.stock, 1); qty.value = 1; qty.disabled = out;
        const add = el('button', 'btn', out ? 'Hết hàng' : 'Thêm vào giỏ'); add.disabled = out;
        add.onclick = async () => {
          add.disabled = true;
          const r = await api('/api/cart/items', { method: 'POST', body: JSON.stringify({ product_id: p.id, quantity: Math.max(1, parseInt(qty.value) || 1) }) });
          add.disabled = false;
          if (r && r.ok) { setCount(r.data.count); toast('Đã thêm "' + p.name + '" vào giỏ 🛒'); }
          else if (r) showAlert(r.data.message || 'Không thêm được vào giỏ.', 'error');
        };
        row.append(qty, add); c.append(row);
        $('grid').append(c);
      });
    }

    (async () => {
      const r = await api('/api/shop/products');
      if (!r) return;
      if (!r.ok) { $('empty').textContent = ''; showAlert(r.data.message || 'Không tải được cửa hàng.', 'error'); return; }
      products = unwrap(r.data) || [];
      renderFilters(); renderGrid(); refreshCount();
    })();
  </script>
</body>
</html>