#!/usr/bin/env sh
# Falcon LMS installer for macOS and Linux. Windows: double-click install.bat.
# Safe to run again: it updates Falcon and keeps all data.
set -eu
cd "$(dirname "$0")"

say() { printf '%s\n' "$*"; }
fail() {
    say "GAGAL: $*" >&2
    exit 1
}

command -v docker >/dev/null 2>&1 || fail "Docker belum terpasang: https://www.docker.com/products/docker-desktop/"
docker compose version >/dev/null 2>&1 || fail "'docker compose' tidak tersedia. Perbarui Docker."
docker info >/dev/null 2>&1 || fail "Docker belum berjalan. Jalankan Docker Desktop lalu ulangi."

if [ ! -f docker.env ]; then
    # A new password would not open a database that already exists.
    if docker volume inspect falcon_pgdata >/dev/null 2>&1; then
        fail "Data Falcon sudah ada di komputer ini. Salin file docker.env dari folder Falcon yang lama ke folder ini, lalu jalankan lagi."
    fi

    password=$(LC_ALL=C tr -dc 'A-Za-z0-9' </dev/urandom | head -c 32)
    (
        umask 077
        cat >docker.env <<SETTINGS
# Dibuat oleh installer. Simpan baik-baik, jangan dibagikan.
FALCON_DB_PASSWORD=$password
FALCON_HTTP_PORT=80
FALCON_HTTPS_PORT=443
# Isi kalau memakai Cloudflare Tunnel (tanpa IP publik), lalu jalankan installer lagi:
CLOUDFLARE_TUNNEL_TOKEN=
SETTINGS
    )
fi

value() { sed -n "s/^$1=//p" docker.env | tail -n 1 | tr -d '\r'; }

port=$(value FALCON_HTTP_PORT)
port=${port:-80}
suffix=""
[ "$port" = 80 ] || suffix=":$port"
url="http://localhost$suffix"
export FALCON_URL="$url"

set -- --env-file docker.env
[ -z "$(value CLOUDFLARE_TUNNEL_TOKEN)" ] || set -- "$@" --profile tunnel

say "Membangun dan menjalankan Falcon. Pertama kali bisa 5-15 menit dan butuh internet."
docker compose "$@" up -d --build --wait ||
    fail "Lihat penyebabnya dengan: docker compose --env-file docker.env logs"

docker compose "$@" exec -T web php artisan falcon:prepare --url="$url"

address=$( (command -v ipconfig >/dev/null 2>&1 && ipconfig getifaddr en0) ||
    (hostname -I 2>/dev/null | awk '{print $1}') || true)
[ -z "$address" ] || say "  Dari komputer lain di jaringan sekolah: http://$address$suffix"

if command -v open >/dev/null 2>&1; then
    open "$url" >/dev/null 2>&1 || true
elif command -v xdg-open >/dev/null 2>&1; then
    xdg-open "$url" >/dev/null 2>&1 || true
fi
