<?php
declare(strict_types=1);
function odoo_call(string $model, string $method, array $payload): array {
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL chưa được bật.');
    $url = rtrim(ODOO_BASE_URL, '/') . "/json/2/{$model}/{$method}";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . ODOO_USER_API_KEY,
            'X-Odoo-Database: ' . ODOO_DB,
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json'
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($raw === false || $error !== '') throw new RuntimeException('Không thể kết nối Odoo.');
    $decoded = json_decode($raw, true);
    if ($status < 200 || $status >= 300) {
        $detail = is_array($decoded) ? (string) ($decoded['message'] ?? $decoded['error']['message'] ?? '') : '';
        throw new RuntimeException($detail !== '' ? $detail : "Odoo trả lỗi HTTP {$status}");
    }
    if (json_last_error() !== JSON_ERROR_NONE) throw new RuntimeException('Phản hồi Odoo không hợp lệ.');
    return is_array($decoded) ? $decoded : ['result' => $decoded];
}

function result_rows(array $response): array {
    $value = $response['result'] ?? $response;
    return is_array($value) ? $value : [];
}

function created_id(array $response): int {
    $value = $response['result'] ?? $response;
    if (is_int($value)) return $value;
    if (is_array($value)) {
        if (isset($value[0]) && is_numeric($value[0])) return (int) $value[0];
        if (isset($value['id'])) return (int) $value['id'];
    }
    throw new RuntimeException('Odoo không trả về ID bản ghi mới.');
}
