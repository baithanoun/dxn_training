#!/bin/sh
set -e

cd /var/www/html

# Regenerate the package manifest in a fresh image before caching config/routes.
php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan migrate --force

# No shell on DockHosting: seed here. ContentSeeder skips when content exists.
# AdminSeeder (re)sets the admin password from ADMIN_PASSWORD on every boot while the
# variable is set, so remove ADMIN_PASSWORD from the host Variables after the first login.
php artisan db:seed --class=ContentSeeder --force
if [ -n "$ADMIN_PASSWORD" ]; then
  php artisan db:seed --class=AdminSeeder --force
fi
# Same for the platform super admin: set SUPER_ADMIN_EMAIL/SUPER_ADMIN_PASSWORD once, then remove them.
if [ -n "$SUPER_ADMIN_PASSWORD" ]; then
  php artisan db:seed --class=SuperAdminSeeder --force
fi

# The symlink may already exist when storage is on a persistent volume.
php artisan storage:link || true

# Runs the daily cleanups (analytics:prune, audit:prune). A loop instead of schedule:work, which keeps a
# PHP process in memory all day. As www-data, so the files it writes stay writable for Apache.
(
  while :; do
    sleep $((60 - $(date +%s) % 60))
    su -s /bin/sh www-data -c 'php artisan schedule:run --no-interaction' >/dev/null 2>&1 || true
  done
) &

exec apache2-foreground
