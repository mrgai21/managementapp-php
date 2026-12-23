/**
 * ============================================================
 *  Shipping Company - ملف السيرفر الوحيد (Node.js + Express)
 *
 *  ده نفس ملف api.php بالظبط، بس بالجافاسكريبت. نفس العمليات
 *  الثمانية، و نفس شكل الرد، و نفس الجلسة. الفرق الوحيد إن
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
 *      /api?action=dashboard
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

/* ------------------------------------------------------------
   أدوات الفلاتر (شاشة الطلبات)
   ------------------------------------------------------------ */

// قيم الحالة الخمسة بتتقري من الداتابيز نفسها (نوع العمود ENUM)
// مش مكتوبة هنا، عشان لو الحالات اتغيرت في schema.sql تفضل متطابقة.
let statusValuesCache = null;
async function getStatusValues() {
    if (statusValuesCache) return statusValuesCache;

    const [rows] = await pool.execute(
        `SELECT COLUMN_TYPE AS column_type
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = ?
           AND TABLE_NAME   = 'orders'
           AND COLUMN_NAME  = 'status'`,
        [DB.database]
    );

    const type = rows[0] ? String(rows[0].column_type) : '';
    const match = type.match(/^enum\((.*)\)$/i);
    statusValuesCache = match
        ? match[1].split(',').map((value) => value.trim().replace(/^'|'$/g, ''))
        : [];
    return statusValuesCache;
}

// بنهرّب رموز LIKE (% و _ و \) عشان البحث عن رقم الطلب يبقى نص عادي
function likeEscape(value) {
    return String(value).replace(/[\\%_]/g, (ch) => '\\' + ch);
}

/** بيقرا الفلاتر من الـ query string و ينضفها (مفيش أي SQL هنا). */
function readOrderFilters(req) {
    const query = req.query || {};
    const pick = (name) => String(query[name] ?? '').trim();

    const filters = { trader_id: 0, city_id: 0, status: '', date_from: '', date_to: '', q: '' };

    const traderId = Number(pick('trader_id'));
    if (Number.isInteger(traderId) && traderId > 0) filters.trader_id = traderId;

    const cityId = Number(pick('city_id'));
    if (Number.isInteger(cityId) && cityId > 0) filters.city_id = cityId;

    // التاريخ لازم يكون بالشكل YYYY-MM-DD، غير كده بنتجاهله
    const dateRe = /^\d{4}-\d{2}-\d{2}$/;
    const from = pick('date_from');
    const to = pick('date_to');
    if (dateRe.test(from)) filters.date_from = from;
    if (dateRe.test(to)) filters.date_to = to;

    filters.status = pick('status');
    filters.q = pick('q');

    return filters;
}

/** action=list_orders : الطلبات مع اسم التاجر و المدينة، مع الفلاتر. */
async function doListOrders(req, res) {
    if (!requireLogin(req, res)) return;

    const filters = readOrderFilters(req);

    // الحالة لازم تكون واحدة من قيم الـ ENUM اللي في الداتابيز
    if (filters.status !== '') {
        const statuses = await getStatusValues();
        if (!statuses.includes(filters.status)) {
            return jsonFail(res, 'حالة غير معروفة: ' + filters.status);
        }
    }

    // بنبني الـ WHERE من شروط ثابتة، و القيم كلها بتتبعت
    // كـ parameters (?) ، مفيش أي قيمة بتتحط في نص الـ SQL.
    const where = [];
    const params = [];

    if (filters.trader_id) { where.push('o.trader_id = ?'); params.push(filters.trader_id); }
    if (filters.city_id)   { where.push('o.city_id = ?');   params.push(filters.city_id); }
    if (filters.status)    { where.push('o.status = ?');    params.push(filters.status); }

    // "من تاريخ" بيبدأ من أول اليوم، و "إلى تاريخ" بيشمل اليوم كله
    if (filters.date_from) {
        where.push('o.created_at >= ?');
        params.push(filters.date_from + ' 00:00:00');
    }
    if (filters.date_to) {
        where.push('o.created_at < DATE_ADD(?, INTERVAL 1 DAY)');
        params.push(filters.date_to + ' 00:00:00');
    }

    if (filters.q) {
        where.push('o.order_no LIKE ?');
        params.push('%' + likeEscape(filters.q) + '%');
    }

    // JOIN بمعنى: هات مع كل طلب اسم التاجر و اسم المدينة
    // من الجداول التانية بدل ما نروح نجيبهم في طلب تاني
    //
    // اسم التاجر بييجي من جدول traders عن طريق trader_id، مش متخزن
    // في الطلب نفسه (مفيش اسم عميل خلاص).
    // و shipping_cost و total_cost مش بنحسبهم هنا خالص: الداتابيز
    // بتحسبهم في أعمدة محسوبة، فبنقراهم زي أي عمود عادي.
    const sql = `SELECT o.id, o.order_no, o.trader_id,
                        o.goods_cost, o.shipping_cost, o.total_cost,
                        o.status, o.created_at,
                        t.name  AS trader_name,
                        t.phone AS trader_phone,
                        c.name  AS city_name
                 FROM orders o
                 JOIN traders t ON t.id = o.trader_id
                 JOIN cities  c ON c.id = o.city_id
                 ${where.length ? 'WHERE ' + where.join('\n                   AND ') : ''}
                 ORDER BY o.id DESC`;

    const [orders] = await pool.execute(sql, params);

    // إجمالي كل الطلبات (من غير فلاتر) عشان سطر العدد
    const [totalRows] = await pool.query('SELECT COUNT(*) AS total FROM orders');

    jsonOut(res, {
        ok: true,
        orders,
        count: orders.length,
        total: Number(totalRows[0].total),
        filters,
    });
}

/** action=filter_options : خيارات الفلاتر كلها من الداتابيز في طلب واحد. */
async function doFilterOptions(req, res) {
    if (!requireLogin(req, res)) return;

    const [traders] = await pool.query('SELECT id, name FROM traders ORDER BY name');
    const [cities] = await pool.query('SELECT id, name FROM cities ORDER BY name');
    const statuses = await getStatusValues();

    jsonOut(res, { ok: true, traders, cities, statuses });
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
    //    لاحظ: مفيش اسم عميل و لا تليفون عميل. التاجر هو الطرف
    //    التاني في الطلب (شركة الشحن هي الحلقة اللي بينهم)، و
    //    تليفونه موجود في جدول traders.
    //    و بناخد تكلفة البضاعة بس: الشحن و الإجمالي الداتابيز
    //    هي اللي بتحسبهم.
    const traderId = Number(field(req, 'trader_id'));
    const cityId = Number(field(req, 'city_id'));
    const goodsRaw = field(req, 'goods_cost');

    // 2) التحقق: البيانات الناقصة بترجع برسالة مفهومة
    if (!(traderId > 0) || !(cityId > 0)) {
        return jsonFail(res, 'اختار التاجر و المدينة');
    }
    if (goodsRaw === '' || !Number.isFinite(Number(goodsRaw))) {
        return jsonFail(res, 'اكتب تكلفة البضاعة بالأرقام');
    }
    const goodsCost = Number(goodsRaw);
    if (goodsCost < 0) {
        return jsonFail(res, 'تكلفة البضاعة مينفعش تكون بالسالب');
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
    //    بنبعت 5 أعمدة بس. shipping_cost و total_cost أعمدة محسوبة،
    //    و لو حاولت تكتب فيهم MySQL بيرفض، و ده مقصود: الداتابيز
    //    هي الوحيدة اللي بتحسبهم.
    const [result] = await pool.execute(
        `INSERT INTO orders (order_no, trader_id, city_id, goods_cost, status)
         VALUES (?, ?, ?, ?, ?)`,
        [orderNo, traderId, cityId, goodsCost, 'new']
    );

    // 6) بنرجع الطلب اللي اتضاف (عشان الجافاسكريبت يعرضه)
    //    و بنقرا الشحن و الإجمالي من الداتابيز زي ما هي محسوبين.
    const [rows] = await pool.execute(
        `SELECT o.id, o.order_no, o.trader_id,
                o.goods_cost, o.shipping_cost, o.total_cost,
                o.status, o.created_at,
                t.name  AS trader_name,
                t.phone AS trader_phone,
                c.name  AS city_name
         FROM orders o
         JOIN traders t ON t.id = o.trader_id
         JOIN cities  c ON c.id = o.city_id
         WHERE o.id = ?`,
        [result.insertId]
    );

    jsonOut(res, { ok: true, order: rows[0] });
}

/** action=dashboard : كل أرقام لوحة الإحصائيات في رد واحد.
 *
 *  ليه رد واحد؟ عشان الصفحة تعمل request واحد بس بدل ستة.
 *  و ليه الحساب هنا في SQL؟ عشان الداتابيز هي اللي بتجمع (SUM)
 *  و بتقسّم (GROUP BY)، فالصفحة بتستقبل الأرقام جاهزة و بتعرضها
 *  زي ما هي، من غير أي حساب في الجافاسكريبت.
 *
 *  ملحوظة: الشحن و الإجمالي أعمدة محسوبة، فـ SUM(total_cost)
 *  بيجمع الأرقام اللي الداتابيز حسبتها وقت الإدخال.
 */
async function doDashboard(req, res) {
    if (!requireLogin(req, res)) return;

    // (1) الإجماليات: صف واحد فيه العدد و مجموع التلاتة فلوس
    //     COALESCE بتحط صفر بدل NULL لو الجدول فاضي
    const [totals] = await pool.query(
        `SELECT COUNT(*)                        AS orders,
                COALESCE(SUM(goods_cost), 0)    AS goods,
                COALESCE(SUM(shipping_cost), 0) AS shipping,
                COALESCE(SUM(total_cost), 0)    AS total
         FROM orders`
    );

    // (2) حسب الحالة: GROUP BY status معناها صف لكل حالة
    const [byStatus] = await pool.query(
        `SELECT status,
                COUNT(*)           AS orders,
                SUM(goods_cost)    AS goods,
                SUM(shipping_cost) AS shipping,
                SUM(total_cost)    AS total
         FROM orders
         GROUP BY status
         ORDER BY orders DESC, status`
    );

    // (3) حسب التاجر: بنجمع على traders عشان الاسم، و الأعلى الأول
    const [byTrader] = await pool.query(
        `SELECT t.name             AS trader_name,
                COUNT(*)           AS orders,
                SUM(o.goods_cost)    AS goods,
                SUM(o.shipping_cost) AS shipping,
                SUM(o.total_cost)    AS total
         FROM orders o
         JOIN traders t ON t.id = o.trader_id
         GROUP BY t.id, t.name
         ORDER BY total DESC`
    );

    // (4) حسب المدينة: نفس الفكرة بس على cities
    const [byCity] = await pool.query(
        `SELECT c.name             AS city_name,
                COUNT(*)           AS orders,
                SUM(o.goods_cost)    AS goods,
                SUM(o.shipping_cost) AS shipping,
                SUM(o.total_cost)    AS total
         FROM orders o
         JOIN cities c ON c.id = o.city_id
         GROUP BY c.id, c.name
         ORDER BY total DESC`
    );

    // (5) المبيعات بالشهر: DATE_FORMAT بترجع "2026-12" لكل شهر
    //     و ده اللي الشارت بيرسمه (عمود لكل شهر)
    const [byMonth] = await pool.query(
        `SELECT DATE_FORMAT(created_at, '%Y-%m') AS month,
                COUNT(*)           AS orders,
                SUM(goods_cost)    AS goods,
                SUM(shipping_cost) AS shipping,
                SUM(total_cost)    AS total
         FROM orders
         GROUP BY DATE_FORMAT(created_at, '%Y-%m')
         ORDER BY month`
    );

    jsonOut(res, {
        ok: true,
        dashboard: {
            // totals صف واحد بس، فبناخد أول عنصر (rows[0])
            totals: totals[0] || { orders: 0, goods: 0, shipping: 0, total: 0 },
            by_status: byStatus,
            by_trader: byTrader,
            by_city: byCity,
            by_month: byMonth,
        },
    });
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
            case 'filter_options': return await doFilterOptions(req, res);
            case 'list_traders': return await doListTraders(req, res);
            case 'list_cities':  return await doListCities(req, res);
            case 'create_order': return await doCreateOrder(req, res);
            case 'dashboard':    return await doDashboard(req, res);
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
    console.log('Shipping Company running at http://localhost:' + PORT);
    console.log('الداتابيز: ' + DB.database + ' على ' + DB.host + ':' + DB.port);
});
