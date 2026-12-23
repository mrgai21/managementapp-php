/* ============================================================
   AL-ARABI - ملف الجافاسكريبت الوحيد
   وظيفته 3 حاجات بس:
     1) يكلم الـ API (سيرفر Node.js) و يجيب البيانات
     2) يحط البيانات في الجدول
     3) يبعت الطلب الجديد لما تدوس "حفظ"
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

    // بنجهز الطلب: الرابط + النوع + البيانات
    const res = await fetch(API + '?action=' + action, {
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
const STATUS = {
    new:       { label: 'جديد',    css: 'badge-info' },
    pending:   { label: 'مؤكد',    css: 'badge-warn' },
    shipping:  { label: 'في الطريق', css: 'badge-blue' },
    delivered: { label: 'تم التسليم', css: 'badge-ok' },
    cancelled: { label: 'ملغي',    css: 'badge-danger' },
};

function badge(status) {
    const s = STATUS[status] || { label: status, css: 'badge-info' };
    return '<span class="badge ' + s.css + '">' + esc(s.label) + '</span>';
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

/* ---------- 5) تحميل الطلبات و رسمها في الجدول ---------- */
async function loadOrders() {
    const tbody = $('orders-body');

    try {
        const data = await api('list_orders');   // GET /api?action=list_orders

        // لو مفيش طلبات، بنكتب سطر واحد في نص الجدول
        if (data.orders.length === 0) {
            tbody.innerHTML = '<tr><td class="empty-row" colspan="8">مفيش طلبات لسه</td></tr>';
            $('orders-count').textContent = '';
            return;
        }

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

        // عدد الطلبات في رأس البانل
        $('orders-count').textContent = data.orders.length + ' طلب';
    } catch (err) {
        // لو السيرفر وقع أو الداتابيز مش متوصلة
        tbody.innerHTML = '<tr><td class="empty-row" colspan="8">' + esc(err.message) + '</td></tr>';
    }
}

/* ---------- 6) تعبئة الاختيارين (التجار و المدن) ---------- */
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

/* ---------- 7) المودال: فتح و قفل ---------- */
function openModal() {
    $('order-error').hidden = true;     // ننضف رسالة الخطأ القديمة
    $('order-form').reset();            // ننضف الخانات
    $('order-modal').classList.add('open');
    $('goods_cost').focus();
}

function closeModal() {
    $('order-modal').classList.remove('open');
}

/* ---------- 8) حفظ الطلب الجديد ---------- */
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

/* ---------- 9) تسجيل الدخول ---------- */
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

/* ---------- 10) تسجيل الخروج ---------- */
async function logout() {
    try { await api('logout', { method: 'POST' }); } catch (e) { /* الكوكي ممكن تكون راحت */ }
    showLogin();
}

/* ---------- 11) البداية ----------
   أول ما الصفحة تفتح: نسأل السيرفر "مين أنا؟"
   لو فيه جلسة مفتوحة، بندخل على طول. لو لأ، بنعرض شاشة الدخول. */
async function start() {
    try {
        const data = await api('me');   // GET /api?action=me
        showApp(data.user);
        await fillSelects();
        await loadOrders();
    } catch (e) {
        showLogin();                    // مفيش جلسة
    }
}

/* ---------- 12) ربط الأزرار بالدوال ---------- */
$('login-form').addEventListener('submit', login);
$('order-form').addEventListener('submit', saveOrder);
$('btn-new-order').addEventListener('click', openModal);
$('btn-close-modal').addEventListener('click', closeModal);
$('btn-cancel-modal').addEventListener('click', closeModal);
$('btn-logout').addEventListener('click', logout);

// أي دوسة على الخلفية الغامقة بتقفل المودال
$('order-modal').addEventListener('click', (event) => {
    if (event.target === $('order-modal')) closeModal();
});

// وأخيرًا: نشغل الصفحة
start();
