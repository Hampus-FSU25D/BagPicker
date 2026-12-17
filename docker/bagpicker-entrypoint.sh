#!/bin/sh
set -eu

echo "Synchronizing BagPicker files..."

mkdir -p \
  /var/www/html/wp-content/themes/bagpicker \
  /var/www/html/wp-content/plugins/bagpicker/catalog

cp -a /opt/bagpicker/theme/. \
  /var/www/html/wp-content/themes/bagpicker/

cp -a /opt/bagpicker/plugin/. \
  /var/www/html/wp-content/plugins/bagpicker/

cp -a /opt/bagpicker/catalog/. \
  /var/www/html/wp-content/plugins/bagpicker/catalog/

chown -R www-data:www-data \
  /var/www/html/wp-content/themes/bagpicker \
  /var/www/html/wp-content/plugins/bagpicker

echo "BagPicker files synchronized."

exec docker-entrypoint.sh "$@"
