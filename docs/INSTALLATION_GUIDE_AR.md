# دليل تثبيت سند باي

## المتطلبات
| العنصر | المطلوب |
|---|---|
| PHP | 8.1 أو أحدث (الاختبار تم على 8.3.6 فقط) |
| الإضافات | mysqli مع mysqlnd، curl، mbstring، json، phar |
| القاعدة | MariaDB 10.x (اختُبر 10.11) أو MySQL 8 (لم يُختبر)، محرك InnoDB، ترميز utf8mb4 |
| أدوات | `mysqldump` و`mysql` للنسخ والاستعادة |
| مكتبات خارجية | لا توجد |
| الويب | نطاق بشهادة SSL صالحة (HTTPS إلزامي لـ Webhook) |
| Cron | مطلوب كل دقيقة |

## الخطوات
1. ارفع محتوى `SANAD_BAY_PRODUCTION.zip` إلى مجلد **خارج** مسار الويب، ثم وجّه النطاق إلى `public/`.
   - إن تعذر ذلك (استضافة مشتركة): ملف `.htaccess` في الجذر يمنع كل شيء عدا `public/webhook.php` و`public/cron.php` (اختُبر على Apache).
   - Nginx لا يقرأ `.htaccess`، فيجب أن يكون الجذر `public/` (الإعداد أدناه لم يُختبر):
     ```nginx
     root /path/SANAD_BAY/public;
     location = /webhook.php { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; fastcgi_pass unix:/run/php/php-fpm.sock; }
     location / { return 403; }
     ```
2. أنشئ قاعدة بيانات ومستخدماً خاصاً بها (صلاحيات هذه القاعدة فقط).
3. `cp .env.example .env` ثم املأ القيم **على الخادم** واضبط `chmod 600 .env`. انظر `PENDING_CONFIGURATION.md`.
4. الصلاحيات: المجلدات 750، الملفات 640، و`storage/` قابل للكتابة لمستخدم PHP (700). شغّل Cron **بالمستخدم نفسه** الذي يشغّل PHP.
5. أنشئ الجداول: `php bin/migrate.php`
6. اضبط Webhook مرة واحدة: `php bin/setup-webhook.php https://your-domain/webhook.php`
7. أضف Cron:
   ```
   * * * * * php /path/SANAD_BAY/app/check.php >/dev/null 2>&1
   0 3 * * * php /path/SANAD_BAY/bin/backup.php >/dev/null 2>&1
   ```
   بديل عند غياب CLI: استدعاء `https://your-domain/cron.php` مع الترويسة `X-Cron-Secret`.
8. في @BotFather: فعّل **Inline Mode** (بدونه يرفض Telegram زر «ادعُ واربح» ومعه رسالة الترحيب كلها)، وأضف البوت مشرفاً في قناة الاشتراك وقناة الطلبات.
9. افحص: `php bin/check-config.php` ويجب أن تنتهي بـ `READY`.

## ترقية بوت قائم فيه بيانات
1. أوقف البوت القديم واحذف Webhook القديم، وخذ نسخة كاملة من ملفاته وقاعدته.
2. `php bin/migrate.php --import-data=/path/old/data --convert-innodb`
3. عالج أي سطر يبدأ بـ «خطر» أو «ناقص» قبل المتابعة.
4. الأرصدة الحالية تبقى في `users`، وسجل `sanad_ledger` يبدأ من تاريخ الترقية.

## سجلات الأخطاء
`storage/logs/app-YYYY-MM.log`، ولا تُكتب فيها التوكنات أو المفاتيح.
