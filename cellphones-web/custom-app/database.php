<?php

function cellphones_save_warranty_record(array $hoSo): void
{
    global $wpdb;

    $table = $wpdb->prefix . 'cellphones_warranty_records';

    $sql = $wpdb->prepare(
        "INSERT INTO `$table` (
            imei, odoo_picking_id, odoo_lot_id,
            odoo_product_id, odoo_order_id, odoo_customer_id,
            branch_code, purchase_date, warranty_start, warranty_end, created_at, updated_at
        ) VALUES (%s, %d, %d, %d, %d, NULLIF(%d,0), NULLIF(%s,''), NULLIF(%s,''), NULLIF(%s,''), NULLIF(%s,''), UTC_TIMESTAMP(), UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE
            imei = VALUES(imei), odoo_product_id = VALUES(odoo_product_id),
            odoo_customer_id = VALUES(odoo_customer_id), odoo_order_id = VALUES(odoo_order_id),
            branch_code = VALUES(branch_code), purchase_date = COALESCE(purchase_date, VALUES(purchase_date)),
            warranty_start = COALESCE(warranty_start, VALUES(warranty_start)),
            warranty_end = COALESCE(warranty_end, VALUES(warranty_end))",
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

function cps_imei_schema(): void {
    global $wpdb;
    if (get_option('cps_imei_schema') === '1') {
        return;
    }
    $table = $wpdb->prefix . 'cellphones_warranty_records';
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        imei varchar(64) NOT NULL,
        odoo_picking_id bigint unsigned NOT NULL,
        odoo_lot_id bigint unsigned NOT NULL,
        odoo_product_id bigint unsigned NOT NULL,
        odoo_order_id bigint unsigned NOT NULL,
        odoo_customer_id bigint unsigned DEFAULT NULL,
        branch_code varchar(16) DEFAULT NULL,
        purchase_date date DEFAULT NULL,
        warranty_start date DEFAULT NULL,
        warranty_end date DEFAULT NULL,
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY picking_lot (odoo_picking_id,odoo_lot_id),
        KEY imei_lookup (imei)
    ) $charset;");
    $keys = $wpdb->get_results("SHOW INDEX FROM `$table` WHERE Key_name='picking_lot'", ARRAY_A);
    $columns = array_column($keys ?: [], 'Column_name', 'Seq_in_index');
    ksort($columns);
    if (array_values($columns) !== ['odoo_picking_id','odoo_lot_id'] || (int)$keys[0]['Non_unique'] !== 0) {
        throw new RuntimeException('Chưa tạo được bảng bảo hành.');
    }
    update_option('cps_imei_schema', '1');
}

function cps_imei_records(string $imei): array {
    global $wpdb;
    cps_imei_schema();
    $table = $wpdb->prefix . 'cellphones_warranty_records';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT imei,odoo_picking_id,odoo_lot_id,odoo_product_id,odoo_order_id,branch_code,purchase_date,warranty_start,warranty_end
         FROM `$table` WHERE imei=%s AND BINARY imei=BINARY %s ORDER BY id DESC", $imei, $imei
    ), ARRAY_A);
    if ($wpdb->last_error) {
        throw new RuntimeException('Lỗi đọc hồ sơ.');
    }
    return $rows ?: [];
}

function cps_imei_warranty_summary(): array
{
    global $wpdb;
    cps_imei_schema();
    $table = $wpdb->prefix . 'cellphones_warranty_records';
    $rows = $wpdb->get_results("SELECT branch_code, COUNT(*) AS records FROM `$table` GROUP BY branch_code", ARRAY_A);
    if ($wpdb->last_error) {
        throw new DomainException('Chưa đọc được số lượng hồ sơ bảo hành. Vui lòng thử lại.');
    }
    $counts = array_fill_keys(array_keys(CPS_IMEI_LOCATIONS), 0);
    foreach ($rows as $row) {
        $branch = $row['branch_code'] ?: 'Chưa xác định chi nhánh';
        $counts[$branch] = ($counts[$branch] ?? 0) + (int) $row['records'];
    }
    return ['tổng số hồ sơ' => array_sum($counts), 'theo chi nhánh' => $counts,
        'nguồn' => 'Hồ sơ bảo hành đã đồng bộ trên cổng nhân viên', 'thời điểm' => wp_date(DATE_ATOM)];
}

function cps_imei_list_records(mixed $search, int $page): array
{
    global $wpdb;
    if (!is_string($search) || strlen($search) > 64 || $page > 10000000) {
        throw new InvalidArgumentException('Bộ lọc hoặc số trang không hợp lệ.');
    }
    cps_imei_schema();
    $table = $wpdb->prefix . 'cellphones_warranty_records';
    $size = 25;
    $pattern = '%' . $wpdb->esc_like(trim($search)) . '%';
    $sql = $wpdb->prepare(
        "SELECT imei, branch_code, purchase_date, warranty_end
         FROM `$table` WHERE imei LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d",
        $pattern, $size + 1, ($page - 1) * $size
    );
    $rows = $wpdb->get_results($sql, ARRAY_A);
    if ($wpdb->last_error) {
        throw new RuntimeException('Không đọc được danh sách bảo hành.');
    }
    return ['rows' => array_slice($rows, 0, $size), 'has_next' => count($rows) > $size];
}
