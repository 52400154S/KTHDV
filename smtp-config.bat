@echo off
rem ============================================================
rem  CAU HINH GUI EMAIL OTP THAT (start-all.bat tu doc file nay)
rem
rem  De trong (giu nguyen cac dong "rem") thi OTP Service KHONG gui email,
rem  ma OTP in ra cua so "OTP Service 3005" va ghi vao otp-service\data\last_mail.txt
rem
rem  Muon gui email that: xoa chu "rem" o dau 3 dong "set" duoi day va dien thong tin.
rem   - SMTP_USER: dia chi Gmail dung de GUI thu
rem   - SMTP_PASS: "Mat khau ung dung" (App password) 16 ky tu cua Google,
rem                KHONG phai mat khau dang nhap Gmail
rem  Huong dan tao App password: xem README.md, muc "Gui OTP qua email that".
rem ============================================================
set SMTP_HOST=smtp.gmail.com
set SMTP_USER=huonghuynhuwu@gmail.com
set SMTP_PASS=qlnc yxdu sujj nxpb