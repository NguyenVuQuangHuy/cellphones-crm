<?php
declare(strict_types=1);
defined('ABSPATH') || exit;
require_once __DIR__ . '/catalog.php';

add_filter('show_admin_bar', static function (bool $show): bool {
    return $show && (current_user_can('edit_posts') || current_user_can('cellphones_lookup_imei') || !get_user_meta(get_current_user_id(), '_cps_phone', true));
});

function cps_store_meta(string $field): string {
    return '_cps_shop_' . substr(hash('sha256', (MOCK_MODE ? 'mock' : ODOO_BASE_URL) . ODOO_DB), 0, 12) . '_' . $field;
}

function cps_store_partner(WP_User $user): int {
    $key = cps_store_meta('partner');
    $id = (int) get_user_meta($user->ID, $key, true);
    if ($id) return $id;
    $ref = 'WP-' . substr(hash('sha256', wp_salt('auth') . ':' . $user->ID), 0, 24);
    if (MOCK_MODE) return $user->ID;
    $rows = result_rows(odoo_call('res.partner', 'search_read', ['domain'=>[['ref','=',$ref]], 'fields'=>['id'], 'limit'=>1]));
    if ($rows) {
        $id = (int) $rows[0]['id'];
    } else {
        $result = odoo_call('res.partner', 'create', ['vals_list'=>[['ref'=>$ref, 'name'=>$user->display_name,
            'email'=>$user->user_email, 'phone'=>(string) get_user_meta($user->ID, '_cps_phone', true)]]]);
        $id = cps_store_created_id($result);
    }
    update_user_meta($user->ID, $key, $id);
    return $id;
}

function cps_store_created_id(array $result): int {
    $value = $result['result'] ?? $result;
    $id = is_array($value) ? ($value[0] ?? $value['id'] ?? 0) : $value;
    if (!is_numeric($id) || (int) $id <= 0) throw new RuntimeException('Missing Odoo ID');
    return (int) $id;
}

function cps_store_cart(WP_User $user): array {
    $key = cps_store_meta('cart');
    $cart = get_user_meta($user->ID, $key, true);
    if (!is_array($cart)) {
        $cart = ['token'=>wp_generate_uuid4(), 'revision'=>0, 'items'=>[], 'order_id'=>0];
        update_user_meta($user->ID, $key, $cart);
    }
    return $cart;
}

function cps_store_items(mixed $items): array {
    if (!is_array($items) || count($items) > 200) throw new DomainException('Giỏ hàng không hợp lệ.');
    if (!$items) return [];
    $catalog = products();
    if ($catalog['source'] === 'fallback_on_error') throw new RuntimeException('Catalog offline');
    $map = array_column($catalog['items'], null, 'id');
    $cart = [];
    foreach ($items as $row) {
        $id = filter_var($row['product_id'] ?? '', FILTER_VALIDATE_INT);
        $qty = filter_var($row['qty'] ?? '', FILTER_VALIDATE_INT);
        if (!isset($map[$id]) || isset($cart[$id]) || !$qty || $qty < 1 || $qty > 99) {
            throw new DomainException('Có sản phẩm đã ngừng bán hoặc số lượng ngoài mức 1–99. Vui lòng kiểm tra giỏ.');
        }
        $p = $map[$id];
        $cart[$id] = ['product_id'=>$id, 'qty'=>$qty, 'name'=>$p['name'], 'code'=>$p['default_code'], 'price'=>(float)$p['list_price']];
    }
    return array_values($cart);
}

function cps_store_save_draft(WP_User $user, array $cart, array $items, array $checkout): array {
    $ref = 'WP-' . $cart['token'];
    $total = array_sum(array_map(static fn($line) => $line['price'] * $line['qty'], $items));
    if (MOCK_MODE) return ['id'=>0, 'name'=>'DEMO-' . substr($cart['token'], 0, 8), 'amount_total'=>round($total * 1.1)];
    $partner = cps_store_partner($user);
    $domain = [['partner_id','=',$partner], ['client_order_ref','=',$ref]];
    $orders = result_rows(odoo_call('sale.order', 'search_read', ['domain'=>$domain, 'fields'=>['id','state','order_line'], 'limit'=>1]));
    $order = $orders[0] ?? null;
    if ($order && $order['state'] !== 'draft') throw new DomainException('Báo giá đã được xử lý trên Odoo. Vui lòng liên hệ chi nhánh.');
    if (!$order && !$items) return ['id'=>0];
    $commands = [];
    $remaining = array_column($items, 'qty', 'product_id');
    if (!empty($order['order_line'])) {
        $lines = result_rows(odoo_call('sale.order.line','search_read',['domain'=>[['id','in',$order['order_line']]],
            'fields'=>['product_id','product_uom_qty','display_type']]));
        foreach ($lines as $line) {
            if ($line['display_type']) continue;
            $product = (int) ($line['product_id'][0] ?? 0);
            if (!isset($remaining[$product])) $commands[] = [2, $line['id'], 0];
            elseif ((float)$line['product_uom_qty'] !== (float)$remaining[$product]) $commands[] = [1,$line['id'],['product_uom_qty'=>$remaining[$product]]];
            unset($remaining[$product]);
        }
    }
    foreach ($remaining as $id=>$qty) $commands[] = [0,0,['product_id'=>$id,'product_uom_qty'=>$qty]];
    $vals = [];
    if ($commands) $vals['order_line'] = $commands;
    if ($checkout) {
        $label = $checkout['payment'] === 'test' ? 'THANH TOÁN TEST · Không thu tiền' : 'Thanh toán khi nhận hàng';
        $vals['note'] = '<p>' . esc_html($label . ' · ' . $checkout['branch']) . '</p><p>' .
            esc_html(implode(' · ', [$checkout['customer_name'], $checkout['phone'], $checkout['email'], $checkout['address']])) .
            '</p><p>' . esc_html($checkout['note']) . '</p>';
        $vals['team_id'] = $checkout['branch'] === 'CH01' ? 4 : 5;
    }
    if ($order) {
        $id = (int) $order['id'];
        if ($vals) odoo_call('sale.order','write',['ids'=>[$id],'vals'=>$vals]);
    } else {
        $vals += ['partner_id'=>$partner,'warehouse_id'=>1, 'client_order_ref'=>$ref,'origin'=>'CellphoneS Web'];
        $id = cps_store_created_id(odoo_call('sale.order','create',['vals_list'=>[$vals]]));
    }
    $rows = result_rows(odoo_call('sale.order','search_read',['domain'=>[['id','=',$id]],'fields'=>['name','amount_total','state'],'limit'=>1]));
    if (!$rows) throw new RuntimeException('Draft readback failed');
    return $rows[0];
}

function cps_store_customer_action(WP_User $user, string $op, array $data): array {
    global $wpdb;
    require_once __DIR__ . '/config.php';
    $lock = 'cps-store-' . md5($wpdb->prefix . ':' . $user->ID);
    if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 8)', $lock)) !== 1) throw new RuntimeException('Busy');
    try {
        wp_cache_delete($user->ID, 'user_meta');
        if ($op === 'account' && get_user_meta($user->ID, '_cps_phone', true)) cps_store_partner($user);
        $cart = cps_store_cart($user);
        if ($op === 'account') return ['name'=>$user->display_name,'email'=>$user->user_email,
            'phone'=>(string)get_user_meta($user->ID,'_cps_phone',true),'cart'=>$cart,'mock'=>MOCK_MODE];
        $token = $data['token'] ?? '';
        if ($op === 'merge' && !empty($cart['transfer']) && $cart['transfer'] === ($data['transfer'] ?? '')) return ['cart'=>$cart];
        if ($op === 'checkout' && isset($cart['receipt']) && $cart['receipt']['token'] === $token) return ['cart'=>$cart,'receipt'=>$cart['receipt']];
        if ($token !== $cart['token'] || ($data['revision'] ?? null) !== $cart['revision']) {
            throw new DomainException('Giỏ hàng đã thay đổi ở phiên khác. Tải lại trang để lấy bản mới nhất.');
        }
        if ($op === 'cart' || $op === 'merge') {
            $items = cps_store_items($data['items'] ?? null);
            if ($op === 'merge') {
                if (!wp_is_uuid($data['transfer'] ?? '')) throw new DomainException('Mã giỏ hàng không hợp lệ.');
                $merged = array_column($cart['items'], null, 'product_id');
                foreach ($items as $item) {
                    $id = $item['product_id'];
                    $item['qty'] = min(99, $item['qty'] + ($merged[$id]['qty'] ?? 0));
                    $merged[$id] = $item;
                }
                $items = cps_store_items(array_values($merged));
                $cart['transfer'] = $data['transfer'];
            }
            $order = cps_store_save_draft($user,$cart,$items,[]);
            $cart['order_id'] = $order['id'];
            $cart['items'] = $items;
            $cart['revision']++;
        } elseif ($op === 'checkout') {
            if (!$cart['items']) throw new DomainException('Giỏ hàng đang trống.');
            $form = [];
            foreach (['customer_name','email','phone','address','branch','note','payment'] as $field) {
                $form[$field] = sanitize_text_field($data[$field] ?? '');
            }
            if (!$form['address'] || !$form['customer_name'] || !preg_match('/^0[35789][0-9]{8}$/D',$form['phone']) ||
                ($form['email'] && !is_email($form['email'])) || !in_array($form['branch'],['CH01','CH02'],true) ||
                !in_array($form['payment'],['test','cod'],true)) throw new DomainException('Kiểm tra lại thông tin nhận hàng và phương thức thanh toán.');
            $items = cps_store_items($cart['items']);
            $order = cps_store_save_draft($user,$cart,$items,$form);
            $receipt = ['token'=>$token,'reference'=>$order['name'],'total'=>$order['amount_total'],'payment'=>$form['payment']];
            $cart = ['token'=>wp_generate_uuid4(),'revision'=>0,'items'=>[],'order_id'=>0,'receipt'=>$receipt,'transfer'=>$cart['transfer'] ?? ''];
        } else {
            throw new DomainException('Thao tác không hợp lệ.');
        }
        update_user_meta($user->ID,cps_store_meta('cart'),$cart);
        return ['cart'=>$cart,'receipt'=>$receipt ?? null];
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function cps_store_ajax(): void {
    $origin = get_http_origin();
    $siteOrigin = wp_parse_url(home_url('/'));
    $expected = $siteOrigin['scheme'] . '://' . $siteOrigin['host'] . (isset($siteOrigin['port']) ? ':' . $siteOrigin['port'] : '');
    if ($origin && $origin !== $expected && !is_allowed_http_origin($origin)) wp_send_json_error(['message'=>'Nguồn yêu cầu không hợp lệ.'],403);
    check_ajax_referer('cps_store','nonce');
    $data = json_decode(wp_unslash($_POST['data'] ?? ''),true);
    if (!is_array($data)) wp_send_json_error(['message'=>'Dữ liệu không hợp lệ.'],400);
    $op = $data['op'] ?? '';
    try {
        if (in_array($op,['login','register'],true)) {
            if (is_user_logged_in()) throw new DomainException('Bạn đã đăng nhập. Hãy tải lại trang.');
            $email = trim((string)($data['email'] ?? ''));
            $pass = $data['password'] ?? '';
            if (!is_email($email) || !is_string($pass) || !$pass || strlen($pass)>4096) throw new DomainException('Kiểm tra email và mật khẩu.');
            $key = 'cps_auth_' . md5($op . ($_SERVER['REMOTE_ADDR'] ?? ''));
            $attempts = (int)get_transient($key);
            if ($attempts >= 15) throw new DomainException('Có nhiều yêu cầu liên tiếp. Thử lại sau 5 phút.');
            set_transient($key,$attempts+1,300);
            if ($op === 'register') {
                $name = sanitize_text_field($data['name'] ?? '');
                $phone = sanitize_text_field($data['phone'] ?? '');
                if (!$name || mb_strlen($pass)<8 || !preg_match('/^0[35789][0-9]{8}$/D',$phone)) throw new DomainException('Nhập tên, số di động Việt Nam và mật khẩu từ 8 ký tự.');
                $id = wp_insert_user(['user_login'=>'shop_' . wp_generate_uuid4(), 'user_email'=>$email, 'user_pass'=>$pass,
                    'display_name'=>$name, 'role'=>'subscriber', 'meta_input'=>['_cps_phone'=>$phone]]);
                if (is_wp_error($id)) throw new DomainException('Chưa tạo được tài khoản. Nếu đã đăng ký, hãy đăng nhập.');
                try { cps_store_customer_action(get_userdata($id),'account',[]); }
                catch (Throwable $e) { wp_send_json_success(['message'=>'Đã tạo tài khoản. Đăng nhập để thử lại đồng bộ Odoo.']); }
                wp_send_json_success(['message'=>'Đăng ký thành công. Bạn có thể đăng nhập bằng email này.']);
            }
            $user = wp_signon(['user_login'=>$email,'user_password'=>$pass,'remember'=>false],is_ssl());
            if (is_wp_error($user)) throw new DomainException('Email hoặc mật khẩu chưa đúng.');
            delete_transient($key);
            wp_send_json_success(['reload'=>true]);
        }
        if (!is_user_logged_in()) wp_send_json_error(['message'=>'Vui lòng đăng nhập để tiếp tục.'],401);
        wp_send_json_success(cps_store_customer_action(wp_get_current_user(),$op,$data));
    } catch (DomainException $e) {
        wp_send_json_error(['message'=>$e->getMessage()],400);
    } catch (Throwable $e) {
        wp_send_json_error(['message'=>'Chưa đồng bộ được với Odoo. Vui lòng thử lại hoặc tải lại trang để kiểm tra.'],503);
    }
}
add_action('wp_ajax_cps_store','cps_store_ajax');
add_action('wp_ajax_nopriv_cps_store','cps_store_ajax');
