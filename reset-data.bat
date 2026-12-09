@echo off
rem ============================================================
rem  PawPay - XOA SACH DU LIEU DEMO cua ca 5 service roi nap lai tu dau
rem  Dung khi du lieu cac service bi lech nhau (vi du Billing tao lai hoa don
rem  nhung Payment van nho giao dich cu cua hoa don cung ma).
rem  Sau khi chay xong: chay start-all.bat, doi cac service len, roi chay: node seed.js
rem  CANH BAO: xoa het nguoi dung da sua, ho so, hoa don, giao dich va OTP da tao.
rem ============================================================
echo Se XOA toan bo du lieu demo cua PawPay (nguoi dung, ho so, hoa don, giao dich, OTP).
choice /C YN /M "Ban chac chan muon tiep tuc"
if errorlevel 2 goto :eof

rem Buoc 1: xoa giao dich trong PostgreSQL TRUOC. Neu that bai thi dung lai, khong xoa gi them.
set PGPASS=postgres
set /p PGPASS=Nhap mat khau PostgreSQL (Enter = postgres): 
set PGPASSWORD=%PGPASS%
psql -U postgres -d pawpay_payment -c "TRUNCATE transactions RESTART IDENTITY;"
if errorlevel 1 (
  echo.
  echo LOI: khong xoa duoc bang giao dich. Nguyen nhan thuong gap: nhap sai mat khau PostgreSQL,
  echo hoac may chua co lenh psql trong PATH.
  echo CHUA XOA GI CA. Hay chay lai file nay va nhap DUNG mat khau PostgreSQL.
  pause
  exit /b 1
)

rem Buoc 2: tat cac service roi xoa file du lieu cua 4 service con lai
call "%~dp0stop-all.bat"
timeout /t 3 /nobreak >nul

del /q "%~dp0user-service\users.db*" 2>nul
del /q "%~dp0pet-service\petprofile.db*" 2>nul
del /q "%~dp0billing-service\data\billingdb*" 2>nul
del /q "%~dp0otp-service\data\otp-store.json*" 2>nul
del /q "%~dp0otp-service\data\last_mail.txt" 2>nul
del /q "%~dp0otp-service-mock\otp-store.json" 2>nul
del /q "%~dp0otp-service-mock\last_otp.txt" 2>nul

echo.
echo Da xoa xong. Buoc tiep theo:
echo   1. Chay start-all.bat va doi cac service khoi dong xong
echo   2. Chay: node seed.js
echo.
pause