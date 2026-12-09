from rest_framework.permissions import BasePermission


class IsAdminRole(BasePermission):
    message = "Không đủ quyền truy cập (cần role admin)"

    def has_permission(self, request, view):
        return bool(request.user and request.user.is_authenticated and request.user.is_admin)