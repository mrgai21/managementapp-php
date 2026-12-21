<?php
/**
 * Delivery agents endpoint.
 *   GET  api/agents.php?action=list&q=
 *   GET  api/agents.php?action=get&id=
 *   POST api/agents.php?action=save
 *   POST api/agents.php?action=toggle
 */

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

$action = str_input('action', 'list');
$pdo = db();

/* ------------------------------------------------------------ list */
if ($action === 'list') {
    require_api_perm('deliveries', 'view');

    $q = str_input('q');
    $where = '';
    $params = [];
    if ($q !== '') {
        $where = ' WHERE (u.name LIKE ? OR u.phone LIKE ? OR da.vehicle_no LIKE ?)';
        $like = '%' . $q . '%';
        $params = [$like, $like, $like];
    }

    [$page, $perPage, $offset] = page_params();

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM delivery_agents da JOIN users u ON u.id = da.user_id' . $where);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sql = 'SELECT da.*, u.name, u.email, u.phone,
                   (SELECT COUNT(*) FROM orders o WHERE o.agent_id = da.id) AS orders_count,
                   (SELECT COUNT(*) FROM orders o WHERE o.agent_id = da.id AND o.status = \'delivered\') AS delivered_count,
                   (SELECT COALESCE(SUM(o.order_cost), 0) FROM orders o WHERE o.agent_id = da.id AND o.status = \'delivered\') AS collected,
                   (SELECT COALESCE(SUM(o.agent_commission), 0) FROM orders o WHERE o.agent_id = da.id AND o.status = \'delivered\') AS commission
            FROM delivery_agents da
            JOIN users u ON u.id = da.user_id'
        . $where
        . ' ORDER BY da.id DESC LIMIT ? OFFSET ?';

    $stmt = $pdo->prepare($sql);
    $i = 1;
    foreach ($params as $p) {
        $stmt->bindValue($i++, $p);
    }
    $stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($i, $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();

    $branchStmt = $pdo->prepare(
        'SELECT b.name FROM agent_branches ab JOIN branches b ON b.id = ab.branch_id WHERE ab.agent_id = ? ORDER BY b.name'
    );
    foreach ($rows as &$row) {
        $branchStmt->execute([$row['id']]);
        $row['branches'] = array_column($branchStmt->fetchAll(), 'name');
        $row['due'] = round((float) $row['collected'] - (float) $row['commission'], 2);
    }
    unset($row);

    json_out([
        'ok'     => true,
        'agents' => $rows,
        'paging' => paging_block($total, $page, $perPage),
    ]);
}

/* ------------------------------------------------------------ one agent */
if ($action === 'get') {
    require_api_perm('deliveries', 'view');
    $id = int_input('id');

    $stmt = $pdo->prepare('SELECT da.*, u.name, u.email, u.phone FROM delivery_agents da JOIN users u ON u.id = da.user_id WHERE da.id = ?');
    $stmt->execute([$id]);
    $agent = $stmt->fetch();
    if (!$agent) {
        json_fail('Delivery agent not found.', 404);
    }

    $branches = $pdo->prepare('SELECT branch_id FROM agent_branches WHERE agent_id = ?');
    $branches->execute([$id]);

    json_out([
        'ok'       => true,
        'agent'    => $agent,
        'branches' => array_map('intval', array_column($branches->fetchAll(), 'branch_id')),
    ]);
}

/* ------------------------------------------------------------ save */
if ($action === 'save') {
    $id = int_input('id');
    require_api_perm('deliveries', $id ? 'edit' : 'add');
    csrf_check();

    $body = json_body();
    $name = str_input('name');
    $email = str_input('email');
    $phone = str_input('phone');
    $password = (string) input('password', '');

    if ($name === '' || $email === '') {
        json_fail('Name and email are required.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_fail('That email address does not look right.');
    }

    $currentUserId = 0;
    if ($id) {
        $stmt = $pdo->prepare('SELECT user_id FROM delivery_agents WHERE id = ?');
        $stmt->execute([$id]);
        $currentUserId = (int) $stmt->fetchColumn();
        if (!$currentUserId) {
            json_fail('Delivery agent not found.', 404);
        }
    }

    $dupe = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
    $dupe->execute([$email, $currentUserId]);
    if ($dupe->fetchColumn()) {
        json_fail('Another account already uses that email.');
    }

    $companyPct = dec_input('company_pct', 60.0);
    $deliveryPct = dec_input('delivery_pct', 40.0);
    if ($companyPct < 0 || $companyPct > 100 || $deliveryPct < 0 || $deliveryPct > 100) {
        json_fail('The percentages must be between 0 and 100.');
    }
    if (abs(($companyPct + $deliveryPct) - 100) > 0.01) {
        json_fail('Company percentage and delivery percentage must add up to 100.');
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
            $pdo->prepare(
                'UPDATE delivery_agents SET vehicle_no = ?, company_pct = ?, delivery_pct = ?,
                    commission_type = ?, per_order_fee = ?, address = ?, status = ? WHERE id = ?'
            )->execute([
                str_input('vehicle_no') ?: null, $companyPct, $deliveryPct,
                enum_input('commission_type', ['percent', 'per_order'], 'percent'),
                dec_input('per_order_fee', 0.0), str_input('address') ?: null, $status, $id,
            ]);
            $agentId = $id;
        } else {
            if ($password === '') {
                $password = 'delivery123';
            }
            $pdo->prepare('INSERT INTO users (name, email, password_hash, role, phone, status, created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), 'delivery', $phone ?: null, 'active', date('Y-m-d H:i:s')]);
            $userId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO delivery_agents (user_id, vehicle_no, company_pct, delivery_pct, commission_type,
                    per_order_fee, address, status, created_at) VALUES (?,?,?,?,?,?,?,?,?)'
            )->execute([
                $userId, str_input('vehicle_no') ?: null, $companyPct, $deliveryPct,
                enum_input('commission_type', ['percent', 'per_order'], 'percent'),
                dec_input('per_order_fee', 0.0), str_input('address') ?: null, 'active', date('Y-m-d H:i:s'),
            ]);
            $agentId = (int) $pdo->lastInsertId();
        }

        $pdo->prepare('DELETE FROM agent_branches WHERE agent_id = ?')->execute([$agentId]);
        $branchIds = $body['branches'] ?? [];
        if (is_array($branchIds)) {
            $ins = $pdo->prepare('INSERT INTO agent_branches (agent_id, branch_id) VALUES (?,?)');
            foreach ($branchIds as $branchId) {
                if ((int) $branchId) {
                    $ins->execute([$agentId, (int) $branchId]);
                }
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_fail('Could not save the delivery agent: ' . $e->getMessage(), 500);
    }

    json_out(['ok' => true, 'id' => $agentId, 'message' => 'Delivery agent saved.']);
}

/* ------------------------------------------------------------ toggle */
if ($action === 'toggle') {
    require_api_perm('deliveries', 'edit');
    csrf_check();

    $id = int_input('id');
    $stmt = $pdo->prepare('SELECT user_id, status FROM delivery_agents WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_fail('Delivery agent not found.', 404);
    }

    $new = $row['status'] === 'active' ? 'inactive' : 'active';
    $pdo->prepare('UPDATE delivery_agents SET status = ? WHERE id = ?')->execute([$new, $id]);
    $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$new, $row['user_id']]);

    json_out(['ok' => true, 'status' => $new, 'message' => 'Delivery agent is now ' . $new . '.']);
}

json_fail('Unknown action.', 404);
