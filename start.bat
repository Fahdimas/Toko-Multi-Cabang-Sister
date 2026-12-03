@echo off
cd /d "%~dp0"
echo Menjalankan 4 cabang + pusat...
start "Cabang Surabaya :8001" php -S 127.0.0.1:8001 node.php
start "Cabang Malang   :8002" php -S 127.0.0.1:8002 node.php
start "Cabang Sidoarjo :8003" php -S 127.0.0.1:8003 node.php
start "Cabang Gresik   :8004" php -S 127.0.0.1:8004 node.php
start "PUSAT :8000" php -S 127.0.0.1:8000 -t pusat
timeout /t 2 >nul
start http://127.0.0.1:8000
echo Selesai. Tutup jendela-jendela server untuk mematikan (menutup 1 jendela = cabang itu mati).
pause
