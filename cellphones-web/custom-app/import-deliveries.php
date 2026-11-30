<?php
// Chạy trong container WordPress để nhập các phiếu đã giao trước khi bật webhook.
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once '/var/www/html/wp-load.php';

$lastLine = 0;
$lastPicking = 0;
$processed = [];
$errors = 0;
try {
    do {
        $domain = cps_imei_delivery_domain();
        $domain[] = ['id', '>', $lastLine];
        $lines = cps_imei_read('stock.move.line', $domain, ['id', 'picking_id'], 50, 'id asc');
        foreach ($lines as $line) {
            $lastLine = (int) $line['id'];
            $id = (int) $line['picking_id'][0];
            if (isset($processed[$id])) {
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
    } while ($lines);
} catch (Throwable $error) {
    fwrite(STDERR, "Dừng nhập sau phiếu $lastPicking. Kiểm tra quyền đọc Odoo và kết nối MariaDB.\n");
    exit(1);
}
exit($errors > 0 ? 1 : 0);
