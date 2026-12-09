from sqlalchemy import Column, Date, Float, Integer, String, Text

from database import Base


class PetProfile(Base):
    """Hồ sơ thú cưng - mỗi thú cưng thuộc về 1 user (chủ nuôi) bên User Service."""

    __tablename__ = "pet_profiles"

    id = Column(Integer, primary_key=True, index=True)
    name = Column(String(100), nullable=False)              # tên thú cưng
    user_id = Column(Integer, nullable=False, index=True)    # id chủ nuôi (User Service)
    species = Column(String(20), nullable=True)               # loài: dog, cat, rabbit, hamster, bird, other (không bắt buộc)

    # ----- Hồ sơ chi tiết (tất cả không bắt buộc) -----
    breed = Column(String(60), nullable=True)                 # giống
    gender = Column(String(10), nullable=True)                # male, female, unknown
    color = Column(String(40), nullable=True)                 # màu lông
    birth_date = Column(Date, nullable=True)                  # ngày sinh
    weight_kg = Column(Float, nullable=True)                  # cân nặng (kg)
    health_notes = Column(String(500), nullable=True)         # ghi chú sức khỏe, dị ứng
    last_vaccination = Column(Date, nullable=True)            # lần tiêm phòng gần nhất
    next_checkup = Column(Date, nullable=True)                # lần khám tiếp theo
    photo = Column(Text, nullable=True)                       # ảnh đại diện (data URL JPEG/PNG/WEBP đã thu nhỏ)