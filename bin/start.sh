#!/bin/sh
# يشغل Apache، ومعه تجهيز البوت ومتابعة الطلبات كل دقيقة (بصلاحيات www-data)
mkdir -p storage
chown -R www-data:www-data storage
su -s /bin/sh www-data -c '
  /usr/local/bin/php bin/boot.php
  while true; do
    sleep 60
    [ -n "$BOT_TOKEN" ] && /usr/local/bin/php app/check.php
  done' &
exec apache2-foreground
