<?php
require_once __DIR__ . '/warrantly.php';
require_once __DIR__ . '/database.php';
$ngayBaoHanh = cellphone_warrantly_dates('2026-11-21 09:09:18');

// Một hồ sơ cho chiếc máy thực tế đã giao.
$hoSo = [
    'imei'            => 'IMEI-358899001122001',
    'odoo_picking_id' => 18,
    'odoo_lot_id'     => 1,
    'odoo_product_id' => 146,
    'odoo_order_id'   => 50,
    'odoo_customer_id'=> 267,
    'branch_code'     => 'CH01',
    'purchase_date'   => $ngayBaoHanh['start'],
    'warranty_start'  => $ngayBaoHanh['start'],
    'warranty_end'    => $ngayBaoHanh['end'],
];
print_r($hoSo);
if (PHP_SAPI === 'cli' && defined('ABSPATH')) {
    cellphones_save_warranty_record($hoSo);
    echo "Đã xử lý hồ sơ bảo hành.\n";
}
?>