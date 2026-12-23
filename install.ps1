# Falcon LMS installer for Windows (run it through install.bat).
# Safe to run again: it updates Falcon and keeps all data.
$ErrorActionPreference = 'Continue'
Set-Location -LiteralPath $PSScriptRoot

function Fail($message) {
    Write-Host "GAGAL: $message" -ForegroundColor Red
    exit 1
}

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    Fail 'Docker Desktop belum terpasang: https://www.docker.com/products/docker-desktop/'
}
docker info *> $null
if ($LASTEXITCODE -ne 0) { Fail 'Docker belum berjalan. Buka Docker Desktop, tunggu sampai siap, lalu jalankan lagi.' }

$settingsFile = Join-Path $PSScriptRoot 'docker.env'

if (-not (Test-Path -LiteralPath $settingsFile)) {
    # A new password would not open a database that already exists.
    docker volume inspect falcon_pgdata *> $null
    if ($LASTEXITCODE -eq 0) {
        Fail 'Data Falcon sudah ada di komputer ini. Salin file docker.env dari folder Falcon yang lama ke folder ini, lalu jalankan lagi.'
    }

    $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'
    $bytes = New-Object byte[] 32
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    $password = -join ($bytes | ForEach-Object { $characters[$_ % $characters.Length] })
    # WriteAllLines writes UTF-8 without a byte order mark, which Docker needs.
    [System.IO.File]::WriteAllLines($settingsFile, [string[]]@(
        '# Dibuat oleh installer. Simpan baik-baik, jangan dibagikan.',
        "FALCON_DB_PASSWORD=$password",
        'FALCON_HTTP_PORT=80',
        'FALCON_HTTPS_PORT=443',
        '# Isi kalau memakai Cloudflare Tunnel (tanpa IP publik), lalu jalankan installer lagi:',
        'CLOUDFLARE_TUNNEL_TOKEN='
    ))
}

function Get-Setting($name) {
    $line = Get-Content -LiteralPath $settingsFile | Where-Object { $_ -like "$name=*" } | Select-Object -Last 1
    if ($line) { return $line.Substring($name.Length + 1).Trim() }
    return ''
}

$port = Get-Setting 'FALCON_HTTP_PORT'
if (-not $port) { $port = '80' }
$suffix = if ($port -eq '80') { '' } else { ":$port" }
$url = "http://localhost$suffix"
$env:FALCON_URL = $url

$compose = @('compose', '--env-file', 'docker.env')
if (Get-Setting 'CLOUDFLARE_TUNNEL_TOKEN') { $compose += @('--profile', 'tunnel') }

Write-Host 'Membangun dan menjalankan Falcon. Pertama kali bisa 5-15 menit dan butuh internet.'
docker @compose up -d --build --wait
if ($LASTEXITCODE -ne 0) { Fail 'Lihat penyebabnya dengan: docker compose --env-file docker.env logs' }

docker @compose exec -T web php artisan falcon:prepare "--url=$url"

if (Get-Command Get-NetIPConfiguration -ErrorAction SilentlyContinue) {
    $address = (Get-NetIPConfiguration | Where-Object IPv4DefaultGateway | Select-Object -First 1).IPv4Address.IPAddress
    if ($address) {
        Write-Host "  Dari komputer lain di jaringan sekolah: http://$address$suffix"
        Write-Host '  Kalau tidak bisa dibuka, izinkan Docker di Windows Defender Firewall.'
    }
    Start-Process $url
}
