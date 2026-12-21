<?php
/**
 * Cities endpoint (with their governorate and the two fees).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

$action = str_input('action', 'list');
$pdo = db();

if ($action === 'list') {
    require_api_perm('cities', 'view');

    $q = str_input('q');
    $where = '';
    $params = [];
    if ($q !== '') {
        $where = ' WHERE (c.name LIKE ? OR g.name LIKE ?)';
        $like = '%' . $q . '%';
        $params = [$like, $like];
    }
    $governorateId = int_input('governorate_id');
    if ($governorateId) {
        $where .= ($where ? ' AND' : ' WHERE') . ' c.governorate_id = ?';
        $params[] = $governorateId;
    }

    [$page, $perPage, $offset] = page_params();

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM cities c JOIN governorates g ON g.id = c.governorate_id' . $where);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sql = 'SELECT c.*, g.name AS governorate_name,
                   (SELECT COUNT(*) FROM orders o WHERE o.city_id = c.id) AS orders_count
            FROM cities c JOIN governorates g ON g.id = c.governorate_id'
        . $where
        . ' ORDER BY g.name, c.name LIMIT ? OFFSET ?';

    $stmt = $pdo->prepare($sql);
    $i = 1;
    foreach ($params as $p) {
        $stmt->bindValue($i++, $p);
    }
    $stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($i, $offset, PDO::PARAM_INT);
    $stmt->execute();

    json_out([
        'ok'     => true,
        'cities' => $stmt->fetchAll(),
        'paging' => paging_block($total, $page, $perPage),
    ]);
}

if ($action === 'get') {
    require_api_perm('cities', 'view');
    $stmt = $pdo->prepare('SELECT * FROM cities WHERE id = ?');
    $stmt->execute([int_input('id')]);
    $city = $stmt->fetch();
    if (!$city) {
        json_fail('City not found.', 404);
    }
    json_out(['ok' => true, 'city' => $city]);
}

if ($action === 'save') {
    $id = int_input('id');
    require_api_perm('cities', $id ? 'edit' : 'add');
    csrf_check();

    $name = str_input('name');
    $governorateId = int_input('governorate_id');
    if ($name === '' || !$governorateId) {
        json_fail('Choose the governorate and enter the city name.');
    }

    $shipping = dec_input('shipping_fee');
    $pickup = dec_input('pickup_fee');
    if ($shipping < 0 || $pickup < 0) {
        json_fail('The fees cannot be negative.');
    }
    $status = enum_input('status', ['active', 'inactive'], 'active');

    $dupe = $pdo->prepare('SELECT id FROM cities WHERE governorate_id = ? AND name = ? AND id <> ? LIMIT 1');
    $dupe->execute([$governorateId, $name, $id]);
    if ($dupe->fetchColumn()) {
        json_fail('That city already exists in this governorate.');
    }

    if ($id) {
        $pdo->prepare('UPDATE cities SET governorate_id = ?, name = ?, shipping_fee = ?, pickup_fee = ?, status = ? WHERE id = ?')
            ->execute([$governorateId, $name, $shipping, $pickup, $status, $id]);
        $cityId = $id;
    } else {
        $pdo->prepare('INSERT INTO cities (governorate_id, name, shipping_fee, pickup_fee, status) VALUES (?,?,?,?,?)')
            ->execute([$governorateId, $name, $shipping, $pickup, $status]);
        $cityId = (int) $pdo->lastInsertId();
    }

    json_out(['ok' => true, 'id' => $cityId, 'message' => 'City saved.']);
}

if ($action === 'toggle') {
    require_api_perm('cities', 'edit');
    csrf_check();
    $id = int_input('id');
    $stmt = $pdo->prepare('SELECT status FROM cities WHERE id = ?');
    $stmt->execute([$id]);
    $status = $stmt->fetchColumn();
    if (!$status) {
        json_fail('City not found.', 404);
    }
    $new = $status === 'active' ? 'inactive' : 'active';
    $pdo->prepare('UPDATE cities SET status = ? WHERE id = ?')->execute([$new, $id]);
    json_out(['ok' => true, 'status' => $new, 'message' => 'City is now ' . $new . '.']);
}

json_fail('Unknown action.', 404);
