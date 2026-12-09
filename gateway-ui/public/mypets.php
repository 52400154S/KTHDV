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
  <title>Thú cưng của tôi - PawPay</title>
  <link rel="stylesheet" href="/assets/style.css">
  <style>
    .topbar { background: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 8px rgba(0,0,0,.05); }
    .topbar .logo { font-weight: 700; color: var(--mint-dark); font-size: 20px; }
    .topbar a, .topbar button { margin-left: 16px; color: var(--mint-dark); background: none; border: none; font-size: 15px; cursor: pointer; text-decoration: none; }
    .page { max-width: 760px; margin: 24px auto; padding: 0 16px; }
    .page .card { max-width: none; margin-bottom: 16px; }
    .pet-head { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
    .pet-meta { flex: 1; min-width: 160px; }
    .pet-head .pay { margin-left: 8px; width: auto; padding: 10px 18px; text-decoration: none; display: inline-block; }
    .pet-head .pet-avatar { width: 88px; height: 88px; }
    .pet-meta .name { font-size: 22px; }
    .counts { display: flex; gap: 8px; margin: 10px 0 6px; flex-wrap: wrap; }
    .badge { padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .badge.paid { background: var(--mint-light); color: var(--mint-dark); }
    .badge.unpaid { background: #fff3e0; color: #e08a2c; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; margin-top: 8px; }
    th { text-align: left; background: var(--mint-light); color: var(--mint-dark); padding: 10px; }
    td { padding: 10px; border-bottom: 1px solid #e3eeec; }
    td.amount, th.amount { text-align: right; font-weight: 600; white-space: nowrap; }
    .empty { text-align: center; color: var(--muted); padding: 28px 0; }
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
    <div id="list"></div>
    <div id="empty" class="empty">Đang tải...</div>
  </div>

  <script src="/assets/pawpay.js"></script>
  <script>
    const $ = id => document.getElementById(id);
    const unwrap = x => (x && x.data !== undefined ? x.data : x);
    const money = n => new Intl.NumberFormat('vi-VN').format(n) + ' đ';
    const SPECIES = { dog: ['🐶', 'Chó'], cat: ['🐱', 'Mèo'], rabbit: ['🐰', 'Thỏ'], hamster: ['🐹', 'Hamster'], bird: ['🐦', 'Chim'], other: ['🐾', 'Khác'] };

    const GENDER = { male: 'Đực', female: 'Cái', unknown: 'Không xác định' };
    function ageText(iso) {
      if (!iso) return '';
      const b = new Date(iso + 'T00:00:00'), n = new Date();
      let m = (n.getFullYear() - b.getFullYear()) * 12 + n.getMonth() - b.getMonth();
      if (n.getDate() < b.getDate()) m--;
      if (m < 0) return '';
      return m < 12 ? m + ' tháng tuổi' : Math.floor(m / 12) + ' tuổi';
    }

    function el(tag, className, text) {
      const e = document.createElement(tag);
      if (className) e.className = className;
      if (text !== undefined) e.textContent = text;
      return e;
    }

    function isPaid(b) { return String(b.status || '').toLowerCase() === 'paid'; }

    function petCard(pet) {
      const sp = SPECIES[pet.species] || ['🐾', 'Chưa rõ loài'];
      const bills = Array.isArray(pet.bills) ? pet.bills : [];
      const unpaid = bills.filter(b => !isPaid(b));
      const paid = bills.filter(isPaid);

      const card = el('div', 'card');

      const head = el('div', 'pet-head');
      const avatar = el('div', 'pet-avatar');
      PawPay.setAvatar(avatar, pet);
      const meta = el('div', 'pet-meta');
      meta.append(el('div', 'name', pet.name || 'Thú cưng'), el('div', 'sub', [sp[1], pet.breed, 'Mã hồ sơ ' + pet.id].filter(Boolean).join(' · ')));
      const extra = [pet.gender ? GENDER[pet.gender] : '', pet.weight_kg != null ? pet.weight_kg + ' kg' : '', ageText(pet.birth_date)].filter(Boolean).join(' · ');
      if (extra) meta.append(el('div', 'sub', extra));
      head.append(avatar, meta);
      const view = el('a', 'btn', 'Xem hồ sơ');
      view.classList.add('pay');
      view.href = '/public/petprofile.php?id=' + encodeURIComponent(pet.id);
      head.append(view);
      if (unpaid.length) {
        const pay = el('a', 'btn', 'Thanh toán');
        pay.classList.add('pay');
        pay.href = '/public/payment.php?pet_code=' + encodeURIComponent(pet.id);
        head.append(pay);
      }
      card.append(head);

      const counts = el('div', 'counts');
      counts.append(el('span', 'badge unpaid', unpaid.length + ' chưa thanh toán'), el('span', 'badge paid', paid.length + ' đã thanh toán'));
      card.append(counts);

      if (!bills.length) {
        card.append(el('div', 'empty', 'Bé chưa có hóa đơn dịch vụ nào.'));
        return card;
      }

      const table = el('table');
      const thead = el('thead');
      const hr = el('tr');
      hr.append(el('th', null, 'Dịch vụ'), el('th', 'amount', 'Số tiền'), el('th', null, 'Trạng thái'));
      thead.append(hr);
      const tbody = el('tbody');
      bills.forEach(b => {
        const tr = el('tr');
        const badge = el('span', 'badge ' + (isPaid(b) ? 'paid' : 'unpaid'), isPaid(b) ? 'Đã thanh toán' : 'Chưa thanh toán');
        const st = el('td');
        st.append(badge);
        tr.append(el('td', null, b.service_type || b.service_name || ('Hóa đơn ' + b.id)), el('td', 'amount', money(b.amount)), st);
        tbody.append(tr);
      });
      table.append(thead, tbody);
      card.append(table);
      return card;
    }

    async function load() {
      const res = await fetch('/api/my-pets');
      if (res.status === 401) { window.location.href = '/public/login.php'; return; }
      let data = {};
      try { data = await res.json(); } catch (e) {}
      if (!res.ok) {
        $('empty').textContent = '';
        $('alert').textContent = data.message || 'Không tải được danh sách thú cưng.';
        $('alert').className = 'alert error';
        return;
      }
      const pets = unwrap(data) || [];
      if (!Array.isArray(pets) || !pets.length) {
        $('empty').textContent = 'Bạn chưa có hồ sơ thú cưng nào. Liên hệ quản trị viên để tạo hồ sơ.';
        return;
      }
      $('empty').classList.add('hidden');
      pets.forEach(p => $('list').append(petCard(p)));
    }

    $('logoutBtn').addEventListener('click', async () => {
      await fetch('/api/logout', { method: 'POST' });
      window.location.href = '/public/login.php';
    });

    fetch('/api/me').then(r => r.json()).then(d => {
      const u = unwrap(d);
      if (u && u.role === 'admin') $('adminLink').classList.remove('hidden');
    }).catch(() => {});

    load();
  </script>
</body>
</html>