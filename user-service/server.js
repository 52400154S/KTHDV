// PawPay - User Service (Node.js / Express, cổng 3001)
// Dựa trên bản của Trâm, bổ sung theo API_CONTRACT.md:
//   POST /auth/login, GET /users/me, POST /users/:id/deduct, POST /users/:id/refund,
//   CRUD /admin/users (chỉ admin), JWT, mật khẩu băm, CSDL SQLite, trường snake_case.
require("dotenv").config();
const express = require("express");
const cors = require("cors");
const jwt = require("jsonwebtoken");
const bcrypt = require("bcryptjs");
const Database = require("better-sqlite3");

const PORT = process.env.PORT || 3001;
// Khóa ký JWT dùng chung cả nhóm (đổi bằng biến môi trường JWT_SECRET)
const JWT_SECRET = process.env.JWT_SECRET || "pawpay_dev_secret_2026";

const app = express();
app.use(cors());
app.use(express.json());

// ---------------------------------------------------------------- CSDL (SQLite)
// Model: User (id, username, password, full_name, phone, email, balance, role)
const db = new Database(process.env.DB_FILE || "users.db");
db.pragma("journal_mode = WAL");
db.exec(`
  CREATE TABLE IF NOT EXISTS users (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    username  TEXT    NOT NULL UNIQUE,
    password  TEXT    NOT NULL,
    full_name TEXT    NOT NULL,
    phone     TEXT,
    email     TEXT,
    balance   INTEGER NOT NULL DEFAULT 0 CHECK (balance >= 0),
    role      TEXT    NOT NULL DEFAULT 'user' CHECK (role IN ('admin', 'user'))
  )
`);

// Lịch sử nạp tiền (mỗi lần nạp một dòng)
db.exec(`
  CREATE TABLE IF NOT EXISTS topups (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id    INTEGER NOT NULL,
    amount     INTEGER NOT NULL CHECK (amount > 0),
    created_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
  )
`);

// Giới hạn mỗi lần nạp (VND)
const MIN_TOPUP = 10000;
const MAX_TOPUP = 10000000;

// Dữ liệu mẫu lần chạy đầu tiên
if (db.prepare("SELECT COUNT(*) AS n FROM users").get().n === 0) {
  const insert = db.prepare(
    "INSERT INTO users (username, password, full_name, phone, email, balance, role) VALUES (?, ?, ?, ?, ?, ?, ?)",
  );
  insert.run(
    "admin",
    bcrypt.hashSync("admin123", 10),
    "Quản trị viên",
    "0900000000",
    "admin@pawpay.vn",
    0,
    "admin",
  );
  insert.run(
    "tram",
    bcrypt.hashSync("123456", 10),
    "Lê Thị Trâm",
    "0901234567",
    "tram@gmail.com",
    500000,
    "user",
  );
  insert.run(
    "vana",
    bcrypt.hashSync("123456", 10),
    "Nguyen Van A",
    "0912345678",
    "a@gmail.com",
    100000,
    "user",
  );
  console.log("Đã tạo dữ liệu mẫu: admin/admin123, tram/123456, vana/123456");
}

const publicUser = (row) => {
  if (!row) return row;
  const { password, ...rest } = row; // không bao giờ trả mật khẩu ra ngoài
  return rest;
};

const getUserById = (id) =>
  db.prepare("SELECT * FROM users WHERE id = ?").get(id);

// ---------------------------------------------------------------- tiện ích
const ok = (res, status, data, message) => {
  const body = { success: true, data };
  if (message) body.message = message;
  return res.status(status).json(body);
};
const fail = (res, status, message) =>
  res.status(status).json({ success: false, message });

// ---------------------------------------------------------------- JWT
function authenticate(req, res, next) {
  const header = req.headers.authorization || "";
  if (!header.startsWith("Bearer "))
    return fail(res, 401, "Bạn chưa đăng nhập");
  try {
    const payload = jwt.verify(header.slice(7).trim(), JWT_SECRET, {
      algorithms: ["HS256"],
    });
    req.auth = { user_id: payload.user_id, role: payload.role };
    next();
  } catch (e) {
    const expired = e.name === "TokenExpiredError";
    return fail(res, 401, expired ? "Token đã hết hạn" : "Token không hợp lệ");
  }
}

function requireAdmin(req, res, next) {
  if (req.auth.role !== "admin")
    return fail(res, 403, "Bạn không có quyền thực hiện thao tác này");
  next();
}

// ---------------------------------------------------------------- Đăng nhập
// POST /auth/login { username, password } -> 200 { success, data: { token } }
app.post("/auth/login", (req, res) => {
  const { username, password } = req.body || {};
  if (!username || !password)
    return fail(res, 400, "Vui lòng nhập tên đăng nhập và mật khẩu");

  const user = db
    .prepare("SELECT * FROM users WHERE username = ?")
    .get(String(username).trim());
  if (!user || !bcrypt.compareSync(String(password), user.password)) {
    return fail(res, 401, "Sai tên đăng nhập hoặc mật khẩu");
  }
  const token = jwt.sign({ user_id: user.id, role: user.role }, JWT_SECRET, {
    algorithm: "HS256",
    expiresIn: "30d",
  });
  return ok(res, 200, { token });
});

// Use Case: Quên mật khẩu (mô phỏng, không gửi email thật). Công khai, Gateway không gọi.
app.post("/admin/users/forgot-password", (req, res) => {
  const { email } = req.body || {};
  return ok(res, 200, null, `Đã gửi mã khôi phục mật khẩu đến email ${email}`);
});

// ---------------------------------------------------------------- Người dùng đang đăng nhập
// GET /users/me -> { id, username, full_name, phone, email, balance, role }
app.get("/users/me", authenticate, (req, res) => {
  const user = getUserById(req.auth.user_id);
  if (!user) return fail(res, 404, "Không tìm thấy người dùng");
  return ok(res, 200, publicUser(user));
});

// ---------------------------------------------------------------- Hồ sơ cá nhân
// PUT /users/me { full_name, phone, email } - người dùng tự sửa thông tin của mình.
// Không cho sửa username, role, balance (số dư chỉ đổi qua nạp tiền / thanh toán).
app.put("/users/me", authenticate, (req, res) => {
  const { full_name, phone, email } = req.body || {};
  const name = String(full_name || "").trim();
  if (name.length < 2 || name.length > 100)
    return fail(res, 400, "Họ tên phải từ 2 đến 100 ký tự");

  const phoneText = String(phone || "").trim();
  if (phoneText && !/^[0-9+\s]{8,15}$/.test(phoneText))
    return fail(res, 400, "Số điện thoại không hợp lệ");

  const emailText = String(email || "").trim();
  if (emailText && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailText))
    return fail(res, 400, "Email không hợp lệ");

  const result = db
    .prepare(
      "UPDATE users SET full_name = ?, phone = ?, email = ? WHERE id = ?",
    )
    .run(name, phoneText || null, emailText || null, req.auth.user_id);
  if (result.changes === 0) return fail(res, 404, "Không tìm thấy người dùng");
  return ok(
    res,
    200,
    publicUser(getUserById(req.auth.user_id)),
    "Đã cập nhật hồ sơ",
  );
});

// POST /users/me/password { old_password, new_password } - đổi mật khẩu (phải nhập đúng mật khẩu cũ)
app.post("/users/me/password", authenticate, (req, res) => {
  const { old_password, new_password } = req.body || {};
  if (!old_password || !new_password)
    return fail(res, 400, "Vui lòng nhập mật khẩu cũ và mật khẩu mới");
  if (String(new_password).length < 6)
    return fail(res, 400, "Mật khẩu mới phải có ít nhất 6 ký tự");

  const user = getUserById(req.auth.user_id);
  if (!user) return fail(res, 404, "Không tìm thấy người dùng");
  if (!bcrypt.compareSync(String(old_password), user.password)) {
    return fail(res, 400, "Mật khẩu cũ không đúng");
  }
  db.prepare("UPDATE users SET password = ? WHERE id = ?").run(
    bcrypt.hashSync(String(new_password), 10),
    user.id,
  );
  return ok(res, 200, null, "Đã đổi mật khẩu");
});

// ---------------------------------------------------------------- Nạp tiền (mô phỏng)
// POST /users/me/topup { amount } - cộng số tiền vào số dư của người đang đăng nhập.
// Đây là nạp tiền mô phỏng: không qua cổng thanh toán thật, tiền được cộng ngay.
app.post("/users/me/topup", authenticate, (req, res) => {
  const amount = Number((req.body || {}).amount);
  if (!Number.isInteger(amount))
    return fail(res, 400, "Số tiền nạp phải là số nguyên");
  if (amount < MIN_TOPUP || amount > MAX_TOPUP) {
    return fail(
      res,
      400,
      `Số tiền nạp mỗi lần từ ${MIN_TOPUP.toLocaleString("vi-VN")} đến ${MAX_TOPUP.toLocaleString("vi-VN")} đ`,
    );
  }

  const userId = req.auth.user_id;
  // Cộng số dư và ghi lịch sử trong cùng một giao dịch CSDL
  const topup = db.transaction(() => {
    const result = db
      .prepare("UPDATE users SET balance = balance + ? WHERE id = ?")
      .run(amount, userId);
    if (result.changes === 0) return null;
    db.prepare("INSERT INTO topups (user_id, amount) VALUES (?, ?)").run(
      userId,
      amount,
    );
    return getUserById(userId).balance;
  });
  const balance = topup();
  if (balance === null) return fail(res, 404, "Không tìm thấy người dùng");
  return ok(res, 200, { amount, balance }, "Nạp tiền thành công");
});

// GET /users/me/topups - 20 lần nạp gần nhất của người đang đăng nhập
app.get("/users/me/topups", authenticate, (req, res) => {
  const rows = db
    .prepare(
      `SELECT id, amount, strftime('%Y-%m-%dT%H:%M:%SZ', created_at) AS created_at
             FROM topups WHERE user_id = ? ORDER BY id DESC LIMIT 20`,
    )
    .all(req.auth.user_id);
  return ok(res, 200, rows);
});

// ---------------------------------------------------------------- API nội bộ cho Payment Service
const parseAmount = (value) => {
  const n = Number(value);
  return Number.isInteger(n) && n > 0 ? n : null;
};

// POST /users/:id/deduct { amount } - trừ atomic, thiếu số dư trả 422
app.post("/users/:id/deduct", authenticate, requireAdmin, (req, res) => {
  const id = parseInt(req.params.id, 10);
  const amount = parseAmount((req.body || {}).amount);
  if (!amount) return fail(res, 400, "amount phải là số nguyên dương");

  const result = db
    .prepare(
      "UPDATE users SET balance = balance - ? WHERE id = ? AND balance >= ?",
    )
    .run(amount, id, amount);
  if (result.changes === 0) {
    if (!getUserById(id)) return fail(res, 404, "Không tìm thấy người dùng");
    return fail(res, 422, "Số dư không đủ");
  }
  return ok(res, 200, { id, balance: getUserById(id).balance }, "Đã trừ số dư");
});

// POST /users/:id/refund { amount } - cộng lại số dư (bù trừ khi giao dịch lỗi)
app.post("/users/:id/refund", authenticate, requireAdmin, (req, res) => {
  const id = parseInt(req.params.id, 10);
  const amount = parseAmount((req.body || {}).amount);
  if (!amount) return fail(res, 400, "amount phải là số nguyên dương");

  const result = db
    .prepare("UPDATE users SET balance = balance + ? WHERE id = ?")
    .run(amount, id);
  if (result.changes === 0) return fail(res, 404, "Không tìm thấy người dùng");
  return ok(
    res,
    200,
    { id, balance: getUserById(id).balance },
    "Đã hoàn số dư",
  );
});

// ---------------------------------------------------------------- Admin: CRUD user
const admin = express.Router();
admin.use(authenticate, requireAdmin);

const isUniqueError = (e) =>
  e && String(e.code).startsWith("SQLITE_CONSTRAINT");

// 1. READ ALL
admin.get("/users", (req, res) => {
  const rows = db.prepare("SELECT * FROM users ORDER BY id").all();
  return ok(res, 200, rows.map(publicUser));
});

// 2. READ ONE
admin.get("/users/:id", (req, res) => {
  const user = getUserById(parseInt(req.params.id, 10));
  if (!user) return fail(res, 404, "Không tìm thấy User");
  return ok(res, 200, publicUser(user));
});

// 3. CREATE
admin.post("/users", (req, res) => {
  const { username, password, full_name, phone, email, balance, role } =
    req.body || {};
  if (!username || !password || !full_name) {
    return fail(res, 400, "Thiếu username, password hoặc full_name");
  }
  const money = balance === undefined || balance === "" ? 0 : Number(balance);
  if (!Number.isInteger(money) || money < 0)
    return fail(res, 400, "Số dư phải là số nguyên không âm");
  if (role !== undefined && role !== "" && !["admin", "user"].includes(role)) {
    return fail(res, 400, "role phải là admin hoặc user");
  }

  try {
    const info = db
      .prepare(
        "INSERT INTO users (username, password, full_name, phone, email, balance, role) VALUES (?, ?, ?, ?, ?, ?, ?)",
      )
      .run(
        String(username).trim(),
        bcrypt.hashSync(String(password), 10),
        full_name,
        phone || null,
        email || null,
        money,
        role || "user",
      );
    return ok(
      res,
      201,
      publicUser(getUserById(info.lastInsertRowid)),
      "Thêm người dùng thành công",
    );
  } catch (e) {
    if (isUniqueError(e)) return fail(res, 409, "Tên đăng nhập đã tồn tại");
    console.error(e);
    return fail(res, 500, "Lỗi hệ thống");
  }
});

// 4. UPDATE (trường nào không gửi hoặc để trống thì giữ nguyên; password trống = giữ mật khẩu cũ)
admin.put("/users/:id", (req, res) => {
  const id = parseInt(req.params.id, 10);
  const current = getUserById(id);
  if (!current) return fail(res, 404, "Không tìm thấy User");

  const { username, password, full_name, phone, email, balance, role } =
    req.body || {};
  let money = current.balance;
  if (balance !== undefined && balance !== "") {
    money = Number(balance);
    if (!Number.isInteger(money) || money < 0)
      return fail(res, 400, "Số dư phải là số nguyên không âm");
  }
  if (role !== undefined && role !== "" && !["admin", "user"].includes(role)) {
    return fail(res, 400, "role phải là admin hoặc user");
  }

  try {
    db.prepare(
      "UPDATE users SET username = ?, password = ?, full_name = ?, phone = ?, email = ?, balance = ?, role = ? WHERE id = ?",
    ).run(
      username ? String(username).trim() : current.username,
      password ? bcrypt.hashSync(String(password), 10) : current.password,
      full_name || current.full_name,
      phone || current.phone,
      email || current.email,
      money,
      role || current.role,
      id,
    );
    return ok(res, 200, publicUser(getUserById(id)), "Cập nhật thành công");
  } catch (e) {
    if (isUniqueError(e)) return fail(res, 409, "Tên đăng nhập đã tồn tại");
    console.error(e);
    return fail(res, 500, "Lỗi hệ thống");
  }
});

// 5. DELETE
admin.delete("/users/:id", (req, res) => {
  const id = parseInt(req.params.id, 10);
  const user = getUserById(id);
  if (!user) return fail(res, 404, "Không tìm thấy User");
  db.prepare("DELETE FROM users WHERE id = ?").run(id);
  return ok(res, 200, publicUser(user), "Xóa người dùng thành công");
});

app.use("/admin", admin);

// ---------------------------------------------------------------- Lỗi chung: luôn trả { message }
app.use((req, res) => fail(res, 404, "Không tìm thấy đường dẫn"));
app.use((err, req, res, next) => {
  if (err.type === "entity.parse.failed")
    return fail(res, 400, "Dữ liệu gửi lên không hợp lệ");
  console.error(err);
  return fail(res, 500, "Lỗi hệ thống");
});

app.listen(PORT, () => {
  console.log(`User Service đang chạy tại http://localhost:${PORT}`);
});
