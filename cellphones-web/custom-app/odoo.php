<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/odoo-client.php';

function cps_imei_config(): void {
    require_once dirname(__DIR__) . '/config.php';
}

function cps_imei_read(string $model, array $domain, array $fields, int $limit = 0, string $order = ''): array {
    cps_imei_config();
    if (MOCK_MODE) {
        throw new DomainException('Tắt MOCK_MODE trong config.php để đọc chứng từ Odoo.');
    }
    $payload = ['domain' => $domain, 'fields' => $fields];
    if ($limit > 0) {
        $payload['limit'] = $limit;
    }
    if ($order !== '') {
        $payload['order'] = $order;
    }
    return result_rows(odoo_call($model, 'search_read', $payload));
}
