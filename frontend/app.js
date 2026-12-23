/* ============================================================
   Shipping Company - ملف الجافاسكريبت الوحيد
   وظيفته 4 حاجات بس:
     1) يكلم الـ API (سيرفر Node.js) و يجيب البيانات
     2) يحط البيانات في الجدول
     3) يبعت الطلب الجديد لما تدوس "حفظ"
     4) يرسم لوحة الإحصائيات (نفس الصفحة، شاشة تانية)
   مفيش أي مكتبة خارجية و مفيش build step.
   ============================================================ */

/* ---------- 1) عنوان الـ API ----------
   لاحظ: ملف واحد بس، و بنغير العملية بالـ ?action=
   و ده مسار نسبي: الصفحة و الـ API على نفس السيرفر
   مثلا: /api?action=list_orders */
const API = '/api';

/* ---------- 2) دالة واحدة بتكلم السيرفر ----------
   action = اسم العملية (login / list_orders / create_order ...)
   options = لو عايزين نبعت بيانات (method + body) */
async function api(action, options = {}) {

    // بنجهز الرابط: اسم العملية + أي فلاتر (params) كـ query string
    const url = new URL(API, window.location.origin);
    url.searchParams.set('action', action);
    Object.entries(options.params || {}).forEach(([name, value]) => {
        if (value !== '' && value !== null && value !== undefined) {
            url.searchParams.set(name, value);
        }
    });

    // بنجهز الطلب: الرابط + النوع + البيانات
    const res = await fetch(url.toString(), {
        method: options.method || 'GET',
        credentials: 'same-origin',          // عشان الكوكي بتاع الجلسة يتبعت
        headers: { 'Content-Type': 'application/json' },
        body: options.body ? JSON.stringify(options.body) : undefined,
    });

    // السيرفر بيرجع JSON دايمًا
    const data = await res.json();

    // لو فيه خطأ، بنرميه فوق عشان اللي ندى الدالة يمسكه
    if (!res.ok || data.ok === false) {
        throw new Error(data.error || 'حصل خطأ غير متوقع');
    }

    return data;
}

/* ---------- 3) أدوات صغيرة ---------- */

// اختصار لـ document.getElementById
const $ = (id) => document.getElementById(id);

// بنحمي الصفحة من أي HTML جوه البيانات (اسم تاجر فيه <script> مثلا)
function esc(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

// تنسيق الفلوس: 1250 تبقى 1,250.00
function money(value) {
    return Number(value || 0).toLocaleString('en-US', {
        minimumFractionDigits: 2, maximumFractionDigits: 2,
    });
}

// الحالة تتحول لشارة ملوّنة (نفس ألوان النظام الكبير)
// الحالة: الاسم العربي + اللون. نفس اللون بيتستخدم في تلات أماكن
// عشان الشاشتين يبقوا متفقين:
//   1) شارة الحالة في جدول الطلبات
//   2) شريحة الحالة في الباي شارت
//   3) المربع الصغير في الليجند
const STATUS = {
    new:       { label: 'جديد',      color: 'var(--status-new)' },
    pending:   { label: 'مؤكد',      color: 'var(--status-pending)' },
    shipping:  { label: 'في الطريق', color: 'var(--status-shipping)' },
    delivered: { label: 'تم التسليم', color: 'var(--status-delivered)' },
    cancelled: { label: 'ملغي',      color: 'var(--status-cancelled)' },
};

const STATUS_CHART_COLORS = {
    new: 'var(--status-new)',
    pending: 'var(--status-pending)',
    shipping: 'var(--status-shipping)',
    delivered: 'var(--status-delivered)',
    cancelled: 'var(--status-cancelled)',
};

function badge(status) {
    const s = STATUS[status] || { label: status, color: 'var(--status-new)' };
    return '<span class="badge badge-status" style="--badge-color:' + s.color + '">' +
        esc(s.label) + '</span>';
}

// التاريخ: 2026-12-21 10:00:00 تبقى 21 Dec 2026
function shortDate(value) {
    if (!value) return '-';
    const d = new Date(String(value).replace(' ', 'T'));
    if (isNaN(d)) return esc(value);
    return '<span dir="ltr">' +
        d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) +
        '</span>';
}

/* ---------- 4) التبديل بين شاشة الدخول و شاشة الطلبات ---------- */
function showLogin() {
    $('login-view').hidden = false;   // شاشة الدخول ظاهرة
    $('app-view').hidden = true;      // الشاشة الرئيسية مخفية
}

function showApp(user) {
    $('login-view').hidden = true;
    $('app-view').hidden = false;

    // بيانات المستخدم اللي جاية من action=me
    $('me-name').textContent = user.name;
    $('me-email').textContent = user.email;
    $('me-avatar').textContent = user.name.charAt(0);
    $('me-role-chip').textContent = user.role === 'admin' ? 'مدير' : 'تاجر';

    // تاريخ النهارده في عنوان الصفحة
    $('today').textContent = new Date().toLocaleDateString('ar-EG', {
        weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
    });
}

/* ---------- 5) شريط الفلاتر ----------
   الفلاتر بتتبعت للسيرفر، و السيرفر هو اللي بيعمل الـ WHERE في SQL.
   الصفحة مش بتفلتر أي صف بنفسها، و مفيش أي حاجة تانية بتتبني من الأول. */

// خيارات الفلاتر (تجار، مدن، حالات) كلها بتيجي من الداتابيز في طلب واحد
async function fillFilters() {
    const data = await api('filter_options');

    $('filter-trader').innerHTML = '<option value="">كل التجار</option>' +
        data.traders.map((t) => '<option value="' + t.id + '">' + esc(t.name) + '</option>').join('');

    $('filter-city').innerHTML = '<option value="">كل المدن</option>' +
        data.cities.map((c) => '<option value="' + c.id + '">' + esc(c.name) + '</option>').join('');

    $('filter-status').innerHTML = '<option value="">كل الحالات</option>' +
        data.statuses.map((s) =>
            '<option value="' + esc(s) + '">' + esc((STATUS[s] || { label: s }).label) + '</option>'
        ).join('');
}

// القيم اللي في الشريط دلوقتي
function filterValues() {
    return {
        trader_id: $('filter-trader').value,
        city_id:   $('filter-city').value,
        status:    $('filter-status').value,
        date_from: $('filter-date-from').value,
        date_to:   $('filter-date-to').value,
        q:         $('filter-search').value.trim(),
    };
}

// كام فلتر مفعّل دلوقتي
function activeFilterCount() {
    const values = filterValues();
    return Object.keys(values).filter((key) => values[key] !== '').length;
}

// سطر "ظهر كام طلب من كام"
function renderFilterSummary(data) {
    $('filter-summary').textContent = activeFilterCount() === 0
        ? 'كل الطلبات: ' + data.total
        : 'ظهر ' + data.count + ' من ' + data.total + ' طلب';
}

// تصفير كل الفلاتر و إعادة تحميل الجدول كامل
function resetFilters() {
    $('filter-trader').value = '';
    $('filter-city').value = '';
    $('filter-status').value = '';
    $('filter-date-from').value = '';
    $('filter-date-to').value = '';
    $('filter-search').value = '';
    loadOrders();
}

/* ---------- 5-ب) تحميل الطلبات و رسمها في الجدول ---------- */
async function loadOrders() {
    const tbody = $('orders-body');

    try {
        // GET /api?action=list_orders&trader_id=1&status=delivered ...
        // الفلترة كلها في SQL جوه السيرفر.
        const data = await api('list_orders', { params: filterValues() });

        // لو مفيش طلبات مطابقة، بنكتب سطر واحد في نص الجدول
        if (data.orders.length === 0) {
            tbody.innerHTML = '<tr><td class="empty-row" colspan="8">مفيش طلبات مطابقة</td></tr>';
        } else {
            // بنبني صف HTML لكل طلب
            // لاحظ: الشحن و الإجمالي (o.shipping_cost و o.total_cost) جايين
            // جاهزين من الداتابيز. الصفحة مش بتحسب أي حاجة، بتعرض بس.
            tbody.innerHTML = data.orders.map((o) => `
                <tr>
                    <td>${esc(o.order_no)}</td>
                    <td>${esc(o.trader_name)}</td>
                    <td>${esc(o.city_name)}</td>
                    <td class="num">${money(o.goods_cost)}</td>
                    <td class="num">${money(o.shipping_cost)}</td>
                    <td class="num"><strong>${money(o.total_cost)}</strong></td>
                    <td>${badge(o.status)}</td>
                    <td>${shortDate(o.created_at)}</td>
                </tr>
            `).join('');
        }

        // عدد الطلبات في رأس البانل + سطر عدد الطلبات المطابقة
        $('orders-count').textContent = data.count + ' طلب';
        renderFilterSummary(data);
    } catch (err) {
        // لو السيرفر وقع أو الداتابيز مش متوصلة
        tbody.innerHTML = '<tr><td class="empty-row" colspan="8">' + esc(err.message) + '</td></tr>';
        $('filter-summary').textContent = '';
    }
}

/* ---------- 6) التبديل بين شاشة الطلبات و شاشة الإحصائيات ----------
   الصفحة واحدة، و الشاشتين موجودين فيها. بنخفي واحدة و نظهر التانية
   بالـ hidden، و بنغيّر عنوان الشريط اللي فوق. مفيش صفحة جديدة و لا reload. */
const VIEWS = {
    orders:    { section: 'orders-view',    title: 'الطلبات' },
    dashboard: { section: 'dashboard-view', title: 'الإحصائيات' },
};

async function showView(name) {
    Object.keys(VIEWS).forEach((key) => {
        $(VIEWS[key].section).hidden = (key !== name);
    });

    // اللينك اللي في السايدبار يبقى هو الـ active
    document.querySelectorAll('.nav-item').forEach((link) => {
        link.classList.toggle('active', link.dataset.view === name);
    });

    $('topbar-title').textContent = VIEWS[name].title;

    // الإحصائيات بتتحمّل كل مرة نفتحها، عشان الأرقام تبقى حديثة
    if (name === 'dashboard') await loadDashboard();
}

/* ---------- 7) لوحة الإحصائيات ----------
   طلب واحد بس: /api?action=dashboard
   كل الأرقام جاهزة من الداتابيز (SUM و GROUP BY)، و احنا بنعرضها بس. */

// أسماء الشهور بالعربي عشان الشارت يبقى مقروء
const MONTHS = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو',
                'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

// "2026-12" تبقى "ديسمبر 2026"
function monthLabel(value) {
    const parts = String(value).split('-');
    const index = Number(parts[1]) - 1;
    return (MONTHS[index] || parts[1]) + ' ' + parts[0];
}

// جدول فلوس: نفس الشكل للتجار و المدن (الاسم في أول عمود)
function moneyRows(rows, nameKey) {
    if (rows.length === 0) {
        return '<tr><td class="empty-row" colspan="5">مفيش بيانات لسه</td></tr>';
    }
    return rows.map((row) => `
        <tr>
            <td>${esc(row[nameKey])}</td>
            <td class="num">${row.orders}</td>
            <td class="num">${money(row.goods)}</td>
            <td class="num">${money(row.shipping)}</td>
            <td class="num"><strong>${money(row.total)}</strong></td>
        </tr>
    `).join('');
}

// الشارت: عمود لكل شهر، طوله نسبة من أعلى شهر
function renderChart(rows) {
    const box = $('month-chart');

    if (rows.length === 0) {
        box.innerHTML = '<div class="empty-row">مفيش بيانات لسه</div>';
        return;
    }

    // أعلى إجمالي، عشان نعرف نطول كل عمود. ده رسم بس، مش حساب أرقام.
    const max = Math.max(...rows.map((row) => Number(row.total)));

    box.innerHTML = rows.map((row) => {
        const height = max > 0 ? Math.round((Number(row.total) / max) * 100) : 0;
        return `
            <div class="bar-col">
                <div class="bar-value">${money(row.total)}</div>
                <div class="bar-track"><div class="bar" style="height:${height}%"></div></div>
                <div class="bar-label">${esc(monthLabel(row.month))}</div>
            </div>
        `;
    }).join('');
}

function renderStatusPie(rows) {
    const countsByStatus = new Map();
    (Array.isArray(rows) ? rows : []).forEach((row) => {
        const key = String(row.status || '');
        if (!key) return;
        const count = Math.max(0, Number.parseInt(row.orders, 10) || 0);
        countsByStatus.set(key, count);
    });

    const statuses = Object.keys(STATUS);
    countsByStatus.forEach((_, key) => {
        if (!statuses.includes(key)) statuses.push(key);
    });

    const entries = statuses.map((key) => ({
        key,
        label: (STATUS[key] || { label: key }).label,
        color: STATUS_CHART_COLORS[key] || 'var(--status-new)',
        count: countsByStatus.get(key) || 0,
    }));
    const total = entries.reduce((sum, entry) => sum + entry.count, 0);
    const pie = $('status-pie');
    const legend = $('status-legend');

    if (total === 0) {
        pie.style.background = 'conic-gradient(var(--surface-muted) 0deg 360deg)';
        pie.setAttribute('aria-label', 'لا توجد طلبات');
        legend.innerHTML = entries.map((entry) => `
            <li class="status-legend-item">
                <span class="status-legend-dot" style="--status-color:${entry.color}"></span>
                <span class="status-legend-label">${esc(entry.label)}</span>
                <span class="status-legend-value" dir="ltr">0 · 0.0%</span>
            </li>
        `).join('');
        return;
    }

    // Round to tenths with the largest-remainder method so the displayed values total 100.0%.
    const tenths = entries.map((entry) => Math.floor((entry.count / total) * 1000));
    const fractions = entries.map((entry, index) => ({
        index,
        fraction: (entry.count / total) * 1000 - tenths[index],
    }));
    let remaining = 1000 - tenths.reduce((sum, value) => sum + value, 0);
    fractions.sort((a, b) => b.fraction - a.fraction);
    for (let i = 0; i < remaining; i += 1) tenths[fractions[i].index] += 1;

    let boundary = 0;
    const slices = entries.filter((entry) => entry.count > 0).map((entry) => {
        const start = (boundary / total) * 100;
        boundary += entry.count;
        const end = (boundary / total) * 100;
        return `${entry.color} ${start.toFixed(4)}% ${end.toFixed(4)}%`;
    });
    pie.style.background = `conic-gradient(from -90deg, ${slices.join(', ')})`;
    pie.setAttribute('aria-label', entries
        .filter((entry) => entry.count > 0)
        .map((entry) => `${entry.label}: ${entry.count}`)
        .join(', '));

    legend.innerHTML = entries.map((entry, index) => `
        <li class="status-legend-item">
            <span class="status-legend-dot" style="--status-color:${entry.color}"></span>
            <span class="status-legend-label">${esc(entry.label)}</span>
            <span class="status-legend-value" dir="ltr">${entry.count.toLocaleString('en-US')} · ${(tenths[index] / 10).toFixed(1)}%</span>
        </li>
    `).join('');
}

async function loadDashboard() {
    try {
        const data = await api('dashboard');   // طلب واحد لكل الأرقام
        const d = data.dashboard;

        // الكروت الأربعة اللي فوق
        $('stat-orders').textContent = d.totals.orders;
        $('stat-goods').textContent = money(d.totals.goods);
        $('stat-shipping').textContent = money(d.totals.shipping);
        $('stat-total').textContent = money(d.totals.total);

        // توزيع الحالات: الباي شارت و الليجند بس (الجدول اتشال)
        renderStatusPie(d.by_status);

        // التجار و المدن
        $('trader-body').innerHTML = moneyRows(d.by_trader, 'trader_name');
        $('city-body').innerHTML = moneyRows(d.by_city, 'city_name');

        // الشارت
        renderChart(d.by_month);
    } catch (err) {
        // لو السيرفر وقع أو الداتابيز مش متوصلة
        $('month-chart').innerHTML = '<div class="empty-row">' + esc(err.message) + '</div>';
        $('status-legend').innerHTML = '<li class="status-chart-empty">تعذر تحميل بيانات الحالات</li>';
        $('status-pie').style.background = 'conic-gradient(var(--surface-muted) 0deg 360deg)';
        $('status-pie').setAttribute('aria-label', 'تعذر تحميل بيانات الحالات');
    }
}

/* ---------- 8) تعبئة الاختيارين (التجار و المدن) ---------- */
async function fillSelects() {
    const traders = await api('list_traders');
    $('trader_id').innerHTML = traders.traders
        .map((t) => '<option value="' + t.id + '">' + esc(t.name) + '</option>')
        .join('');

    const cities = await api('list_cities');
    $('city_id').innerHTML = cities.cities
        .map((c) => '<option value="' + c.id + '">' + esc(c.name) + '</option>')
        .join('');
}

/* ---------- 9) المودال: فتح و قفل ---------- */
function openModal() {
    $('order-error').hidden = true;     // ننضف رسالة الخطأ القديمة
    $('order-form').reset();            // ننضف الخانات
    $('order-modal').classList.add('open');
    $('goods_cost').focus();
}

function closeModal() {
    $('order-modal').classList.remove('open');
}

/* ---------- 10) حفظ الطلب الجديد ---------- */
async function saveOrder(event) {
    event.preventDefault();             // نمنع الفورم إنه يعمل refresh للصفحة

    // بنجمع اللي المستخدم كتبه في الخانات
    // بنبعت تكلفة البضاعة بس: الشحن و الإجمالي الداتابيز بتحسبهم.
    const body = {
        trader_id:  Number($('trader_id').value),
        city_id:    Number($('city_id').value),
        goods_cost: Number($('goods_cost').value),
    };

    try {
        // POST /api?action=create_order
        await api('create_order', { method: 'POST', body: body });

        closeModal();       // قفل المودال
        loadOrders();       // نعيد تحميل الجدول عشان الطلب الجديد يظهر
    } catch (err) {
        // نعرض رسالة الخطأ جوه المودال
        $('order-error').textContent = err.message;
        $('order-error').hidden = false;
    }
}

/* ---------- 11) تسجيل الدخول ---------- */
async function login(event) {
    event.preventDefault();

    try {
        // POST /api?action=login
        await api('login', {
            method: 'POST',
            body: { email: $('email').value.trim(), password: $('password').value },
        });

        await start();      // الدخول نجح: نبدأ الشاشة الرئيسية
    } catch (err) {
        $('login-error').textContent = err.message;
        $('login-error').hidden = false;
    }
}

/* ---------- 12) تسجيل الخروج ---------- */
async function logout() {
    try { await api('logout', { method: 'POST' }); } catch (e) { /* الكوكي ممكن تكون راحت */ }
    showLogin();
}

/* ---------- 13) البداية ----------
   أول ما الصفحة تفتح: نسأل السيرفر "مين أنا؟"
   لو فيه جلسة مفتوحة، بندخل على طول. لو لأ، بنعرض شاشة الدخول. */
async function start() {
    try {
        const data = await api('me');   // GET /api?action=me
        showApp(data.user);
        await fillSelects();            // اختيارات مودال "طلب جديد"
        await fillFilters();            // اختيارات شريط الفلاتر
        await loadOrders();
    } catch (e) {
        showLogin();                    // مفيش جلسة
    }
}

/* ---------- 14) ربط الأزرار بالدوال ---------- */
$('login-form').addEventListener('submit', login);
$('order-form').addEventListener('submit', saveOrder);
$('btn-new-order').addEventListener('click', openModal);
$('btn-close-modal').addEventListener('click', closeModal);
$('btn-cancel-modal').addEventListener('click', closeModal);
$('btn-logout').addEventListener('click', logout);

// لينكات السايدبار: تبديل الشاشة من غير ما الصفحة تروح لـ "#"
document.querySelectorAll('.nav-item').forEach((link) => {
    link.addEventListener('click', (event) => {
        event.preventDefault();
        showView(link.dataset.view);
    });
});

// شريط الفلاتر: أي تغيير في قائمة أو تاريخ يعيد تحميل الجدول
['filter-trader', 'filter-city', 'filter-status', 'filter-date-from', 'filter-date-to']
    .forEach((id) => $(id).addEventListener('change', loadOrders));

// البحث برقم الطلب: بنستنى المستخدم يخلص كتابة (300 مللي) قبل ما نسأل السيرفر
let searchTimer = null;
$('filter-search').addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(loadOrders, 300);
});

// زرار "تصفير" بيرجّع كل الفلاتر و الجدول كامل
$('btn-reset-filters').addEventListener('click', resetFilters);

// زرار "تحديث" في لوحة الإحصائيات
$('btn-refresh-dashboard').addEventListener('click', loadDashboard);

// أي دوسة على الخلفية الغامقة بتقفل المودال
$('order-modal').addEventListener('click', (event) => {
    if (event.target === $('order-modal')) closeModal();
});

// وأخيرًا: نشغل الصفحة
start();
