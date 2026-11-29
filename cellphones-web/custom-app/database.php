<?php

function cellphones_save_warranty_record(array $hoSo): void
{
    global $wpdb;

    $table = $wpdb->prefix . 'cellphones_warranty_records';

    $sql = $wpdb->prepare(
        "INSERT INTO `$table` (
            imei, odoo_picking_id, odoo_lot_id,
            odoo_product_id, odoo_order_id, odoo_customer_id,
            branch_code, purchase_date, warranty_start, warranty_end
        ) VALUES (%s, %d, %d, %d, %d, %d, %s, %s, %s, %s)
        ON DUPLICATE KEY UPDATE id = id",
        $hoSo['imei'],
        $hoSo['odoo_picking_id'],
        $hoSo['odoo_lot_id'],
        $hoSo['odoo_product_id'],
        $hoSo['odoo_order_id'],
        $hoSo['odoo_customer_id'],
        $hoSo['branch_code'],
        $hoSo['purchase_date'],
        $hoSo['warranty_start'],
        $hoSo['warranty_end']
    );

    if ($wpdb->query($sql) === false) {
        throw new RuntimeException('Không lưu được hồ sơ bảo hành.');
    }
}