#!/bin/sh
set -eu
cd /var/www/html

missing=""
for v in DB_HOST DB_NAME DB_USER DB_PASSWORD; do
    eval "[ -n \"\${$v:-}\" ]" || missing="$missing $v"
done
if [ -n "$missing" ]; then echo "[sanad] متغيرات قاعدة البيانات ناقصة:$missing" >&2; exit 1; fi
for v in BOT_TOKEN BOT_USERNAME WEBHOOK_SECRET; do
    eval "[ -n \"\${$v:-}\" ]" || echo "[sanad] تحذير: $v غير مضبوط، البوت لن يعمل" >&2
done

mkdir -p "$SANAD_STORAGE" "$BACKUP_DIR"
chown -R www-data:www-data "$SANAD_STORAGE" "$BACKUP_DIR"

echo "[sanad] انتظار قاعدة البيانات..."
i=0
until php -r 'mysqli_report(MYSQLI_REPORT_OFF); exit(@mysqli_connect(getenv("DB_HOST"), getenv("DB_USER"), getenv("DB_PASSWORD"), getenv("DB_NAME")) ? 0 : 1);'; do
    i=$((i+1))
    if [ "$i" -ge 30 ]; then echo "[sanad] تعذر الاتصال بقاعدة البيانات" >&2; exit 1; fi
    sleep 2
done

# ينشئ الجداول الناقصة فقط؛ لا يحذف ولا يعدل جدولاً موجوداً
runuser -u www-data -- php bin/migrate.php

# اختياري: تسجيل Webhook عند الإقلاع
if [ "${SET_WEBHOOK:-0}" = "1" ]; then
    runuser -u www-data -- php bin/setup-webhook.php "https://${RAILWAY_PUBLIC_DOMAIN:-}/webhook.php" || echo "[sanad] فشل ضبط Webhook" >&2
fi

# متابعة الطلبات كل دقيقة (بديل Cron، بنفس مستخدم PHP ونفس التخزين)
(
    while true; do
        sleep 60
        runuser -u www-data -- php app/check.php >/dev/null || echo "[sanad] فشل check.php" >&2
    done
) &

exec docker-php-entrypoint "$@"
