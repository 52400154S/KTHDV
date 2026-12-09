"""Chuẩn hóa mọi lỗi về dạng {"message": "..."} theo hợp đồng chung của PawPay."""
from django.http import Http404
from rest_framework import exceptions
from rest_framework.response import Response


def api_exception_handler(exc, context):
    if isinstance(exc, Http404):
        return Response({"message": "Không tìm thấy hồ sơ thú cưng"}, status=404)
    if isinstance(exc, exceptions.ValidationError):
        return Response({"message": "Dữ liệu gửi lên không hợp lệ", "errors": exc.detail}, status=400)
    if isinstance(exc, exceptions.APIException):
        return Response({"message": str(exc.detail)}, status=exc.status_code)
    return None   # lỗi lạ: để Django trả 500