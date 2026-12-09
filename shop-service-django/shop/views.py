"""View DRF của Shop Service. Hợp đồng API giống hệt bản FastAPI (shop-service/)."""
import time

import httpx
import jwt
from django.conf import settings
from django.db import transaction
from django.db.models import F
from drf_yasg.utils import swagger_auto_schema
from rest_framework import status
from rest_framework.exceptions import APIException, NotFound, PermissionDenied
from rest_framework.response import Response
from rest_framework.views import APIView

from .models import CartItem, Order, OrderItem, Product
from .permissions import IsAdminRole
from .serializers import (CartAddSerializer, CartSerializer, CartSetSerializer, CheckoutSerializer,
                          OrderSerializer, ProductSerializer)


class Conflict(APIException):
    status_code = 409
    default_detail = "Xung đột dữ liệu"


class ServiceUnavailable(APIException):
    status_code = 503
    default_detail = "Dịch vụ không phản hồi"


class BadGateway(APIException):
    status_code = 502
    default_detail = "Lỗi dịch vụ phía sau"


class EmptyCart(APIException):
    status_code = 400
    default_detail = "Giỏ hàng đang trống"


def _service_token() -> str:
    """Token nội bộ (role admin) để Shop gọi Billing tạo hóa đơn (Billing chỉ cho admin tạo hóa đơn)."""
    return jwt.encode(
        {"user_id": 0, "role": "admin", "svc": "shop", "exp": int(time.time()) + 60},
        settings.JWT_SECRET, algorithm=settings.JWT_ALGORITHM,
    )


# ============================================================
#  Sản phẩm
# ============================================================

class ProductListView(APIView):
    """GET /products (đăng nhập), POST /products (admin)."""

    def get_permissions(self):
        return [IsAdminRole()] if self.request.method == "POST" else super().get_permissions()

    @swagger_auto_schema(responses={200: ProductSerializer(many=True)})
    def get(self, request):
        """Người dùng thường chỉ thấy sản phẩm đang bán; admin thấy tất cả."""
        qs = Product.objects.all()
        if not request.user.is_admin:
            qs = qs.filter(active=True)
        return Response(ProductSerializer(qs, many=True).data)

    @swagger_auto_schema(request_body=ProductSerializer, responses={201: ProductSerializer})
    def post(self, request):
        ser = ProductSerializer(data=request.data)
        ser.is_valid(raise_exception=True)
        ser.save()
        return Response(ser.data, status=status.HTTP_201_CREATED)


class ProductDetailView(APIView):
    """PUT, DELETE /products/{id} - chỉ admin."""

    permission_classes = [IsAdminRole]

    def _get(self, product_id):
        try:
            return Product.objects.get(pk=product_id)
        except Product.DoesNotExist:
            raise NotFound("Không tìm thấy sản phẩm")

    @swagger_auto_schema(request_body=ProductSerializer, responses={200: ProductSerializer})
    def put(self, request, product_id):
        p = self._get(product_id)
        ser = ProductSerializer(p, data=request.data)   # chỉ cập nhật các trường có trong dữ liệu gửi lên
        ser.is_valid(raise_exception=True)
        ser.save()
        return Response(ser.data)

    def delete(self, request, product_id):
        # Sản phẩm đã có trong đơn cũ vẫn giữ tên/giá trong order_items; dòng giỏ hàng tự xóa theo (CASCADE).
        self._get(product_id).delete()
        return Response({"message": "Đã xóa sản phẩm"})


# ============================================================
#  Giỏ hàng (lưu theo user_id trong token)
# ============================================================

def build_cart(user_id: int) -> dict:
    lines = CartItem.objects.filter(user_id=user_id).select_related("product").order_by("id")
    items = [
        {"product": ProductSerializer(c.product).data, "quantity": c.quantity, "subtotal": c.product.price * c.quantity}
        for c in lines
    ]
    return {"items": items, "total": sum(i["subtotal"] for i in items), "count": sum(i["quantity"] for i in items)}


class CartView(APIView):
    @swagger_auto_schema(responses={200: CartSerializer})
    def get(self, request):
        return Response(build_cart(request.user.user_id))


class CartAddView(APIView):
    @swagger_auto_schema(request_body=CartAddSerializer, responses={200: CartSerializer})
    def post(self, request):
        ser = CartAddSerializer(data=request.data)
        ser.is_valid(raise_exception=True)
        uid = request.user.user_id
        p = Product.objects.filter(pk=ser.validated_data["product_id"], active=True).first()
        if not p:
            raise NotFound("Sản phẩm không tồn tại hoặc đã ngừng bán")
        item = CartItem.objects.filter(user_id=uid, product=p).first()
        new_qty = (item.quantity if item else 0) + ser.validated_data["quantity"]
        if new_qty > p.stock:
            raise Conflict(f"Chỉ còn {p.stock} sản phẩm \"{p.name}\" trong kho")
        if item:
            item.quantity = new_qty
            item.save()
        else:
            CartItem.objects.create(user_id=uid, product=p, quantity=new_qty)
        return Response(build_cart(uid))


class CartItemView(APIView):
    """PUT, DELETE /cart/items/{product_id}."""

    @swagger_auto_schema(request_body=CartSetSerializer, responses={200: CartSerializer})
    def put(self, request, product_id):
        ser = CartSetSerializer(data=request.data)
        ser.is_valid(raise_exception=True)
        uid = request.user.user_id
        item = CartItem.objects.filter(user_id=uid, product_id=product_id).select_related("product").first()
        if not item:
            raise NotFound("Sản phẩm không có trong giỏ")
        if ser.validated_data["quantity"] > item.product.stock:
            raise Conflict(f"Chỉ còn {item.product.stock} sản phẩm trong kho")
        item.quantity = ser.validated_data["quantity"]
        item.save()
        return Response(build_cart(uid))

    @swagger_auto_schema(responses={200: CartSerializer})
    def delete(self, request, product_id):
        uid = request.user.user_id
        CartItem.objects.filter(user_id=uid, product_id=product_id).delete()
        return Response(build_cart(uid))


# ============================================================
#  Đơn hàng: tạo đơn + hóa đơn Billing (trả tiền qua luồng OTP có sẵn)
# ============================================================

def _iso_utc(dt) -> str:
    """Giờ UTC không kèm múi giờ (giao diện tự thêm 'Z'), giống bản FastAPI."""
    from datetime import timezone
    return dt.astimezone(timezone.utc).replace(tzinfo=None).isoformat()


def _bill_status(client: httpx.Client, bill_id: int, auth_header: str) -> str:
    try:
        r = client.get(f"{settings.BILLING_URL}/bills/{bill_id}", headers={"Authorization": auth_header})
        if r.status_code == 200:
            return str(r.json().get("status", "")).lower() or "unknown"
    except httpx.HTTPError:
        pass
    return "unknown"


def _order_dict(order: Order, items, status_text: str) -> dict:
    return {
        "id": order.pk, "pet_profile_id": order.pet_profile_id, "bill_id": order.bill_id, "total": order.total,
        "created_at": _iso_utc(order.created_at), "status": status_text,
        "items": [{"product_id": i.product_id, "name": i.name, "unit_price": i.unit_price, "quantity": i.quantity} for i in items],
    }


class CheckoutView(APIView):
    @swagger_auto_schema(request_body=CheckoutSerializer, responses={201: OrderSerializer})
    def post(self, request):
        ser = CheckoutSerializer(data=request.data)
        ser.is_valid(raise_exception=True)
        pet_id = ser.validated_data["pet_profile_id"]
        uid = request.user.user_id
        auth_header = request.META.get("HTTP_AUTHORIZATION", "")

        cart = list(CartItem.objects.filter(user_id=uid).select_related("product").order_by("id"))
        if not cart:
            raise EmptyCart()

        with httpx.Client(timeout=10) as client:
            # 1. Bé phải là thú cưng CỦA CHÍNH người mua
            try:
                r = client.get(f"{settings.PET_URL}/pets/mine", headers={"Authorization": auth_header})
            except httpx.HTTPError:
                raise ServiceUnavailable("Không kết nối được Pet Service")
            if r.status_code != 200:
                err = APIException("Không kiểm tra được hồ sơ thú cưng")
                err.status_code = r.status_code if r.status_code < 500 else 502
                raise err   # giữ nguyên mã 4xx (ví dụ 401 token hết hạn), lỗi 5xx đổi thành 502
            if pet_id not in {p["id"] for p in r.json()}:
                raise PermissionDenied("Hồ sơ thú cưng này không thuộc về bạn")

            # 2. Mọi bước ghi nằm trong MỘT transaction: lỗi ở đâu cũng rollback toàn bộ (kể cả kho đã trừ)
            with transaction.atomic():
                # Trừ kho nguyên tử: UPDATE ... WHERE stock >= qty. Hai người mua cùng lúc thì chỉ một người thắng món cuối cùng.
                for c in cart:
                    n = Product.objects.filter(pk=c.product_id, active=True, stock__gte=c.quantity).update(stock=F("stock") - c.quantity)
                    if n != 1:
                        raise Conflict(f"\"{c.product.name}\" không đủ hàng hoặc đã ngừng bán")

                total = sum(c.product.price * c.quantity for c in cart)
                summary = ", ".join(f"{c.product.name} x{c.quantity}" for c in cart)
                if len(summary) > 120:
                    summary = summary[:117] + "..."

                # 3. Tạo hóa đơn bên Billing (nếu lỗi thì rollback kho)
                try:
                    br = client.post(
                        f"{settings.BILLING_URL}/bills",
                        headers={"Authorization": f"Bearer {_service_token()}"},
                        json={"pet_profile_id": pet_id, "service_type": f"Cửa hàng: {summary}", "amount": total},
                    )
                except httpx.HTTPError:
                    raise ServiceUnavailable("Không kết nối được Billing Service")
                if br.status_code != 201:
                    raise BadGateway("Billing Service không tạo được hóa đơn")
                bill_id = br.json()["id"]

                order = Order.objects.create(user_id=uid, pet_profile_id=pet_id, bill_id=bill_id, total=total)
                items = [OrderItem(order=order, product_id=c.product_id, name=c.product.name,
                                   unit_price=c.product.price, quantity=c.quantity) for c in cart]
                OrderItem.objects.bulk_create(items)
                CartItem.objects.filter(user_id=uid).delete()

            order_status = _bill_status(client, bill_id, auth_header)
        return Response(_order_dict(order, items, order_status), status=status.HTTP_201_CREATED)


class OrdersView(APIView):
    @swagger_auto_schema(responses={200: OrderSerializer(many=True)})
    def get(self, request):
        """Đơn của tôi; trạng thái lấy trực tiếp từ hóa đơn Billing."""
        auth_header = request.META.get("HTTP_AUTHORIZATION", "")
        orders = list(Order.objects.filter(user_id=request.user.user_id).prefetch_related("items").order_by("-id"))
        out = []
        with httpx.Client(timeout=10) as client:
            for o in orders:
                out.append(_order_dict(o, list(o.items.all()), _bill_status(client, o.bill_id, auth_header)))
        return Response(out)