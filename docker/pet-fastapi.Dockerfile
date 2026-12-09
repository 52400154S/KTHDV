# Pet Service bản FastAPI (cổng 3002)
FROM python:3.12-slim
ENV PYTHONUNBUFFERED=1 PIP_NO_CACHE_DIR=1
WORKDIR /app
COPY pet-service/requirements.txt ./
RUN pip install -r requirements.txt
COPY pet-service/ ./
RUN mkdir -p /data
ENV PET_DB_URL=sqlite+aiosqlite:////data/petprofile.db
EXPOSE 3002
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "3002"]
