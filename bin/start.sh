#!/bin/sh
# Apache، ومعه تجهيز البوت ومتابعة الطلبات كل دقيقة (بصلاحيات www-data)
# Railway أقلع بخطأ "More than one MPM loaded": يبقى prefork وحده (يتطلبه mod_php)
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
a2enmod -q mpm_prefork
mkdir -p storage
chown -R www-data:www-data storage
su -s /bin/sh www-data -c '
  /usr/local/bin/php bin/boot.php
  while true; do
    sleep 60
    [ -n "$BOT_TOKEN$TELEGRAM_API_BASE" ] && /usr/local/bin/php app/check.php
  done' &
exec apache2-foreground
