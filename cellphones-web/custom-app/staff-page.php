<?php
defined('ABSPATH') || exit;

function cps_imei_app_url(): string
{
    return add_query_arg('cellphones_staff', '1', home_url('/'));
}

function cps_imei_staff_page(): string
{
    if (!is_user_logged_in()) {
        return '<a href="' . esc_url(wp_login_url(cps_imei_app_url())) . '">Đăng nhập cổng nhân viên</a>';
    }
    if (!cps_imei_staff_allowed()) {
        return '<p>Tài khoản chưa được cấp quyền tra cứu IMEI.</p>';
    }
    wp_enqueue_style('cps-imei', plugins_url('staff.css', __FILE__), [], '2.2');
    wp_enqueue_script('cps-imei', plugins_url('staff.js', __FILE__), [], '2.2', true);
    ob_start();
    ?>
    <main class="cps-imei" data-rest="<?= esc_url(rest_url('cellphones/v1/')) ?>" data-nonce="<?= esc_attr(wp_create_nonce('wp_rest')) ?>">
        <header class="imei-bar"><div class="imei-bar-inner">
            <div class="imei-brand"><img src="<?= esc_url(cellphones_portal_logo_url()) ?>" alt="" width="38" height="38">
                <div><strong>CellphoneS</strong><span>Cổng nhân viên</span></div></div>
            <a href="<?= esc_url(home_url('/')) ?>">Cổng khách hàng</a>
        </div></header>
        <div class="imei-workspace">
            <section class="imei-records">
                <h1>Hồ sơ bảo hành</h1>
                <a class="imei-jump" href="#imei-copilot">Mở Gemini Copilot ↓</a>
                <div class="imei-register">
                <label class="imei-search">Lọc theo IMEI / serial
                    <input type="search" maxlength="64" autocomplete="off" placeholder="Nhập toàn bộ hoặc một phần mã máy" data-filter>
                </label>
                <div class="imei-scroll"><table>
                    <thead><tr><th>IMEI / serial</th><th>Nơi giao</th><th>Ngày mua</th><th>Hết hạn</th></tr></thead>
                    <tbody></tbody>
                </table></div>
                <div class="imei-list-footer"><p data-list-status role="status"></p>
                <nav aria-label="Phân trang hồ sơ"><button data-prev disabled>Trang trước</button>
                    <span data-page></span><button data-next disabled>Trang sau</button></nav>
                </div></div>
                <section class="imei-detail" hidden><header><h2>Chi tiết hồ sơ</h2><button type="button" data-close>Đóng</button></header>
                    <div data-detail aria-live="polite"></div></section>
            </section>
            <aside class="imei-copilot" id="imei-copilot" aria-labelledby="imei-chat-title">
                <header><span class="imei-spark" aria-hidden="true">✦</span><h2 id="imei-chat-title">Gemini Copilot</h2></header>
                <div class="imei-chat-body">
                <div class="imei-starters"><p>Bạn muốn tìm hiểu điều gì?</p>
                    <button type="button" data-prompt>Có bao nhiêu hồ sơ bảo hành?</button>
                    <button type="button" data-prompt>So sánh số hồ sơ giữa các chi nhánh.</button>
                </div>
                <div class="imei-thread" role="log" aria-label="Cuộc trò chuyện"></div>
                </div>
                <form data-chat><label for="imei-message">Tin nhắn</label>
                    <div><textarea id="imei-message" name="message" rows="2" placeholder="Hỏi Gemini hoặc đặt câu hỏi tiếp…" maxlength="1500" required></textarea>
                    <button>Gửi</button></div>
                </form>
            </aside>
        </div>
    </main>
    <?php
    return ob_get_clean();
}
add_shortcode('cellphones_staff_portal', 'cps_imei_staff_page');

add_action('template_redirect', static function () {
    if (($_GET['cellphones_staff'] ?? '') !== '1') {
        return;
    }
    nocache_headers();
    if (!is_user_logged_in()) {
        auth_redirect();
        exit;
    }
    if (!cps_imei_staff_allowed()) {
        wp_die('Tài khoản chưa được cấp quyền tra cứu IMEI.', '', ['response' => 403]);
    }
    $page = cps_imei_staff_page();
    ?><!doctype html>
    <html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Cổng nhân viên | CellphoneS</title>
    <link rel="icon" type="image/svg+xml" sizes="any" href="<?= esc_url(cellphones_portal_logo_url()) ?>">
    <?php wp_print_styles(['cps-imei']); ?></head>
    <body class="imei-app"><?= $page ?><?php wp_scripts()->do_items(['cps-imei'], 1); ?></body></html><?php
    exit;
}, 0);

add_action('admin_menu', static function () {
    add_management_page('Bảo hành IMEI', 'Bảo hành IMEI', 'manage_options', 'cellphones-imei', static function () {
        echo '<div class="wrap"><h1>Bảo hành IMEI</h1><p><a class="button button-primary" href="' .
            esc_url(cps_imei_app_url()) . '">Mở cổng nhân viên</a></p></div>';
    });
});
