# النشر على Railway

## المطلوب في المشروع
1. خدمة **MariaDB** (مع تخزين دائم ونسخ احتياطي).
2. Volume على خدمة البوت بمسار `/data` (الأعضاء، الحظر، الإعدادات، السجلات).
3. نطاق عام (Domain) لخدمة البوت، ونسخة واحدة فقط (replica = 1).

## المتغيرات على خدمة البوت
| المتغير | القيمة |
|---|---|
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | مراجع لمتغيرات خدمة MariaDB عبر الشبكة الخاصة |
| `BOT_TOKEN`, `BOT_USERNAME` | من @BotFather |
| `WEBHOOK_SECRET` | نص عشوائي 24 حرفاً على الأقل |
| `PROVIDER_1_KEY` … `PROVIDER_6_KEY` | واحد على الأقل |
| `ADMIN_ID` | معرف المدير |
| `SET_WEBHOOK` | `1` لتسجيل Webhook تلقائياً عند الإقلاع |

بقية المتغيرات الاختيارية في `.env.example`. القاعدة تستخدم المنفذ 3306.

## التشغيل
- الجداول تُنشأ عند الإقلاع (`bin/migrate.php`).
- `app/check.php` يعمل كل دقيقة داخل الحاوية؛ لا حاجة لخدمة Cron.
- الفحص: `php bin/check-config.php` داخل الحاوية يجب أن ينتهي بـ `READY`.

## محلياً
`DB_PASSWORD=<كلمة مرور> docker compose up --build` ثم `http://localhost:8080/healthz`.
