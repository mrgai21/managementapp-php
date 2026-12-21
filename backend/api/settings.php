<?php
/**
 * Settings endpoint.
 *   GET  api/settings.php?action=list
 *   POST api/settings.php?action=save
 */

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_logged_in()) {
    json_fail('You are not signed in.', 401);
}

$action = str_input('action', 'list');
$pdo = db();

/** The settings shown on the screen, in order, with a human label. */
const SETTING_FIELDS = [
    'company_name'              => ['label' => 'Company name', 'type' => 'text', 'help' => 'Shown in the sidebar and on reports.'],
    'company_phone'             => ['label' => 'Company phone', 'type' => 'text', 'help' => 'Printed on the financial report.'],
    'currency'                  => ['label' => 'Currency', 'type' => 'text', 'help' => 'EGP by default.'],
    'order_prefix'              => ['label' => 'Order number prefix', 'type' => 'text', 'help' => 'ORD gives ORD-2026-0001.'],
    'cod_fee_pct'               => ['label' => 'COD collection fee %', 'type' => 'number', 'help' => 'Charged on the cash collected from the customer. 1% matches the Egyptian courier market.'],
    'vat_pct'                   => ['label' => 'VAT %', 'type' => 'number', 'help' => 'Egyptian price lists exclude 14% VAT. Used on the financial report.'],
    'default_receive_fee_pct'   => ['label' => 'Default trader receive fee %', 'type' => 'number', 'help' => 'Used when a new trader is added.'],
    'default_rejection_fee_pct' => ['label' => 'Default rejection fee %', 'type' => 'number', 'help' => 'Charged when a parcel comes back.'],
    'default_delivery_pct'      => ['label' => 'Default agent commission %', 'type' => 'number', 'help' => 'Used when a new delivery agent is added.'],
    'remittance_days'           => ['label' => 'Remittance days', 'type' => 'number', 'help' => 'Days between delivery and paying the trader.'],
];

if ($action === 'list') {
    require_api_perm('settings', 'view');

    $values = [];
    foreach ($pdo->query('SELECT setting_key, setting_value FROM settings') as $row) {
        $values[$row['setting_key']] = $row['setting_value'];
    }

    $fields = [];
    foreach (SETTING_FIELDS as $key => $meta) {
        $fields[] = array_merge(['key' => $key, 'value' => $values[$key] ?? ''], $meta);
    }

    json_out(['ok' => true, 'fields' => $fields]);
}

if ($action === 'save') {
    require_api_perm('settings', 'edit');
    csrf_check();

    $body = json_body();
    $values = $body['values'] ?? [];
    if (!is_array($values)) {
        json_fail('Nothing to save.');
    }

    $stmt = $pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ?');
    $insert = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?,?)');

    $pdo->beginTransaction();
    try {
        foreach (SETTING_FIELDS as $key => $meta) {
            if (!array_key_exists($key, $values)) {
                continue;
            }
            $value = trim((string) $values[$key]);
            if ($meta['type'] === 'number' && !is_numeric($value)) {
                throw new RuntimeException('"' . $meta['label'] . '" must be a number.');
            }
            $exists = $pdo->prepare('SELECT COUNT(*) FROM settings WHERE setting_key = ?');
            $exists->execute([$key]);
            if ((int) $exists->fetchColumn() > 0) {
                $stmt->execute([$value, $key]);
            } else {
                $insert->execute([$key, $value]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_fail($e->getMessage(), 400);
    }

    json_out(['ok' => true, 'message' => 'Settings saved.']);
}

json_fail('Unknown action.', 404);
