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
  <title>Quản trị - PawPay</title>
  <link rel="stylesheet" href="/assets/style.css">
  <style>
    .topbar { background: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 8px rgba(0,0,0,.05); }
    .topbar .logo { font-weight: 700; color: var(--mint-dark); font-size: 20px; }
    .topbar a, .topbar button { margin-left: 16px; color: var(--mint-dark); background: none; border: none; font-size: 15px; cursor: pointer; text-decoration: none; }
    .page { max-width: 1000px; margin: 24px auto; padding: 0 16px; }
    .page .card { max-width: none; padding: 20px; }
    .tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 16px; }
    .tab { padding: 9px 16px; border-radius: 20px; border: 1.5px solid #d5e5e2; background: #fff; cursor: pointer; font-size: 14px; color: var(--text); }
    .tab.active { background: var(--mint); border-color: var(--mint); color: #fff; font-weight: 600; }
    .head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
    .head h2 { margin: 0; font-size: 18px; color: var(--mint-dark); }
    .head .btn { width: auto; padding: 9px 18px; font-size: 14px; }
    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    th { text-align: left; background: var(--mint-light); color: var(--mint-dark); padding: 10px; white-space: nowrap; }
    td { padding: 10px; border-bottom: 1px solid #e3eeec; }
    td.actions { white-space: nowrap; }
    .link { background: none; border: none; cursor: pointer; font-size: 14px; color: var(--mint-dark); padding: 0 6px; }
    .link.del { color: var(--danger); }
    .empty { text-align: center; color: var(--muted); padding: 28px 0; }
    .modal-bg { position: fixed; inset: 0; z-index: 100; background: rgba(0,0,0,.35); display: none; align-items: center; justify-content: center; padding: 16px; }
    .modal-bg.show { display: flex; }
    .modal { background: #fff; border-radius: 16px; padding: 24px; width: 100%; max-width: 420px; max-height: 90vh; overflow-y: auto; }
    .modal h3 { margin: 0 0 16px; color: var(--mint-dark); }
    .field select { width: 100%; padding: 11px 12px; border: 1.5px solid #d5e5e2; border-radius: 10px; font-size: 15px; }
    .modal-actions { display: flex; gap: 8px; margin-top: 8px; }
    .btn.gray { background: #c9d6d4; }
    .thumb { width: 44px; height: 44px; border-radius: 12px; object-fit: cover; background: var(--mint-light); display: block; }
    .img-pick { display: flex; align-items: center; gap: 12px; }
    .img-pick .thumb { width: 72px; height: 72px; border-radius: 16px; }
    .img-pick .link { padding: 0; }
  </style>
</head>
<body>
  <div class="topbar">
    <span class="logo">🐶 PawPay - Quản trị</span>
    <span>
      <a href="/public/payment.php">Thanh toán</a>
      <a href="/public/mypets.php">Thú cưng</a>
      <a href="/public/shop.php">Cửa hàng</a>
      <a href="/public/topup.php">Nạp tiền</a>
      <a href="/public/history.php">Lịch sử</a>
      <a href="/public/profile.php">Hồ sơ</a>
      <button id="logoutBtn">Đăng xuất</button>
    </span>
  </div>

  <div class="page">
    <div id="alert" class="alert"></div>
    <div class="tabs" id="tabs"></div>

    <div class="card" id="panel">
      <div class="head">
        <h2 id="panelTitle"></h2>
        <button class="btn" id="addBtn">+ Thêm mới</button>
      </div>
      <div class="table-wrap">
        <table>
          <thead id="thead"></thead>
          <tbody id="tbody"></tbody>
        </table>
      </div>
      <div id="empty" class="empty"></div>
    </div>
  </div>

  <!-- Form thêm / sửa -->
  <div class="modal-bg" id="modalBg">
    <div class="modal">
      <h3 id="modalTitle"></h3>
      <div id="modalAlert" class="alert"></div>
      <div id="formFields"></div>
      <div class="modal-actions">
        <button class="btn gray" id="cancelBtn">Hủy</button>
        <button class="btn" id="saveBtn">Lưu</button>
      </div>
    </div>
  </div>

  <script src="/assets/pawpay.js"></script>
  <script>
    // Mỗi tab được mô tả bằng 1 khai báo: cột hiển thị, trường trong form, có cho CRUD hay chỉ xem.
    // Tên trường (key) cần khớp với service của từng bạn.
    const RESOURCES = {
      'users': {
        label: 'Người dùng', crud: true,
        columns: [
          { key: 'id', label: 'ID' }, { key: 'full_name', label: 'Họ tên' }, { key: 'phone', label: 'SĐT' },
          { key: 'email', label: 'Email' }, { key: 'balance', label: 'Số dư', type: 'money' },
          { key: 'role', label: 'Vai trò' }
        ],
        fields: [
          { key: 'username', label: 'Tên đăng nhập' },
          { key: 'password', label: 'Mật khẩu', type: 'password', skipIfEmpty: true },
          { key: 'full_name', label: 'Họ và tên' },
          { key: 'phone', label: 'Số điện thoại' },
          { key: 'email', label: 'Email', type: 'email' },
          { key: 'balance', label: 'Số dư', type: 'number' },
          { key: 'role', label: 'Vai trò', type: 'select', options: ['user', 'admin'] }
        ]
      },
      'pets': {
        label: 'Hồ sơ thú cưng', crud: true,
        columns: [
          { key: 'id', label: 'ID' }, { key: 'name', label: 'Tên thú cưng' },
          { key: 'species', label: 'Loài', type: 'species' }, { key: 'breed', label: 'Giống' },
          { key: 'weight_kg', label: 'Cân nặng (kg)' }, { key: 'user_id', label: 'ID chủ nuôi' }
        ],
        fields: [
          { key: 'name', label: 'Tên thú cưng' },
          { key: 'species', label: 'Loài (để trống nếu chưa biết)', type: 'select', options: ['', 'dog', 'cat', 'rabbit', 'hamster', 'bird', 'other'], omitEmpty: true },
          { key: 'breed', label: 'Giống', omitEmpty: true },
          { key: 'gender', label: 'Giới tính', type: 'select', options: ['', 'male', 'female', 'unknown'], omitEmpty: true },
          { key: 'color', label: 'Màu lông', omitEmpty: true },
          { key: 'weight_kg', label: 'Cân nặng (kg)', type: 'number', omitEmpty: true },
          { key: 'health_notes', label: 'Ghi chú sức khỏe', omitEmpty: true },
          { key: 'user_id', label: 'ID chủ nuôi', type: 'number' }
        ]
      },
      'products': {
        label: 'Sản phẩm cửa hàng', crud: true,
        columns: [
          { key: 'id', label: 'ID' }, { key: 'image', label: 'Ảnh', type: 'image' }, { key: 'name', label: 'Tên sản phẩm' },
          { key: 'category', label: 'Nhóm' }, { key: 'price', label: 'Giá (đ)' }, { key: 'stock', label: 'Tồn kho' }
        ],
        fields: [
          { key: 'name', label: 'Tên sản phẩm' },
          { key: 'description', label: 'Mô tả', omitEmpty: true },
          { key: 'category', label: 'Nhóm', type: 'select', options: ['food', 'toy', 'care', 'accessory', 'other'] },
          { key: 'image', label: 'Ảnh sản phẩm', type: 'image' },
          { key: 'emoji', label: 'Biểu tượng dự phòng (emoji, hiện khi chưa có ảnh)', omitEmpty: true },
          { key: 'price', label: 'Giá (đồng)', type: 'number' },
          { key: 'stock', label: 'Tồn kho', type: 'number' }
        ]
      },
      'bills': {
        label: 'Hóa đơn / dịch vụ', crud: true,
        columns: [
          { key: 'id', label: 'ID' }, { key: 'pet_profile_id', label: 'ID hồ sơ' }, { key: 'service_type', label: 'Loại dịch vụ' },
          { key: 'amount', label: 'Số tiền', type: 'money' }, { key: 'status', label: 'Trạng thái' }
        ],
        fields: [
          { key: 'pet_profile_id', label: 'ID hồ sơ thú cưng', type: 'number' },
          { key: 'service_type', label: 'Loại dịch vụ (spa, khám bệnh...)' },
          { key: 'amount', label: 'Số tiền', type: 'number' },
          { key: 'status', label: 'Trạng thái', type: 'select', options: ['unpaid', 'paid'] }
        ]
      },
      'transactions': {
        label: 'Giao dịch', crud: false,
        columns: [
          { key: 'id', label: 'ID' }, { key: 'user_id', label: 'ID người dùng' }, { key: 'bill_id', label: 'ID hóa đơn' },
          { key: 'amount', label: 'Số tiền', type: 'money' }, { key: 'status', label: 'Trạng thái' },
          { key: 'created_at', label: 'Thời gian', type: 'date' }
        ]
      },
      'otp-logs': {
        label: 'Log OTP', crud: false,
        columns: [
          { key: 'id', label: 'ID' }, { key: 'transaction_id', label: 'ID giao dịch' }, { key: 'code', label: 'Mã OTP' },
          { key: 'expires_at', label: 'Hết hạn', type: 'date' }, { key: 'used', label: 'Đã dùng', type: 'bool' }
        ]
      }
    };

    const SPECIES_LABEL = { dog: '🐶 Chó', cat: '🐱 Mèo', rabbit: '🐰 Thỏ', hamster: '🐹 Hamster', bird: '🐦 Chim', other: '🐾 Khác' };

    const $ = id => document.getElementById(id);
    const unwrap = x => (x && x.data !== undefined ? x.data : x);
    const money = n => new Intl.NumberFormat('vi-VN').format(n) + ' đ';

    let current = 'users', rows = [], editingId = null, imageVals = {};

    function showAlert(el, msg, type = 'error') { el.textContent = msg; el.className = 'alert ' + type; }
    function hideAlert(el) { el.className = 'alert'; }

    async function api(url, options = {}) {
      const res = await fetch(url, { headers: { 'Content-Type': 'application/json' }, ...options });
      if (res.status === 401) { window.location.href = '/public/login.php'; return null; }
      let data = {};
      try { data = await res.json(); } catch (e) {}
      return { ok: res.ok, status: res.status, data };
    }

    function formatValue(value, type) {
      if (value === null || value === undefined) return '';
      if (type === 'money') return money(value);
      if (type === 'date') return new Date(value).toLocaleString('vi-VN');
      if (type === 'bool') return value ? 'Có' : 'Không';
      if (type === 'species') return SPECIES_LABEL[value] || '';
      return String(value);
    }

    // ---------- Tabs ----------
    function renderTabs() {
      $('tabs').innerHTML = '';
      Object.entries(RESOURCES).forEach(([name, r]) => {
        const b = document.createElement('button');
        b.className = 'tab' + (name === current ? ' active' : '');
        b.textContent = r.label;
        b.addEventListener('click', () => { current = name; renderTabs(); load(); });
        $('tabs').appendChild(b);
      });
    }

    // ---------- Tải và vẽ bảng ----------
    async function load() {
      const r = RESOURCES[current];
      hideAlert($('alert'));
      $('panelTitle').textContent = r.label;
      $('addBtn').style.display = r.crud ? '' : 'none';
      $('tbody').innerHTML = '';
      $('empty').textContent = 'Đang tải...';

      const res = await api('/api/admin/' + current);
      if (!res) return;
      if (res.status === 403) {
        $('panel').style.display = 'none';
        showAlert($('alert'), 'Tài khoản của bạn không có quyền quản trị.');
        return;
      }
      if (!res.ok) {
        $('empty').textContent = '';
        showAlert($('alert'), res.data.message || 'Không tải được dữ liệu.');
        return;
      }

      rows = unwrap(res.data) || [];
      renderTable();
    }

    function renderTable() {
      const r = RESOURCES[current];
      const headRow = document.createElement('tr');
      r.columns.forEach(c => { const th = document.createElement('th'); th.textContent = c.label; headRow.appendChild(th); });
      if (r.crud) { const th = document.createElement('th'); th.textContent = 'Thao tác'; headRow.appendChild(th); }
      $('thead').innerHTML = '';
      $('thead').appendChild(headRow);

      $('tbody').innerHTML = '';
      $('empty').textContent = rows.length ? '' : 'Chưa có dữ liệu.';

      rows.forEach(row => {
        const tr = document.createElement('tr');
        r.columns.forEach(c => {
          const td = document.createElement('td');
          if (c.type === 'image') { td.appendChild(PawPay.productEl({ image: row[c.key], emoji: row.emoji, name: row.name }, 'thumb')); }
          else td.textContent = formatValue(row[c.key], c.type);
          tr.appendChild(td);
        });
        if (r.crud) {
          const td = document.createElement('td');
          td.className = 'actions';
          const edit = document.createElement('button');
          edit.className = 'link'; edit.textContent = 'Sửa';
          edit.addEventListener('click', () => openForm(row));
          const del = document.createElement('button');
          del.className = 'link del'; del.textContent = 'Xóa';
          del.addEventListener('click', () => remove(row));
          td.append(edit, del);
          tr.appendChild(td);
        }
        $('tbody').appendChild(tr);
      });
    }

    // ---------- Form thêm / sửa ----------
    function openForm(row = null) {
      const r = RESOURCES[current];
      editingId = row ? row.id : null;
      imageVals = {};
      $('modalTitle').textContent = (row ? 'Sửa ' : 'Thêm ') + r.label.toLowerCase();
      hideAlert($('modalAlert'));
      $('formFields').innerHTML = '';

      r.fields.forEach(f => {
        const wrap = document.createElement('div');
        wrap.className = 'field';
        const label = document.createElement('label');
        label.textContent = f.label;

        if (f.type === 'image') {
          const pick = document.createElement('div'); pick.className = 'img-pick';
          const prev = PawPay.productEl({ image: row && row[f.key], emoji: row && row.emoji }, 'thumb');
          const file = document.createElement('input'); file.type = 'file'; file.accept = 'image/*'; file.id = 'f_' + f.key;
          file.addEventListener('change', async () => {
            if (!file.files[0]) return;
            try {
              imageVals[f.key] = await PawPay.resizeImage(file.files[0], 480);
              pick.firstChild.replaceWith(PawPay.productEl({ image: imageVals[f.key] }, 'thumb'));
              hideAlert($('modalAlert'));
            } catch (e) { showAlert($('modalAlert'), e.message); }
          });
          const clear = document.createElement('button'); clear.type = 'button'; clear.className = 'link del'; clear.textContent = 'Xóa ảnh';
          clear.addEventListener('click', () => { imageVals[f.key] = null; file.value = ''; pick.firstChild.replaceWith(PawPay.emojiEl({}, 'thumb')); });
          const col = document.createElement('div'); col.append(file, clear);
          pick.append(prev, col);
          wrap.append(label, pick);
          $('formFields').appendChild(wrap);
          return;
        }
        let input;
        if (f.type === 'select') {
          input = document.createElement('select');
          f.options.forEach(o => { const opt = document.createElement('option'); opt.value = o; opt.textContent = (f.key === 'species' ? (SPECIES_LABEL[o] || '(chưa rõ)') : o); input.appendChild(opt); });
        } else {
          input = document.createElement('input');
          input.type = f.type || 'text';
        }
        input.id = 'f_' + f.key;
        // Khi sửa: điền sẵn giá trị cũ (riêng mật khẩu để trống = giữ nguyên)
        if (row && f.type !== 'password' && row[f.key] !== undefined && row[f.key] !== null) input.value = row[f.key];
        if (row && f.type === 'password') input.placeholder = 'Để trống nếu không đổi';

        wrap.append(label, input);
        $('formFields').appendChild(wrap);
      });
      $('modalBg').classList.add('show');
    }

    function closeForm() { $('modalBg').classList.remove('show'); }

    async function save() {
      const r = RESOURCES[current];
      const body = {};
      for (const f of r.fields) {
        if (f.type === 'image') { if (f.key in imageVals) body[f.key] = imageVals[f.key]; continue; }   // không chọn ảnh mới thì giữ ảnh cũ
        const v = $('f_' + f.key).value.trim();
        if (v === '' && (f.omitEmpty || (f.skipIfEmpty && editingId !== null))) continue;   // trống thì không gửi (mật khẩu khi sửa, loài chưa rõ)
        body[f.key] = (f.type === 'number' && v !== '') ? Number(v) : v;
      }

      $('saveBtn').disabled = true;
      const url = '/api/admin/' + current + (editingId !== null ? '/' + encodeURIComponent(editingId) : '');
      const res = await api(url, { method: editingId !== null ? 'PUT' : 'POST', body: JSON.stringify(body) });
      $('saveBtn').disabled = false;
      if (!res) return;

      if (res.ok) { closeForm(); load(); }
      else showAlert($('modalAlert'), res.data.message || 'Lưu không thành công.');
    }

    async function remove(row) {
      if (!confirm('Bạn chắc chắn muốn xóa bản ghi #' + row.id + '?')) return;
      const res = await api('/api/admin/' + current + '/' + encodeURIComponent(row.id), { method: 'DELETE' });
      if (!res) return;
      if (res.ok) load();
      else showAlert($('alert'), res.data.message || 'Xóa không thành công.');
    }

    // ---------- Sự kiện ----------
    $('addBtn').addEventListener('click', () => openForm());
    $('saveBtn').addEventListener('click', save);
    $('cancelBtn').addEventListener('click', closeForm);
    $('modalBg').addEventListener('click', e => { if (e.target === $('modalBg')) closeForm(); });
    $('logoutBtn').addEventListener('click', async () => {
      await api('/api/logout', { method: 'POST' });
      window.location.href = '/public/login.php';
    });

    renderTabs();
    load();
  </script>
</body>
</html>