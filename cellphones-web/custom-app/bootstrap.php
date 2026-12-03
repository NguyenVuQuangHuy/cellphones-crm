<?php
declare(strict_types=1);
defined('ABSPATH') || exit;

require_once __DIR__ . '/odoo.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/warrantly.php';
require_once __DIR__ . '/devices.php';
require_once __DIR__ . '/ticket.php';
require_once __DIR__ . '/copilot.php';

function cps_imei_id(mixed $value): int {
    if (!is_int($value) && !is_string($value)) {
        throw new InvalidArgumentException('ID chứng từ không hợp lệ.');
    }
    $id = filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id) {
        throw new InvalidArgumentException('Nhập ID Odoo là số nguyên dương.');
    }
    return $id;
}

function cps_imei_serial(mixed $value): string {
    $imei = is_string($value) ? trim($value) : '';
    if ($imei === '' || strlen($imei)>64 || preg_match('/[[:cntrl:]]/',$imei)) {
        throw new InvalidArgumentException('Nhập IMEI/serial hợp lệ, tối đa 64 byte.');
    }
    return $imei;
}

function cps_imei_staff_allowed(): bool {
    return current_user_can('manage_options') || current_user_can('cellphones_lookup_imei');
}

add_action('admin_init',static function () {
    if (current_user_can('manage_options') && !get_role('cellphones_imei_staff')) {
        add_role('cellphones_imei_staff','Nhân viên IMEI',['read'=>true,'cellphones_lookup_imei'=>true]);
    }
});

function cps_imei_webhook_allowed(WP_REST_Request $request): bool {
    cps_imei_config();
    $secret = defined('CELLPHONES_WEBHOOK_SECRET') ? CELLPHONES_WEBHOOK_SECRET : getenv('CELLPHONES_WEBHOOK_SECRET');
    return is_ssl() && is_string($secret) && strlen($secret)>=32
        && hash_equals($secret,(string)$request->get_header('X-Cellphones-Webhook'));
}

function cps_imei_sync_request(array $data, string $type): array
{
    switch ($type) {
        case 'delivery':
            $model = 'stock.picking';
            $idField = 'picking_id';
            break;
        case 'ticket':
            $model = 'helpdesk.ticket';
            $idField = 'ticket_id';
            break;
        default:
            throw new InvalidArgumentException('Chọn loại chứng từ.');
    }

    if (isset($data['_model']) && $data['_model'] !== $model) {
        throw new InvalidArgumentException('Loại chứng từ không khớp.');
    }

    // Form quản trị gửi record_id. Automation của Odoo có thể gửi _id.
    $id = cps_imei_id($data[$idField] ?? $data['record_id'] ?? $data['_id'] ?? $data['id'] ?? null);
    if ($type === 'delivery') {
        return cps_imei_sync_delivery($id);
    }

    return cps_imei_verify_ticket($id);
}

function cps_imei_handle_request(WP_REST_Request $request)
{
    $data = $request->get_json_params() ?? [];
    $route = strtolower(rtrim($request->get_route(), '/'));
    try {
        switch ($route) {
            case '/cellphones/v1/staff/imei/records':
                $result = cps_imei_list_records($data['search'] ?? '', cps_imei_id($data['page'] ?? 1));
                break;
            case '/cellphones/v1/staff/imei/lookup':
                $result = cps_imei_lookup(cps_imei_serial($data['imei'] ?? ''));
                break;
            case '/cellphones/v1/staff/copilot/chat':
                $result = cps_imei_copilot($data);
                break;
            case '/cellphones/v1/admin/sync':
                $type = $data['type'] ?? '';
                if (!is_string($type)) {
                    throw new InvalidArgumentException('Chọn loại chứng từ.');
                }
                $result = cps_imei_sync_request($data, $type);
                break;
            case '/cellphones/v1/webhooks/odoo/delivery':
            case '/cellphones/v1/webhooks/odoo/ticket':
                cps_imei_sync_request($data, basename($route));
                $result = ['processed' => true];
                break;
            default:
                return new WP_Error('cellphones_imei_route', 'Không tìm thấy chức năng.', ['status' => 404]);
        }
        return ['ok' => true, 'data' => $result];
    } catch (CPS_IMEI_Chat_Exception $error) {
        return new WP_Error('cellphones_chat_error', $error->getMessage(), ['status' => $error->getCode()]);
    } catch (InvalidArgumentException | DomainException $error) {
        return new WP_Error('cellphones_imei_error', $error->getMessage(), ['status' => 400]);
    } catch (Throwable $error) {
        error_log(sprintf('Cellphones IMEI %s: %s at %s:%d', $route, get_class($error), basename($error->getFile()), $error->getLine()));
        return new WP_Error('cellphones_imei_error', 'Không hoàn tất được yêu cầu.', ['status' => 502]);
    }
}

function cps_imei_staff_request_allowed(WP_REST_Request $request): bool
{
    return wp_verify_nonce((string) $request->get_header('X-WP-Nonce'), 'wp_rest') && cps_imei_staff_allowed();
}

function cps_imei_admin_request_allowed(WP_REST_Request $request): bool
{
    return wp_verify_nonce((string) $request->get_header('X-WP-Nonce'), 'wp_rest') && current_user_can('manage_options');
}

add_action('rest_api_init', static function () {
    $routes = [
        '/staff/imei/records' => 'cps_imei_staff_request_allowed',
        '/staff/imei/lookup' => 'cps_imei_staff_request_allowed',
        '/staff/copilot/chat' => 'cps_imei_staff_request_allowed',
        '/admin/sync' => 'cps_imei_admin_request_allowed',
        '/webhooks/odoo/delivery' => 'cps_imei_webhook_allowed',
        '/webhooks/odoo/ticket' => 'cps_imei_webhook_allowed',
    ];
    foreach ($routes as $path => $permission) {
        register_rest_route('cellphones/v1', $path, [
            'methods' => 'POST',
            'permission_callback' => $permission,
            'callback' => 'cps_imei_handle_request',
        ]);
    }
});

require_once __DIR__ . '/staff-page.php';
