#!/usr/bin/env bash
# DDEV supervises this process while the project is running.
set -u
cd /var/www/html

# Ultimate Cron evaluates due maintenance jobs only when general Drupal cron is
# invoked. Keep that independent of the minute-by-minute publication worker.
run_maintenance() {
  while true; do
    if ! flock -n /tmp/cba-maintenance-runner.lock vendor/bin/drush \
      --uri=https://fostercreditcheck.ddev.site core:cron; then
      printf '%s Maintenance run failed or another runner holds the lock.\n' "$(date --iso-8601=seconds)" >&2
    fi
    sleep 60 &
    wait "$!" || return 0
  done
}

run_maintenance &
maintenance_pid=$!
trap 'kill "$maintenance_pid" 2>/dev/null || true; exit 0' TERM INT EXIT

while true; do
  # The lock also prevents overlapping manual/daemon invocations of this runner.
  if ! flock -n /tmp/cba-scheduler-runner.lock vendor/bin/drush \
    --uri=https://fostercreditcheck.ddev.site scheduler:cron --nomsg --nolog; then
    printf '%s Scheduler run failed or another runner holds the lock.\n' "$(date --iso-8601=seconds)" >&2
  fi
  sleep 60 &
  wait "$!" || exit 0
done
