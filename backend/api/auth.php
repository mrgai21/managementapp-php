<?php
/**
 * Session endpoint - the only way in and out.
 *
 *   POST api/auth.php?action=login    {"email":"...","password":"..."}
 *   POST api/auth.php?action=logout
 *   GET  api/auth.php?action=me
 *
 * The session cookie is the credential: the front end never stores a token in
 * JavaScript, so there is nothing in localStorage for a page to leak.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

$action = str_input('action', 'me');

/* ------------------------------------------------------------ login */
if ($action === 'login') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_fail('Use POST to sign in.', 405);
    }

    $email = str_input('email');
    $password = (string) input('password', '');

    if ($email === '' || $password === '') {
        json_fail('Enter your email and password.');
    }

    try {
        $result = auth_attempt($email, $password);
    } catch (Throwable $e) {
        json_fail($e->getMessage(), 500);
    }

    if (!is_array($result)) {
        json_fail($result, 401);
    }

    $home = match ($result['role']) {
        'trader'   => 'trader-view.html',
        'delivery' => 'orders.html',
        default    => 'index.html',
    };

    json_out([
        'ok'   => true,
        'user' => $result,
        'home' => $home,
    ]);
}

/* ------------------------------------------------------------ logout */
if ($action === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_fail('Use POST to sign out.', 405);
    }
    csrf_check();
    auth_logout();
    json_out(['ok' => true]);
}

/* ------------------------------------------------------------ who am I */
if ($action === 'me') {
    $user = current_user();
    if (!$user) {
        json_fail('You are not signed in.', 401);
    }

    $perms = permissions_for($user['role']);
    $pages = [];
    foreach ($perms as $page => $actions) {
        if ($actions['view']) {
            $pages[] = $page;
        }
    }

    $home = match ($user['role']) {
        'trader'   => 'trader-view.html',
        'delivery' => 'orders.html',
        default    => 'index.html',
    };

    json_out([
        'ok'          => true,
        'user'        => $user,
        'permissions' => $perms,
        'pages'       => $pages,
        'labels'      => PERMISSION_PAGES,
        'home'        => $home,
        'csrf'        => csrf_token(),
        'company'     => setting('company_name', APP_NAME),
    ]);
}

json_fail('Unknown action.', 404);
