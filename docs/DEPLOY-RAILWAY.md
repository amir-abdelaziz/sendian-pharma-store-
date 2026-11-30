# النشر على Railway (نسخة عرض تجريبية)

الهدف: لينك عام بـ HTTPS تفتح منه الموقع وتبعته لأي حد. المشروع بيتبني من `Dockerfile` الموجود في الـ repo، وبيشغّل في حاوية واحدة: سيرفر الويب + العامل الخلفي (queue worker) + مجدول المهام.

> أسماء الأزرار في Railway ممكن تختلف شوية عن المكتوب هنا؛ الخطوات نفسها ثابتة.

## الخطوات

1. **حساب:** ادخل [railway.com](https://railway.com) وسجّل بحساب GitHub، واسمح لـ Railway يشوف الـ repo `sendian-pharma-store-`.
2. **مشروع جديد:** New Project ← Deploy from GitHub repo ← اختار `sendian-pharma-store-`. أول بناء هيفشل أو يقف لأن المتغيرات لسه مش موجودة؛ ده طبيعي.
3. **قاعدة البيانات:** من نفس المشروع: New (أو Create) ← Database ← PostgreSQL. سيب اسمها `Postgres` زي ما هو.
4. **التخزين الدائم:** على خدمة التطبيق (مش قاعدة البيانات): أضف Volume، وخلّي الـ Mount path:
   ```
   /var/www/html/storage/app
   ```
   من غيره صور المنتجات والمستندات المرفوعة بتتمسح مع كل نشر جديد.
5. **المتغيرات:** خدمة التطبيق ← Variables ← Raw Editor، والصق البلوك اللي تحت، وحط قيمة `APP_KEY`.
6. **اللينك:** خدمة التطبيق ← Settings ← Networking ← Generate Domain. لو سأل عن البورت اكتب `8080`.
7. **إعادة النشر:** Deploy (أو Redeploy). البناء بياخد كام دقيقة. لما الحالة تبقى Active افتح اللينك.

## المتغيرات (نسخة العرض التجريبي)

```
APP_NAME=Sendian pharma store
APP_ENV=staging
APP_DEBUG=false
APP_KEY=
APP_URL=https://${{RAILWAY_PUBLIC_DOMAIN}}
APP_LOCALE=ar
APP_FALLBACK_LOCALE=en
DB_CONNECTION=pgsql
DB_URL=${{Postgres.DATABASE_URL}}
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
LOG_CHANNEL=stderr
MAIL_MAILER=log
TRUSTED_PROXIES=*
SENDIAN_DEMO=true
SENDIAN_SEED_DEMO=true
SENDIAN_STAFF_REQUIRE_2FA=false
```

- `APP_KEY`: مفتاح تشفير سري. يتولّد بالأمر `php artisan key:generate --show` ويتحط هنا مرة واحدة وما يتغيرش بعد كده.
- `SENDIAN_SEED_DEMO=true`: بيحمّل البيانات التجريبية الوهمية مرة واحدة بس، في قاعدة بيانات فاضية. ما بيشتغلش أبداً لو `APP_ENV=production`.
- لو اسم خدمة قاعدة البيانات مش `Postgres`، غيّر الاسم في سطر `DB_URL`.

## بعد ما يشتغل

- الدخول بالحسابات التجريبية في `README.md` (كلمة السر `Sendian-Demo-2026`).
- **أي حد معاه اللينك وكلمة السر دي يقدر يدخل كمدير.** ده مقبول لعرض تجريبي فقط.
- الإيميلات (تأكيد الإيميل، استعادة كلمة المرور) مش بتتبعت فعلياً في الإعداد ده؛ بتتكتب في الـ logs بتاعة Railway. يعني صيدلية جديدة تسجّل من اللينك مش هتقدر تأكد إيميلها إلا لو اتضاف مزوّد بريد حقيقي (`MAIL_MAILER=smtp` وبياناته).
- فحص الصحة: `/up` (بيستخدمه Railway) و`/health` (تفاصيل قاعدة البيانات والمجدول).

## للتشغيل الحقيقي بدل العرض

غيّر: `APP_ENV=production`، `SENDIAN_DEMO=false`، `SENDIAN_SEED_DEMO=false`، واحذف `SENDIAN_STAFF_REQUIRE_2FA` (التحقق بخطوتين بيبقى إجباري للموظفين). ابدأ بقاعدة بيانات فاضية، واعمل أول مدير من Railway shell:

```
php artisan sendian:create-admin you@example.com
```

وراجع القسم 17 في `README.md` (العملة، الضريبة، بيانات البنك…).

## لو البناء أو التشغيل فشل

افتح Deployments ← آخر نشر ← Build Logs أو Deploy Logs، وانسخ آخر 30 سطر.

| الرسالة | السبب |
|---|---|
| `APP_KEY is not set` | متغير `APP_KEY` فاضي |
| `could not translate host name` / `Connection refused` وقت migrate | `DB_URL` مش مربوط بخدمة PostgreSQL، أو اسم الخدمة مختلف |
| Healthcheck failed | بصّ على Deploy Logs؛ غالباً خطأ قبل تشغيل السيرفر |
| الصور مكسورة بعد إعادة النشر | الـ Volume مش متركّب على `/var/www/html/storage/app` |

## ما تم التحقق منه وما لم يتم

صورة Docker الكاملة **لم تُبنَ** في بيئة التطوير: سياسة الشبكة هناك تحجب مستودع حزم Debian وأرشيفات GitHub التي يحتاجها البناء. الذي اختُبر فعلياً:

- إعداد Apache وملف `php.ini` داخل صورة `php:8.3-apache` الأصلية (الاستماع على `$PORT`، إعادة كتابة الروابط، حدود الرفع).
- كل خطوات سكربت التشغيل على قاعدة بيانات جديدة بـ `APP_ENV=staging`: الترحيل، تحميل البيانات التجريبية مرة واحدة فقط، رفضها في production، و`php artisan optimize`.
- توليد روابط `https` وكوكيز آمنة خلف proxy مع الإعدادات أعلاه.
- توافق `package-lock.json` مع `npm ci`.

لم يُختبر: خطوتا `apt-get`/`docker-php-ext-install` و`composer install --no-dev` داخل البناء، والنشر الفعلي على Railway.
