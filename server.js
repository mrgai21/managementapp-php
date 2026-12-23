/**
 * ============================================================
 *  AL-ARABI - ملف السيرفر الوحيد (Node.js + Express)
 *
 *  ده نفس ملف api.php بالظبط، بس بالجافاسكريبت. نفس العمليات
 *  السبعة، و نفس شكل الرد، و نفس الجلسة. الفرق الوحيد إن
 *  السيرفر هنا شايل شغلتين مع بعض:
 *     1) بيقدّم الصفحة (فولدر frontend) بنفسه
 *     2) و بيرد على الـ API
 *  عشان كده بقى فيه عنوان واحد بس: http://localhost:3000
 *  و مفيش مشكلة CORS، لأن الصفحة و الـ API على نفس السيرفر.
 *
 *  العمليات بتتنادى بالـ query string زي الأول:
 *      /api?action=login
 *      /api?action=list_orders
 *      /api?action=create_order
 *
 *  و الرد دايمًا JSON بالشكل ده:
 *      نجاح : { "ok": true,  ... بيانات }
 *      خطأ  : { "ok": false, "error": "السبب" }
 * ============================================================
 */

/* ------------------------------------------------------------
   1) المكتبات
   أربع مكتبات بس، و كلهم ليهم سبب واضح:
   express         = السيرفر نفسه (راوتس + ستاتيك)
   express-session = الجلسة و الكوكي (بديل session_start في PHP)
   mysql2          = الاتصال بـ MySQL
   bcryptjs        = مقارنة الباسورد المشفر (بديل password_verify)
   ------------------------------------------------------------ */
const path = require('path');
const express = require('express');
const session = require('express-session');
const mysql = require('mysql2/promise');
const bcrypt = require('bcryptjs');

/* ------------------------------------------------------------
   2) إعدادات الداتابيز
   نفس بيانات XAMPP الافتراضية: المستخدم root و مفيش باسورد،
   و نفس اسم القاعدة اللي كان في نسخة الـ PHP.
   ------------------------------------------------------------ */
const DB = {
    host: '127.0.0.1',            // نفس الجهاز
    port: 3306,                   // بورت MySQL
    user: 'root',
    password: '',
    database: 'alarabi_small',
    charset: 'utf8mb4',           // عشان العربي يطلع سليم
    // أهم سطر هنا: تواريخ MySQL تفضل نص زي ما هي، مش Date.
    // كده الجدول بيعرض نفس الساعة المكتوبة في الداتابيز بالظبط،
    // و ده نفس اللي كان بيحصل في نسخة الـ PHP.
    dateStrings: true,
};

/* ------------------------------------------------------------
   3) الاتصال بالداتابيز
   mysql2 بيعمل pool: مجموعة اتصالات جاهزة، بدل ما نفتح و نقفل
   اتصال مع كل طلب. و بنستخدم async/await عشان الكود يبقى مقروء:
   كل سطر بيستنى اللي قبله و بيكمل.
   ------------------------------------------------------------ */
const pool = mysql.createPool({
    ...DB,
    waitForConnections: true,     // لو الاتصالات كلها مشغولة، استنى دورك
    connectionLimit: 5,           // أقصى عدد اتصالات في نفس الوقت
});

/* ------------------------------------------------------------
   4) أدوات الرد
   نفس الدوال اللي كانت في api.php: واحدة للنجاح و واحدة للخطأ.
   ------------------------------------------------------------ */

/** بيبعت JSON للعميل. */
function jsonOut(res, data, status = 200) {
    res.status(status).json(data);   // .json بتحط الهيدر الصح و العربي بيطلع زي ما هو
}

/** بيبعت رسالة خطأ و يوقف الطلب. */
function jsonFail(res, message, status = 400) {
    jsonOut(res, { ok: false, error: message }, status);
}

/** بيقرا قيمة من اللي الجافاسكريبت بعتته كنص نضيف. */
function field(req, name, fallback = '') {
    const data = req.body || {};                 // express.json فكّها لـ object
    return String(data[name] ?? fallback).trim();
}

/** لو مفيش جلسة: 401 و خلاص. غير كده بيرجع بيانات المستخدم. */
function requireLogin(req, res) {
    if (!req.session.user) {
        jsonFail(res, 'لازم تسجل دخول الأول', 401);
        return null;                             // معناها: وقف هنا
    }
    return req.session.user;
}

/* ------------------------------------------------------------
   5) الجلسة (session)
   نفس فكرة PHP: السيرفر بيحفظ جلسة، و بيدي المتصفح كوكي
   صغيرة فيها رقم الجلسة، و المتصفح بيبعتها مع كل طلب.
   الخمس سطور دول مكانهم قبل أي route عشان كل الطلبات تعدي عليهم.
   ------------------------------------------------------------ */
const app = express();

app.use(session({
    secret: 'alarabi-mini-secret',   // مفتاح توقيع الكوكي (في مشروع حقيقي: من متغير بيئة)
    resave: false,                   // مانحفظش الجلسة لو مفيش فيها جديد
    saveUninitialized: false,        // مانعملش جلسة فاضية لأي زائر
    cookie: {
        path: '/',                   // متاحة لكل الصفحات
        httpOnly: true,              // الجافاسكريبت ميقدرش يقراها
        sameSite: 'lax',             // حماية من CSRF
        // secure: false             // لو شغال على https خليها true
    },
}));

// بنفك الـ body قبل الراوتس: JSON (زي ما الفرونت بيبعت) أو فورم عادي
app.use(express.json());
app.use(express.urlencoded({ extended: false }));

/* ------------------------------------------------------------
   6) أدوات الجلسة
   express-session شغالة بالـ callbacks، و احنا بنكتب بـ await،
   فبنلف الدالتين دول في Promise عشان نعرف نستناهم.
   ------------------------------------------------------------ */

/** بيبدأ جلسة جديدة برقم جديد (بعد الدخول). */
function regenerateSession(req) {
    return new Promise((resolve, reject) => {
        req.session.regenerate((err) => (err ? reject(err) : resolve()));
    });
}

/** بيحفظ الجلسة قبل ما نبعت الرد. */
function saveSession(req) {
    return new Promise((resolve, reject) => {
        req.session.save((err) => (err ? reject(err) : resolve()));
    });
}

/**
 * الهايشات اللي في الداتابيز معمولة بـ password_hash في PHP
 * و بتبدأ بـ $2y$. bcryptjs بيستخدم نفس الخوارزمية بالظبط،
 * بس بيكتب البداية $2a$، فبنبدلها قبل المقارنة.
 */
function bcryptHash(hash) {
    return String(hash).replace(/^\$2y\$/, '$2a$');
}

/* ------------------------------------------------------------
   7) العمليات: كل عملية في دالة صغيرة، زي ما كانت في PHP
   ------------------------------------------------------------ */

/** action=login : بنقارن الباسورد بالمتشفر و نفتح جلسة. */
async function doLogin(req, res) {
    const email = field(req, 'email');
    const password = field(req, 'password');

    if (email === '' || password === '') {
        return jsonFail(res, 'اكتب الإيميل و الباسورد');
    }

    // بنجيب المستخدم بالإيميل (الـ ? بتمنع SQL injection)
    const [rows] = await pool.execute(
        'SELECT * FROM users WHERE email = ? LIMIT 1',
        [email]
    );
    const user = rows[0];

    // bcrypt.compare بتقارن الباسورد العادي بالهاش المخزون
    const ok = user ? await bcrypt.compare(password, bcryptHash(user.password_hash)) : false;
    if (!user || !ok) {
        return jsonFail(res, 'الإيميل أو الباسورد غلط', 401);
    }

    // بنغير رقم الجلسة بعد الدخول (حماية من session fixation)
    // و ده نفس اللي كان session_regenerate_id(true) بيعمله
    await regenerateSession(req);

    // بنحفظ اللي محتاجينه بس، مش الباسورد
    req.session.user = {
        id: user.id,
        name: user.name,
        email: user.email,
        role: user.role,
    };
    await saveSession(req);   // بنتأكد إن الجلسة اتحفظت قبل ما نرد

    jsonOut(res, { ok: true, user: req.session.user });
}

/** action=logout : بنمسح الجلسة و الكوكي. */
async function doLogout(req, res) {
    await new Promise((resolve) => req.session.destroy(() => resolve()));
    res.clearCookie('connect.sid');   // نمسح الكوكي من المتصفح كمان
    jsonOut(res, { ok: true });
}

/** action=me : مين اللي فاتح الصفحة دلوقتي؟ */
function doMe(req, res) {
    const user = requireLogin(req, res);
    if (!user) return;
    jsonOut(res, { ok: true, user });
}

/** action=list_orders : كل الطلبات مع اسم التاجر و اسم المدينة. */
async function doListOrders(req, res) {
    if (!requireLogin(req, res)) return;

    // JOIN بمعنى: هات مع كل طلب اسم التاجر و اسم المدينة
    // من الجداول التانية بدل ما نروح نجيبهم في طلب تاني
    const sql = `SELECT o.id, o.order_no, o.customer_name, o.phone,
                        o.order_cost, o.status, o.created_at,
                        t.name AS trader_name,
                        c.name AS city_name
                 FROM orders o
                 JOIN traders t ON t.id = o.trader_id
                 JOIN cities  c ON c.id = o.city_id
                 ORDER BY o.id DESC`;

    const [orders] = await pool.query(sql);
    jsonOut(res, { ok: true, orders });
}

/** action=list_traders : أسماء التجار للاختيار في المودال. */
async function doListTraders(req, res) {
    if (!requireLogin(req, res)) return;

    const [traders] = await pool.query('SELECT id, name FROM traders ORDER BY name');
    jsonOut(res, { ok: true, traders });
}

/** action=list_cities : أسماء المدن للاختيار في المودال. */
async function doListCities(req, res) {
    if (!requireLogin(req, res)) return;

    const [cities] = await pool.query('SELECT id, name FROM cities ORDER BY name');
    jsonOut(res, { ok: true, cities });
}

/** action=create_order : إضافة طلب جديد. */
async function doCreateOrder(req, res) {
    if (!requireLogin(req, res)) return;

    // 1) بناخد القيم و ننضفها
    const customer = field(req, 'customer_name');
    const phone = field(req, 'phone');
    const traderId = Number(field(req, 'trader_id'));
    const cityId = Number(field(req, 'city_id'));
    const cost = Number(field(req, 'order_cost'));

    // 2) التحقق: البيانات الناقصة بترجع برسالة مفهومة
    if (customer === '' || phone === '') {
        return jsonFail(res, 'اسم العميل و التليفون مطلوبين');
    }
    if (!(traderId > 0) || !(cityId > 0)) {
        return jsonFail(res, 'اختار التاجر و المدينة');
    }
    if (cost < 0) {
        return jsonFail(res, 'تكلفة الطلب مينفعش تكون بالسالب');
    }

    // 3) بنتأكد إن التاجر و المدينة موجودين فعلا في الداتابيز
    const [traderRows] = await pool.execute(
        'SELECT COUNT(*) AS n FROM traders WHERE id = ?',
        [traderId]
    );
    if (Number(traderRows[0].n) === 0) {
        return jsonFail(res, 'التاجر ده مش موجود');
    }

    const [cityRows] = await pool.execute(
        'SELECT COUNT(*) AS n FROM cities WHERE id = ?',
        [cityId]
    );
    if (Number(cityRows[0].n) === 0) {
        return jsonFail(res, 'المدينة دي مش موجودة');
    }

    // 4) بنكوّن رقم الطلب: ORD-2026-0007 (رقم متسلسل)
    const [maxRows] = await pool.query(
        'SELECT COALESCE(MAX(id), 0) + 1 AS next_id FROM orders'
    );
    const next = Number(maxRows[0].next_id);
    const orderNo = 'ORD-' + new Date().getFullYear() + '-' + String(next).padStart(4, '0');

    // 5) الإدخال (INSERT) - برضه بـ ? عشان الأمان
    const [result] = await pool.execute(
        `INSERT INTO orders (order_no, trader_id, city_id, customer_name, phone, order_cost, status)
         VALUES (?, ?, ?, ?, ?, ?, ?)`,
        [orderNo, traderId, cityId, customer, phone, cost, 'new']
    );

    // 6) بنرجع الطلب اللي اتضاف (عشان الجافاسكريبت يعرضه)
    const [rows] = await pool.execute('SELECT * FROM orders WHERE id = ?', [result.insertId]);

    jsonOut(res, { ok: true, order: rows[0] });
}

/* ------------------------------------------------------------
   8) التوجيه: نشوف الـ action و ننادي الدالة المناسبة
   زي switch اللي كانت في آخر api.php بالظبط.
   ------------------------------------------------------------ */
app.all('/api', async (req, res) => {
    const action = String(req.query.action || '');

    try {
        switch (action) {
            case 'login':        return await doLogin(req, res);
            case 'logout':       return await doLogout(req, res);
            case 'me':           return doMe(req, res);
            case 'list_orders':  return await doListOrders(req, res);
            case 'list_traders': return await doListTraders(req, res);
            case 'list_cities':  return await doListCities(req, res);
            case 'create_order': return await doCreateOrder(req, res);
            default:
                return jsonFail(res, 'عملية غير معروفة: ' + action, 404);
        }
    } catch (err) {
        // أي خطأ غير متوقع (الداتابيز مقفولة مثلا) بيطلع رسالة مفهومة
        jsonFail(res, 'مشكلة في السيرفر: ' + err.message, 500);
    }
});

/* ------------------------------------------------------------
   9) الصفحة نفسها
   express.static بيقدّم أي ملف جوه فولدر frontend:
   index.html و style.css و app.js.
   ------------------------------------------------------------ */
app.use(express.static(path.join(__dirname, 'frontend')));

app.get('/', (req, res) => {
    res.sendFile(path.join(__dirname, 'frontend', 'index.html'));
});

/* ------------------------------------------------------------
   10) التشغيل
   سطر واحد، و بعدها افتح http://localhost:3000
   ------------------------------------------------------------ */
const PORT = 3000;

app.listen(PORT, () => {
    console.log('AL-ARABI شغال على http://localhost:' + PORT);
    console.log('الداتابيز: ' + DB.database + ' على ' + DB.host + ':' + DB.port);
});
