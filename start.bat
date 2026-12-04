@echo off
cd /d "%~dp0"

echo Menutup server lama di port 8000-8004 (kalau ada)...
for %%P in (8000 8001 8002 8003 8004) do (
  for /f "tokens=5" %%A in ('netstat -ano ^| findstr /R /C:":%%P .*LISTENING"') do (
    taskkill /F /PID %%A >nul 2>&1
  )
)
timeout /t 1 >nul

echo Menjalankan 4 cabang + pusat...
start "Cabang Surabaya :8001" php -S 127.0.0.1:8001 node.php
start "Cabang Malang   :8002" php -S 127.0.0.1:8002 node.php
start "Cabang Sidoarjo :8003" php -S 127.0.0.1:8003 node.php
start "Cabang Gresik   :8004" php -S 127.0.0.1:8004 node.php
start "PUSAT :8000" php -S 127.0.0.1:8000 -t pusat
timeout /t 2 >nul
start http://127.0.0.1:8000
echo.
echo Selesai. Halaman cabang: http://127.0.0.1:8001 sampai http://127.0.0.1:8004
echo Tutup jendela-jendela server untuk mematikan (menutup 1 jendela = cabang itu mati).
pause
