# User Service (Node.js, cổng 3001). Build từ thư mục gốc dự án: xem docker-compose.yml
FROM node:22-bookworm AS build
WORKDIR /app
COPY user-service/package*.json ./
RUN npm ci --omit=dev

FROM node:22-bookworm-slim
WORKDIR /app
COPY --from=build /app/node_modules ./node_modules
COPY user-service/ ./
RUN mkdir -p /data
ENV PORT=3001 DB_FILE=/data/users.db
EXPOSE 3001
CMD ["node", "server.js"]
