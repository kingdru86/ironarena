#!/bin/sh
set -eu
{
  printenv | grep -E '^(DB_|APP_)' | sed 's/^\([A-Z_]*\)=\(.*\)$/\1="\2"/'
  echo 'PATH=/usr/local/bin:/usr/bin:/bin'
  sed 's!$! >/proc/1/fd/1 2>\&1!' /app/docker/crontab
} | crontab -
php /app/cron/worlds.php
exec cron -f
