// Tiện ích dùng chung cho các trang PawPay: ảnh thú cưng, ảnh sản phẩm, thu nhỏ ảnh trước khi tải lên
window.PawPay = {
  // Ảnh dùng sẵn trong thư mục assets có thể mang đuôi .svg, .jpg, .png... tùy máy.
  // Nếu đường dẫn gốc không tải được thì thử lần lượt các đuôi khác trước khi bỏ cuộc.
  setSrc(img, url, onFail) {
    const m = /^(\/assets\/.*)\.(\w+)$/.exec(url || "");
    if (!m) {
      img.onerror = onFail || null;
      img.src = url;
      return;
    }
    const queue = [
      "svg",
      "jpg",
      "jpeg",
      "png",
      "webp",
      "JPG",
      "JPEG",
      "PNG",
    ].filter((e) => e.toLowerCase() !== m[2].toLowerCase());
    img.onerror = () => {
      const next = queue.shift();
      if (next) img.src = m[1] + "." + next;
      else {
        img.onerror = null;
        if (onFail) onFail();
      }
    };
    img.src = url;
  },

  // Ảnh thú cưng: ảnh chủ nuôi tải lên, nếu chưa có thì dùng hình minh họa theo loài
  petSrc(pet) {
    if (pet && pet.photo) return pet.photo;
    const sp = (pet && pet.species) || "other";
    return (
      "/assets/pets/" +
      (["dog", "cat", "rabbit", "hamster", "bird"].includes(sp)
        ? sp
        : "other") +
      ".svg"
    );
  },

  // Đổ ảnh vào một khung tròn (div.pet-avatar)
  setAvatar(box, pet) {
    box.textContent = "";
    const img = new Image();
    img.alt = (pet && pet.name) || "Thú cưng";
    box.append(img);
    this.setSrc(img, this.petSrc(pet), () => {
      box.textContent = "🐾";
    });
  },

  // Ảnh sản phẩm: trả về thẻ <img>, hoặc emoji nếu sản phẩm chưa có ảnh hoặc ảnh không tải được
  productEl(p, className) {
    if (p && p.image) {
      const img = new Image();
      img.className = className || "";
      img.alt = p.name || "";
      this.setSrc(img, p.image, () => {
        img.replaceWith(PawPay.emojiEl(p, className));
      });
      return img;
    }
    return this.emojiEl(p, className);
  },
  emojiEl(p, className) {
    const d = document.createElement("div");
    d.className = (className || "") + " emoji";
    d.textContent = (p && p.emoji) || "🐾";
    return d;
  },

  // Chọn file ảnh, cắt vuông ở giữa, thu nhỏ còn size x size, trả về data URL JPEG (khoảng 30-80KB)
  resizeImage(file, size = 480, quality = 0.85) {
    return new Promise((resolve, reject) => {
      if (!file || !/^image\/(jpeg|png|webp|gif|bmp)$/.test(file.type)) {
        reject(new Error("Vui lòng chọn file ảnh (JPG, PNG hoặc WEBP)."));
        return;
      }
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = () => {
        const s = Math.min(img.width, img.height);
        const sx = (img.width - s) / 2,
          sy = (img.height - s) / 2;
        const c = document.createElement("canvas");
        c.width = c.height = size;
        const ctx = c.getContext("2d");
        ctx.fillStyle = "#fff";
        ctx.fillRect(0, 0, size, size);
        ctx.drawImage(img, sx, sy, s, s, 0, 0, size, size);
        URL.revokeObjectURL(url);
        resolve(c.toDataURL("image/jpeg", quality));
      };
      img.onerror = () => {
        URL.revokeObjectURL(url);
        reject(new Error("Không đọc được ảnh này."));
      };
      img.src = url;
    });
  },
};
