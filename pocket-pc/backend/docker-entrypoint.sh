#!/bin/sh
set -e
if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
  alembic upgrade head
  python -m app.cli seed-plans
fi
exec "$@"
