<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Chưa đăng nhập thì quay về trang login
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
  <title>Thanh toán dịch vụ - PawPay</title>
  <link rel="stylesheet" href="/assets/style.css">
  <style>
    .topbar { background: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 8px rgba(0,0,0,.05); }
    .topbar .logo { font-weight: 700; color: var(--mint-dark); font-size: 20px; }
    .topbar a, .topbar button { margin-left: 16px; color: var(--mint-dark); background: none; border: none; font-size: 15px; cursor: pointer; text-decoration: none; }
    .page { max-width: 640px; margin: 24px auto; padding: 0 16px; }
    .page .card { max-width: none; margin-bottom: 16px; }
    .steps { display: flex; justify-content: space-between; margin-bottom: 20px; }
    .steps div { flex: 1; text-align: center; font-size: 13px; color: var(--muted); padding-bottom: 8px; border-bottom: 3px solid #d5e5e2; }
    .steps div.active { color: var(--mint-dark); border-color: var(--mint); font-weight: 600; }
    .steps div.done { border-color: var(--mint); }
    h2 { margin: 0 0 14px; font-size: 18px; color: var(--mint-dark); }
    .row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px dashed #e3eeec; font-size: 15px; }
    .row span:first-child { color: var(--muted); }
    .row.big strong { font-size: 18px; color: var(--orange); }
    .input-row { display: flex; gap: 8px; }
    .input-row input { flex: 1; }
    .input-row .btn { width: auto; padding: 0 20px; }
    .bill { display: flex; align-items: center; gap: 10px; padding: 10px; border: 1.5px solid #d5e5e2; border-radius: 10px; margin-top: 8px; cursor: pointer; }
    .bill input { width: auto; }
    .bill .amount { margin-left: auto; font-weight: 600; }
    .terms { font-size: 13px; color: var(--muted); background: var(--mint-light); padding: 10px; border-radius: 10px; margin: 12px 0; }
    .hidden { display: none; }
    .otp-input { text-align: center; font-size: 24px; letter-spacing: 8px; }
    .timer { text-align: center; color: var(--muted); margin: 8px 0 16px; }
    .result { text-align: center; }
    .result .icon { font-size: 52px; }
    .btn-link { background: none; color: var(--mint-dark); margin-top: 8px; }
    .btn-link:hover { background: none; text-decoration: underline; }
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
    <div class="steps">
      <div id="s1" class="active">1. Tra cứu</div>
      <div id="s2">2. Xác nhận</div>
      <div id="s3">3. Nhập OTP</div>
      <div id="s4">4. Kết quả</div>
    </div>

    <div id="alert" class="alert"></div>

    <!-- BƯỚC 1: Người nộp tiền + tra cứu hồ sơ -->
    <div id="step1">
      <div class="card">
        <h2>Người nộp tiền</h2>
        <div class="row"><span>Họ và tên</span><strong id="payerName">...</strong></div>
        <div class="row"><span>Số điện thoại</span><strong id="payerPhone">...</strong></div>
        <div class="row"><span>Email</span><strong id="payerEmail">...</strong></div>
      </div>

      <div class="card">
        <h2>Thông tin dịch vụ</h2>
        <div class="field">
          <label for="petCode">Mã hồ sơ thú cưng</label>
          <div class="input-row">
            <input type="text" id="petCode" placeholder="Nhập mã hồ sơ">
            <button class="btn" id="searchBtn">Tra cứu</button>
          </div>
        </div>
        <p class="hint">Mã hồ sơ do chủ nuôi cung cấp. Bạn có thể thanh toán giúp cả thú cưng của người khác.</p>
        <div id="petInfo" class="hidden">
          <div class="pet-card">
            <div class="pet-avatar" id="petAvatar"></div>
            <div class="pet-meta">
              <div class="name" id="petName"></div>
              <div class="sub" id="petSub"></div>
            </div>
          </div>
          <div class="service-title" id="serviceTitle">Dịch vụ cần thanh toán</div>
          <div id="billList"></div>
        </div>
      </div>

      <button class="btn" id="toStep2" disabled>Tiếp tục</button>
    </div>

    <!-- BƯỚC 2: Thông tin thanh toán + xác nhận -->
    <div id="step2" class="hidden">
      <div class="card">
        <h2>Thông tin thanh toán</h2>
        <div class="row"><span>Thú cưng</span><strong id="cfPet"></strong></div>
        <div class="row"><span>Dịch vụ</span><strong id="cfService"></strong></div>
        <div class="row"><span>Số dư khả dụng</span><strong id="cfBalance"></strong></div>
        <div class="row big"><span>Số tiền cần thanh toán</span><strong id="cfAmount"></strong></div>
        <div class="terms">
          Bạn đồng ý thanh toán toàn bộ hóa đơn trên. Hệ thống không hỗ trợ thanh toán một phần.
          Giao dịch được xác thực bằng mã OTP gửi qua email và không thể hoàn tác sau khi thành công.
        </div>
        <label><input type="checkbox" id="agree"> Tôi đồng ý với các thỏa thuận và điều khoản</label>
        <p id="topupHint" class="hidden" style="margin:12px 0 0;color:var(--danger)">Số dư không đủ. <a href="/public/topup.php" style="color:var(--mint-dark);font-weight:600">Nạp thêm tiền</a></p>
      </div>
      <button class="btn btn-orange" id="confirmBtn" disabled>Xác nhận giao dịch</button>
      <button class="btn btn-link" id="backTo1">← Quay lại</button>
    </div>

    <!-- BƯỚC 3: Nhập OTP -->
    <div id="step3" class="hidden">
      <div class="card">
        <h2>Xác thực OTP</h2>
        <p style="margin-top:0;color:var(--muted)">Mã OTP đã được gửi đến email của bạn.</p>
        <div class="field">
          <input type="text" id="otp" class="otp-input" maxlength="6" inputmode="numeric" placeholder="------">
        </div>
        <div class="timer">Mã còn hiệu lực: <strong id="countdown">05:00</strong></div>
        <button class="btn" id="otpBtn">Xác nhận thanh toán</button>
      </div>
    </div>

    <!-- BƯỚC 4: Kết quả -->
    <div id="step4" class="hidden">
      <div class="card result">
        <div class="icon" id="resIcon"></div>
        <h2 id="resTitle"></h2>
        <p id="resMsg" style="color:var(--muted)"></p>
        <button class="btn" id="againBtn">Thanh toán hóa đơn khác</button>
      </div>
    </div>
  </div>

  <script src="/assets/pawpay.js"></script>
  <script>
    // ---------- Tiện ích ----------
    const $ = id => document.getElementById(id);
    const unwrap = x => (x && x.data !== undefined ? x.data : x);          // chấp nhận { data: ... } hoặc dữ liệu trực tiếp
    const money = n => new Intl.NumberFormat('vi-VN').format(n) + ' đ';

    // Hình minh họa: loài thú cưng và loại dịch vụ
    const SPECIES_EMOJI = { dog: '🐶', cat: '🐱', rabbit: '🐰', hamster: '🐹', bird: '🐦', other: '🐾' };
    const speciesEmoji = p => SPECIES_EMOJI[(p && p.species) || ''] || '🐾';
    function serviceIcon(name) {
      const n = String(name || '').toLowerCase();
      if (n.includes('spa') || n.includes('tắm')) return '🛁';
      if (n.includes('khám bệnh')) return '🩺';
      if (n.includes('tiêm')) return '💉';
      if (n.includes('cắt') || n.includes('tỉa')) return '✂️';
      if (n.includes('răng')) return '🦷';
      if (n.includes('giun') || n.includes('thuốc')) return '💊';
      if (n.includes('lưu trú') || n.includes('gửi')) return '🏠';
      return '🐾';
    }

    let payer = null, pet = null, bills = [], selectedBill = null, transactionId = null, timerId = null;

    function showAlert(msg, type = 'error') { $('alert').textContent = msg; $('alert').className = 'alert ' + type; }
    function clearAlert() { $('alert').className = 'alert'; }

    function goStep(n) {
      clearAlert();
      for (let i = 1; i <= 4; i++) {
        $('step' + i).classList.toggle('hidden', i !== n);
        $('s' + i).className = i < n ? 'done' : (i === n ? 'active' : '');
      }
    }

    // Gọi Gateway, nếu hết phiên (401) thì về trang login
    async function api(url, options = {}) {
      const res = await fetch(url, {
        headers: { 'Content-Type': 'application/json' },
        ...options
      });
      if (res.status === 401) { window.location.href = '/public/login.php'; return; }
      let data = {};
      try { data = await res.json(); } catch (e) {}
      return { ok: res.ok, status: res.status, data };
    }

    // ---------- Tải thông tin người nộp tiền ----------
    async function loadPayer() {
      const r = await api('/api/me');
      if (!r || !r.ok) { showAlert('Không tải được thông tin tài khoản.'); return; }
      payer = unwrap(r.data);
      $('payerName').textContent  = payer.full_name || payer.name || payer.fullName || '';
      $('payerPhone').textContent = payer.phone || '';
      $('payerEmail').textContent = payer.email || '';
      if (payer.role === 'admin') $('adminLink').classList.remove('hidden');
    }

    // ---------- Bước 1: tra cứu hồ sơ + hóa đơn ----------
    async function search() {
      const code = $('petCode').value.trim();
      if (!code) { showAlert('Vui lòng nhập mã hồ sơ thú cưng.'); return; }
      clearAlert();
      $('searchBtn').disabled = true;

      const r = await api('/api/payment-info?pet_code=' + encodeURIComponent(code));
      $('searchBtn').disabled = false;
      if (!r || !r.ok) { showAlert(r?.data?.message || 'Không tìm thấy hồ sơ thú cưng.'); return; }

      pet = unwrap(r.data.pet);
      bills = unwrap(r.data.bills) || [];
      if (!Array.isArray(bills)) {
        showAlert(bills.message || 'Không lấy được danh sách hóa đơn.');
        return;
      }
      selectedBill = null;
      $('toStep2').disabled = true;

      $('petInfo').classList.remove('hidden');
      PawPay.setAvatar($('petAvatar'), pet);
      $('petName').textContent = pet.name || pet.pet_name || '';
      $('petSub').textContent = 'Hồ sơ số ' + (pet.id ?? code);

      const list = $('billList');
      list.innerHTML = '';
      if (bills.length === 0) {
        $('serviceTitle').textContent = 'Dịch vụ cần thanh toán';
        list.innerHTML = '<p style="color:var(--muted)">🎉 Bé này không còn dịch vụ nào cần thanh toán. Mỗi hồ sơ chỉ hiện các hóa đơn chưa trả.</p>';
        return;
      }
      $('serviceTitle').textContent = 'Chọn một dịch vụ để thanh toán (' + bills.length + ' dịch vụ chưa trả)';
      bills.forEach(b => {
        const label = document.createElement('label');
        label.className = 'bill';
        const radio = document.createElement('input');
        radio.type = 'radio'; radio.name = 'bill';
        radio.addEventListener('change', () => { selectedBill = b; $('toStep2').disabled = false; });
        const icon = document.createElement('span');
        icon.className = 'icon';
        icon.textContent = serviceIcon(b.service_type || b.service_name);
        const name = document.createElement('span');
        name.textContent = b.service_type || b.service_name || 'Dịch vụ';
        const amount = document.createElement('span');
        amount.className = 'amount';
        amount.textContent = money(b.amount);
        label.append(radio, icon, name, amount);
        list.appendChild(label);
      });
    }

    // ---------- Bước 2: xác nhận ----------
    function toStep2() {
      const balance = Number(payer.balance ?? 0);
      $('cfPet').textContent = speciesEmoji(pet) + ' ' + (pet.name || pet.pet_name || '');
      $('cfService').textContent = serviceIcon(selectedBill.service_type || selectedBill.service_name) + ' ' + (selectedBill.service_type || selectedBill.service_name || '');
      $('cfBalance').textContent = money(balance);
      $('cfAmount').textContent = money(selectedBill.amount);
      $('agree').checked = false;
      updateConfirmBtn();
      goStep(2);
      $('topupHint').classList.toggle('hidden', balance >= Number(selectedBill.amount));
      if (balance < Number(selectedBill.amount)) {
        showAlert('Số dư không đủ để thanh toán hóa đơn này.');
      }
    }

    // Nút Xác nhận chỉ sáng khi đủ điều kiện
    function updateConfirmBtn() {
      const enough = Number(payer.balance ?? 0) >= Number(selectedBill?.amount ?? Infinity);
      $('confirmBtn').disabled = !($('agree').checked && enough);
    }

    async function confirmTransaction() {
      $('confirmBtn').disabled = true;
      const r = await api('/api/payments', {
        method: 'POST',
        body: JSON.stringify({ bill_id: selectedBill.id, pet_profile_id: pet.id })
      });
      if (!r || !r.ok) {
        showAlert(r?.data?.message || 'Không thể tạo giao dịch.');
        updateConfirmBtn();
        return;
      }
      const d = unwrap(r.data);
      transactionId = d.transaction_id || d.id;
      $('otp').value = '';
      goStep(3);
      startCountdown(5 * 60);
    }

    // ---------- Bước 3: OTP ----------
    function startCountdown(seconds) {
      clearInterval(timerId);
      const tick = () => {
        const m = String(Math.floor(seconds / 60)).padStart(2, '0');
        const s = String(seconds % 60).padStart(2, '0');
        $('countdown').textContent = m + ':' + s;
        if (seconds <= 0) {
          clearInterval(timerId);
          $('otpBtn').disabled = true;
          showResult(false, 'OTP đã hết hạn', 'Mã OTP đã hết hạn. Vui lòng thực hiện lại giao dịch.');
        }
        seconds--;
      };
      $('otpBtn').disabled = false;
      tick();
      timerId = setInterval(tick, 1000);
    }

    async function submitOtp() {
      const otp = $('otp').value.trim();
      if (!/^\d{6}$/.test(otp)) { showAlert('OTP gồm 6 chữ số.'); return; }
      clearAlert();
      $('otpBtn').disabled = true;

      const r = await api('/api/payments/' + encodeURIComponent(transactionId) + '/confirm', {
        method: 'POST',
        body: JSON.stringify({ otp })
      });
      if (r && r.ok) {
        clearInterval(timerId);
        showResult(true, 'Thanh toán thành công', 'Hóa đơn đã được thanh toán. Email xác nhận đã được gửi đến bạn.');
      } else if (r) {
        const msg = r.data?.message || 'OTP không hợp lệ hoặc đã hết hạn.';
        // 400 = nhập sai OTP, cho thử lại. Các lỗi khác (409, 422, 502...) hoặc giao dịch đã bị hủy
        // do nhập sai quá nhiều lần thì giao dịch đã kết thúc, đưa người dùng về màn hình kết quả.
        const finished = r.status !== 400 || /hủy/i.test(msg);
        if (finished) {
          clearInterval(timerId);
          showResult(false, 'Giao dịch không thành công', msg);
        } else {
          showAlert(msg);
          $('otpBtn').disabled = false;
        }
      }
    }

    // ---------- Bước 4: kết quả ----------
    function showResult(ok, title, msg) {
      $('resIcon').textContent = ok ? '🐶🎉' : '🙀';
      $('resTitle').textContent = title;
      $('resMsg').textContent = msg;
      goStep(4);
    }

    // ---------- Gắn sự kiện ----------
    // Mở từ trang "Thú cưng của tôi": /public/payment.php?pet_code=1 thì tự tra cứu luôn
    const presetCode = new URLSearchParams(window.location.search).get('pet_code');
    if (presetCode) { $('petCode').value = presetCode; setTimeout(search, 0); }

    $('searchBtn').addEventListener('click', search);
    $('petCode').addEventListener('keydown', e => { if (e.key === 'Enter') search(); });
    $('toStep2').addEventListener('click', toStep2);
    $('agree').addEventListener('change', updateConfirmBtn);
    $('confirmBtn').addEventListener('click', confirmTransaction);
    $('backTo1').addEventListener('click', () => goStep(1));
    $('otpBtn').addEventListener('click', submitOtp);
    $('againBtn').addEventListener('click', () => window.location.reload());
    $('logoutBtn').addEventListener('click', async () => {
      await api('/api/logout', { method: 'POST' });
      window.location.href = '/public/login.php';
    });

    loadPayer();
  </script>
</body>
</html>