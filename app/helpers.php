<?php
/**
 * Small helpers shared by pages and api endpoints.
 */

declare(strict_types=1);

/** HTML escape. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 1250 -> "1,250.00" */
function money($value): string
{
    return number_format((float) $value, 2, '.', ',');
}

/** Short money for cards: 1250 -> "1,250" */
function money_short($value): string
{
    return number_format((float) $value, 0, '.', ',');
}

/** "2026-12-02 10:15:00" -> "02 Dec 2026" */
function nice_date(?string $value): string
{
    if (!$value) {
        return '-';
    }
    $ts = strtotime($value);
    return $ts ? date('d M Y', $ts) : '-';
}

/** "2026-12-02 10:15:00" -> "02 Dec 2026 10:15" */
function nice_datetime(?string $value): string
{
    if (!$value) {
        return '-';
    }
    $ts = strtotime($value);
    return $ts ? date('d M Y H:i', $ts) : '-';
}

/** Send a JSON response and stop. */
function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Send a JSON error and stop. */
function json_fail(string $message, int $status = 400, array $extra = []): void
{
    json_out(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

/** Decoded JSON request body (the front end always posts JSON). */
function json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/** Read a value from the decoded body or the query string. */
function input(string $key, $default = null)
{
    static $body = null;
    if ($body === null) {
        $body = json_body();
    }
    if (array_key_exists($key, $body)) {
        return $body[$key];
    }
    if (array_key_exists($key, $_POST)) {
        return $_POST[$key];
    }
    if (array_key_exists($key, $_GET)) {
        return $_GET[$key];
    }
    return $default;
}

/** Trimmed string input. */
function str_input(string $key, string $default = ''): string
{
    $value = input($key, $default);
    return is_string($value) ? trim($value) : $default;
}

/** Integer input with bounds. */
function int_input(string $key, int $default = 0, ?int $min = null, ?int $max = null): int
{
    $value = input($key, $default);
    $value = is_numeric($value) ? (int) $value : $default;
    if ($min !== null && $value < $min) {
        $value = $min;
    }
    if ($max !== null && $value > $max) {
        $value = $max;
    }
    return $value;
}

/** Decimal input, rounded to 2 places. */
function dec_input(string $key, float $default = 0.0): float
{
    $value = input($key, $default);
    if (!is_numeric($value)) {
        return $default;
    }
    return round((float) $value, 2);
}

/** One of a fixed list, or the fallback. */
function enum_input(string $key, array $allowed, string $default): string
{
    $value = str_input($key, $default);
    return in_array($value, $allowed, true) ? $value : $default;
}

/** Page number and offset for a list endpoint. */
function page_params(): array
{
    $page = int_input('page', 1, 1);
    $perPage = int_input('per_page', PER_PAGE, 1, 100);
    return [$page, $perPage, ($page - 1) * $perPage];
}

/** Build the paging block returned by list endpoints. */
function paging_block(int $total, int $page, int $perPage): array
{
    return [
        'total'     => $total,
        'page'      => $page,
        'per_page'  => $perPage,
        'last_page' => max(1, (int) ceil($total / $perPage)),
    ];
}

/** CSRF token for this session. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

/** Abort the request when the CSRF token does not match. */
function csrf_check(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? (input('_csrf') ?? '');
    if (!is_string($token) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        json_fail('Your session expired. Refresh the page and try again.', 419);
    }
}

/** Read a settings value (cached for the request). */
function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return $cache[$key] ?? $default;
}

/** Status label shown in the tables. */
function status_label(string $status): string
{
    $labels = [
        'new'       => 'New',
        'pending'   => 'Pending',
        'shipping'  => 'Out for delivery',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'active'    => 'Active',
        'inactive'  => 'Inactive',
    ];
    return $labels[$status] ?? ucfirst($status);
}

/** Status chip class. */
function status_class(string $status): string
{
    $map = [
        'new'       => 'badge-info',
        'pending'   => 'badge-warn',
        'shipping'  => 'badge-blue',
        'delivered' => 'badge-ok',
        'cancelled' => 'badge-danger',
        'active'    => 'badge-ok',
        'inactive'  => 'badge-muted',
    ];
    return $map[$status] ?? 'badge-muted';
}

/** File name of a screen, used by the menu and by redirects. */
function page_url(string $key): string
{
    $map = [
        'dashboard'   => 'index.php',
        'orders'      => 'orders.php',
        'traders'     => 'traders.php',
        'deliveries'  => 'deliveries.php',
        'employees'   => 'employees.php',
        'cities'      => 'cities.php',
        'regions'     => 'regions.php',
        'trader_view' => 'trader-view.php',
        'reports'     => 'reports.php',
        'permissions' => 'permissions.php',
        'settings'    => 'settings.php',
    ];
    return $map[$key] ?? 'index.php';
}
