# OTP & Notification Service (C# .NET 8, cổng 3005)
FROM mcr.microsoft.com/dotnet/sdk:8.0 AS build
WORKDIR /src
COPY otp-service/ ./
RUN dotnet publish OtpService.csproj -c Release -o /out

FROM mcr.microsoft.com/dotnet/aspnet:8.0
WORKDIR /app
COPY --from=build /out ./
RUN mkdir -p /data
ENV OTP_HOST=0.0.0.0 OTP_PORT=3005 DATA_DIR=/data
EXPOSE 3005
CMD ["dotnet", "OtpService.dll"]
