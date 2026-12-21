<?php
/**
 * Shared page layout: sidebar, top bar, content.
 * A page sets $title and $pageKey, captures its body into $content, then
 * includes this file.
 */

$user = current_user();
$allowed = allowed_pages();

$navGroups = [
    'Main' => ['dashboard'],
    'Orders management' => ['orders'],
    'User management' => ['traders', 'deliveries', 'employees'],
    'System' => ['cities', 'regions', 'trader_view', 'permissions', 'settings'],
    'Finance' => ['reports'],
];

$icons = [
    'dashboard'   => '<path d="M3 13h4v8H3zM10 3h4v18h-4zM17 9h4v12h-4z"/>',
    'orders'      => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M3 8l9 5 9-5M12 13v8" fill="none" stroke="currentColor" stroke-width="1.8"/>',
    'traders'     => '<path d="M4 9h16l-1.5 11h-13z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8 9V6a4 4 0 018 0v3" fill="none" stroke="currentColor" stroke-width="1.8"/>',
    'deliveries'  => '<path d="M3 7h11v9H3z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M14 10h4l3 3v3h-7z" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="7" cy="18" r="1.8" fill="currentColor"/><circle cx="17.5" cy="18" r="1.8" fill="currentColor"/>',
    'employees'   => '<circle cx="9" cy="8" r="3.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M16 11a3 3 0 100-6M18 20c0-2.2-.8-4.2-2-5.6" fill="none" stroke="currentColor" stroke-width="1.8"/>',
    'cities'      => '<path d="M4 21V7l7-4v18M11 21V10l9 4v7" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M7 10v1M7 14v1M15 15v1M18 16v1" stroke="currentColor" stroke-width="2"/>',
    'regions'     => '<path d="M9 4l6 2 6-2v14l-6 2-6-2-6 2V6z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M9 4v14M15 6v14" stroke="currentColor" stroke-width="1.8"/>',
    'trader_view' => '<path d="M4 10l1.5-6h13L20 10" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M5 10v10h14V10" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M9 20v-5h6v5" fill="none" stroke="currentColor" stroke-width="1.8"/>',
    'reports'     => '<path d="M4 20V4M4 20h16" stroke="currentColor" stroke-width="1.8"/><path d="M8 17V11M12 17V7M16 17v-4" stroke="currentColor" stroke-width="2.4"/>',
    'permissions' => '<path d="M12 3l8 3v6c0 5-3.4 8.3-8 9.5C7.4 20.3 4 17 4 12V6z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M9 12l2.2 2.2L15.5 10" fill="none" stroke="currentColor" stroke-width="1.8"/>',
    'settings'    => '<circle cx="12" cy="12" r="3.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 3v2.4M12 18.6V21M4.2 7.5l2 1.2M17.8 15.3l2 1.2M4.2 16.5l2-1.2M17.8 8.7l2-1.2" stroke="currentColor" stroke-width="1.8"/>',
];

function nav_icon(string $key, array $icons): string
{
    $path = $icons[$key] ?? '<circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.8"/>';
    return '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' . $path . '</svg>';
}
?>
<!DOCTYPE html>
<html lang="en" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf" content="<?= e(csrf_token()) ?>">
    <title><?= e($title ?? 'Dashboard') ?> &middot; <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-mark"><?= e(APP_INITIALS) ?></div>
            <div class="brand-text">
                <strong><?= e(APP_SHORT) ?></strong>
                <span>Shipment System</span>
            </div>
        </div>

        <div class="nav-scroll">
            <?php foreach ($navGroups as $group => $keys): ?>
                <?php
                $visible = array_filter($keys, fn ($k) => isset($allowed[$k]));
                if (!$visible) {
                    continue;
                }
                ?>
                <div class="nav-section"><?= e($group) ?></div>
                <?php foreach ($visible as $key): ?>
                    <a class="nav-item <?= ($pageKey ?? '') === $key ? 'active' : '' ?>" href="<?= e(page_url($key)) ?>">
                        <span class="ico"><?= nav_icon($key, $icons) ?></span>
                        <span><?= e(PERMISSION_PAGES[$key]) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>

        <div class="sidebar-footer">
            <span class="label">Account type</span>
            <span class="role-chip"><?= e(ucfirst($user['role'])) ?></span>
            <a class="btn btn-ghost btn-sm" href="logout.php">Log out</a>
        </div>
    </aside>

    <header class="topbar">
        <div class="topbar-title"><?= e($title ?? 'Dashboard') ?></div>
        <div class="topbar-search">
            <span class="icon">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>
                </svg>
            </span>
            <input type="search" id="global-search" placeholder="Search orders, traders, customers" autocomplete="off">
        </div>
        <div class="topbar-right">
            <div class="profile">
                <div class="avatar"><?= e(mb_substr($user['name'], 0, 1)) ?></div>
                <div>
                    <div class="profile-name"><?= e($user['name']) ?></div>
                    <div class="profile-role"><?= e(ucfirst($user['role'])) ?></div>
                </div>
            </div>
        </div>
    </header>

    <main class="app-body">
        <?= $content ?? '' ?>
    </main>
</div>

<div class="modal-backdrop" id="ar-modal">
    <div class="modal">
        <div class="modal-head">
            <div class="modal-title" id="ar-modal-title">Details</div>
            <button type="button" class="modal-close" data-close>&times;</button>
        </div>
        <div class="modal-body" id="ar-modal-body"></div>
        <div class="modal-foot" id="ar-modal-foot"></div>
    </div>
</div>

<script src="assets/js/app.js"></script>
<script>
(function () {
    const box = document.getElementById('global-search');
    if (!box) return;
    box.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter') return;
        const value = box.value.trim();
        if (value === '') return;
        window.location = 'orders.php?q=' + encodeURIComponent(value);
    });
})();
</script>
<?= $pageScript ?? '' ?>
</body>
</html>
