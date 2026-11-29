<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../odoo-client.php';

$idPhieu = 18;

$yeuCau = [
    'domain' => [['id', '=', $idPhieu]],
    'fields' => ['name', 'state', 'date_done'],
    'limit' => 1,
];