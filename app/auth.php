<?php
/**
 * Authentication and the permission matrix.
 *
 * Every account (admin, trader, delivery) logs in from the same page and gets
 * the same session. What a role may open and change comes from the
 * `permissions` table, so the Permissions screen really controls access.
 */

declare(strict_types=1);

const PERMISSION_PAGES = [
    'dashboard'   => 'Control Panel',
    'orders'      => 'Orders',
    'traders'     => 'Traders',
    'deliveries'  => 'Delivery Agents',
    'employees'   => 'Employees',
    'cities'      => 'Cities',
    'regions'     => 'Regions',
    'trader_view' => 'Trader View',
    'reports'     => 'Financial Reports',
    'permissions' => 'Permissions',
    'settings'    => 'Settings',
];

function auth_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** The logged-in user row, or null. */
function current_user(): ?array
{
    auth_start();
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

/** Log in with email + password. Returns the user array or an error string. */
function auth_attempt(string $email, string $password)
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return 'Wrong email or password.';
    }
    if ($user['status'] !== 'active') {
        return 'This account is disabled. Ask the administrator to activate it.';
    }

    auth_start();
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'    => (int) $user['id'],
        'name'  => $user['name'],
        'email' => $user['email'],
        'role'  => $user['role'],
    ];
    $_SESSION['csrf'] = bin2hex(random_bytes(16));

    return $_SESSION['user'];
}

function auth_logout(): void
{
    auth_start();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** All permission rows for a role: page => [view, add, edit, delete]. */
function permissions_for(string $role): array
{
    static $cache = [];
    if (isset($cache[$role])) {
        return $cache[$role];
    }

    $stmt = db()->prepare('SELECT page, can_view, can_add, can_edit, can_delete FROM permissions WHERE role = ?');
    $stmt->execute([$role]);

    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['page']] = [
            'view'   => (bool) $row['can_view'],
            'add'    => (bool) $row['can_add'],
            'edit'   => (bool) $row['can_edit'],
            'delete' => (bool) $row['can_delete'],
        ];
    }

    return $cache[$role] = $map;
}

/** Can the logged-in user do $action on $page? */
function can(string $page, string $action = 'view'): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $perms = permissions_for($user['role']);
    return !empty($perms[$page][$action]);
}

/** Pages the logged-in user may open, in menu order. */
function allowed_pages(): array
{
    $allowed = [];
    foreach (PERMISSION_PAGES as $key => $label) {
        if (can($key, 'view')) {
            $allowed[$key] = $label;
        }
    }
    return $allowed;
}

/** Where a role lands after login. */
function home_page_for(string $role): string
{
    if ($role === 'trader') {
        return 'trader-view.php';
    }
    if ($role === 'delivery') {
        return 'orders.php';
    }
    return 'index.php';
}

/** Page guard: bounce to login when the session is gone. */
function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

/** Page guard: 403 page when the role may not open this screen. */
function require_perm(string $page, string $action = 'view'): void
{
    require_login();
    if (!can($page, $action)) {
        http_response_code(403);
        require APP_ROOT . '/app/views/forbidden.php';
        exit;
    }
}

/** API guard: 401/403 as JSON. */
function require_api_perm(string $page, string $action = 'view'): void
{
    if (!is_logged_in()) {
        json_fail('You are not signed in. Refresh the page and sign in again.', 401);
    }
    if (!can($page, $action)) {
        json_fail('Your role is not allowed to do that.', 403);
    }
}

/** The trader row of the logged-in trader (null for other roles). */
function current_trader(): ?array
{
    $user = current_user();
    if (!$user || $user['role'] !== 'trader') {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM traders WHERE user_id = ? LIMIT 1');
    $stmt->execute([$user['id']]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** The agent row of the logged-in delivery agent (null for other roles). */
function current_agent(): ?array
{
    $user = current_user();
    if (!$user || $user['role'] !== 'delivery') {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM delivery_agents WHERE user_id = ? LIMIT 1');
    $stmt->execute([$user['id']]);
    $row = $stmt->fetch();
    return $row ?: null;
}
