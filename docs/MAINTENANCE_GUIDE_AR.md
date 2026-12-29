# دليل الصيانة والتحديث

## يومياً
- أرسل «م»: أرصدة المزودين وعدد الطلبات المعلقة.
- `/pending` وعالج ما فيه.

## أسبوعياً
- `grep -E "\[(error|provider|telegram|cron)\]" storage/logs/app-*.log | tail -50`
- تأكد من وجود نسخة احتياطية حديثة، وجرّب استعادتها على بيئة تجريبية شهرياً.
- مطابقة الأرصدة (تظهر فقط الحسابات المختلفة، للمنشأة بعد التثبيت):
  ```sql
  SELECT u.`user`, u.coin, COALESCE(SUM(l.delta),0) FROM users u LEFT JOIN sanad_ledger l ON l.`user`=u.`user`
  GROUP BY u.`user`, u.coin HAVING ABS(u.coin-COALESCE(SUM(l.delta),0)) > 0.000001;
  ```
- طلبات قديمة لا تُغلق (حالة غير معروفة لدى المزود مثل Refunded): راجع `order_waiting` ولوحة المزود.

## التحديث دون فقدان البيانات
1. `php bin/backup.php`
2. `/stop` وأوقف Cron.
3. استبدل `app/ public/ bin/ database/` فقط. **لا تلمس** `.env` و`storage/`.
4. `php bin/migrate.php` ثم `php bin/check-config.php`.
5. أعد Cron ثم `/run`.

## الاختبار (نسخة المصدر، على جهاز تجريبي فقط)
`python3 tests/run.py` يحذف ويعيد إنشاء قاعدة `sanad_test`. يحتاج PHP وMariaDB ومستخدماً `sanadtest`.

## إضافة مزود أو تغيير رابطه
`PROVIDER_n_URL` و`PROVIDER_n_KEY` في `.env` (واجهة SMM v2 القياسية، https فقط).

## تدوير الأسرار
عند الشك: `/revoke` في @BotFather، مفاتيح المزودين من لوحاتهم، وسر Webhook جديد ثم أعد `setup-webhook`.
