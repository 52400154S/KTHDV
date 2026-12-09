@echo off
rem ============================================================
rem  PawPay - tat cac service dang giu cong 3001-3006 va 8000
rem  Dung khi gap loi "address already in use" / "cong dang duoc su dung".
rem  start-all.bat tu goi file nay truoc khi khoi dong.
rem ============================================================
for %%P in (3001 3002 3003 3004 3005 3006 8000) do (
  for /f "tokens=5" %%I in ('netstat -ano ^| findstr /C:":%%P " ^| findstr LISTENING') do (
    echo Tat tien trinh %%I dang giu cong %%P
    taskkill /PID %%I /F >nul 2>&1
  )
)