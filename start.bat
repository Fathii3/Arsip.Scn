@echo off
title ArsipScan Launcher (Laravel + Mini OCR RAM + HTTPS Tunnel)
echo ========================================================
echo   ArsipScan - Sistem Arsip Digital (Zero Photo Storage)
echo ========================================================
echo.

findstr /b /i "DB_CONNECTION=sqlite" "%~dp0Arsip.Scn\.env" >nul 2>&1
if %errorlevel%==0 (
  echo [1/4] Mode Database: LOKAL ^(SQLite, tidak butuh XAMPP^).
) else (
  echo [1/4] Mode Database: MySQL ^(pastikan MySQL di XAMPP Control Panel sudah START^).
)
echo       Memutus sesi HP lama agar semua perangkat menyambung ulang via QR...
cd /d "%~dp0Arsip.Scn"
php artisan devices:disconnect-all

echo [2/4] Menyalakan Mini OCR Service ^(Python RapidOCR di 127.0.0.1:8001^)...
start "ArsipScan Mini OCR (8001)" /D "%~dp0ocr-service" cmd /k ""%~dp0ocr-service\.venv\Scripts\python.exe" run_ocr.py"

timeout /t 2 /nobreak >nul

echo [3/4] Menyalakan HTTPS Tunnel ^(Cloudflare Quick Tunnel -^> 8000^)...
start "ArsipScan HTTPS Tunnel" /D "%~dp0" powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0start-tunnel.ps1"

timeout /t 2 /nobreak >nul

echo [4/4] Menyalakan Server Laravel ^(http://127.0.0.1:8000^)...
echo       Dashboard Admin akan terbuka otomatis di browser.
echo       Jangan tutup jendela ini selama aplikasi digunakan.
echo.

rem otomatis buka browser begitu server lokal 8000 udah nyala
start "" /min powershell -NoProfile -ExecutionPolicy Bypass -Command "for($i=0;$i -lt 30;$i++){try{$r=Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:8000/up' -TimeoutSec 2;if($r.StatusCode -eq 200){Start-Process 'http://127.0.0.1:8000/admin';break}}catch{};Start-Sleep -Milliseconds 500}"

cd /d "%~dp0Arsip.Scn"
php artisan serve --host=127.0.0.1 --port=8000
php artisan devices:disconnect-all
