"""View đồng bộ dùng DRF cho phần CRUD. Phần tra cứu công khai nằm ở async_views.py (ASGI)."""
from django.shortcuts import get_object_or_404
from drf_yasg.utils import swagger_auto_schema
from rest_framework import generics, status
from rest_framework.response import Response
from rest_framework.views import APIView

from .models import PetProfile
from .permissions import IsAdminRole
from .serializers import PetAdminSerializer, PetFullSerializer, PetOwnerUpdateSerializer, PetPublicSerializer


class MyPetsView(generics.ListAPIView):
    """GET /pets/mine - hồ sơ thú cưng của chính người đăng nhập (lọc theo user_id trong token)."""

    serializer_class = PetFullSerializer
    pagination_class = None

    def get_queryset(self):
        return PetProfile.objects.filter(user_id=self.request.user.user_id)


class MyPetDetailView(APIView):
    """GET, PUT /pets/mine/{id} - chủ nuôi xem và sửa hồ sơ chi tiết của bé."""

    def _pet(self, request, pet_id):
        # Chỉ lấy hồ sơ của chính mình; admin xem được mọi hồ sơ
        qs = PetProfile.objects.all() if request.user.is_admin else PetProfile.objects.filter(user_id=request.user.user_id)
        return get_object_or_404(qs, pk=pet_id)

    def get(self, request, pet_id):
        return Response(PetFullSerializer(self._pet(request, pet_id)).data)

    @swagger_auto_schema(request_body=PetOwnerUpdateSerializer, responses={200: PetFullSerializer})
    def put(self, request, pet_id):
        pet = self._pet(request, pet_id)
        ser = PetOwnerUpdateSerializer(pet, data=request.data, partial=False)
        ser.is_valid(raise_exception=True)
        ser.save()   # chỉ cập nhật trường có trong dữ liệu gửi lên
        return Response(PetFullSerializer(pet).data)


class AdminPetListView(generics.ListCreateAPIView):
    """GET /pets (liệt kê), POST /pets (tạo) - chỉ admin."""

    permission_classes = [IsAdminRole]
    queryset = PetProfile.objects.all()
    pagination_class = None

    def get_serializer_class(self):
        return PetAdminSerializer if self.request.method == "POST" else PetFullSerializer

    @swagger_auto_schema(request_body=PetAdminSerializer, responses={201: PetFullSerializer})
    def create(self, request, *args, **kwargs):
        ser = PetAdminSerializer(data=request.data)
        ser.is_valid(raise_exception=True)
        pet = ser.save()
        return Response(PetFullSerializer(pet).data, status=status.HTTP_201_CREATED)


class PetByIdView(APIView):
    """GET /pets/{id} (tra cứu công khai), PUT, DELETE /pets/{id} (chỉ admin).

    Khi chạy thật, GET /pets/{code} do async view trong async_views.py xử lý trước (xem config của pets/urls.py).
    Lớp này vẫn có đủ GET để drf-yasg sinh đầy đủ tài liệu, vì drf-yasg không đọc được view async thuần Django.
    """

    def get_permissions(self):
        return [IsAdminRole()] if self.request.method in ("PUT", "DELETE") else super().get_permissions()

    @swagger_auto_schema(responses={200: PetPublicSerializer})
    def get(self, request, pet_id):
        return Response(PetPublicSerializer(get_object_or_404(PetProfile, pk=pet_id)).data)

    @swagger_auto_schema(request_body=PetAdminSerializer, responses={200: PetFullSerializer})
    def put(self, request, pet_id):
        pet = get_object_or_404(PetProfile, pk=pet_id)
        ser = PetAdminSerializer(pet, data=request.data, partial=False)
        ser.is_valid(raise_exception=True)
        ser.save()
        return Response(PetFullSerializer(pet).data)

    def delete(self, request, pet_id):
        pet = get_object_or_404(PetProfile, pk=pet_id)
        pet.delete()
        return Response({"message": "Đã xóa hồ sơ thú cưng"}, status=status.HTTP_200_OK)