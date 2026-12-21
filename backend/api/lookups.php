<?php
/**
 * Dropdown data for the forms: governorates, cities, regions, traders,
 * agents, branches.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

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
$traders = $pdo->query(
    'SELECT t.id, t.store_name, t.receive_fee_pct, t.rejection_fee_pct, u.name AS trader_name
     FROM traders t JOIN users u ON u.id = t.user_id
     WHERE t.status = \'active\' ORDER BY t.store_name'
)->fetchAll();
$agents = $pdo->query(
    'SELECT da.id, u.name AS agent_name, da.delivery_pct, da.commission_type
     FROM delivery_agents da JOIN users u ON u.id = da.user_id
     WHERE da.status = \'active\' ORDER BY u.name'
)->fetchAll();
$branches = $pdo->query('SELECT id, name FROM branches WHERE status = \'active\' ORDER BY name')->fetchAll();
$prices = $pdo->query('SELECT trader_id, city_id, price FROM trader_prices')->fetchAll();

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
