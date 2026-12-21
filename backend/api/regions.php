<?php
/**
 * Regions endpoint (the neighbourhood level and its two fees).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

$action = str_input('action', 'list');
$pdo = db();

if ($action === 'list') {
    require_api_perm('regions', 'view');

    $q = str_input('q');
    $where = '';
    $params = [];
    if ($q !== '') {
        $where = ' WHERE (r.name LIKE ? OR c.name LIKE ? OR g.name LIKE ?)';
        $like = '%' . $q . '%';
        $params = [$like, $like, $like];
    }
    $cityId = int_input('city_id');
    if ($cityId) {
        $where .= ($where ? ' AND' : ' WHERE') . ' r.city_id = ?';
        $params[] = $cityId;
    }

    [$page, $perPage, $offset] = page_params();

    $countStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM regions r JOIN cities c ON c.id = r.city_id JOIN governorates g ON g.id = c.governorate_id' . $where
    );
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sql = 'SELECT r.*, c.name AS city_name, g.name AS governorate_name
            FROM regions r
            JOIN cities c ON c.id = r.city_id
            JOIN governorates g ON g.id = c.governorate_id'
        . $where
        . ' ORDER BY g.name, c.name, r.name LIMIT ? OFFSET ?';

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
        'regions' => $stmt->fetchAll(),
        'paging'  => paging_block($total, $page, $perPage),
    ]);
}

if ($action === 'get') {
    require_api_perm('regions', 'view');
    $stmt = $pdo->prepare('SELECT * FROM regions WHERE id = ?');
    $stmt->execute([int_input('id')]);
    $region = $stmt->fetch();
    if (!$region) {
        json_fail('Region not found.', 404);
    }
    json_out(['ok' => true, 'region' => $region]);
}

if ($action === 'save') {
    $id = int_input('id');
    require_api_perm('regions', $id ? 'edit' : 'add');
    csrf_check();

    $name = str_input('name');
    $cityId = int_input('city_id');
    if ($name === '' || !$cityId) {
        json_fail('Choose the city and enter the region name.');
    }

    $shipping = dec_input('shipping_fee');
    $cityFee = dec_input('city_fee');
    if ($shipping < 0 || $cityFee < 0) {
        json_fail('The fees cannot be negative.');
    }
    $status = enum_input('status', ['active', 'inactive'], 'active');

    $dupe = $pdo->prepare('SELECT id FROM regions WHERE city_id = ? AND name = ? AND id <> ? LIMIT 1');
    $dupe->execute([$cityId, $name, $id]);
    if ($dupe->fetchColumn()) {
        json_fail('That region already exists in this city.');
    }

    if ($id) {
        $pdo->prepare('UPDATE regions SET city_id = ?, name = ?, shipping_fee = ?, city_fee = ?, status = ? WHERE id = ?')
            ->execute([$cityId, $name, $shipping, $cityFee, $status, $id]);
        $regionId = $id;
    } else {
        $pdo->prepare('INSERT INTO regions (city_id, name, shipping_fee, city_fee, status) VALUES (?,?,?,?,?)')
            ->execute([$cityId, $name, $shipping, $cityFee, $status]);
        $regionId = (int) $pdo->lastInsertId();
    }

    json_out(['ok' => true, 'id' => $regionId, 'message' => 'Region saved.']);
}

if ($action === 'toggle') {
    require_api_perm('regions', 'edit');
    csrf_check();
    $id = int_input('id');
    $stmt = $pdo->prepare('SELECT status FROM regions WHERE id = ?');
    $stmt->execute([$id]);
    $status = $stmt->fetchColumn();
    if (!$status) {
        json_fail('Region not found.', 404);
    }
    $new = $status === 'active' ? 'inactive' : 'active';
    $pdo->prepare('UPDATE regions SET status = ? WHERE id = ?')->execute([$new, $id]);
    json_out(['ok' => true, 'status' => $new, 'message' => 'Region is now ' . $new . '.']);
}

json_fail('Unknown action.', 404);
