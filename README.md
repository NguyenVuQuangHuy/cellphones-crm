# CellphoneS CRM · Cổng bán hàng và cổng nhân viên

Đồ án CRM gồm hai cổng dùng chung một plugin WordPress. Khách hàng có thể xem sản phẩm, đăng ký tài khoản, thêm hàng vào giỏ, thanh toán thử và tra cứu bảo hành. Nhân viên có thể tra cứu IMEI, xem hồ sơ bảo hành và hỏi Gemini Copilot. Cửa hàng chạy được bằng dữ liệu mẫu. Để đối chiếu liên hệ, báo giá hay phiếu giao, cần kết nối Odoo.

## Cấu hình hệ thống

| Thành phần | Cấu hình | Dữ liệu và vai trò |
| --- | --- | --- |
| WordPress | Dịch vụ `wordpress`, image `wordpress:php8.3-apache`, cổng `127.0.0.1:8081` | Phục vụ hai cổng web, quản lý đăng nhập và phân quyền. Volume `cellphones_wp_files` lưu tệp WordPress. |
| MariaDB | Dịch vụ `database`, image `mariadb:11.4`, địa chỉ nội bộ `database:3306` | Volume `cellphones_wp_db` lưu dữ liệu WordPress và bảng `{prefix}cellphones_warranty_records`. Mỗi hồ sơ bảo hành gắn với một cặp ID phiếu giao và lô/serial trên Odoo. |
| Odoo | Dịch vụ ngoài Docker Compose, kết nối qua API JSON-2 | Quản lý sản phẩm, giá, tồn kho, liên hệ, báo giá, phiếu giao và ticket. |
| Gemini | Dịch vụ ngoài, gọi từ PHP bằng API key | Copilot trả lời câu hỏi và có thể gọi hàm tra cứu nghiệp vụ. Ví dụ, câu hỏi “Có bao nhiêu hồ sơ bảo hành theo chi nhánh?” sử dụng dữ liệu đã đồng bộ vào MariaDB. |

Thư mục `cellphones-web/` trên máy được gắn vào `/var/www/html/wp-content/plugins/cellphones-portal` trong WordPress. Xem [cấu hình Docker Compose](./docker-compose.yml).

## 1. Clone repository

Cài Git và Docker có Compose v2 trở lên. Trên Windows hoặc macOS, mở Docker Desktop và chờ Docker Engine khởi động.

```sh
git clone https://github.com/NguyenVuQuangHuy/cellphones-crm.git
cd cellphones-crm
docker compose version
```

Nếu GitHub yêu cầu xác thực, dùng tài khoản đã được cấp quyền truy cập repository.

## 2. Tạo cấu hình

Khi thiết lập lần đầu trên Windows, chạy lệnh sau trong PowerShell từ thư mục gốc. Lệnh chỉ sao chép cấu hình mẫu nếu chưa có `.env`.

```powershell
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

Trên macOS hoặc Linux, dùng `cp -n .env.example .env`. Trước lần khởi động đầu tiên, thay hai mật khẩu mẫu bằng hai mật khẩu ngẫu nhiên riêng gồm chữ và số.

| Biến trong [.env.example](./.env.example) | Cách cấu hình |
| --- | --- |
| `WP_DB_NAME`, `WP_DB_USER` | Mẫu dùng `cellphones_wp` và `cellphones`. Đây là tên database và tài khoản MariaDB của WordPress. |
| `WP_DB_PASSWORD`, `WP_DB_ROOT_PASSWORD` | Mật khẩu của tài khoản database và tài khoản root MariaDB. Tạo tài khoản quản trị website riêng ở bước 3. |
| `MOCK_MODE` | `true` để trình diễn cửa hàng với dữ liệu mẫu. Đặt `false` để đồng bộ cửa hàng hoặc tra cứu chứng từ Odoo từ cổng nhân viên. |
| `ODOO_BASE_URL`, `ODOO_DB`, `ODOO_USER_API_KEY` | URL gốc HTTPS, tên database Odoo và API key của người dùng tích hợp. Khi mô phỏng, giữ ba dòng này với giá trị trống như tệp mẫu. |
| `CACHE_TTL_SECONDS` | Mẫu đặt `300` giây. Danh mục cửa hàng giới hạn ở 60 giây. Đặt `0` để bỏ qua cache khi kiểm thử. |
| `GEMINI_API_KEY` | Khóa để gọi Gemini. Cổng nhân viên mặc định dùng `gemini-2.5-flash`. Có thể thêm `CPS_IMEI_GEMINI_MODEL` vào `.env` để chọn model riêng cho cổng này. |
| `CELLPHONES_WEBHOOK_SECRET` | Để trống nếu chưa dùng webhook. Khi bật, dùng chuỗi ngẫu nhiên từ 32 ký tự và cấu hình cùng giá trị ở bên gửi. |

Giữ `.env` ngoài Git. File `cellphones-web/config.php` có sẵn trong repository và đọc cấu hình từ `.env` được mount ở chế độ chỉ đọc trong container.

## 3. Khởi động và thiết lập WordPress

Chạy từ thư mục gốc repository.

```sh
docker compose config --quiet
docker compose up -d
docker compose ps
```

1. Mở [WordPress trên cổng 8081](http://127.0.0.1:8081/) và hoàn tất cài đặt. Tạo tài khoản quản trị WordPress trong màn hình thiết lập.
2. Đăng nhập quản trị, vào **Plugins → Installed Plugins** và kích hoạt **CellphoneS CRM Portal**. Lần kích hoạt đầu tiên sẽ tạo và đặt trang cổng khách hàng làm trang chủ.
3. Mở lại trang chủ để kiểm tra danh mục mẫu. Đăng nhập bằng tài khoản quản trị hoặc tài khoản có vai trò **Nhân viên IMEI** để mở [cổng nhân viên](http://127.0.0.1:8081/?cellphones_staff=1).

Docker chỉ lắng nghe trên `127.0.0.1:8081`. Nếu cổng bị chiếm, đổi cổng phía máy chủ trong `docker-compose.yml`, ví dụ `127.0.0.1:8082:80`, rồi chạy lại `docker compose up -d` và mở địa chỉ tương ứng.

## 4. Kết nối Odoo nếu cần

1. Trong `.env`, điền `ODOO_BASE_URL` bằng URL HTTPS của Odoo, `ODOO_DB` bằng tên cơ sở dữ liệu và `ODOO_USER_API_KEY` bằng khóa API JSON-2 của tài khoản có quyền phù hợp. Đặt `MOCK_MODE=false`. Điền `GEMINI_API_KEY` nếu muốn bật Gemini.
2. Áp dụng cấu hình bằng `docker compose up -d --force-recreate wordpress`.
3. Mở trang chủ và kiểm tra nhãn nguồn dữ liệu. **Đồng bộ trực tiếp từ Odoo** nghĩa là website vừa đọc Odoo. **Danh mục từ Odoo** nghĩa là website đang dùng cache. **Odoo tạm gián đoạn · đang dùng dữ liệu dự phòng** xuất hiện khi truy vấn lỗi.

Khi chuyển sang database Odoo khác, đối chiếu các ID trong mã với dữ liệu của môi trường mới. Ví dụ, luồng giỏ hàng dùng kho ID `1` và đội bán hàng ID `4` cho CH01, ID `5` cho CH02. Phần xử lý ticket còn dùng các trường tùy chỉnh `x_studio_*`. Xem [luồng giỏ hàng](./cellphones-web/store-account.php) và [cấu hình nghiệp vụ theo chi nhánh](./cellphones-web/api.php).

### Bốn quy trình CRM trên cổng khách hàng

Khi `MOCK_MODE=false`, các biểu mẫu có thể ghi dữ liệu vào Odoo. Dùng dữ liệu thử của nhóm khi kiểm tra các luồng sau.

| Quy trình | Thao tác của khách | Kết quả trên Odoo |
| --- | --- | --- |
| QT01 · Tư vấn mua hàng | Chọn sản phẩm, chi nhánh và gửi nhu cầu tư vấn. | Website tìm hoặc tạo liên hệ (`res.partner`) rồi ghi nhận cơ hội (`crm.lead`) cho đội bán hàng. Yêu cầu được phân loại rõ là bảo hành sẽ chuyển sang Helpdesk. |
| QT02 · Đặt hàng | Khách vãng lai có thể gửi đơn COD. Khách đã đăng nhập có thể chọn COD hoặc thanh toán thử. | Odoo Sales lưu báo giá nháp (`sale.order`) cùng các dòng sản phẩm (`sale.order.line`). Khi thanh toán thử, dùng mã báo giá để đối chiếu trong Sales. |
| QT03 · Tiếp nhận bảo hành | Nhập thiết bị, tình trạng, thông tin liên hệ và chi nhánh tiếp nhận. | Helpdesk tạo phiếu (`helpdesk.ticket`) ở giai đoạn **Chờ khách / Chờ linh kiện** và trả mã phiếu về website. |
| QT04 · Tra cứu tiến độ | Nhập số điện thoại đã dùng khi gửi yêu cầu. | Website hiển thị các phiếu chưa đóng của số đó, kèm trạng thái lệnh sửa chữa (`repair.order`) nếu phiếu đã có lệnh liên kết. |

**Thử tra cứu khi chưa kết nối Odoo.** Đặt `MOCK_MODE=true`, mở phần tra cứu tiến độ và nhập số mẫu `0909112233`. Dữ liệu mô phỏng trả về phiếu `00042` cùng lệnh sửa chữa `WH/RO/00003`.

### Bán hàng, tài khoản và thanh toán thử

Khách đăng ký tại **Đăng nhập → Đăng ký** trên trang chủ. WordPress quản lý mật khẩu. Khi bật kết nối Odoo, website tạo liên hệ có tên, email, số điện thoại và mã tham chiếu riêng. Những lần đăng nhập sau dùng lại liên hệ đó.

Giỏ của khách vãng lai được lưu trên trình duyệt. Khi khách đăng nhập qua cửa hàng, website gộp giỏ này vào giỏ của tài khoản. Thêm, xóa hoặc đổi số lượng sau khi đăng nhập sẽ cập nhật các dòng trên cùng một báo giá nháp trong Odoo Sales.

Để thử thanh toán, mở **Giỏ hàng → Thông tin nhận hàng**, chọn **Thanh toán thử**, điền địa chỉ và gửi. Trang hiển thị mã báo giá cùng tổng tiền do Odoo tính. Báo giá có ghi chú TEST, chi nhánh và thông tin nhận hàng. Số tiền thực thu là 0 đồng. Có thể đối chiếu mã vừa nhận trong Odoo Sales.

### Hiển thị và cập nhật sản phẩm

Trong chế độ kết nối Odoo, website lấy các biến thể đang hoạt động và được phép bán, có mã nội bộ bắt đầu bằng `SP-` hoặc đã bật xuất bản website trong Odoo. Sửa tên, giá, tồn kho, mô tả bán hàng, thuộc tính biến thể hoặc ảnh trên Odoo để thay đổi nội dung hiển thị. Lưu trữ sản phẩm hoặc tắt quyền bán để gỡ khỏi danh mục.

Trang danh mục đang mở kiểm tra lại mỗi 60 giây và khi người dùng quay lại tab. Máy chủ dùng bộ nhớ đệm tối đa 60 giây theo `CACHE_TTL_SECONDS`. Khi kiểm thử có thể đặt giá trị này bằng `0` rồi tải lại trang để đọc trực tiếp. Trong chế độ mô phỏng, website lấy sản phẩm từ tệp dữ liệu mẫu.

Ảnh của biến thể trong Odoo được ưu tiên. Khi thiếu ảnh, danh mục dùng ảnh dòng máy đã đối chiếu theo mã và tên, có liên kết nguồn ở phần chi tiết. Các sản phẩm còn lại dùng ảnh nhóm có chú thích “Ảnh minh họa”.

| Tệp danh mục | Công dụng |
| --- | --- |
| [products_fallback.json](./cellphones-web/data/products_fallback.json) | Danh sách 45 sản phẩm dùng khi mô phỏng hoặc khi truy vấn Odoo lỗi. Danh mục trực tiếp đọc theo từng trang từ Odoo và có thể hiển thị hơn 45 sản phẩm. |
| [product-photos.json](./cellphones-web/data/product-photos.json) | Ghép mã và tên sản phẩm với tệp ảnh, nguồn ảnh và thông số bổ sung. |
| `cellphones-web/cache/store-catalog-<mã kết nối>.json` | Cache tự sinh theo URL và database Odoo. Git bỏ qua tệp này. Có thể xóa để lần tải danh mục tiếp theo truy vấn lại Odoo. |

### Kiểm tra đồng bộ sau khi cấu hình

Dùng tài khoản và sản phẩm thử với `MOCK_MODE=false`. Mỗi bước có thể đối chiếu trực tiếp trên hệ thống tương ứng.

| Thao tác trên website | Kết quả cần kiểm tra |
| --- | --- |
| Đăng ký bằng email thử rồi đăng nhập lại | Trong **Odoo → Contacts**, tìm liên hệ theo email. Những lần đăng nhập tiếp theo dùng cùng liên hệ. |
| Thêm sản phẩm rồi đổi số lượng khi đã đăng nhập | Trong **Odoo → Sales → Quotations**, báo giá nháp của liên hệ có dòng sản phẩm với số lượng mới. |
| Chọn **Thanh toán thử** | Tra mã báo giá hiển thị trên web trong Odoo. Đối chiếu tổng tiền, chi nhánh, địa chỉ giao hàng và ghi chú TEST. |
| Đổi giá một sản phẩm đủ điều kiện trên Odoo | Mở lại danh mục khi cache hết hạn, kiểm tra nhãn nguồn và so sánh giá của cùng mã sản phẩm. |
| Mở cổng nhân viên bằng tài khoản có quyền | Xem danh sách hồ sơ. Khi bật Gemini, hỏi tổng số hồ sơ bảo hành và đối chiếu với danh sách đã đồng bộ. |

### Triển khai HTTPS và đồng bộ IMEI

Khi chạy `docker compose up -d`, dịch vụ `warranty-sync` đọc các dòng giao hàng từ Odoo theo đợt 50 dòng, nghỉ 60 giây giữa các đợt. Dịch vụ chỉ chạy đồng bộ khi plugin đang bật và `MOCK_MODE=false`. Dịch vụ bổ sung hồ sơ còn thiếu cho máy quản lý theo serial, đã giao cho khách theo đơn bán. Cách này dùng được ở localhost ngay cả khi webhook của Odoo trỏ về một máy chủ khác. Cổng nhân viên đang mở làm mới danh sách mỗi 30 giây. Xem log bằng `docker compose logs --tail=50 warranty-sync`.

1. Nếu cần truy cập từ bên ngoài máy chủ, đặt reverse proxy HTTPS trước WordPress, chuyển tiếp về `127.0.0.1:8081` và cấu hình URL WordPress theo tên miền HTTPS. Với proxy chạy trên cùng máy chủ, giữ nguyên cấu hình cổng loopback. Cấu hình WordPress nhận diện HTTPS từ proxy tin cậy.
2. Để bật webhook, đặt `CELLPHONES_WEBHOOK_SECRET` là chuỗi ngẫu nhiên tối thiểu 32 ký tự trong `.env`, rồi chạy lại lệnh áp dụng cấu hình. Bên gửi xác thực bằng header `X-Cellphones-Webhook`. Nếu Odoo Studio không hỗ trợ header tùy chỉnh, dùng đầu chuyển tiếp xác thực nguồn Odoo trước khi thêm header.
3. Cấu hình Automation của Odoo gửi ID phiếu giao `stock.picking` khi phiếu giao bán cho khách chuyển sang `done`, và gửi ID `helpdesk.ticket` khi tạo hoặc thay đổi các trường đầu vào liên quan đến bảo hành. Dùng các đường dẫn sau trên tên miền HTTPS của WordPress.

| Sự kiện | Đường dẫn REST | Đường dẫn khi dùng permalink mặc định |
| --- | --- | --- |
| Phiếu giao | `/wp-json/cellphones/v1/webhooks/odoo/delivery` | `/?rest_route=/cellphones/v1/webhooks/odoo/delivery` |
| Phiếu hỗ trợ | `/wp-json/cellphones/v1/webhooks/odoo/ticket` | `/?rest_route=/cellphones/v1/webhooks/odoo/ticket` |

Để nhập hồ sơ IMEI từ các phiếu giao đã hoàn tất trước khi bật Automation, chạy lệnh dưới đây sau khi thiết lập WordPress và kích hoạt plugin.

```sh
docker compose exec wordpress php /var/www/html/wp-content/plugins/cellphones-portal/custom-app/import-deliveries.php
```

## Vận hành

| Việc cần làm | Lệnh |
| --- | --- |
| Xem trạng thái | `docker compose ps` |
| Xem log | `docker compose logs --tail=100 wordpress database` |
| Dừng dịch vụ | `docker compose stop` |
| Chạy lại dịch vụ | `docker compose up -d` |
| Gỡ container và mạng Compose, giữ dữ liệu | `docker compose down` |

Khi dùng lại volume MariaDB, giữ thông tin kết nối trong `.env` khớp với cơ sở dữ liệu đã khởi tạo. Đổi giá trị mật khẩu trong file không tự đổi mật khẩu đã lưu trong MariaDB. Lệnh `docker compose down -v` xóa các volume WordPress và MariaDB của dự án.

## Vị trí mã nguồn

- [Điểm khởi động plugin](./cellphones-web/cellphones-portal.php) nạp module nhân viên và đăng ký shortcode `[cellphones_crm_portal]`. Có thể đặt shortcode này vào một trang WordPress để hiển thị cổng khách.
- **Cổng khách** gửi `POST` dạng JSON tới `api.php` với hai trường `action` và `data`. Năm thao tác là `get_products`, `create_lead`, `create_order` (COD vãng lai), `create_ticket` và `check_ticket`. Phản hồi gồm `ok`, `code`, `message` và `data`. Xem [API cổng khách](./cellphones-web/api.php).
- **Tài khoản và giỏ hàng đã đăng nhập** dùng WordPress AJAX tại `wp-admin/admin-ajax.php`, với action `cps_store` và nonce do WordPress cấp. Đây là nơi xử lý đồng bộ giỏ và thanh toán thử. Xem [mã tài khoản và giỏ hàng](./cellphones-web/store-account.php).
- **Cổng nhân viên** dùng mã trong `cellphones-web/custom-app/`, gồm tra cứu IMEI, bảo hành, webhook và Gemini. Các route REST nằm dưới `cellphones/v1`. Tra cứu và chat yêu cầu quyền nhân viên hoặc quản trị cùng nonce WordPress. Đồng bộ thủ công yêu cầu quyền quản trị. Xem [đăng ký route và kiểm tra quyền](./cellphones-web/custom-app/bootstrap.php).
- Khi cần kiểm tra đồng bộ, xem [mã lấy danh mục](./cellphones-web/catalog.php), [kết nối Odoo](./cellphones-web/odoo-client.php) và [cấu hình plugin](./cellphones-web/config.php).
