#!/usr/bin/env bash
# DDEV supervises this process while the project is running.
set -u
cd /var/www/html || exit 1

while true; do
  if ! flock -n /tmp/cba-maintenance-runner.lock vendor/bin/drush \
    --uri=https://fostercreditcheck.ddev.site core:cron; then
    printf '%s Drupal cron failed or another runner holds the lock.\n' "$(date --iso-8601=seconds)" >&2
  fi
  sleep 60 &
  wait "$!" || exit 0
done
