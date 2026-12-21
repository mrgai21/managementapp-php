<?php
/**
 * Traders endpoint.
 *   GET  api/traders.php?action=list&q=&page=
 *   GET  api/traders.php?action=get&id=
 *   POST api/traders.php?action=save     (create when id is empty)
 *   POST api/traders.php?action=toggle   (activate / deactivate)
 */

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

$user = current_user();
$action = str_input('action', 'list');
$pdo = db();

/* ------------------------------------------------------------ list */
if ($action === 'list') {
    require_api_perm('traders', 'view');

    $q = str_input('q');
    $where = '';
    $params = [];
    if ($q !== '') {
        $where = ' WHERE (u.name LIKE ? OR t.store_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
        $like = '%' . $q . '%';
        $params = [$like, $like, $like, $like];
    }

    $status = str_input('status');
    if (in_array($status, ['active', 'inactive'], true)) {
        $where .= ($where ? ' AND' : ' WHERE') . ' t.status = ?';
        $params[] = $status;
    }

    [$page, $perPage, $offset] = page_params();

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM traders t JOIN users u ON u.id = t.user_id' . $where);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sql = 'SELECT t.*, u.name, u.email, u.phone, g.name AS governorate_name,
                   (SELECT COUNT(*) FROM orders o WHERE o.trader_id = t.id) AS orders_count
            FROM traders t
            JOIN users u ON u.id = t.user_id
            LEFT JOIN governorates g ON g.id = t.governorate_id'
        . $where
        . ' ORDER BY t.id DESC LIMIT ? OFFSET ?';

    $stmt = $pdo->prepare($sql);
    $i = 1;
    foreach ($params as $p) {
        $stmt->bindValue($i++, $p);
    }
    $stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($i, $offset, PDO::PARAM_INT);
    $stmt->execute();

    json_out([
        'ok'      => true,
        'traders' => $stmt->fetchAll(),
        'paging'  => paging_block($total, $page, $perPage),
    ]);
}

/* ------------------------------------------------------------ one trader */
if ($action === 'get') {
    require_api_perm('traders', 'view');
    $id = int_input('id');

    $stmt = $pdo->prepare(
        'SELECT t.*, u.name, u.email, u.phone FROM traders t JOIN users u ON u.id = t.user_id WHERE t.id = ?'
    );
    $stmt->execute([$id]);
    $trader = $stmt->fetch();
    if (!$trader) {
        json_fail('Trader not found.', 404);
    }

    $prices = $pdo->prepare('SELECT city_id, price FROM trader_prices WHERE trader_id = ?');
    $prices->execute([$id]);

    json_out(['ok' => true, 'trader' => $trader, 'prices' => $prices->fetchAll()]);
}

/* ------------------------------------------------------------ save */
if ($action === 'save') {
    $id = int_input('id');
    require_api_perm('traders', $id ? 'edit' : 'add');
    csrf_check();

    $name = str_input('name');
    $email = str_input('email');
    $phone = str_input('phone');
    $store = str_input('store_name');
    $password = (string) input('password', '');

    if ($name === '' || $email === '' || $store === '') {
        json_fail('Name, email and store name are required.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_fail('That email address does not look right.');
    }

    $dupe = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
    $dupe->execute([$email, $id ? (int) ($pdo->query('SELECT user_id FROM traders WHERE id = ' . $id)->fetchColumn() ?: 0) : 0]);
    if ($dupe->fetchColumn()) {
        json_fail('Another account already uses that email.');
    }

    $receive = dec_input('receive_fee_pct', 8.0);
    $rejection = dec_input('rejection_fee_pct', 2.0);
    if ($receive < 0 || $receive > 100 || $rejection < 0 || $rejection > 100) {
        json_fail('The percentages must be between 0 and 100.');
    }

    $fields = [
        'store_name'        => $store,
        'governorate_id'    => int_input('governorate_id') ?: null,
        'address'           => str_input('address') ?: null,
        'receive_fee_pct'   => $receive,
        'rejection_fee_pct' => $rejection,
        'special_pricing'   => int_input('special_pricing') ? 1 : 0,
        'send_report'       => int_input('send_report') ? 1 : 0,
        'status'            => enum_input('status', ['active', 'inactive'], 'active'),
    ];

    $pdo->beginTransaction();
    try {
        if ($id) {
            $userId = (int) $pdo->query('SELECT user_id FROM traders WHERE id = ' . $id)->fetchColumn();
            if (!$userId) {
                throw new RuntimeException('Trader not found.');
            }
            $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ?, status = ? WHERE id = ?')
                ->execute([$name, $email, $phone ?: null, $fields['status'], $userId]);
            if ($password !== '') {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_BCRYPT), $userId]);
            }
            $pdo->prepare(
                'UPDATE traders SET store_name = ?, governorate_id = ?, address = ?, receive_fee_pct = ?,
                    rejection_fee_pct = ?, special_pricing = ?, send_report = ?, status = ? WHERE id = ?'
            )->execute([
                $fields['store_name'], $fields['governorate_id'], $fields['address'], $fields['receive_fee_pct'],
                $fields['rejection_fee_pct'], $fields['special_pricing'], $fields['send_report'], $fields['status'], $id,
            ]);
            $traderId = $id;
        } else {
            if ($password === '') {
                $password = 'trader123';
            }
            $pdo->prepare('INSERT INTO users (name, email, password_hash, role, phone, status, created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), 'trader', $phone ?: null, 'active', date('Y-m-d H:i:s')]);
            $userId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO traders (user_id, store_name, governorate_id, address, receive_fee_pct, rejection_fee_pct,
                    special_pricing, send_report, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                $userId, $fields['store_name'], $fields['governorate_id'], $fields['address'], $fields['receive_fee_pct'],
                $fields['rejection_fee_pct'], $fields['special_pricing'], $fields['send_report'], 'active', date('Y-m-d H:i:s'),
            ]);
            $traderId = (int) $pdo->lastInsertId();
        }

        // special prices: replace the whole set
        $pdo->prepare('DELETE FROM trader_prices WHERE trader_id = ?')->execute([$traderId]);
        $prices = json_body()['prices'] ?? [];
        if (is_array($prices)) {
            $ins = $pdo->prepare('INSERT INTO trader_prices (trader_id, city_id, price) VALUES (?,?,?)');
            foreach ($prices as $row) {
                $cityId = (int) ($row['city_id'] ?? 0);
                if ($cityId) {
                    $ins->execute([$traderId, $cityId, round((float) ($row['price'] ?? 0), 2)]);
                }
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_fail('Could not save the trader: ' . $e->getMessage(), 500);
    }

    json_out(['ok' => true, 'id' => $traderId, 'message' => 'Trader saved.']);
}

/* ------------------------------------------------------------ activate / deactivate */
if ($action === 'toggle') {
    require_api_perm('traders', 'edit');
    csrf_check();

    $id = int_input('id');
    $stmt = $pdo->prepare('SELECT user_id, status FROM traders WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_fail('Trader not found.', 404);
    }

    $new = $row['status'] === 'active' ? 'inactive' : 'active';
    $pdo->prepare('UPDATE traders SET status = ? WHERE id = ?')->execute([$new, $id]);
    $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$new, $row['user_id']]);

    json_out(['ok' => true, 'status' => $new, 'message' => 'Trader is now ' . $new . '.']);
}

json_fail('Unknown action.', 404);
