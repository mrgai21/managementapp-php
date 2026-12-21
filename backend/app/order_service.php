<?php
/**
 * Order money rules.
 *
 * The shape follows how Egyptian couriers price a cash-on-delivery parcel
 * (see README.md, "How the money is calculated"):
 *
 *   shipping fee      zone price: the trader's special price, else the
 *                     region price, else the city price
 *   COD fee           a percentage of the collected cash (default 1%)
 *   handling fee      the trader's own receive percentage of the goods value
 *   rejection fee     the trader's rejection percentage, charged when the
 *                     parcel comes back instead of the COD and handling fees
 *   agent commission  the delivery agent's percentage of goods + shipping,
 *                     paid only on delivered orders
 *
 * All amounts are stored on the order when it is created or delivered, so a
 * later change to a city price or a trader percentage never rewrites history.
 */

declare(strict_types=1);

/** The zone price used for an order. */
function shipping_fee_for(int $traderId, int $cityId, ?int $regionId): float
{
    $pdo = db();

    if ($traderId > 0) {
        $stmt = $pdo->prepare('SELECT price FROM trader_prices WHERE trader_id = ? AND city_id = ? LIMIT 1');
        $stmt->execute([$traderId, $cityId]);
        $special = $stmt->fetchColumn();
        if ($special !== false && $special !== null) {
            return (float) $special;
        }
    }

    if ($regionId) {
        $stmt = $pdo->prepare('SELECT shipping_fee FROM regions WHERE id = ? LIMIT 1');
        $stmt->execute([$regionId]);
        $fee = $stmt->fetchColumn();
        if ($fee !== false && $fee !== null) {
            return (float) $fee;
        }
    }

    $stmt = $pdo->prepare('SELECT shipping_fee FROM cities WHERE id = ? LIMIT 1');
    $stmt->execute([$cityId]);
    return (float) ($stmt->fetchColumn() ?: 0);
}

/**
 * Money for one order in a given status.
 * Returns [cod_fee, handling_fee, rejection_fee, agent_commission, company_net].
 */
function order_money(float $orderCost, float $shippingFee, array $trader, ?array $agent, string $status): array
{
    $codPct = (float) setting('cod_fee_pct', '1.00');

    $cod = 0.0;
    $handling = 0.0;
    $rejection = 0.0;
    $commission = 0.0;

    if ($status === 'delivered') {
        $cod = round($orderCost * $codPct / 100, 2);
        $handling = round($orderCost * (float) $trader['receive_fee_pct'] / 100, 2);
        if ($agent && $agent['commission_type'] === 'percent') {
            // The agent's share is a percentage of the shipping fee the company charges,
            // not of the customer's goods - the goods money belongs to the trader.
            $commission = round($shippingFee * (float) $agent['delivery_pct'] / 100, 2);
        } elseif ($agent) {
            $commission = round((float) $agent['per_order_fee'], 2);
        }
    } elseif ($status === 'cancelled') {
        $rejection = round($orderCost * (float) $trader['rejection_fee_pct'] / 100, 2);
    }

    $companyNet = round($shippingFee + $cod + $handling + $rejection - $commission, 2);

    return [$cod, $handling, $rejection, $commission, $companyNet];
}

/** Next order number, e.g. ORD-2026-0015. */
function next_order_no(): string
{
    $prefix = setting('order_prefix', 'ORD');
    $year = date('Y');
    $like = $prefix . '-' . $year . '-%';

    $stmt = db()->prepare('SELECT order_no FROM orders WHERE order_no LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$like]);
    $last = $stmt->fetchColumn();

    $next = 1;
    if ($last) {
        $parts = explode('-', (string) $last);
        $next = ((int) end($parts)) + 1;
    }

    return sprintf('%s-%s-%04d', $prefix, $year, $next);
}

/** Load a trader row (throws when missing). */
function trader_row(int $id): array
{
    $stmt = db()->prepare('SELECT * FROM traders WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Trader not found.');
    }
    return $row;
}

/** Load an agent row, or null. */
function agent_row(?int $id): ?array
{
    if (!$id) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM delivery_agents WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Append a line to the order history. */
function log_status(int $orderId, string $status, ?string $note, ?int $userId): void
{
    $stmt = db()->prepare('INSERT INTO order_status_history (order_id, status, note, changed_by, created_at) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$orderId, $status, $note, $userId, date('Y-m-d H:i:s')]);
}

/**
 * Create an order with its items and its first history line.
 * $data is the decoded request body. Returns the new order id.
 */
function create_order(array $data, int $userId, ?int $forcedTraderId = null): int
{
    $traderId = $forcedTraderId ?: (int) ($data['trader_id'] ?? 0);
    if (!$traderId) {
        throw new RuntimeException('Choose the trader.');
    }
    $trader = trader_row($traderId);

    $cityId = (int) ($data['city_id'] ?? 0);
    if (!$cityId) {
        throw new RuntimeException('Choose the city.');
    }

    $customer = trim((string) ($data['customer_name'] ?? ''));
    if ($customer === '') {
        throw new RuntimeException('Enter the customer name.');
    }
    $phone = trim((string) ($data['phone1'] ?? ''));
    if ($phone === '') {
        throw new RuntimeException('Enter the customer phone number.');
    }

    $regionId = (int) ($data['region_id'] ?? 0) ?: null;
    $cost = round((float) ($data['order_cost'] ?? 0), 2);
    if ($cost < 0) {
        $cost = 0.0;
    }

    $shipping = shipping_fee_for($traderId, $cityId, $regionId);
    $agentId = (int) ($data['agent_id'] ?? 0) ?: null;
    $status = 'new';

    [$cod, $handling, $rejection, $commission] = order_money($cost, $shipping, $trader, agent_row($agentId), $status);

    $items = $data['items'] ?? [];
    if (!is_array($items)) {
        $items = [];
    }
    $cleanItems = [];
    $weight = 0.0;
    foreach ($items as $item) {
        $name = trim((string) ($item['product_name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $qty = max(1, (int) ($item['quantity'] ?? 1));
        $w = max(0.0, round((float) ($item['weight_kg'] ?? 0), 3));
        $weight += $w;
        $cleanItems[] = [$name, $qty, $w];
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO orders (order_no, trader_id, created_by, customer_name, phone1, phone2, email,
                governorate_id, city_id, region_id, address, inside_street, branch_id,
                delivery_type, shipping_type, paying_type, order_cost, total_weight,
                shipping_fee, cod_fee, handling_fee, rejection_fee, agent_commission,
                notes, status, agent_id, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        );

        $stmt->execute([
            next_order_no(),
            $traderId,
            $userId,
            $customer,
            $phone,
            trim((string) ($data['phone2'] ?? '')) ?: null,
            trim((string) ($data['email'] ?? '')) ?: null,
            (int) ($data['governorate_id'] ?? 0) ?: null,
            $cityId,
            $regionId,
            trim((string) ($data['address'] ?? '')) ?: null,
            !empty($data['inside_street']) ? 1 : 0,
            (int) ($data['branch_id'] ?? 0) ?: null,
            in_array($data['delivery_type'] ?? '', ['home', 'branch', 'pickup'], true) ? $data['delivery_type'] : 'home',
            in_array($data['shipping_type'] ?? '', ['normal', 'two_days', '24h', 'on_branch'], true) ? $data['shipping_type'] : 'normal',
            in_array($data['paying_type'] ?? '', ['cod', 'bank', 'card'], true) ? $data['paying_type'] : 'cod',
            $cost,
            round($weight, 3),
            $shipping,
            $cod,
            $handling,
            $rejection,
            $commission,
            trim((string) ($data['notes'] ?? '')) ?: null,
            $status,
            $agentId,
            date('Y-m-d H:i:s'),
        ]);

        $orderId = (int) $pdo->lastInsertId();

        if ($cleanItems) {
            $itemStmt = $pdo->prepare('INSERT INTO order_items (order_id, product_name, quantity, weight_kg) VALUES (?,?,?,?)');
            foreach ($cleanItems as $item) {
                $itemStmt->execute([$orderId, $item[0], $item[1], $item[2]]);
            }
        }

        log_status($orderId, 'new', 'Order created', $userId);

        $pdo->commit();
        return $orderId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Move an order to another status, reassigning the agent when one is given,
 * and recompute the money for the new status.
 */
function update_order_status(int $orderId, string $status, ?int $agentId, int $userId): void
{
    $allowed = ['new', 'pending', 'shipping', 'delivered', 'cancelled'];
    if (!in_array($status, $allowed, true)) {
        throw new RuntimeException('Unknown order status.');
    }

    $stmt = db()->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) {
        throw new RuntimeException('Order not found.');
    }

    $trader = trader_row((int) $order['trader_id']);
    $finalAgentId = $agentId ?: ($order['agent_id'] ? (int) $order['agent_id'] : null);
    $agent = agent_row($finalAgentId);

    [$cod, $handling, $rejection, $commission] = order_money(
        (float) $order['order_cost'],
        (float) $order['shipping_fee'],
        $trader,
        $agent,
        $status
    );

    $deliveredAt = $status === 'delivered'
        ? ($order['delivered_at'] ?: date('Y-m-d H:i:s'))
        : ($status === 'cancelled' ? null : $order['delivered_at']);

    $update = db()->prepare(
        'UPDATE orders SET status = ?, agent_id = ?, cod_fee = ?, handling_fee = ?, rejection_fee = ?,
            agent_commission = ?, delivered_at = ? WHERE id = ?'
    );
    $update->execute([$status, $finalAgentId, $cod, $handling, $rejection, $commission, $deliveredAt, $orderId]);

    $notes = [
        'new'       => 'Order reopened',
        'pending'   => 'Confirmed with trader',
        'shipping'  => 'Handed to the delivery agent',
        'delivered' => 'Delivered and cash collected',
        'cancelled' => 'Customer refused the parcel',
    ];
    log_status($orderId, $status, $notes[$status] ?? null, $userId);
}
