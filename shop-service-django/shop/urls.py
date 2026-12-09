from django.urls import path

from . import views

urlpatterns = [
    path("products", views.ProductListView.as_view()),
    path("products/<int:product_id>", views.ProductDetailView.as_view()),
    path("cart", views.CartView.as_view()),
    path("cart/items", views.CartAddView.as_view()),
    path("cart/items/<int:product_id>", views.CartItemView.as_view()),
    path("checkout", views.CheckoutView.as_view()),
    path("orders", views.OrdersView.as_view()),
]