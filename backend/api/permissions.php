<?php
/**
 * Permissions endpoint: the role x page x action matrix.
 *   GET  api/permissions.php?action=matrix
 *   POST api/permissions.php?action=save
 */

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

$action = str_input('action', 'matrix');
$pdo = db();
$roles = ['admin', 'trader', 'delivery'];

if ($action === 'matrix') {
    require_api_perm('permissions', 'view');

    $rows = $pdo->query('SELECT role, page, can_view, can_add, can_edit, can_delete FROM permissions')->fetchAll();

    $matrix = [];
    foreach ($rows as $row) {
        $matrix[$row['role']][$row['page']] = [
            'view'   => (int) $row['can_view'],
            'add'    => (int) $row['can_add'],
            'edit'   => (int) $row['can_edit'],
            'delete' => (int) $row['can_delete'],
        ];
    }

    json_out([
        'ok'    => true,
        'roles' => $roles,
        'pages' => PERMISSION_PAGES,
        'matrix' => $matrix,
    ]);
}

if ($action === 'save') {
    require_api_perm('permissions', 'edit');
    csrf_check();

    $body = json_body();
    $matrix = $body['matrix'] ?? null;
    if (!is_array($matrix)) {
        json_fail('Nothing to save.');
    }

    $pdo->beginTransaction();
    try {
        $del = $pdo->prepare('DELETE FROM permissions WHERE role = ? AND page = ?');
        $ins = $pdo->prepare('INSERT INTO permissions (role, page, can_view, can_add, can_edit, can_delete) VALUES (?,?,?,?,?,?)');

        foreach ($roles as $role) {
            foreach (array_keys(PERMISSION_PAGES) as $page) {
                $cell = $matrix[$role][$page] ?? [];
                $view = !empty($cell['view']) ? 1 : 0;
                $add = !empty($cell['add']) ? 1 : 0;
                $edit = !empty($cell['edit']) ? 1 : 0;
                $delete = !empty($cell['delete']) ? 1 : 0;

                // Never lock the admin role out of the screens that manage access.
                if ($role === 'admin' && in_array($page, ['permissions', 'dashboard'], true)) {
                    $view = 1;
                    $edit = 1;
                }
                // A role that cannot view a page cannot add or edit inside it.
                if (!$view) {
                    $add = 0;
                    $edit = 0;
                    $delete = 0;
                }

                $del->execute([$role, $page]);
                $ins->execute([$role, $page, $view, $add, $edit, $delete]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_fail('Could not save the permissions: ' . $e->getMessage(), 500);
    }

    json_out(['ok' => true, 'message' => 'Permissions saved.']);
}

json_fail('Unknown action.', 404);
