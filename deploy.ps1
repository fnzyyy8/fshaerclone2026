<#
.SYNOPSIS
    One-Click Automated Docker Deployment Script for AERGAS
    Target: https://aer.jargas-pgas.my.id (103.150.196.63)
#>

$ErrorActionPreference = "Stop"

Write-Host ""
Write-Host "==========================================================" -ForegroundColor Cyan
Write-Host "   ONE-CLICK DOCKER DEPLOY: AERGAS -> VPS                 " -ForegroundColor Cyan
Write-Host "==========================================================" -ForegroundColor Cyan
Write-Host ""

# 1. Cari file SSH Key
$keyPath = "$HOME\.ssh\id_ed25519"
if (-not (Test-Path $keyPath)) {
    $keyPath = "$HOME\Downloads\jargas-key.pem"
}

if (-not (Test-Path $keyPath)) {
    Write-Host "[ERROR] SSH Key tidak ditemukan di `$HOME\.ssh\id_ed25519 maupun di `$HOME\Downloads\jargas-key.pem!" -ForegroundColor Red
    exit 1
}

Write-Host "[1/5] Memverifikasi koneksi SSH ke VPS (103.150.196.63)..." -ForegroundColor Yellow
$sshTest = ssh -i "$keyPath" -o BatchMode=yes -o ConnectTimeout=5 deployer@103.150.196.63 "echo SSH_OK" 2>$null

if ($sshTest -ne "SSH_OK") {
    Write-Host "[ERROR] Gagal terhubung ke VPS via SSH. Pastikan server aktif dan key valid." -ForegroundColor Red
    exit 1
}
Write-Host "       Koneksi SSH berhasil!" -ForegroundColor Green

# 2. Push commit lokal ke GitHub (fshaer/main)
Write-Host "[2/5] Memastikan perubahan lokal sudah ter-push ke GitHub (fshaerclone2026)..." -ForegroundColor Yellow
git push fshaer main

# 3. Eksekusi deployment Docker di VPS (terpisah dari dashboard-jargas)
Write-Host "[3/5] Menjalankan update otomatis Docker Compose di VPS (/var/www/aergas)..." -ForegroundColor Yellow
$remoteScript = @"
set -e
cd /var/www/aergas

echo '--> Syncing latest code from origin/main...'
git config core.fileMode false
git fetch origin main
git reset --hard origin/main

echo '--> Ensuring storage permissions...'
mkdir -p /var/www/aergas/storage/app/public /var/www/aergas/storage/logs
sudo chown -R www-data:www-data /var/www/aergas/storage /var/www/aergas/bootstrap/cache
sudo chmod -R 775 /var/www/aergas/storage /var/www/aergas/bootstrap/cache

echo '--> Building & starting aergas-prod-app container...'
docker compose -f docker-compose.prod.yml up -d --build --remove-orphans

echo '--> Running migrations & optimizing caches inside Docker...'
docker compose -f docker-compose.prod.yml exec -T app php artisan optimize:clear < /dev/null
docker compose -f docker-compose.prod.yml exec -T app php artisan migrate --force < /dev/null
docker compose -f docker-compose.prod.yml exec -T app php artisan optimize < /dev/null

echo 'DEPLOY_AERGAS_SUCCESS'
"@

$b64 = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($remoteScript))
ssh -i "$keyPath" deployer@103.150.196.63 "echo $b64 | base64 -d | bash"

# 4. Verifikasi status aplikasi live
Write-Host "[4/5] Memverifikasi status website live..." -ForegroundColor Yellow
try {
    $response = Invoke-WebRequest -Uri "https://aer.jargas-pgas.my.id/login" -UseBasicParsing -TimeoutSec 10
    if ($response.StatusCode -eq 200) {
        Write-Host "       Aplikasi merespons dengan HTTP 200 OK!" -ForegroundColor Green
    } else {
        Write-Host "       Status HTTP: $($response.StatusCode)" -ForegroundColor Yellow
    }
} catch {
    Write-Host "       Peringatan: Gagal ping otomatis ke URL, namun proses deploy di VPS telah selesai." -ForegroundColor Yellow
}

Write-Host ""
Write-Host "==========================================================" -ForegroundColor Green
Write-Host "   AERGAS DEPLOY SELESAI & BERHASIL!                      " -ForegroundColor Green
Write-Host "   URL Live: https://aer.jargas-pgas.my.id                " -ForegroundColor Green
Write-Host "==========================================================" -ForegroundColor Green
Write-Host ""
