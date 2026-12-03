<?php
declare(strict_types=1);
require_once __DIR__ . '/odoo-client.php';

function product_category(string $code, string $path): string {
    foreach (['Điện thoại', 'Laptop', 'Tablet', 'Đồng hồ thông minh', 'Âm thanh', 'Phụ kiện'] as $category) {
        if (in_array($category, explode(' / ', $path), true)) return $category;
    }
    return match (true) {
        str_starts_with($code, 'SP-LAP-'), str_starts_with($code, 'SP-MAC-') => 'Laptop',
        str_starts_with($code, 'SP-TAB-') => 'Tablet', str_starts_with($code, 'SP-SW-') => 'Đồng hồ thông minh',
        str_starts_with($code, 'SP-AU-') => 'Âm thanh', str_starts_with($code, 'SP-PK-') => 'Phụ kiện',
        str_starts_with($code, 'SP-') => 'Điện thoại', default => 'Khác'
    };
}

function storefront_catalog(): array {
    $catalog = products();
    $photos = json_decode(file_get_contents(__DIR__ . '/data/product-photos.json'), true);
    foreach ($catalog['items'] as &$item) {
        $photo = $photos[$item['default_code']] ?? null;
        if ($photo && $photo['name'] === $item['name']) {
            if (empty($item['image'])) $item['model_photo'] = $photo['file'];
            $item['photo_source'] = $photo['source'];
            if (empty($item['specs'])) {
                foreach ($photo['specs'] ?? [] as $label=>$value) {
                    $item['specs'][] = ['label'=>$label,'value'=>$value];
                }
            }
        }
    }
    unset($item);
    return $catalog;
}

function products(): array {
    $fallback = __DIR__ . '/data/products_fallback.json';
    $cache = __DIR__ . '/cache/store-catalog-' . substr(hash('sha256', ODOO_BASE_URL . '/' . ODOO_DB), 0, 16) . '.json';
    if (MOCK_MODE) return ['items' => json_decode(file_get_contents($fallback), true), 'source' => 'mock_fallback'];
    if (is_file($cache) && time() - filemtime($cache) < min(60, CACHE_TTL_SECONDS)) {
        $items = json_decode((string) file_get_contents($cache), true);
        if (is_array($items)) return ['items' => $items, 'source' => 'cache'];
    }
    try {
        $items = [];
        $lastId = 0;
        do {
            $page = result_rows(odoo_call('product.product', 'search_read', [
                'domain' => [['id','>',$lastId], ['active','=',true], ['sale_ok','=',true], '|',
                    ['default_code','=ilike','SP-%'], ['is_published','=',true]],
                'fields' => ['id','default_code','name','lst_price','qty_available','description_sale','categ_id','image_256','product_template_attribute_value_ids'],
                'order' => 'id asc', 'limit' => 100
            ]));
            $attributeIds = [];
            foreach ($page as $row) {
                foreach ($row['product_template_attribute_value_ids'] as $id) $attributeIds[$id] = $id;
            }
            $attributes = $attributeIds ? array_column(result_rows(odoo_call('product.template.attribute.value','search_read',[
                'domain'=>[['id','in',array_values($attributeIds)]], 'fields'=>['name','attribute_id'],
            ])), null, 'id') : [];
            foreach ($page as $row) {
                $lastId = (int) $row['id'];
                $row['category'] = product_category((string) $row['default_code'], (string) ($row['categ_id'][1] ?? ''));
                $row['list_price'] = (float) $row['lst_price'];
                $row['default_code'] = $row['default_code'] ?: '';
                $row['specs'] = [];
                foreach ($row['product_template_attribute_value_ids'] as $attributeId) {
                    $value = $attributes[$attributeId] ?? null;
                    if ($value) $row['specs'][] = ['label'=>$value['attribute_id'][1], 'value'=>$value['name']];
                }
                $bytes = $row['image_256'] ? base64_decode($row['image_256'], true) : false;
                $mime = $bytes ? (@getimagesizefromstring($bytes)['mime'] ?? '') : '';
                if (in_array($mime, ['image/jpeg','image/png','image/webp','image/gif'], true)) {
                    $row['image'] = 'data:' . $mime . ';base64,' . $row['image_256'];
                }
                unset($row['image_256'], $row['lst_price'], $row['categ_id'], $row['product_template_attribute_value_ids']);
                $items[] = $row;
            }
        } while (count($page) === 100);
        if (is_writable(dirname($cache))) {
            $temp = tempnam(dirname($cache), 'catalog-');
            if ($temp !== false) {
                if (file_put_contents($temp, json_encode($items, JSON_THROW_ON_ERROR)) !== false) rename($temp, $cache);
                if (file_exists($temp)) unlink($temp);
            }
        }
        return ['items' => $items, 'source' => 'odoo_live'];
    } catch (Throwable $error) {
        return ['items' => json_decode(file_get_contents($fallback), true), 'source' => 'fallback_on_error'];
    }
}
