# Shop Service bản Django (cổng 3006)
FROM python:3.12-slim
ENV PYTHONUNBUFFERED=1 PIP_NO_CACHE_DIR=1
WORKDIR /app
COPY shop-service-django/requirements.txt ./
RUN pip install -r requirements.txt
COPY shop-service-django/ ./
RUN mkdir -p /data && python manage.py collectstatic --noinput -v0
ENV DB_DIR=/data
EXPOSE 3006
CMD ["sh", "-c", "python manage.py migrate -v0 && python manage.py create_admin && exec uvicorn config.asgi:application --host 0.0.0.0 --port 3006"]
