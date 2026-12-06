@echo off
rem tinggal klik ganda file ini buat bikin shortcut ArsipScan di desktop
title Buat Shortcut Desktop ArsipScan
set "ARSIP_ROOT=%~dp0"

powershell -NoProfile -ExecutionPolicy Bypass -Command "$root=$env:ARSIP_ROOT.TrimEnd('\'); $bat=Join-Path $root 'start.bat'; $ico=Join-Path $root 'Arsip.Scn\public\assets\img\logo-arsip.ico'; $lnk=Join-Path ([Environment]::GetFolderPath('Desktop')) 'ArsipScan.lnk'; if(!(Test-Path $bat)){throw 'File start.bat tidak ditemukan'}; $ws=New-Object -ComObject WScript.Shell; $sc=$ws.CreateShortcut($lnk); $sc.TargetPath=$bat; $sc.WorkingDirectory=$root; $sc.Description='Jalankan ArsipScan & Buka Dashboard Admin'; if(Test-Path $ico){$sc.IconLocation=($ico + ',0')}; $sc.Save(); Write-Host ('Shortcut berhasil dibuat di Desktop: ' + $lnk) -ForegroundColor Green"

if %errorlevel% neq 0 (
  echo.
  echo Gagal membuat shortcut. Pastikan file ini ada di folder utama proyek arsip.
)
echo.
pause
