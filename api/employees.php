<?php
/**
 * Employees endpoint (office staff: admin logins with a job title).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

$action = str_input('action', 'list');
$pdo = db();

if ($action === 'list') {
    require_api_perm('employees', 'view');

    $q = str_input('q');
    $where = '';
    $params = [];
    if ($q !== '') {
        $where = ' WHERE (u.name LIKE ? OR u.email LIKE ? OR e.job_title LIKE ?)';
        $like = '%' . $q . '%';
        $params = [$like, $like, $like];
    }

    [$page, $perPage, $offset] = page_params();

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM employees e JOIN users u ON u.id = e.user_id' . $where);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sql = 'SELECT e.*, u.name, u.email, u.phone, b.name AS branch_name
            FROM employees e
            JOIN users u ON u.id = e.user_id
            LEFT JOIN branches b ON b.id = e.branch_id'
        . $where
        . ' ORDER BY e.id DESC LIMIT ? OFFSET ?';

    $stmt = $pdo->prepare($sql);
    $i = 1;
    foreach ($params as $p) {
        $stmt->bindValue($i++, $p);
    }
    $stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($i, $offset, PDO::PARAM_INT);
    $stmt->execute();

    json_out([
        'ok'        => true,
        'employees' => $stmt->fetchAll(),
        'paging'    => paging_block($total, $page, $perPage),
    ]);
}

if ($action === 'get') {
    require_api_perm('employees', 'view');
    $id = int_input('id');
    $stmt = $pdo->prepare('SELECT e.*, u.name, u.email, u.phone FROM employees e JOIN users u ON u.id = e.user_id WHERE e.id = ?');
    $stmt->execute([$id]);
    $employee = $stmt->fetch();
    if (!$employee) {
        json_fail('Employee not found.', 404);
    }
    json_out(['ok' => true, 'employee' => $employee]);
}

if ($action === 'save') {
    $id = int_input('id');
    require_api_perm('employees', $id ? 'edit' : 'add');
    csrf_check();

    $name = str_input('name');
    $email = str_input('email');
    $phone = str_input('phone');
    $password = (string) input('password', '');
    $jobTitle = str_input('job_title');

    if ($name === '' || $email === '') {
        json_fail('Name and email are required.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_fail('That email address does not look right.');
    }

    $currentUserId = 0;
    if ($id) {
        $stmt = $pdo->prepare('SELECT user_id FROM employees WHERE id = ?');
        $stmt->execute([$id]);
        $currentUserId = (int) $stmt->fetchColumn();
        if (!$currentUserId) {
            json_fail('Employee not found.', 404);
        }
    }

    $dupe = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
    $dupe->execute([$email, $currentUserId]);
    if ($dupe->fetchColumn()) {
        json_fail('Another account already uses that email.');
    }

    $status = enum_input('status', ['active', 'inactive'], 'active');

    $pdo->beginTransaction();
    try {
        if ($id) {
            $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ?, status = ? WHERE id = ?')
                ->execute([$name, $email, $phone ?: null, $status, $currentUserId]);
            if ($password !== '') {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_BCRYPT), $currentUserId]);
            }
            $pdo->prepare('UPDATE employees SET branch_id = ?, job_title = ?, bank_name = ?, address = ?, status = ? WHERE id = ?')
                ->execute([
                    int_input('branch_id') ?: null, $jobTitle ?: null, str_input('bank_name') ?: null,
                    str_input('address') ?: null, $status, $id,
                ]);
            $employeeId = $id;
        } else {
            if ($password === '') {
                $password = 'employee123';
            }
            $pdo->prepare('INSERT INTO users (name, email, password_hash, role, phone, status, created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), 'admin', $phone ?: null, 'active', date('Y-m-d H:i:s')]);
            $userId = (int) $pdo->lastInsertId();

            $pdo->prepare('INSERT INTO employees (user_id, branch_id, job_title, bank_name, address, status, created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([
                    $userId, int_input('branch_id') ?: null, $jobTitle ?: null, str_input('bank_name') ?: null,
                    str_input('address') ?: null, 'active', date('Y-m-d H:i:s'),
                ]);
            $employeeId = (int) $pdo->lastInsertId();
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_fail('Could not save the employee: ' . $e->getMessage(), 500);
    }

    json_out(['ok' => true, 'id' => $employeeId, 'message' => 'Employee saved.']);
}

if ($action === 'toggle') {
    require_api_perm('employees', 'edit');
    csrf_check();

    $id = int_input('id');
    $stmt = $pdo->prepare('SELECT user_id, status FROM employees WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_fail('Employee not found.', 404);
    }
    $new = $row['status'] === 'active' ? 'inactive' : 'active';
    $pdo->prepare('UPDATE employees SET status = ? WHERE id = ?')->execute([$new, $id]);
    $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$new, $row['user_id']]);
    json_out(['ok' => true, 'status' => $new, 'message' => 'Employee is now ' . $new . '.']);
}

json_fail('Unknown action.', 404);
