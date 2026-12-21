<?php
/**
 * AL-ARABI Shipment System - configuration
 *
 * These are the default XAMPP settings: user "root", empty password.
 * Change them here if your MySQL user is different.
 */

return [
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'alarabi_shipment',
        'user'     => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],

    'app' => [
        'name'        => 'AL-ARABI Shipment System',
        'short_name'  => 'AL-ARABI',
        'initials'    => 'AR',
        'base_url'    => '/managementapp',
        'currency'    => 'EGP',
        'timezone'    => 'Africa/Cairo',
        'per_page'    => 10,
    ],
];
