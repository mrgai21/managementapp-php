<?php
/**
 * Dashboard numbers: counters, the 7 day series, the status split, the last
 * orders and the activity feed. Everything is scoped to the signed-in role.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

require_api_perm('dashboard', 'view');

$user = current_user();
$pdo = db();

$scope = '';
$params = [];
if ($user['role'] === 'trader') {
    $trader = current_trader();
    if (!$trader) {
        json_out(['ok' => true, 'empty' => true]);
    }
    $scope = ' AND o.trader_id = ?';
    $params = [(int) $trader['id']];
} elseif ($user['role'] === 'delivery') {
    $agent = current_agent();
    if (!$agent) {
        json_out(['ok' => true, 'empty' => true]);
    }
    $scope = ' AND o.agent_id = ?';
    $params = [(int) $agent['id']];
}

$netExpr = '(o.shipping_fee + o.cod_fee + o.handling_fee + o.rejection_fee - o.agent_commission)';

/* ------------------------------------------------------------ counters */
$counts = ['new' => 0, 'pending' => 0, 'shipping' => 0, 'delivered' => 0, 'cancelled' => 0];
$stmt = $pdo->prepare('SELECT o.status, COUNT(*) AS n FROM orders o WHERE 1=1' . $scope . ' GROUP BY o.status');
$stmt->execute($params);
foreach ($stmt->fetchAll() as $row) {
    $counts[$row['status']] = (int) $row['n'];
}

$totalOrders = array_sum($counts);

$revenueStmt = $pdo->prepare(
    'SELECT COALESCE(SUM(' . $netExpr . '), 0) AS net,
            COALESCE(SUM(o.order_cost), 0) AS collected
     FROM orders o WHERE o.status = \'delivered\'' . $scope
);
$revenueStmt->execute($params);
$revenue = $revenueStmt->fetch();

/* ------------------------------------------------------------ 7 day series */
$days = [];
for ($i = 6; $i >= 0; $i--) {
    $days[date('Y-m-d', strtotime('-' . $i . ' days'))] = ['orders' => 0, 'net' => 0.0];
}

$seriesStmt = $pdo->prepare(
    'SELECT DATE(o.created_at) AS d, COUNT(*) AS orders, COALESCE(SUM(' . $netExpr . '), 0) AS net
     FROM orders o
     WHERE o.created_at >= ?' . $scope . '
     GROUP BY DATE(o.created_at)'
);
$seriesStmt->execute(array_merge([date('Y-m-d', strtotime('-6 days')) . ' 00:00:00'], $params));
foreach ($seriesStmt->fetchAll() as $row) {
    $d = substr((string) $row['d'], 0, 10);
    if (isset($days[$d])) {
        $days[$d]['orders'] = (int) $row['orders'];
        $days[$d]['net'] = (float) $row['net'];
    }
}

$labels = [];
$orderSeries = [];
$netSeries = [];
foreach ($days as $day => $data) {
    $labels[] = date('d M', strtotime($day));
    $orderSeries[] = $data['orders'];
    $netSeries[] = round($data['net'], 2);
}

/* ------------------------------------------------------------ last orders */
$lastStmt = $pdo->prepare(
    'SELECT o.id, o.order_no, o.customer_name, o.status, o.order_cost, o.shipping_fee, o.created_at,
            t.store_name, c.name AS city_name
     FROM orders o
     JOIN traders t ON t.id = o.trader_id
     JOIN cities c ON c.id = o.city_id
     WHERE 1=1' . $scope . '
     ORDER BY o.created_at DESC, o.id DESC LIMIT 6'
);
$lastStmt->execute($params);
$lastOrders = $lastStmt->fetchAll();

/* ------------------------------------------------------------ activity feed */
$feedStmt = $pdo->prepare(
    'SELECT h.status, h.note, h.created_at, o.order_no, o.customer_name, u.name AS by_name
     FROM order_status_history h
     JOIN orders o ON o.id = h.order_id
     LEFT JOIN users u ON u.id = h.changed_by
     WHERE 1=1' . $scope . '
     ORDER BY h.id DESC LIMIT 7'
);
$feedStmt->execute($params);
$feed = $feedStmt->fetchAll();

/* ------------------------------------------------------------ people counters */
$people = [
    'traders' => (int) $pdo->query('SELECT COUNT(*) FROM traders WHERE status = \'active\'')->fetchColumn(),
    'agents'  => (int) $pdo->query('SELECT COUNT(*) FROM delivery_agents WHERE status = \'active\'')->fetchColumn(),
    'cities'  => (int) $pdo->query('SELECT COUNT(*) FROM cities WHERE status = \'active\'')->fetchColumn(),
];

json_out([
    'ok'        => true,
    'counts'    => $counts,
    'total'     => $totalOrders,
    'revenue'   => ['net' => round((float) $revenue['net'], 2), 'collected' => round((float) $revenue['collected'], 2)],
    'series'    => ['labels' => $labels, 'orders' => $orderSeries, 'net' => $netSeries],
    'lastOrders' => $lastOrders,
    'feed'      => $feed,
    'people'    => $people,
]);
