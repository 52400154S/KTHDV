// Nạp dữ liệu mẫu cho PawPay: hồ sơ thú cưng (có loài) và hóa đơn dịch vụ.
// Chạy SAU KHI User, Pet, Billing Service đã chạy:   node seed.js
// (Cần Node 18 trở lên.)
// Chạy lại nhiều lần vẫn an toàn:
//   - hồ sơ thú cưng nào đã có (theo tên và chủ nuôi) thì không tạo lại, chỉ bổ sung loài nếu còn thiếu;
//   - mỗi cặp (thú cưng, dịch vụ) chỉ được tạo một lần, kể cả khi hóa đơn đó đã được thanh toán.
//   Vì vậy chạy lại sẽ bổ sung hóa đơn còn thiếu mà không tạo trùng.
const USER = process.env.USER_SERVICE_URL || "http://localhost:3001";
const PET = process.env.PET_SERVICE_URL || "http://localhost:3002";
const BILL = process.env.BILLING_SERVICE_URL || "http://localhost:3003";

// Bảng giá dịch vụ (VND)
const PRICE = {
  "Spa tắm gội": 150000,
  "Khám bệnh": 300000,
  "Tiêm phòng": 200000,
  "Cắt tỉa lông": 80000,
  "Khám răng": 180000,
  "Tẩy giun": 60000,
};

async function call(method, url, token, body) {
  const res = await fetch(url, {
    method,
    headers: {
      "Content-Type": "application/json",
      ...(token ? { Authorization: "Bearer " + token } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
  });
  let data = null;
  try {
    data = await res.json();
  } catch (e) {
    /* không có body */
  }
  if (!res.ok)
    throw new Error(
      `${method} ${url} -> ${res.status} ${data && data.message ? data.message : ""}`,
    );
  return data && data.data !== undefined ? data.data : data;
}

(async () => {
  try {
    const { token } = await call("POST", USER + "/auth/login", null, {
      username: "admin",
      password: "admin123",
    });

    const users = await call("GET", USER + "/admin/users", token);
    const idOf = (name) => (users.find((u) => u.username === name) || {}).id;
    const tram = idOf("tram");
    const vana = idOf("vana");
    if (!tram || !vana)
      throw new Error(
        "Không thấy user mẫu tram / vana (User Service đã tạo dữ liệu mẫu chưa?)",
      );

    // Mỗi thú cưng có loài và danh sách dịch vụ riêng
    const plan = [
      {
        name: "Mochi",
        user_id: tram,
        species: "dog",
        services: ["Spa tắm gội", "Khám bệnh", "Tiêm phòng", "Khám răng"],
      },
      {
        name: "Bông",
        user_id: tram,
        species: "cat",
        services: ["Spa tắm gội", "Tiêm phòng", "Tẩy giun", "Cắt tỉa lông"],
      },
      {
        name: "Lu",
        user_id: vana,
        species: "rabbit",
        services: ["Cắt tỉa lông", "Khám bệnh", "Tẩy giun", "Spa tắm gội"],
      },
    ];

    // 1) Hồ sơ thú cưng
    const existing = await call("GET", PET + "/pets", token);
    const pets = [];
    for (const want of plan) {
      let pet = existing.find(
        (p) => p.name === want.name && p.user_id === want.user_id,
      );
      if (!pet) {
        pet = await call("POST", PET + "/pets", token, {
          name: want.name,
          user_id: want.user_id,
          species: want.species,
        });
        console.log(`Hồ sơ ${want.name}: đã tạo (mã ${pet.id})`);
      } else if (!pet.species) {
        pet = await call("PUT", PET + "/pets/" + pet.id, token, {
          name: pet.name,
          user_id: pet.user_id,
          species: want.species,
        });
        console.log(
          `Hồ sơ ${want.name}: đã có (mã ${pet.id}), bổ sung loài ${want.species}`,
        );
      } else {
        console.log(`Hồ sơ ${want.name}: đã có (mã ${pet.id})`);
      }
      pets.push({ pet, services: want.services });
    }

    // 2) Hóa đơn: mỗi cặp (thú cưng, dịch vụ) một lần
    const bills = await call("GET", BILL + "/bills", token);
    let created = 0;
    for (const { pet, services } of pets) {
      for (const type of services) {
        const has = bills.some(
          (b) => b.pet_profile_id === pet.id && b.service_type === type,
        );
        if (has) continue;
        await call("POST", BILL + "/bills", token, {
          pet_profile_id: pet.id,
          service_type: type,
          amount: PRICE[type],
          status: "unpaid",
        });
        created++;
      }
    }
    console.log(
      created > 0
        ? `Đã tạo thêm ${created} hóa đơn mẫu (chưa thanh toán).`
        : "Hóa đơn mẫu đã đủ, không tạo thêm.",
    );

    console.log(
      "Mã hồ sơ để thử thanh toán: " +
        pets.map(({ pet }) => `${pet.id} (${pet.name})`).join(", "),
    );
  } catch (e) {
    console.error("Lỗi:", e.message);
    process.exit(1);
  }
})();
