# Shop Service bản FastAPI (cổng 3006)
FROM python:3.12-slim
ENV PYTHONUNBUFFERED=1 PIP_NO_CACHE_DIR=1
WORKDIR /app
COPY shop-service/requirements.txt ./
RUN pip install -r requirements.txt
COPY shop-service/ ./
RUN mkdir -p /data
ENV SHOP_DB_URL=sqlite+aiosqlite:////data/shop.db
EXPOSE 3006
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "3006"]
