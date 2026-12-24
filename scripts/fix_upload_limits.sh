#!/usr/bin/env bash
set -euo pipefail
for ini in /etc/php/8.5/fpm/php.ini /etc/php/8.5/cli/php.ini; do
  sed -i 's/^upload_max_filesize\s*=.*/upload_max_filesize = 32M/' "$ini"
  sed -i 's/^post_max_size\s*=.*/post_max_size = 64M/' "$ini"
  sed -i 's/^max_file_uploads\s*=.*/max_file_uploads = 50/' "$ini"
done
nginx -t
systemctl reload nginx
systemctl restart php8.5-fpm
echo "=== NGINX ==="
grep 'client_max_body_size' /etc/nginx/conf.d/magento.conf
echo "=== PHP FPM ==="
grep -E '^(upload_max_filesize|post_max_size|max_file_uploads)' /etc/php/8.5/fpm/php.ini
echo "=== PHP CLI ==="
grep -E '^(upload_max_filesize|post_max_size|max_file_uploads)' /etc/php/8.5/cli/php.ini
