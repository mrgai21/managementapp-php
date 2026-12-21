<?php
/**
 * AL-ARABI Shipment System - configuration example
 *
 * Copy this file to app/config.php and change the values for your machine.
 * app/config.php is ignored by git so local credentials never leave your computer.
 *
 * The defaults below match a fresh XAMPP install: user "root", empty password.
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
