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
  <title>Hồ sơ thú cưng - PawPay</title>
  <link rel="stylesheet" href="/assets/style.css">
  <style>
    .topbar { background: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 8px rgba(0,0,0,.05); }
    .topbar .logo { font-weight: 700; color: var(--mint-dark); font-size: 20px; }
    .topbar a, .topbar button { margin-left: 16px; color: var(--mint-dark); background: none; border: none; font-size: 15px; cursor: pointer; text-decoration: none; }
    .page { max-width: 720px; margin: 24px auto; padding: 0 16px; }
    .page .card { max-width: none; margin-bottom: 16px; }
    h2 { margin: 0 0 14px; font-size: 18px; color: var(--mint-dark); }
    .back { display: inline-block; margin-bottom: 10px; color: var(--mint-dark); text-decoration: none; font-size: 14px; }
    .pet-head { display: flex; align-items: center; gap: 18px; flex-wrap: wrap; }
    .avatar-wrap { position: relative; flex-shrink: 0; }
    .avatar-wrap .pet-avatar { width: 112px; height: 112px; border: 4px solid #fff; box-shadow: 0 6px 18px rgba(255,154,98,.25); }
    .photo-btn { position: absolute; right: -2px; bottom: -2px; width: 38px; height: 38px; border-radius: 50%; background: var(--mint); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 18px; cursor: pointer; border: 3px solid #fff; box-shadow: 0 3px 8px rgba(0,0,0,.15); transition: transform .15s; }
    .photo-btn:hover { transform: scale(1.1); }
    .photo-del { background: none; border: none; color: var(--danger); font: inherit; font-size: 13px; cursor: pointer; padding: 4px 0 0; }
    .facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-top: 14px; }
    .fact { background: var(--mint-light); border-radius: 14px; padding: 10px 12px; }
    .fact .k { font-size: 12px; color: var(--muted); }
    .fact .v { font-weight: 700; margin-top: 2px; }
    .remind { margin-top: 12px; padding: 10px 14px; border-radius: 14px; font-size: 14px; background: #fff3e0; color: #b8681c; }
    .remind.ok { background: var(--mint-light); color: var(--mint-dark); }
    .remind.late { background: #ffe9ec; color: var(--danger); }
    .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0 14px; }
    @media (max-width: 560px) { .grid2 { grid-template-columns: 1fr; } }
    .field select, .field textarea {
      width: 100%; padding: 12px 14px; border: 2px solid #d9ebe6; border-radius: 14px; background: #fbfefd;
      font: inherit; box-sizing: border-box; outline: none;
    }
    .field select:focus, .field textarea:focus { border-color: var(--mint); background: #fff; }
    .field textarea { min-height: 96px; resize: vertical; }
    .counter { text-align: right; font-size: 12px; color: var(--muted); margin-top: 4px; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    th { text-align: left; background: var(--mint-light); color: var(--mint-dark); padding: 10px; }
    td { padding: 10px; border-bottom: 1px solid #e3eeec; }
    td.amount, th.amount { text-align: right; font-weight: 600; white-space: nowrap; }
    .badge { padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .badge.paid { background: var(--mint-light); color: var(--mint-dark); }
    .badge.unpaid { background: #fff3e0; color: #e08a2c; }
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
    <a class="back" href="/public/mypets.php">← Quay lại danh sách thú cưng</a>
    <div id="alert" class="alert"></div>

    <div id="content" class="hidden">
      <div class="card">
        <div class="pet-head">
          <div>
            <div class="avatar-wrap">
              <div class="pet-avatar" id="avatar"></div>
              <label class="photo-btn" title="Đổi ảnh">📷<input type="file" id="photoFile" accept="image/*" hidden></label>
            </div>
            <div style="text-align:center"><button type="button" class="photo-del hidden" id="photoDel">Xóa ảnh</button></div>
          </div>
          <div class="pet-meta">
            <div class="name" id="petName">...</div>
            <div class="sub" id="petSub"></div>
          </div>
        </div>
        <div class="facts" id="facts"></div>
        <div id="remind"></div>
      </div>

      <div class="card">
        <h2>Chỉnh sửa hồ sơ</h2>
        <div class="grid2">
          <div class="field"><label for="name">Tên thú cưng</label><input id="name" maxlength="100"></div>
          <div class="field">
            <label for="species">Loài</label>
            <select id="species">
              <option value="">(chưa rõ)</option>
              <option value="dog">Chó</option><option value="cat">Mèo</option><option value="rabbit">Thỏ</option>
              <option value="hamster">Hamster</option><option value="bird">Chim</option><option value="other">Khác</option>
            </select>
          </div>
          <div class="field"><label for="breed">Giống</label><input id="breed" maxlength="60" placeholder="Ví dụ: Corgi, Anh lông ngắn"></div>
          <div class="field">
            <label for="gender">Giới tính</label>
            <select id="gender">
              <option value="">(chưa rõ)</option>
              <option value="male">Đực</option><option value="female">Cái</option><option value="unknown">Không xác định</option>
            </select>
          </div>
          <div class="field"><label for="color">Màu lông</label><input id="color" maxlength="40"></div>
          <div class="field"><label for="weight">Cân nặng (kg)</label><input id="weight" type="number" min="0" max="100" step="0.1"></div>
          <div class="field"><label for="birth">Ngày sinh</label><input id="birth" type="date"></div>
          <div class="field"><label for="vaccine">Tiêm phòng gần nhất</label><input id="vaccine" type="date"></div>
          <div class="field"><label for="checkup">Khám tiếp theo</label><input id="checkup" type="date"></div>
        </div>
        <div class="field">
          <label for="notes">Ghi chú sức khỏe, dị ứng</label>
          <textarea id="notes" maxlength="500" placeholder="Ví dụ: dị ứng gà, đang uống thuốc tẩy giun..."></textarea>
          <div class="counter"><span id="noteCount">0</span>/500</div>
        </div>
        <button class="btn" id="saveBtn">Lưu hồ sơ</button>
      </div>

      <div class="card">
        <h2>Hóa đơn dịch vụ của bé</h2>
        <table>
          <thead><tr><th>Dịch vụ</th><th class="amount">Số tiền</th><th>Trạng thái</th></tr></thead>
          <tbody id="bills"></tbody>
        </table>
        <div id="billsEmpty" class="empty hidden">Bé chưa có hóa đơn nào.</div>
      </div>
    </div>
  </div>

  <script src="/assets/pawpay.js"></script>
  <script>
    const $ = id => document.getElementById(id);
    const unwrap = x => (x && x.data !== undefined ? x.data : x);
    const money = n => new Intl.NumberFormat('vi-VN').format(n) + ' đ';
    const SPECIES = { dog: ['🐶', 'Chó'], cat: ['🐱', 'Mèo'], rabbit: ['🐰', 'Thỏ'], hamster: ['🐹', 'Hamster'], bird: ['🐦', 'Chim'], other: ['🐾', 'Khác'] };
    const GENDER = { male: 'Đực', female: 'Cái', unknown: 'Không xác định' };
    const petId = new URLSearchParams(window.location.search).get('id');

    function showAlert(msg, type) {
      $('alert').textContent = msg;
      $('alert').className = 'alert ' + type;
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function el(tag, className, text) {
      const e = document.createElement(tag);
      if (className) e.className = className;
      if (text !== undefined) e.textContent = text;
      return e;
    }

    function fmtDate(iso) {
      if (!iso) return '';
      const [y, m, d] = iso.split('-');
      return d + '/' + m + '/' + y;
    }

    function ageText(iso) {
      if (!iso) return '';
      const b = new Date(iso + 'T00:00:00');
      const now = new Date();
      let months = (now.getFullYear() - b.getFullYear()) * 12 + now.getMonth() - b.getMonth();
      if (now.getDate() < b.getDate()) months--;
      if (months < 0) return '';
      if (months < 12) return months + ' tháng tuổi';
      const y = Math.floor(months / 12), m = months % 12;
      return y + ' tuổi' + (m ? ' ' + m + ' tháng' : '');
    }

    function daysUntil(iso) {
      const t = new Date(iso + 'T00:00:00');
      const today = new Date(); today.setHours(0, 0, 0, 0);
      return Math.round((t - today) / 86400000);
    }

    function render(pet) {
      const sp = SPECIES[pet.species] || ['🐾', 'Chưa rõ loài'];
      PawPay.setAvatar($('avatar'), pet);
      $('photoDel').classList.toggle('hidden', !pet.photo);
      window.__pet = pet;
      $('petName').textContent = pet.name;
      $('petSub').textContent = [sp[1], pet.breed, 'Mã hồ sơ ' + pet.id].filter(Boolean).join(' · ');

      const facts = [
        ['Tuổi', ageText(pet.birth_date)],
        ['Giới tính', GENDER[pet.gender] || ''],
        ['Màu lông', pet.color],
        ['Cân nặng', pet.weight_kg != null ? pet.weight_kg + ' kg' : ''],
        ['Tiêm phòng gần nhất', fmtDate(pet.last_vaccination)],
        ['Khám tiếp theo', fmtDate(pet.next_checkup)]
      ].filter(f => f[1]);
      $('facts').innerHTML = '';
      facts.forEach(([k, v]) => {
        const box = el('div', 'fact');
        box.append(el('div', 'k', k), el('div', 'v', v));
        $('facts').append(box);
      });
      if (pet.health_notes) {
        const box = el('div', 'fact');
        box.style.gridColumn = '1 / -1';
        box.append(el('div', 'k', 'Ghi chú sức khỏe'), el('div', 'v', pet.health_notes));
        $('facts').append(box);
      }

      // Nhắc lịch khám
      $('remind').innerHTML = '';
      if (pet.next_checkup) {
        const d = daysUntil(pet.next_checkup);
        let text, cls = 'remind';
        if (d < 0) { text = '⚠️ Đã quá hạn khám ' + (-d) + ' ngày. Hãy đặt lịch cho bé nhé.'; cls += ' late'; }
        else if (d === 0) { text = '📅 Hôm nay bé có lịch khám.'; }
        else if (d <= 14) { text = '📅 Còn ' + d + ' ngày đến lịch khám của bé.'; }
        else { text = '✅ Lịch khám tiếp theo còn ' + d + ' ngày.'; cls += ' ok'; }
        $('remind').append(el('div', cls, text));
      }

      // Điền sẵn form
      $('name').value = pet.name || '';
      $('species').value = pet.species || '';
      $('breed').value = pet.breed || '';
      $('gender').value = pet.gender || '';
      $('color').value = pet.color || '';
      $('weight').value = pet.weight_kg != null ? pet.weight_kg : '';
      $('birth').value = pet.birth_date || '';
      $('vaccine').value = pet.last_vaccination || '';
      $('checkup').value = pet.next_checkup || '';
      $('notes').value = pet.health_notes || '';
      $('noteCount').textContent = $('notes').value.length;

      // Hóa đơn
      const bills = Array.isArray(pet.bills) ? pet.bills : [];
      window.__bills = bills;
      $('bills').innerHTML = '';
      $('billsEmpty').classList.toggle('hidden', bills.length > 0);
      bills.forEach(b => {
        const paid = String(b.status || '').toLowerCase() === 'paid';
        const tr = el('tr');
        const st = el('td');
        st.append(el('span', 'badge ' + (paid ? 'paid' : 'unpaid'), paid ? 'Đã thanh toán' : 'Chưa thanh toán'));
        tr.append(el('td', null, b.service_type || ('Hóa đơn ' + b.id)), el('td', 'amount', money(b.amount)), st);
        $('bills').append(tr);
      });
    }

    async function load() {
      if (!petId) { showAlert('Thiếu mã hồ sơ thú cưng.', 'error'); return; }
      const res = await fetch('/api/my-pets/' + encodeURIComponent(petId));
      if (res.status === 401) { window.location.href = '/public/login.php'; return; }
      let data = {};
      try { data = await res.json(); } catch (e) {}
      if (!res.ok) { showAlert(data.message || ('Không tải được hồ sơ thú cưng (mã lỗi ' + res.status + '). Kiểm tra Pet Service đã dùng main.py mới chưa.'), 'error'); return; }
      $('content').classList.remove('hidden');
      render(unwrap(data));
    }

    // Trường để trống thì gửi null để xóa giá trị cũ
    const val = id => { const v = $(id).value.trim(); return v === '' ? null : v; };

    $('saveBtn').addEventListener('click', async () => {
      const name = $('name').value.trim();
      if (!name) { showAlert('Vui lòng nhập tên thú cưng.', 'error'); return; }
      const weight = val('weight');
      $('saveBtn').disabled = true;
      const res = await fetch('/api/my-pets/' + encodeURIComponent(petId), {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          name,
          species: val('species'),
          breed: val('breed'),
          gender: val('gender'),
          color: val('color'),
          weight_kg: weight === null ? null : Number(weight),
          birth_date: val('birth'),
          last_vaccination: val('vaccine'),
          next_checkup: val('checkup'),
          health_notes: val('notes')
        })
      });
      $('saveBtn').disabled = false;
      let data = {};
      try { data = await res.json(); } catch (e) {}
      if (res.ok) {
        const old = window.__bills || [];
        const pet = unwrap(data);
        pet.bills = old;
        render(pet);
        showAlert('Đã lưu hồ sơ của bé.', 'success');
      } else {
        showAlert(data.message || 'Không lưu được hồ sơ.', 'error');
      }
    });

    // Đổi ảnh: cắt vuông, thu nhỏ trong trình duyệt rồi gửi lên (chỉ gửi tên và ảnh, các trường khác giữ nguyên)
    async function savePhoto(photo) {
      const cur = window.__pet || {};
      const res = await fetch('/api/my-pets/' + encodeURIComponent(petId), {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ name: cur.name, photo })
      });
      let data = {};
      try { data = await res.json(); } catch (e) {}
      if (res.ok) {
        const pet = unwrap(data);
        pet.bills = window.__bills || [];
        render(pet);
        showAlert(photo ? 'Đã cập nhật ảnh của bé.' : 'Đã xóa ảnh.', 'success');
      } else {
        showAlert(data.message || 'Không lưu được ảnh.', 'error');
      }
    }
    $('photoFile').addEventListener('change', async e => {
      const file = e.target.files[0];
      e.target.value = '';
      if (!file) return;
      try { await savePhoto(await PawPay.resizeImage(file, 480)); }
      catch (err) { showAlert(err.message, 'error'); }
    });
    $('photoDel').addEventListener('click', () => savePhoto(null));

    $('notes').addEventListener('input', () => { $('noteCount').textContent = $('notes').value.length; });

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