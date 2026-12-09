from django.db import models


class PetProfile(models.Model):
    """Hồ sơ thú cưng. Django ORM tự sinh migration và truy vấn, không cần viết SQL."""

    SPECIES = [("dog", "Chó"), ("cat", "Mèo"), ("rabbit", "Thỏ"), ("hamster", "Hamster"), ("bird", "Chim"), ("other", "Khác")]
    GENDERS = [("male", "Đực"), ("female", "Cái"), ("unknown", "Không xác định")]

    name = models.CharField("Tên thú cưng", max_length=100)
    user_id = models.IntegerField("ID chủ nuôi", db_index=True)          # khóa ngoại logic sang User Service
    species = models.CharField("Loài", max_length=20, choices=SPECIES, null=True, blank=True)
    breed = models.CharField("Giống", max_length=60, null=True, blank=True)
    gender = models.CharField("Giới tính", max_length=10, choices=GENDERS, null=True, blank=True)
    color = models.CharField("Màu lông", max_length=40, null=True, blank=True)
    birth_date = models.DateField("Ngày sinh", null=True, blank=True)
    weight_kg = models.FloatField("Cân nặng (kg)", null=True, blank=True)
    health_notes = models.CharField("Ghi chú sức khỏe", max_length=500, null=True, blank=True)
    last_vaccination = models.DateField("Tiêm phòng gần nhất", null=True, blank=True)
    next_checkup = models.DateField("Khám tiếp theo", null=True, blank=True)
    photo = models.TextField("Ảnh (data URL)", null=True, blank=True)

    class Meta:
        db_table = "pet_profiles"
        ordering = ["id"]
        verbose_name = "Hồ sơ thú cưng"
        verbose_name_plural = "Hồ sơ thú cưng"

    def __str__(self):
        return f"{self.name} (#{self.pk})"