<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/odoo.php';

$idPhieu = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($idPhieu === false) {
    fwrite(STDERR, "Cách dùng: php doc_phieu_giao.php <ID phiếu giao>\n");
    exit(1);
}

try {
    $phieu = cps_imei_read('stock.picking', [['id', '=', $idPhieu]], ['name', 'state', 'date_done'], 1);
    if (!$phieu) {
        fwrite(STDERR, "Không tìm thấy phiếu giao.\n");
        exit(1);
    }
    print_r($phieu[0]);
} catch (Throwable $e) {
    fwrite(STDERR, "Đọc Odoo thất bại. Kiểm tra kết nối và quyền đọc phiếu giao.\n");
    exit(1);
}
