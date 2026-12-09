from django.db import migrations, models


class Migration(migrations.Migration):

    initial = True

    dependencies = []

    operations = [
        migrations.CreateModel(
            name="PetProfile",
            fields=[
                ("id", models.BigAutoField(auto_created=True, primary_key=True, serialize=False, verbose_name="ID")),
                ("name", models.CharField(max_length=100, verbose_name="Tên thú cưng")),
                ("user_id", models.IntegerField(db_index=True, verbose_name="ID chủ nuôi")),
                ("species", models.CharField(blank=True, choices=[("dog", "Chó"), ("cat", "Mèo"), ("rabbit", "Thỏ"), ("hamster", "Hamster"), ("bird", "Chim"), ("other", "Khác")], max_length=20, null=True, verbose_name="Loài")),
                ("breed", models.CharField(blank=True, max_length=60, null=True, verbose_name="Giống")),
                ("gender", models.CharField(blank=True, choices=[("male", "Đực"), ("female", "Cái"), ("unknown", "Không xác định")], max_length=10, null=True, verbose_name="Giới tính")),
                ("color", models.CharField(blank=True, max_length=40, null=True, verbose_name="Màu lông")),
                ("birth_date", models.DateField(blank=True, null=True, verbose_name="Ngày sinh")),
                ("weight_kg", models.FloatField(blank=True, null=True, verbose_name="Cân nặng (kg)")),
                ("health_notes", models.CharField(blank=True, max_length=500, null=True, verbose_name="Ghi chú sức khỏe")),
                ("last_vaccination", models.DateField(blank=True, null=True, verbose_name="Tiêm phòng gần nhất")),
                ("next_checkup", models.DateField(blank=True, null=True, verbose_name="Khám tiếp theo")),
                ("photo", models.TextField(blank=True, null=True, verbose_name="Ảnh (data URL)")),
            ],
            options={
                "verbose_name": "Hồ sơ thú cưng",
                "verbose_name_plural": "Hồ sơ thú cưng",
                "db_table": "pet_profiles",
                "ordering": ["id"],
            },
        ),
    ]