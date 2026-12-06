$ErrorActionPreference = 'Continue'
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
$exe = Join-Path $root 'bin\cloudflared.exe'
$urlFile = Join-Path $root 'Arsip.Scn\storage\app\tunnel_url.txt'

if (-not (Test-Path $exe)) {
    Write-Host "cloudflared.exe tidak ditemukan di $exe" -ForegroundColor Red
    exit 1
}

if (Test-Path $urlFile) { Remove-Item $urlFile -Force }

Write-Host "Menyalakan Cloudflare Quick Tunnel (HTTPS -> http://127.0.0.1:8000)..." -ForegroundColor Cyan

$psi = New-Object System.Diagnostics.ProcessStartInfo
$psi.FileName = $exe
$psi.Arguments = 'tunnel --url http://127.0.0.1:8000 --no-autoupdate'
$psi.UseShellExecute = $false
$psi.RedirectStandardOutput = $true
$psi.RedirectStandardError = $true
$psi.CreateNoWindow = $true

$proc = New-Object System.Diagnostics.Process
$proc.StartInfo = $psi
[void]$proc.Start()

$activeUrl = $null

$handleLine = {
    param($line)
    if ($null -eq $line) { return }
    Write-Host $line
    if ($line -match 'https://[a-z0-9-]+\.trycloudflare\.com') {
        $url = $Matches[0]
        $script:activeUrl = $url
        # simpan UTF-8 tanpa BOM biar gampang dibaca PHP
        [System.IO.File]::WriteAllText($urlFile, $url, [System.Text.UTF8Encoding]::new($false))
        Write-Host ""
        Write-Host "========================================================" -ForegroundColor Green
        Write-Host "  TUNNEL HTTPS AKTIF : $url" -ForegroundColor Green
        Write-Host "  QR di Dashboard Admin otomatis memakai URL ini!" -ForegroundColor Green
        Write-Host "========================================================" -ForegroundColor Green
        Write-Host ""
    }
}

try {
    while (-not $proc.HasExited) {
        $errLine = $proc.StandardError.ReadLine()
        if ($null -ne $errLine) { & $handleLine $errLine }
    }
} finally {
    if (-not $proc.HasExited) { $proc.Kill() }
    if ($activeUrl -and (Test-Path $urlFile) -and ((Get-Content $urlFile -Raw) -eq $activeUrl)) {
        Remove-Item $urlFile -Force
    }
}
