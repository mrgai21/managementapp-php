<?php
/**
 * Financial report: totals for a date range, per delivery agent (what each
 * one still owes the company), per trader (what each one is billed), and the
 * daily series for the chart.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

require_api_perm('reports', 'view');

$user = current_user();
$pdo = db();

$from = str_input('date_from', date('Y-m-d', strtotime('-29 days')));
$to = str_input('date_to', date('Y-m-d'));

$where = ['o.created_at >= ?', 'o.created_at <= ?'];
$params = [$from . ' 00:00:00', $to . ' 23:59:59'];

if ($user['role'] === 'trader') {
    $trader = current_trader();
    $where[] = 'o.trader_id = ?';
    $params[] = (int) ($trader['id'] ?? 0);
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
    $branchId = int_input('branch_id');
    if ($branchId) {
        $where[] = 'o.branch_id = ?';
        $params[] = $branchId;
    }
}

$sqlWhere = ' WHERE ' . implode(' AND ', $where);

$netExpr = '(o.shipping_fee + o.cod_fee + o.handling_fee + o.rejection_fee - o.agent_commission)';

/* ------------------------------------------------------------ totals */
$totalsStmt = $pdo->prepare(
    'SELECT COUNT(*) AS orders,
            SUM(CASE WHEN o.status = \'delivered\' THEN 1 ELSE 0 END) AS delivered,
            SUM(CASE WHEN o.status = \'cancelled\' THEN 1 ELSE 0 END) AS cancelled,
            COALESCE(SUM(CASE WHEN o.status = \'delivered\' THEN o.order_cost ELSE 0 END), 0) AS collected,
            COALESCE(SUM(o.shipping_fee), 0) AS shipping,
            COALESCE(SUM(o.cod_fee), 0) AS cod_fees,
            COALESCE(SUM(o.handling_fee), 0) AS handling,
            COALESCE(SUM(o.rejection_fee), 0) AS rejection,
            COALESCE(SUM(o.agent_commission), 0) AS commission,
            COALESCE(SUM(' . $netExpr . '), 0) AS net
     FROM orders o' . $sqlWhere
);
$totalsStmt->execute($params);
$totals = $totalsStmt->fetch();

$vatPct = (float) setting('vat_pct', '14');
$totals['vat'] = round((float) $totals['shipping'] * $vatPct / 100, 2);
$totals['revenue'] = round((float) $totals['shipping'] + (float) $totals['cod_fees'] + (float) $totals['handling'] + (float) $totals['rejection'], 2);

/* ------------------------------------------------------------ per agent */
$agentStmt = $pdo->prepare(
    'SELECT da.id, u.name AS agent_name, da.delivery_pct,
            COUNT(o.id) AS orders,
            SUM(CASE WHEN o.status = \'delivered\' THEN 1 ELSE 0 END) AS delivered,
            COALESCE(SUM(CASE WHEN o.status = \'delivered\' THEN o.order_cost ELSE 0 END), 0) AS collected,
            COALESCE(SUM(o.agent_commission), 0) AS commission,
            COALESCE(SUM(CASE WHEN o.status = \'delivered\' THEN o.order_cost - o.agent_commission ELSE 0 END), 0) AS due
     FROM orders o
     JOIN delivery_agents da ON da.id = o.agent_id
     JOIN users u ON u.id = da.user_id' . $sqlWhere . '
     GROUP BY da.id, u.name, da.delivery_pct
     ORDER BY due DESC'
);
$agentStmt->execute($params);
$agents = $agentStmt->fetchAll();

/* ------------------------------------------------------------ per trader */
$traderStmt = $pdo->prepare(
    'SELECT t.id, t.store_name, u.name AS trader_name,
            COUNT(o.id) AS orders,
            SUM(CASE WHEN o.status = \'delivered\' THEN 1 ELSE 0 END) AS delivered,
            SUM(CASE WHEN o.status = \'cancelled\' THEN 1 ELSE 0 END) AS cancelled,
            COALESCE(SUM(o.shipping_fee), 0) AS shipping,
            COALESCE(SUM(o.cod_fee + o.handling_fee), 0) AS fees,
            COALESCE(SUM(o.rejection_fee), 0) AS rejection,
            COALESCE(SUM(o.shipping_fee + o.cod_fee + o.handling_fee + o.rejection_fee), 0) AS billed
     FROM orders o
     JOIN traders t ON t.id = o.trader_id
     JOIN users u ON u.id = t.user_id' . $sqlWhere . '
     GROUP BY t.id, t.store_name, u.name
     ORDER BY billed DESC'
);
$traderStmt->execute($params);
$traders = $traderStmt->fetchAll();

/* ------------------------------------------------------------ daily series */
$dayStmt = $pdo->prepare(
    'SELECT DATE(o.created_at) AS d, COUNT(*) AS orders, COALESCE(SUM(' . $netExpr . '), 0) AS net
     FROM orders o' . $sqlWhere . '
     GROUP BY DATE(o.created_at) ORDER BY d'
);
$dayStmt->execute($params);
$rows = $dayStmt->fetchAll();

$labels = [];
$nets = [];
foreach ($rows as $row) {
    $labels[] = date('d M', strtotime((string) $row['d']));
    $nets[] = round((float) $row['net'], 2);
}

json_out([
    'ok'      => true,
    'range'   => ['from' => $from, 'to' => $to],
    // the VAT rate lives in settings; the front end prints it, it does not own it
    'vat_pct' => (float) setting('vat_pct', '14'),
    'totals'  => $totals,
    'agents'  => $agents,
    'traders' => $traders,
    'series'  => ['labels' => $labels, 'net' => $nets],
]);
