@echo off
rem ============================================================
rem  PawPay - khoi dong tat ca service (Windows)
rem  Yeu cau: Node.js, Python, JDK 17+, Go 1.22+, PostgreSQL, PHP 8+, .NET SDK 8+
rem  Moi service mo trong 1 cua so rieng. Dong cua so de tat service.
rem ============================================================

rem Khoa JWT dung chung ca nhom (phai GIONG NHAU o moi service)
set JWT_SECRET=pawpay_dev_secret_2026

rem Billing can JDK 17 tro len. Neu may ban co nhieu JDK (vi du dang dung JDK 11 cho mon khac),
rem bo chu "rem" o dong duoi va sua duong dan den thu muc JDK 17+ de Billing dung JDK do.
rem set "JAVA_HOME=C:\Program Files\Eclipse Adoptium\jdk-21.0.5.11-hotspot"

rem Cau hinh gui email OTP that nam trong file smtp-config.bat (mac dinh dang tat)
if exist "%~dp0smtp-config.bat" call "%~dp0smtp-config.bat"

rem Mat khau PostgreSQL cua Payment Service (go Enter neu la "postgres").
rem Neu mat khau co ky tu dac biet (@ : / ? # %%) thi phai ma hoa URL, vi du @ thanh %%40
set PGPASS=postgres
set /p PGPASS=Nhap mat khau PostgreSQL (Enter = postgres): 
set "DATABASE_URL=postgres://postgres:%PGPASS%@localhost:5432/pawpay_payment?sslmode=disable"

set ROOT=%~dp0

rem Chon framework cho Pet Service (bai cuoi ky so sanh FastAPI va Django, hai ban dung CHUNG hop dong API cong 3002)
set PET_IMPL=fastapi
set /p PET_IMPL=Pet Service dung framework nao? (fastapi / django, Enter = fastapi): 

rem Chon framework cho Shop Service (cung hop dong API cong 3006)
set SHOP_IMPL=fastapi
set /p SHOP_IMPL=Shop Service dung framework nao? (fastapi / django, Enter = fastapi): 

rem Tat cac service cu dang giu cong (tranh loi "address already in use")
call "%ROOT%stop-all.bat"

if not exist "%ROOT%otp-service-mock\index.php" echo CANH BAO: thieu thu muc otp-service-mock\index.php

start "User Service 3001" cmd /k "cd /d %ROOT%user-service && (if not exist node_modules npm install) && node server.js"
if /i "%PET_IMPL%"=="django" goto pet_django
start "Pet Service 3002 (FastAPI)" cmd /k "cd /d %ROOT%pet-service && (if not exist venv python -m venv venv) && venv\Scripts\activate && pip install -q -r requirements.txt && uvicorn main:app --port 3002"
goto pet_done
:pet_django
start "Pet Service 3002 (Django)" cmd /k "cd /d %ROOT%pet-service-django && (if not exist venv python -m venv venv) && venv\Scripts\activate && pip install -q -r requirements.txt && python manage.py migrate -v0 && python manage.py create_admin && uvicorn config.asgi:application --port 3002"
:pet_done
if /i "%SHOP_IMPL%"=="django" goto shop_django
start "Shop Service 3006 (FastAPI)" cmd /k "cd /d %ROOT%shop-service && (if not exist venv python -m venv venv) && venv\Scripts\activate && pip install -q -r requirements.txt && uvicorn main:app --port 3006"
goto shop_done
:shop_django
start "Shop Service 3006 (Django)" cmd /k "cd /d %ROOT%shop-service-django && (if not exist venv python -m venv venv) && venv\Scripts\activate && pip install -q -r requirements.txt && python manage.py migrate -v0 && python manage.py create_admin && uvicorn config.asgi:application --port 3006"
:shop_done
start "Billing Service 3003" cmd /k "cd /d %ROOT%billing-service && (if exist .mvn (mvnw.cmd spring-boot:run) else (mvn spring-boot:run))"
start "Payment Service 3004" cmd /k "cd /d %ROOT%payment-service && go run ."
where dotnet >nul 2>nul
if %errorlevel%==0 (
  start "OTP Service 3005" cmd /k "cd /d %ROOT%otp-service && dotnet run"
) else (
  echo CANH BAO: khong tim thay dotnet, dung OTP GIA thay the. Cai .NET SDK 8+ de chay OTP Service that.
  start "OTP Service (MOCK) 3005" cmd /k "cd /d %ROOT%otp-service-mock && php -S localhost:3005 index.php"
)
start "Gateway + Web UI 8000" cmd /k "cd /d %ROOT%gateway-ui && php -S localhost:8000 gateway/index.php"

echo.
echo Da mo 7 cua so (neu OTP dang o che do thu: ma OTP hien o cua so OTP Service). Doi vai chuc giay cho cac service khoi dong xong, sau do:
echo   1. Chay:  node seed.js      (nap du lieu mau)
echo   2. Mo:    http://localhost:8000/public/login.php
echo.
pause