# Gateway + Web UI (PHP, cổng 8000)
FROM php:8.3-cli
WORKDIR /app
COPY gateway-ui/ ./
EXPOSE 8000
CMD ["php", "-S", "0.0.0.0:8000", "gateway/index.php"]
