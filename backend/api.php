<?php
/**
 * ============================================================
 *  AL-ARABI - ملف الـ API الوحيد
 *
 *  كل حاجة في المشروع بتتنادى من الملف ده، و بنغير العملية
 *  بالـ query string، مثلا:
 *      api.php?action=login
 *      api.php?action=list_orders
 *      api.php?action=create_order
 *
 *  و الرد دايمًا JSON بالشكل ده:
 *      نجاح : { "ok": true,  ... بيانات }
 *      خطأ  : { "ok": false, "error": "السبب" }
 * ============================================================
 */

declare(strict_types=1);

/* ------------------------------------------------------------
   1) إعدادات الداتابيز
   نفس البيانات الافتراضية لـ MySQL في XAMPP:
   المستخدم root و مفيش باسورد.
   ------------------------------------------------------------ */
$DB = [
    'dsn'      => 'mysql:host=127.0.0.1;dbname=alarabi_small;charset=utf8mb4',
    'user'     => 'root',
    'password' => '',
];

/* ------------------------------------------------------------
   2) الاتصال بالداتابيز
   الدالة دي بتفتح الاتصال مرة واحدة بس (static) و بتعيد تستخدمه.
   ------------------------------------------------------------ */
function db(): PDO
{
    static $pdo = null;                 // محفوظ بعد أول مرة
    if ($pdo === null) {
        global $DB;                     // عشان نشوف الإعدادات اللي فوق
        $pdo = new PDO($DB['dsn'], $DB['user'], $DB['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // أي غلط يبقى exception
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,        // النتيجة تبقى array
        ]);
    }
    return $pdo;
}

/* ------------------------------------------------------------
   3) أدوات الرد
   ------------------------------------------------------------ */

/** بيطبع JSON و يوقف السكربت. */
function json_out(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);  // عشان العربي يطلع زي ما هو
    exit;
}

/** بيطبع رسالة خطأ و يوقف السكربت. */
function json_fail(string $message, int $status = 400): void
{
    http_response_code($status);
    json_out(['ok' => false, 'error' => $message]);
}

/** بيقرأ البيانات اللي الجافاسكريبت بعتها (JSON) أو الفورم العادي. */
function body(): array
{
    static $data = null;                              // بنقراها مرة واحدة بس
    if ($data === null) {
        $raw  = file_get_contents('php://input');     // النص الخام اللي جوه الطلب
        $json = json_decode($raw ?: '', true);        // نحوله لـ array
        $data = is_array($json) ? $json : $_POST;     // لو مش JSON نستخدم $_POST
    }
    return $data;
}

/** بياخد قيمة من الـ body كنص نضيف. */
function field(string $name, string $default = ''): string
{
    $data = body();
    return trim((string) ($data[$name] ?? $default));
}

/** لو مفيش جلسة: 401 و خلاص. */
function require_login(): array
{
    if (empty($_SESSION['user'])) {
        json_fail('لازم تسجل دخول الأول', 401);
    }
    return $_SESSION['user'];
}

/* ------------------------------------------------------------
   4) الجلسة (session)
   الجلسة هي اللي بتخلي السيرفر يفتكر إنك دخلت،
   و الكوكي بتاعتها بتتبعت تلقائي مع كل طلب من نفس الموقع.
   ------------------------------------------------------------ */
session_set_cookie_params([
    'path'     => '/',        // متاحة لكل الصفحات
    'httponly' => true,       // الجافاسكريبت ميقدرش يقراها
    'samesite' => 'Lax',
]);
session_start();

/* ------------------------------------------------------------
   5) العمليات: كل عملية في دالة صغيرة
   ------------------------------------------------------------ */

/** action=login : بنقارن الباسورد بالمتشفر و نفتح جلسة. */
function do_login(): void
{
    $email    = field('email');
    $password = field('password');

    if ($email === '' || $password === '') {
        json_fail('اكتب الإيميل و الباسورد');
    }

    // بنجيب المستخدم بالإيميل (الـ ? بتمنع SQL injection)
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // password_verify بتقارن الباسورد العادي بالهاش المخزون
    if (!$user || !password_verify($password, $user['password_hash'])) {
        json_fail('الإيميل أو الباسورد غلط', 401);
    }

    // بنغير رقم الجلسة بعد الدخول (حماية من session fixation)
    session_regenerate_id(true);

    // بنحفظ اللي محتاجينه بس، مش الباسورد
    $_SESSION['user'] = [
        'id'    => (int) $user['id'],
        'name'  => $user['name'],
        'email' => $user['email'],
        'role'  => $user['role'],
    ];

    json_out(['ok' => true, 'user' => $_SESSION['user']]);
}

/** action=logout : بنمسح الجلسة. */
function do_logout(): void
{
    $_SESSION = [];
    session_destroy();
    json_out(['ok' => true]);
}

/** action=me : مين اللي فاتح الصفحة دلوقتي؟ */
function do_me(): void
{
    json_out(['ok' => true, 'user' => require_login()]);
}

/** action=list_orders : كل الطلبات مع اسم التاجر و اسم المدينة. */
function do_list_orders(): void
{
    require_login();

    // JOIN بمعنى: هات مع كل طلب اسم التاجر و اسم المدينة
    // من الجداول التانية بدل ما نروح نجيبهم في طلب تاني
    $sql = 'SELECT o.id, o.order_no, o.customer_name, o.phone,
                   o.order_cost, o.status, o.created_at,
                   t.name AS trader_name,
                   c.name AS city_name
            FROM orders o
            JOIN traders t ON t.id = o.trader_id
            JOIN cities  c ON c.id = o.city_id
            ORDER BY o.id DESC';

    $orders = db()->query($sql)->fetchAll();
    json_out(['ok' => true, 'orders' => $orders]);
}

/** action=list_traders : أسماء التجار للاختيار في المودال. */
function do_list_traders(): void
{
    require_login();
    $rows = db()->query('SELECT id, name FROM traders ORDER BY name')->fetchAll();
    json_out(['ok' => true, 'traders' => $rows]);
}

/** action=list_cities : أسماء المدن للاختيار في المودال. */
function do_list_cities(): void
{
    require_login();
    $rows = db()->query('SELECT id, name FROM cities ORDER BY name')->fetchAll();
    json_out(['ok' => true, 'cities' => $rows]);
}

/** action=create_order : إضافة طلب جديد. */
function do_create_order(): void
{
    require_login();

    // 1) بناخد القيم و ننضفها
    $customer = field('customer_name');
    $phone    = field('phone');
    $traderId = (int) field('trader_id');
    $cityId   = (int) field('city_id');
    $cost     = (float) field('order_cost');

    // 2) التحقق: البيانات الناقصة بترجع برسالة مفهومة
    if ($customer === '' || $phone === '') {
        json_fail('اسم العميل و التليفون مطلوبين');
    }
    if ($traderId <= 0 || $cityId <= 0) {
        json_fail('اختار التاجر و المدينة');
    }
    if ($cost < 0) {
        json_fail('تكلفة الطلب مينفعش تكون بالسالب');
    }

    // 3) بنتأكد إن التاجر و المدينة موجودين فعلا في الداتابيز
    $check = db()->prepare('SELECT COUNT(*) FROM traders WHERE id = ?');
    $check->execute([$traderId]);
    if ((int) $check->fetchColumn() === 0) {
        json_fail('التاجر ده مش موجود');
    }

    $check = db()->prepare('SELECT COUNT(*) FROM cities WHERE id = ?');
    $check->execute([$cityId]);
    if ((int) $check->fetchColumn() === 0) {
        json_fail('المدينة دي مش موجودة');
    }

    // 4) بنكوّن رقم الطلب: ORD-2026-0007 (رقم متسلسل)
    $next    = (int) db()->query('SELECT COALESCE(MAX(id), 0) + 1 FROM orders')->fetchColumn();
    $orderNo = 'ORD-' . date('Y') . '-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);

    // 5) الإدخال (INSERT) - برضه بـ ? عشان الأمان
    $stmt = db()->prepare(
        'INSERT INTO orders (order_no, trader_id, city_id, customer_name, phone, order_cost, status)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$orderNo, $traderId, $cityId, $customer, $phone, $cost, 'new']);

    // 6) بنرجع الطلب اللي اتضاف (عشان الجافاسكريبت يعرضه)
    $id   = (int) db()->lastInsertId();
    $stmt = db()->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$id]);

    json_out(['ok' => true, 'order' => $stmt->fetch()]);
}

/* ------------------------------------------------------------
   6) التوجيه: نشوف الـ action و ننادي الدالة المناسبة
   ------------------------------------------------------------ */
$action = (string) ($_GET['action'] ?? '');

try {
    switch ($action) {
        case 'login':        do_login();        break;
        case 'logout':       do_logout();       break;
        case 'me':           do_me();           break;
        case 'list_orders':  do_list_orders();  break;
        case 'list_traders': do_list_traders(); break;
        case 'list_cities':  do_list_cities();  break;
        case 'create_order': do_create_order(); break;
        default:
            json_fail('عملية غير معروفة: ' . $action, 404);
    }
} catch (Throwable $e) {
    // أي خطأ غير متوقع (الداتابيز مقفولة مثلا) بيطلع رسالة مفهومة
    json_fail('مشكلة في السيرفر: ' . $e->getMessage(), 500);
}
