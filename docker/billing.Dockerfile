# Billing Service (Java 17, Spring Boot, cổng 3003)
FROM maven:3.9-eclipse-temurin-17 AS build
WORKDIR /src
COPY billing-service/pom.xml ./
RUN mvn -q -B dependency:go-offline
COPY billing-service/src ./src
RUN mvn -q -B -DskipTests package

FROM eclipse-temurin:17-jre
WORKDIR /app
COPY --from=build /src/target/*.jar app.jar
# H2 lưu tệp ở ./data/billingdb, gắn volume vào /app/data để không mất dữ liệu
RUN mkdir -p /app/data
EXPOSE 3003
CMD ["java", "-jar", "app.jar"]
