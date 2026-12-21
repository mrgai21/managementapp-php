<?php
/** Shown when the signed-in role is not allowed to open a screen. */
$user = current_user();
?>
<!DOCTYPE html>
<html lang="en" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Not allowed &middot; <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<div class="login-page">
    <div class="login-card">
        <h1 class="login-title">Not allowed</h1>
        <p class="login-sub" style="margin-top:8px">
            Your account type (<strong><?= e($user['role'] ?? 'guest') ?></strong>) cannot open this screen.
        </p>
        <div style="margin-top:20px; display:flex; gap:10px">
            <a class="btn btn-blue" href="<?= e(home_page_for($user['role'] ?? 'admin')) ?>">Go to my home page</a>
            <a class="btn btn-ghost" href="logout.php">Log out</a>
        </div>
    </div>
</div>
</body>
</html>
