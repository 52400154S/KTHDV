# Payment Service (Go, cổng 3004), cần PostgreSQL
FROM golang:1.22 AS build
WORKDIR /src
COPY payment-service/go.mod payment-service/go.sum ./
RUN go mod download
COPY payment-service/ ./
RUN CGO_ENABLED=0 go build -o /out/payment .

FROM alpine:3.20
WORKDIR /app
COPY --from=build /out/payment ./payment
# main.go đọc schema.sql ở thư mục chạy
COPY payment-service/schema.sql ./schema.sql
EXPOSE 3004
CMD ["./payment"]
