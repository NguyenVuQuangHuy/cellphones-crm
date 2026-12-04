<?php
// Chạy trong container WordPress để nhập các phiếu đã giao trước khi bật webhook.
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once '/var/www/html/wp-load.php';

$missingBatch = in_array('--missing-batch', $argv, true);
if ($missingBatch && !function_exists('cps_imei_config')) {
    exit;
}
cps_imei_config();
if ($missingBatch && MOCK_MODE) {
    exit;
}
$lastLine = $missingBatch ? (int) get_option('cps_imei_import_cursor', 0) : 0;
$lastPicking = 0;
$processed = [];
$errors = 0;
try {
    do {
        $domain = cps_imei_delivery_domain();
        $domain[] = ['id', '>', $lastLine];
        $lines = cps_imei_read('stock.move.line', $domain, ['id', 'picking_id', 'lot_id'], 50, 'id asc');
        $stored = [];
        if ($missingBatch && $lines) {
            cps_imei_schema();
            $pickingIds = array_unique(array_map(static fn($line) => (int) $line['picking_id'][0], $lines));
            $table = $wpdb->prefix . 'cellphones_warranty_records';
            $placeholders = implode(',', array_fill(0, count($pickingIds), '%d'));
            $pairs = $wpdb->get_results($wpdb->prepare(
                "SELECT odoo_picking_id, odoo_lot_id FROM `$table` WHERE odoo_picking_id IN ($placeholders)",
                array_values($pickingIds)
            ), ARRAY_A);
            if ($wpdb->last_error) {
                throw new RuntimeException('Không đọc được danh sách hồ sơ đã đồng bộ.');
            }
            foreach ($pairs as $pair) {
                $stored[$pair['odoo_picking_id']][$pair['odoo_lot_id']] = true;
            }
        }
        foreach ($lines as $line) {
            $lastLine = (int) $line['id'];
            $id = (int) $line['picking_id'][0];
            if (isset($processed[$id]) || isset($stored[$id][$line['lot_id'][0] ?? 0])) {
                continue;
            }
            $processed[$id] = true;
            try {
                cps_imei_sync_delivery($id);
                echo "Đã xử lý phiếu $id.\n";
            } catch (DomainException $error) {
                fwrite(STDERR, "Phiếu $id: " . $error->getMessage() . "\n");
                $errors++;
            }
            $lastPicking = $id;
        }
        if ($missingBatch) {
            // Quay lại đầu danh sách để bắt cả dòng tạo sớm nhưng giao xong muộn.
            update_option('cps_imei_import_cursor', count($lines) === 50 ? $lastLine : 0, false);
            break;
        }
    } while ($lines);
} catch (Throwable $error) {
    fwrite(STDERR, "Dừng nhập sau phiếu $lastPicking. Kiểm tra quyền đọc Odoo và kết nối MariaDB.\n");
    exit(1);
}
exit($errors > 0 ? 1 : 0);
