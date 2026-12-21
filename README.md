# AL-ARABI Shipment System — HTML/CSS/JS + PHP + MySQL

نظام إدارة شركة شحن، مقسوم لجزئين منفصلين:

- **`frontend/`** — HTML و CSS و JavaScript بس. مفيش فيه أي PHP خالص، و لا أي بيانات جوّه الصفحات: كل شاشة صفحة HTML، و البيانات تيجي من الـ API بـ `fetch` و تترسم بـ JS.
- **`backend/`** — PHP بس، JSON API. مفيش HTML و لا views: كل endpoint بيرجّع JSON، و هو اللي بيعمل اللوجن و الصلاحيات و الحسابات.

الواجهة زي الأصل: إنجليزي و اتجاه RTL، نفس الألوان (أزرق #1565c0، تركواز #00a6a6، خلفية #f4f7fa).
مفيش أي framework و لا build step و لا npm: تفتح الصفحة و تشتغل.

---

## 1. هتحتاج إيه

- **XAMPP** (فيه Apache + PHP + MySQL/MariaDB + phpMyAdmin مع بعض): <https://www.apachefriends.org/download.html>
- المتصفح بس. مش محتاج Node و لا Composer و لا أي حاجة تانية.

اتعمل و اتجرب على PHP 8.x و MySQL 8 / MariaDB 10.4.

---

## 2. التسطيب (خطوة بخطوة)

1. **شغّل XAMPP** واضغط Start على **Apache** و **MySQL**.

2. **انسخ فولدر المشروع** جوّه `htdocs`:
   - على Windows: `C:\xampp\htdocs\managementapp`
   - على Mac: `/Applications/XAMPP/htdocs/managementapp`
   - النتيجة: `C:\xampp\htdocs\managementapp\frontend\index.html` و `...\managementapp\backend\api\orders.php`.

3. **ظبط الإعدادات**: لو مش موجود `backend/app/config.php`، انسخ `backend/app/config.example.php` إلى `backend/app/config.php`. (النسخة اللي في الزيب فيها `config.php` جاهز على إعدادات XAMPP: user `root` و باسورد فاضي.)

4. **اعمل الداتابيز**: افتح <http://localhost/phpmyadmin> → تبويب **Databases** → اسم الداتابيز:
   `alarabi_shipment` → Collation: `utf8mb4_unicode_ci` → Create.

5. **استورد الملفين بالترتيب** (اختار الداتابيز الأول، بعدين تبويب **Import**):
   1. `database/schema.sql` — بيعمل الجداول الـ15.
   2. `database/seed.sql` — بيدخّل الداتا التجريبية (7 مدن، 14 منطقة، 3 تجار، 3 مندوبين، 14 أوردر).

   الترتيب مهم: seed بيعتمد على schema.

6. **افتح النظام**: <http://localhost/managementapp> — هيفتح على صفحة اللوجن (لو الفولدر باسم تاني، استخدم `http://localhost/<اسم-الفولدر>/frontend/login.html`).

7. **ادخل** بحساب الأدمن:

   | النوع | الإيميل | الباسورد |
   |---|---|---|
   | Admin | `admin@alarabi.test` | `admin123` |
   | Trader | `trader@alarabi.test` | `trader123` |
   | Delivery | `delivery@alarabi.test` | `delivery123` |

8. **غيّر الباسوردات** بعد ما تجرب: من شاشة Employees (للموظفين) و Traders و Delivery Agents.

### لو حصلت مشكلة

| اللي بيظهر | السبب و الحل |
|---|---|
| "You are not signed in" أو رجوع لصفحة اللوجن | الباك اند مش لاقي الداتابيز، أو الجلسة مش شغالة. افتح `backend/api/auth.php?action=me` في المتصفح: لو رجّع JSON فيه رسالة، اقراها |
| صفحة بيضاء أو 404 | الفولدر مش جوّه `htdocs` باسم `managementapp`، أو Apache واقف |
| شاشات فاضية | الداتابيز اتستوردت من غير `seed.sql` |
| "Database not ready" في اللوجن | MySQL مش شغال، أو الداتابيز مش متعملة، أو الملفين مش متستوردين بالترتيب |
| الداتا مش عربية صح | اتأكد إن Collation الداتابيز `utf8mb4_unicode_ci` |

### لو بيانات الدخول للداتابيز مختلفة

افتح `backend/app/config.php` وعدّل:

```php
'db' => [
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'name'     => 'alarabi_shipment',
    'user'     => 'root',
    'password' => '',   // ← لو حاطط باسورد لـ root
],
```

---

## 3. شكل المشروع

```
managementapp/
├── index.html                 صفحة تحويل صغيرة بتوديك على frontend/
├── frontend/                  الواجهة: HTML + CSS + JS بس (مفيش PHP)
│   ├── login.html             صفحة الدخول
│   ├── index.html             Control Panel
│   ├── orders.html  traders.html  deliveries.html  employees.html
│   ├── cities.html  regions.html  trader-view.html  reports.html
│   ├── permissions.html  settings.html
│   └── assets/
│       ├── css/app.css        كل التنسيقات
│       └── js/
│           ├── app.js         الـ API client + السايدبار + الجداول + الشارتس
│           └── pages/*.js     سكريبت كل شاشة
│
├── backend/                   الباك اند: PHP بس (مفيش HTML)
│   ├── api/
│   │   ├── auth.php           login / logout / me (الجلسة)
│   │   ├── orders.php  traders.php  agents.php  employees.php
│   │   ├── cities.php  regions.php  lookups.php  dashboard.php
│   │   └── reports.php  permissions.php  settings.php
│   └── app/
│       ├── config.php         بيانات الداتابيز
│       ├── bootstrap.php      التهيئة و اتصال PDO
│       ├── auth.php           الجلسة و مصفوفة الصلاحيات
│       ├── helpers.php        أدوات (JSON، CSRF، تنسيق...)
│       └── order_service.php  قواعد حساب الفلوس
│
└── database/
    ├── schema.sql             الجداول (15)
    └── seed.sql               الداتا التجريبية
```

### إزاي الجزئين بيتكلموا

- الواجهة بتنادي `../backend/api/<endpoint>.php` بـ `fetch` و بتستقبل JSON بس.
- **اللوجن بجلسة (session cookie)**: `POST backend/api/auth.php?action=login` بيحط كوكي `PHPSESSID` على مسار `/`، فكل طلب من الواجهة بيتبعت معاه تلقائي. مفيش توكن متخزن في `localStorage` و لا في الـ JS.
- الواجهة بتسأل `?action=me` أول ما تفتح أي شاشة: بترجّع المستخدم و الشاشات المسموحة له، و على أساسها بتتبني القائمة الجانبية و بتختفي الأزرار اللي مش من حقه.
- الحماية الحقيقية في الباك اند: كل endpoint بيفحص الصلاحية و بيرفض بـ 403، حتى لو حد نادى عليه من بره الواجهة.
- الاتنين لازم يتخدموا من نفس الـ origin (نفس Apache) عشان الكوكي تشتغل. لو فتحت `frontend/login.html` بالدبل كليك من غير Apache، مش هيشتغل.

---

## 4. الشاشات

| الشاشة | الملف | فيها إيه |
|---|---|---|
| Login | `frontend/login.html` | دخول موحّد لكل الحسابات، و بيوجّه كل نوع لصفحته |
| Control Panel | `frontend/index.html` | 6 كروت إحصائية، منحنى صافي الربح آخر 7 أيام، دونات الأوردرات حسب الحالة، آخر الأوردرات، آخر الحركات |
| Orders | `frontend/orders.html` | كل الأوردرات، تابات بالحالة، بحث و فلاتر، إنشاء أوردر، تغيير الحالة، تعيين مندوب |
| Traders | `frontend/traders.html` | التجار، نسبة الاستلام و الرفض، أسعار خاصة لكل مدينة |
| Delivery Agents | `frontend/deliveries.html` | المندوبين، الفروع، نسب العمولة، المبلغ اللي عليهم |
| Employees | `frontend/employees.html` | الموظفين (حسابات أدمن بوظيفة و فرع و بنك) |
| Cities | `frontend/cities.html` | المدن و سعر الشحن و سعر الاستلام |
| Regions & Pricing | `frontend/regions.html` | المناطق جوّه كل مدينة و أسعارها |
| Trader View | `frontend/trader-view.html` | بوابة التاجر: أوردراته بس + إنشاء أوردر |
| Financial Reports | `frontend/reports.html` | تقرير بفلترة تاريخ/تاجر/مندوب/فرع، مديونية كل مندوب، فاتورة كل تاجر، طباعة PDF |
| Permissions | `frontend/permissions.html` | مصفوفة الصلاحيات: Admin / Trader / Delivery × 11 شاشة × (عرض، إضافة، تعديل، حذف) |
| Settings | `frontend/settings.html` | اسم الشركة، العملة، نسبة COD، الضريبة، النسب الافتراضية |

**الأدوار:** Admin (كل حاجة) — Trader (4 شاشات، أوردراته بس) — Delivery (شاشتين، الأوردرات المسندة له بس).

---

## 5. الفلوس بتتحسب إزاي (و المصادر)

النسب مش من دماغي — دي الصورة المتعارف عليها في شركات الشحن المصرية للشحن بالدفع عند الاستلام (COD):

1. **سعر الشحن حسب المنطقة (Zone)** — كل مدينة و كل منطقة ليها سعر، و ممكن يكون للتاجر سعر خاص في مدينة معينة. ده أساس إيراد الشركة.
2. **نسبة تحصيل COD** على الكاش اللي المندوب بيحصّله. السوق: **بوسطة 1%**، **شيب بلو 0.5%**. الافتراضي هنا 1% و بتتغير من Settings.
3. **نسبة استلام التاجر (Handling)** — نسبة متفق عليها مع كل تاجر على قيمة البضاعة.
4. **نسبة الرفض** — لما الشحنة ترجع، التاجر بيتحاسب نسبة (مش سعر شحن كامل تاني). ده مطابق لإن شركات الشحن بتاخد سعر مرتجع أقل من سعر التسليم (بوسطة: 87 جنيه مرتجع مقابل 102 جنيه تسليم).
5. **عمولة المندوب** — نسبة من **سعر الشحن** (إيراد الشركة)، مش من فلوس البضاعة، لأن فلوس البضاعة بتاعة التاجر. الافتراضي 40% للمندوب و 60% للشركة، أو مبلغ ثابت لكل أوردر لو اخترت كده.
6. **ضريبة القيمة المضافة 14%** — قوائم أسعار شركات الشحن في مصر بتستثني الضريبة، فالنظام بيحسبها لوحدها على تقرير الشحن.
7. **صافي الربح** = سعر الشحن + نسبة COD + نسبة الاستلام + نسبة الرفض − عمولة المندوب.

### مثال محسوب (أوردر ORD-2026-0001 من الداتا التجريبية)

| البند | القيمة |
|---|---|
| قيمة البضاعة (اللي العميل بيدفعه كاش) | 1,250.00 |
| سعر الشحن (منطقة الزهراء، مدينة نصر) | 95.00 |
| نسبة COD 1% | 12.50 |
| نسبة استلام التاجر 8% | 100.00 |
| عمولة المندوب 40% من الشحن | 38.00 |
| **صافي ربح الشركة** | **169.50** |

الأرقام دي **بتتخزن على الأوردر** وقت إنشائه أو وقت التسليم، فلو غيرت سعر مدينة أو نسبة تاجر بعد كده، الأوردرات القديمة مبتتغيرش.

### المصادر

- Bosta — صفحة الأسعار (شحن القاهرة 102 جنيه، مرتجع/تحصيل 92 جنيه، قبل الضريبة): <https://bosta.co/en-eg/pricing>
- Bosta — الشروط و الأحكام (الأسعار شاملة الشحن و التحصيل لحد 3000 جنيه، و 1% على الزيادة، و الضريبة 14% غير شاملة): <https://bosta.freshdesk.com/en/support/solutions/articles/36000414648>
- Daliva — دليل الشحن بالدفع عند الاستلام في مصر (نسبة COD: بوسطة 1%، شيب بلو 0.5%؛ التكلفة الحقيقية = شحن + نسبة تحصيل + سعر مرتجع): <https://daliva.ai/en/eg/guides/cash-on-delivery-shipping>
- Kerolos Gad — مقارنة شركات الشحن في مصر 2026 (أسعار بوسطة 97–124 جنيه، المرتجع 87 جنيه): <https://www.kerolosxgad.com/writing/shipping-companies-egypt-api-comparison>

> نسب التجار في الداتا التجريبية (7–9% استلام و 1.5–2.5% رفض) أرقام نموذجية للعرض؛ النسب الحقيقية بتتفاوض مع كل تاجر من شاشة Traders. نسبة COD و الضريبة في Settings.

---

## 6. الأمان

- الباسوردات متخزنة بـ `password_hash` (bcrypt) — مفيش باسورد نص صريح.
- كل الطلبات اللي بتغيّر داتا محتاجة **CSRF token** من الجلسة (`X-CSRF-Token`).
- كل الاستعلامات **prepared statements** (PDO) — مفيش SQL injection.
- كل اللي بيظهر في الشاشات بيتعمله escape في الـ JS (`AR.esc`) قبل ما يتحط في الصفحة.
- الصلاحيات بتتفحص في الباك اند قبل أي عملية، مش في الواجهة.
- `backend/app` و `database` محميين بـ `.htaccess` (لو مش شغال Apache بـ AllowOverride، انقلهم بره `htdocs`).

---

## 7. إيه اللي مش موجود (بطلب منك)

- **رفع ملفات Excel / CSV**: اتشال خالص — مفيش زرار و لا endpoint.
- كتالوج منتجات: بنود الأوردر نص حر (اسم، كمية، وزن).
- دفع إلكتروني أو ربط بشركة شحن خارجية.

---

## 8. حاجات تتغير بسرعة

- **اسم الشركة و العملة و الضريبة و نسبة COD**: من شاشة Settings.
- **الألوان**: `frontend/assets/css/app.css` أول 30 سطر (المتغيرات `--accent` و غيرها).
- **وقت النظام**: `backend/app/config.php` → `timezone` (افتراضي `Africa/Cairo`).
