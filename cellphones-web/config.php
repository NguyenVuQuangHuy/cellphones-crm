<?php
declare(strict_types=1);

$settingsFile = '/run/secrets/cellphones.env';
if (PHP_SAPI === 'cli' && !is_file($settingsFile)) {
    $settingsFile = dirname(__DIR__) . '/.env';
}
if (!is_readable($settingsFile)) {
    throw new RuntimeException('Không đọc được file cấu hình .env.');
}
$settings = parse_ini_file($settingsFile, false, INI_SCANNER_RAW);
if ($settings === false) {
    throw new RuntimeException('Sai định dạng file cấu hình .env.');
}

$get = static function (string $name) use ($settings): string {
    if (!array_key_exists($name, $settings)) {
        throw new RuntimeException("Thiếu biến {$name} trong file .env.");
    }

    return (string) $settings[$name];
};

$mockMode = filter_var(
    $get('MOCK_MODE'),
    FILTER_VALIDATE_BOOLEAN,
    FILTER_NULL_ON_FAILURE
);
if ($mockMode === null) {
    throw new RuntimeException('MOCK_MODE phải là true hoặc false.');
}

$cacheTtl = filter_var($get('CACHE_TTL_SECONDS'), FILTER_VALIDATE_INT);
if (!is_int($cacheTtl) || $cacheTtl < 0) {
    throw new RuntimeException('CACHE_TTL_SECONDS phải là số nguyên không âm.');
}
// Bật true để phát triển và kiểm thử giao diện mà không cần khóa API.
define('MOCK_MODE', $mockMode);
define('ODOO_BASE_URL', $get('ODOO_BASE_URL'));
define('ODOO_DB', $get('ODOO_DB'));
define('ODOO_USER_API_KEY', $get('ODOO_USER_API_KEY'));

// Tùy chọn QT01: để trống để dùng luồng fallback CRM an toàn.
define('GEMINI_API_KEY', trim((string) ($settings['GEMINI_API_KEY'] ?? '')));
define('GEMINI_MODEL', 'gemini-2.5-flash');
define('CPS_IMEI_GEMINI_KEY', GEMINI_API_KEY !== '' ? GEMINI_API_KEY : (string) ($settings['CPS_IMEI_GEMINI_KEY'] ?? ''));
if (!defined('CELLPHONES_WEBHOOK_SECRET')) {
    define('CELLPHONES_WEBHOOK_SECRET', getenv('CELLPHONES_WEBHOOK_SECRET') ?: ($settings['CELLPHONES_WEBHOOK_SECRET'] ?? ''));
}
define('CPS_IMEI_GEMINI_MODEL', (string) ($settings['CPS_IMEI_GEMINI_MODEL'] ?? GEMINI_MODEL));

define('CACHE_TTL_SECONDS', $cacheTtl);
define('DEMO_PREFIX', '[WP-DEMO]');
