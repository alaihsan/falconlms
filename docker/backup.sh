#!/bin/sh
# Nightly copy of the database and uploaded files to the backups folder.
# Run one right away:  docker compose --env-file docker.env exec backup sh /falcon/backup.sh now
set -eu
umask 077

backup() {
    stamp=$(date +%Y%m%d-%H%M%S)
    mkdir -p /backups/database /backups/files

    if ! pg_dump --format=custom --file="/backups/database/falcon-$stamp.dump.part"; then
        rm -f "/backups/database/falcon-$stamp.dump.part"
        echo "BACKUP FAILED: database ($stamp)" >&2
        return 1
    fi
    mv "/backups/database/falcon-$stamp.dump.part" "/backups/database/falcon-$stamp.dump"

    # Only new and changed files are copied.
    if [ -d /falcon-storage/app/private ]; then
        cp -a -u /falcon-storage/app/private/. /backups/files/
    fi

    find /backups/database -name 'falcon-*.dump' -mtime +"${BACKUP_KEEP_DAYS:-14}" -delete
    echo "Backup done: $stamp"
}

if [ "${1:-}" = "now" ]; then
    backup
    exit
fi

while true; do
    now=$(date +%s)
    next=$(date -d "$(date +%Y-%m-%d) ${BACKUP_TIME:-02:00}:00" +%s)
    [ "$next" -gt "$now" ] || next=$((next + 86400))
    sleep $((next - now))
    backup || true
done
