# bikin shortcut ArsipScan di desktop biar tinggal klik sekali langsung jalan
$ErrorActionPreference = 'Stop'

$rootDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$targetBat = Join-Path $rootDir 'start.bat'
$iconPath = Join-Path $rootDir 'Arsip.Scn\public\assets\img\logo-arsip.ico'
$desktopDir = [Environment]::GetFolderPath('Desktop')
$shortcutPath = Join-Path $desktopDir 'ArsipScan.lnk'

if (-not (Test-Path $targetBat)) {
    throw "File launcher tidak ditemukan: $targetBat"
}

$ws = New-Object -ComObject WScript.Shell
$sc = $ws.CreateShortcut($shortcutPath)
$sc.TargetPath = $targetBat
$sc.WorkingDirectory = $rootDir
$sc.Description = 'Jalankan ArsipScan (Server Lokal, Mini OCR RAM, Tunnel HTTPS) & Buka Dashboard Admin'
if (Test-Path $iconPath) {
    $sc.IconLocation = "$iconPath,0"
}
$sc.Save()

Write-Host "Shortcut berhasil dibuat di Layar Beranda (Desktop): $shortcutPath" -ForegroundColor Green
