#!/bin/bash
set -e

# Railway (and similar hosts) inject PORT; Apache defaults to 80
PORT="${PORT:-80}"

sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/:80>/:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Persistent profile photos: attach a Railway Volume (it sets RAILWAY_VOLUME_MOUNT_PATH)
# or set UPLOAD_ROOT yourself. Photos then survive redeploys.
UPLOAD_ROOT="${UPLOAD_ROOT:-${RAILWAY_VOLUME_MOUNT_PATH:-}}"
if [ -n "$UPLOAD_ROOT" ]; then
  mkdir -p "$UPLOAD_ROOT/profile"
  chown -R www-data:www-data "$UPLOAD_ROOT"
  chmod -R 775 "$UPLOAD_ROOT"
  # Seed once from any files already in the image
  if [ -d /var/www/html/uploads/profile ] && [ ! -L /var/www/html/uploads/profile ]; then
    cp -n /var/www/html/uploads/profile/* "$UPLOAD_ROOT/profile/" 2>/dev/null || true
    rm -rf /var/www/html/uploads/profile
  fi
  ln -sfn "$UPLOAD_ROOT/profile" /var/www/html/uploads/profile
  echo "TutorBuddy: profile uploads stored in $UPLOAD_ROOT/profile"
else
  echo "TutorBuddy WARNING: no volume attached; profile photos are lost on redeploy."
fi

exec apache2-foreground
