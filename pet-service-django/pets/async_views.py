"""View bất đồng bộ (chạy dưới ASGI/uvicorn).

Django hỗ trợ async nhưng DRF thì chưa (APIView vẫn đồng bộ), nên với route /pets/{code}:
  - GET (tra cứu công khai, gọi nhiều nhất) viết bằng async view thuần Django + ORM async (afirst).
  - PUT, DELETE (admin) chuyển sang view DRF đồng bộ qua sync_to_async.
Đây chính là điểm "có hỗ trợ (qua ASGI) nhưng phức tạp" trong bảng so sánh.
"""
from asgiref.sync import sync_to_async
from django.http import JsonResponse
from django.views.decorators.csrf import csrf_exempt
from rest_framework.exceptions import AuthenticationFailed

from .auth import decode_token
from .models import PetProfile
from .serializers import PetPublicSerializer
from .views import PetByIdView

_admin_detail = PetByIdView.as_view()


def _msg(text, status):
    return JsonResponse({"message": text}, status=status, json_dumps_params={"ensure_ascii": False})


async def _public_lookup(request, code):
    try:
        await sync_to_async(decode_token)(request.META.get("HTTP_AUTHORIZATION", ""))
    except AuthenticationFailed as exc:
        response = _msg(str(exc.detail), 401)
        response["WWW-Authenticate"] = "Bearer"
        return response
    try:
        pet_id = int(code)
    except ValueError:
        return _msg("Không tìm thấy hồ sơ thú cưng", 404)
    pet = await PetProfile.objects.filter(pk=pet_id).afirst()   # truy vấn ORM bất đồng bộ, không chặn event loop
    if pet is None:
        return _msg("Không tìm thấy hồ sơ thú cưng", 404)
    return JsonResponse(PetPublicSerializer(pet).data, json_dumps_params={"ensure_ascii": False})


@csrf_exempt
async def pet_by_code(request, code):
    if request.method == "GET":
        return await _public_lookup(request, code)
    if request.method in ("PUT", "DELETE"):
        try:
            pet_id = int(code)
        except ValueError:
            return _msg("Không tìm thấy hồ sơ thú cưng", 404)
        return await sync_to_async(_admin_detail)(request, pet_id=pet_id)
    return _msg("Method không được hỗ trợ", 405)