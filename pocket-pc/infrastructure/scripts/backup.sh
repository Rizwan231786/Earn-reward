#!/usr/bin/env bash
# Nightly backup of everything Pocket PC cannot recreate: the PostgreSQL database and users' Pocket PC Files.
# (Windows VMs and their disks live in the cloud provider; use provider disk snapshots/backup for those.)
#   BACKUP_DIR=/var/backups/pocketpc ./infrastructure/scripts/backup.sh
# Restore: gunzip -c db-*.sql.gz | docker compose exec -T postgres psql -U pocketpc pocketpc
#          docker run --rm -v pocketpc_userfiles:/data -v "$BACKUP_DIR":/b alpine tar xzf /b/files-<stamp>.tar.gz -C /data
set -euo pipefail
cd "$(dirname "$0")/../.."
BACKUP_DIR=${BACKUP_DIR:-/var/backups/pocketpc}
KEEP_DAYS=${KEEP_DAYS:-14}
STAMP=$(date -u +%Y%m%dT%H%M%SZ)
mkdir -p "$BACKUP_DIR"
umask 077   # backups contain personal data and encrypted credentials

docker compose exec -T postgres pg_dump -U "${POSTGRES_USER:-pocketpc}" --no-owner "${POSTGRES_DB:-pocketpc}" \
  | gzip -9 > "$BACKUP_DIR/db-$STAMP.sql.gz"
docker run --rm -v pocketpc_userfiles:/data:ro -v "$BACKUP_DIR":/b alpine:3.20 tar czf "/b/files-$STAMP.tar.gz" -C /data .

find "$BACKUP_DIR" -name 'db-*.sql.gz' -mtime +"$KEEP_DAYS" -delete
find "$BACKUP_DIR" -name 'files-*.tar.gz' -mtime +"$KEEP_DAYS" -delete
echo "backup ok: $BACKUP_DIR/*-$STAMP.*"
# Copy $BACKUP_DIR off the host (e.g. to object storage) — a backup on the same disk is not a backup.
