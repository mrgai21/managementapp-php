<?php
/**
 * Orders endpoint.
 *   GET  api/orders.php?action=list&...filters
 *   GET  api/orders.php?action=get&id=1
 *   POST api/orders.php?action=create   (body: order fields)
 *   POST api/orders.php?action=status   (body: id, status, agent_id)
 */

require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/order_service.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

$user = current_user();
$trader = current_trader();
$agent = current_agent();
$action = str_input('action', 'list');

/* ------------------------------------------------------------ list */
if ($action === 'list') {
    require_api_perm('orders', 'view');

    $where = [];
    $params = [];

    // A trader only ever sees his own orders; an agent only the ones assigned to him.
    if ($user['role'] === 'trader') {
        if (!$trader) {
            json_out(['ok' => true, 'orders' => [], 'paging' => paging_block(0, 1, PER_PAGE), 'summary' => []]);
        }
        $where[] = 'o.trader_id = ?';
        $params[] = $trader['id'];
    } elseif ($user['role'] === 'delivery') {
        if (!$agent) {
            json_out(['ok' => true, 'orders' => [], 'paging' => paging_block(0, 1, PER_PAGE), 'summary' => []]);
        }
        $where[] = 'o.agent_id = ?';
        $params[] = $agent['id'];
    }

    $q = str_input('q');
    if ($q !== '') {
        $where[] = '(o.order_no LIKE ? OR o.customer_name LIKE ? OR o.phone1 LIKE ? OR t.store_name LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
    }

    $status = str_input('status');
    if (in_array($status, ['new', 'pending', 'shipping', 'delivered', 'cancelled'], true)) {
        $where[] = 'o.status = ?';
        $params[] = $status;
    }

    if ($user['role'] === 'admin') {
        $traderId = int_input('trader_id');
        if ($traderId) {
            $where[] = 'o.trader_id = ?';
            $params[] = $traderId;
        }
        $agentId = int_input('agent_id');
        if ($agentId) {
            $where[] = 'o.agent_id = ?';
            $params[] = $agentId;
        }
    }

    $cityId = int_input('city_id');
    if ($cityId) {
        $where[] = 'o.city_id = ?';
        $params[] = $cityId;
    }

    $from = str_input('date_from');
    if ($from !== '') {
        $where[] = 'o.created_at >= ?';
        $params[] = $from . ' 00:00:00';
    }
    $to = str_input('date_to');
    if ($to !== '') {
        $where[] = 'o.created_at <= ?';
        $params[] = $to . ' 23:59:59';
    }

    $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    [$page, $perPage, $offset] = page_params();

    $countStmt = db()->prepare(
        'SELECT COUNT(*) FROM orders o
         JOIN traders t ON t.id = o.trader_id' . $sqlWhere
    );
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sql = 'SELECT o.*, t.store_name, c.name AS city_name, g.name AS governorate_name,
                   ag.name AS agent_name, tr.name AS created_by_name
            FROM orders o
            JOIN traders t ON t.id = o.trader_id
            JOIN cities c ON c.id = o.city_id
            LEFT JOIN governorates g ON g.id = o.governorate_id
            LEFT JOIN delivery_agents da ON da.id = o.agent_id
            LEFT JOIN users ag ON ag.id = da.user_id
            LEFT JOIN users tr ON tr.id = o.created_by'
        . $sqlWhere
        . ' ORDER BY o.created_at DESC, o.id DESC LIMIT ? OFFSET ?';

    $stmt = db()->prepare($sql);
    $i = 1;
    foreach ($params as $p) {
        $stmt->bindValue($i++, $p);
    }
    $stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($i, $offset, PDO::PARAM_INT);
    $stmt->execute();

    $orders = $stmt->fetchAll();
    foreach ($orders as &$row) {
        $row['company_net'] = round(
            (float) $row['shipping_fee'] + (float) $row['cod_fee'] + (float) $row['handling_fee']
            + (float) $row['rejection_fee'] - (float) $row['agent_commission'],
            2
        );
    }
    unset($row);

    // small counters shown above the table
    $summary = [];
    $sumStmt = db()->prepare('SELECT o.status, COUNT(*) AS n FROM orders o JOIN traders t ON t.id = o.trader_id' . $sqlWhere . ' GROUP BY o.status');
    $sumStmt->execute($params);
    foreach ($sumStmt->fetchAll() as $s) {
        $summary[$s['status']] = (int) $s['n'];
    }

    json_out([
        'ok'      => true,
        'orders'  => $orders,
        'paging'  => paging_block($total, $page, $perPage),
        'summary' => $summary,
    ]);
}

/* ------------------------------------------------------------ one order */
if ($action === 'get') {
    require_api_perm('orders', 'view');
    $id = int_input('id');
    if (!$id) {
        json_fail('Missing order id.');
    }

    $stmt = db()->prepare(
        'SELECT o.*, t.store_name, t.receive_fee_pct, t.rejection_fee_pct, c.name AS city_name,
                g.name AS governorate_name, r.name AS region_name, b.name AS branch_name,
                ag.name AS agent_name
         FROM orders o
         JOIN traders t ON t.id = o.trader_id
         JOIN cities c ON c.id = o.city_id
         LEFT JOIN governorates g ON g.id = o.governorate_id
         LEFT JOIN regions r ON r.id = o.region_id
         LEFT JOIN branches b ON b.id = o.branch_id
         LEFT JOIN delivery_agents da ON da.id = o.agent_id
         LEFT JOIN users ag ON ag.id = da.user_id
         WHERE o.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $order = $stmt->fetch();
    if (!$order) {
        json_fail('Order not found.', 404);
    }

    if ($user['role'] === 'trader' && (int) $order['trader_id'] !== (int) ($trader['id'] ?? 0)) {
        json_fail('This order is not yours.', 403);
    }
    if ($user['role'] === 'delivery' && (int) $order['agent_id'] !== (int) ($agent['id'] ?? 0)) {
        json_fail('This order is not assigned to you.', 403);
    }

    $items = db()->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
    $items->execute([$id]);

    $history = db()->prepare(
        'SELECT h.status, h.note, h.created_at, u.name AS by_name
         FROM order_status_history h LEFT JOIN users u ON u.id = h.changed_by
         WHERE h.order_id = ? ORDER BY h.id'
    );
    $history->execute([$id]);

    json_out([
        'ok'      => true,
        'order'   => $order,
        'items'   => $items->fetchAll(),
        'history' => $history->fetchAll(),
    ]);
}

/* ------------------------------------------------------------ create */
if ($action === 'create') {
    require_api_perm('orders', 'add');
    csrf_check();

    $forcedTrader = $user['role'] === 'trader' ? (int) ($trader['id'] ?? 0) : null;
    if ($user['role'] === 'trader' && !$forcedTrader) {
        json_fail('This login has no trader profile.', 403);
    }

    try {
        $id = create_order(json_body(), (int) $user['id'], $forcedTrader);
    } catch (RuntimeException $e) {
        json_fail($e->getMessage());
    } catch (Throwable $e) {
        json_fail('Could not save the order: ' . $e->getMessage(), 500);
    }

    json_out(['ok' => true, 'id' => $id, 'message' => 'Order created.']);
}

/* ------------------------------------------------------------ status change */
if ($action === 'status') {
    require_api_perm('orders', 'edit');
    csrf_check();

    $id = int_input('id');
    $status = str_input('status');
    $agentId = int_input('agent_id') ?: null;

    $stmt = db()->prepare('SELECT trader_id, agent_id FROM orders WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_fail('Order not found.', 404);
    }

    if ($user['role'] === 'trader') {
        json_fail('A trader cannot change the order status.', 403);
    }
    if ($user['role'] === 'delivery' && (int) $row['agent_id'] !== (int) ($agent['id'] ?? 0)) {
        json_fail('This order is not assigned to you.', 403);
    }

    try {
        update_order_status($id, $status, $agentId, (int) $user['id']);
    } catch (RuntimeException $e) {
        json_fail($e->getMessage());
    }

    json_out(['ok' => true, 'message' => 'Order updated.']);
}

json_fail('Unknown action.', 404);
