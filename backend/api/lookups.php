<?php
/**
 * Dropdown data for the forms: governorates, cities, regions, traders,
 * agents, branches.
 *
 * Same rule as every other endpoint: the account must be allowed to open at
 * least one of the screens that fill a form from these lists, and it only gets
 * back the rows its role should see (a trader sees its own record, a delivery
 * agent sees its own, nobody sees another trader's prices).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

/** Screens that fill a form from this endpoint. */
const LOOKUP_PAGES = ['orders', 'traders', 'deliveries', 'employees', 'cities', 'regions', 'trader_view', 'reports'];

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

$mayLookup = false;
foreach (LOOKUP_PAGES as $page) {
    if (can($page, 'view')) {
        $mayLookup = true;
        break;
    }
}
if (!$mayLookup) {
    json_fail('Your role is not allowed to do that.', 403);
}

$user = current_user();
$role = $user['role'];
$pdo = db();

$governorates = $pdo->query('SELECT id, name FROM governorates WHERE status = \'active\' ORDER BY name')->fetchAll();
$cities = $pdo->query(
    'SELECT c.id, c.name, c.shipping_fee, c.pickup_fee, c.governorate_id, g.name AS governorate_name
     FROM cities c JOIN governorates g ON g.id = c.governorate_id
     WHERE c.status = \'active\' ORDER BY g.name, c.name'
)->fetchAll();
$regions = $pdo->query(
    'SELECT r.id, r.name, r.city_id, r.shipping_fee, r.city_fee FROM regions r WHERE r.status = \'active\' ORDER BY r.name'
)->fetchAll();
$branches = $pdo->query('SELECT id, name FROM branches WHERE status = \'active\' ORDER BY name')->fetchAll();

/* traders: everybody for an admin, only the signed-in trader for a trader */
$traders = [];
$prices = [];
if ($role === 'admin') {
    $traders = $pdo->query(
        'SELECT t.id, t.store_name, t.receive_fee_pct, t.rejection_fee_pct, u.name AS trader_name
         FROM traders t JOIN users u ON u.id = t.user_id
         WHERE t.status = \'active\' ORDER BY t.store_name'
    )->fetchAll();
    $prices = $pdo->query('SELECT trader_id, city_id, price FROM trader_prices')->fetchAll();
} elseif ($role === 'trader') {
    $own = current_trader();
    if ($own) {
        $stmt = $pdo->prepare(
            'SELECT t.id, t.store_name, t.receive_fee_pct, t.rejection_fee_pct, u.name AS trader_name
             FROM traders t JOIN users u ON u.id = t.user_id
             WHERE t.id = ? LIMIT 1'
        );
        $stmt->execute([(int) $own['id']]);
        $traders = $stmt->fetchAll();

        $stmt = $pdo->prepare('SELECT trader_id, city_id, price FROM trader_prices WHERE trader_id = ?');
        $stmt->execute([(int) $own['id']]);
        $prices = $stmt->fetchAll();
    }
}

/* agents: everybody for an admin, only the signed-in agent for an agent */
$agents = [];
if ($role === 'admin') {
    $agents = $pdo->query(
        'SELECT da.id, u.name AS agent_name, da.delivery_pct, da.commission_type
         FROM delivery_agents da JOIN users u ON u.id = da.user_id
         WHERE da.status = \'active\' ORDER BY u.name'
    )->fetchAll();
} elseif ($role === 'delivery') {
    $own = current_agent();
    if ($own) {
        $stmt = $pdo->prepare(
            'SELECT da.id, u.name AS agent_name, da.delivery_pct, da.commission_type
             FROM delivery_agents da JOIN users u ON u.id = da.user_id
             WHERE da.id = ? LIMIT 1'
        );
        $stmt->execute([(int) $own['id']]);
        $agents = $stmt->fetchAll();
    }
}

json_out([
    'ok'          => true,
    'governorates' => $governorates,
    'cities'      => $cities,
    'regions'     => $regions,
    'traders'     => $traders,
    'agents'      => $agents,
    'branches'    => $branches,
    'prices'      => $prices,
]);
