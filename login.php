<?php
require __DIR__ . '/app/bootstrap.php';

auth_start();

if (is_logged_in()) {
    header('Location: ' . home_page_for(current_user()['role']));
    exit;
}

$error = null;
$setupProblem = null;

try {
    db_ready();
} catch (Throwable $e) {
    $setupProblem = $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$setupProblem) {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Enter your email and password.';
    } else {
        try {
            $result = auth_attempt($email, $password);
            if (is_array($result)) {
                header('Location: ' . home_page_for($result['role']));
                exit;
            }
            $error = $result;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in &middot; <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<div class="login-page">
    <div class="login-card">
        <div class="login-brand">
            <div class="brand-mark"><?= e(APP_INITIALS) ?></div>
            <div>
                <div class="login-title"><?= e(APP_SHORT) ?></div>
                <div class="login-sub">Shipment System</div>
            </div>
        </div>

        <?php if ($setupProblem): ?>
            <div class="alert alert-error">
                <strong>Database not ready.</strong><br>
                <?= e($setupProblem) ?>
            </div>
            <p class="small muted">
                Import <code>database/schema.sql</code> then <code>database/seed.sql</code> in phpMyAdmin,
                and check <code>app/config.php</code>.
            </p>
        <?php else: ?>
            <?php if ($error): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="login.php">
                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required autofocus
                           value="<?= e($_POST['email'] ?? '') ?>" placeholder="admin@alarabi.test">
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required placeholder="••••••••">
                </div>
                <button type="submit" class="btn btn-blue" style="width:100%; justify-content:center">Sign in</button>
            </form>

            <div class="login-hint">
                <strong>Demo accounts</strong><br>
                Admin: <code>admin@alarabi.test</code> / <code>admin123</code><br>
                Trader: <code>trader@alarabi.test</code> / <code>trader123</code><br>
                Delivery: <code>delivery@alarabi.test</code> / <code>delivery123</code>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
