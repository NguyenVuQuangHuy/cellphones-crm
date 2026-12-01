# CellphoneS CRM Customer Portal

Cổng khách hàng phục vụ đồ án CRM, chạy trên WordPress và MariaDB bằng Docker Compose. Chế độ mô phỏng dùng dữ liệu mẫu để trình diễn. Có thể kết nối Odoo để sử dụng dữ liệu nghiệp vụ.

## 1. Clone repository

Cài Git và Docker có Compose v2 trở lên. Trên Windows hoặc macOS, mở Docker Desktop và chờ Docker Engine khởi động.

```sh
git clone https://github.com/NguyenVuQuangHuy/cellphones-crm.git
cd cellphones-crm
docker compose version
```

Nếu GitHub yêu cầu xác thực, dùng tài khoản đã được cấp quyền truy cập repository.

## 2. Tạo cấu hình

Tạo file `.env` cùng thư mục với `docker-compose.yml`. Sao chép nội dung dưới đây và thay hai mật khẩu mẫu bằng hai giá trị riêng trước khi khởi động. Dùng mật khẩu ngẫu nhiên gồm chữ và số để tương thích với cách Docker Compose và PHP đọc file.

```dotenv
WP_DB_NAME=cellphones_wp
WP_DB_USER=cellphones
WP_DB_PASSWORD=CHANGE_ME_DB_PASSWORD
WP_DB_ROOT_PASSWORD=CHANGE_ME_ROOT_PASSWORD

MOCK_MODE=true
ODOO_BASE_URL=
ODOO_DB=
ODOO_USER_API_KEY=
CACHE_TTL_SECONDS=300

GEMINI_API_KEY=
CELLPHONES_WEBHOOK_SECRET=
```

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
3. Mở trang chủ và kiểm tra nhãn nguồn dữ liệu. `Dữ liệu Odoo` cho biết danh mục được lấy từ Odoo. `Dữ liệu cache Odoo` cho biết danh mục đang được đọc từ bộ nhớ đệm. Nguồn dự phòng cho biết danh mục đang dùng dữ liệu mẫu.

Chế độ kết nối Odoo có thể tạo hồ sơ CRM, đơn bán hàng và phiếu bảo hành. Chỉ gửi biểu mẫu thử bằng dữ liệu được phép dùng trong môi trường của nhóm.

### Triển khai HTTPS và đồng bộ IMEI

1. Nếu cần truy cập từ bên ngoài máy chủ, đặt reverse proxy HTTPS trước WordPress, chuyển tiếp về `127.0.0.1:8081` và cấu hình URL WordPress theo tên miền HTTPS. Với proxy chạy trên cùng máy chủ, giữ nguyên cấu hình cổng loopback. Cấu hình WordPress nhận diện HTTPS từ proxy tin cậy.
2. Để bật webhook, đặt `CELLPHONES_WEBHOOK_SECRET` là chuỗi ngẫu nhiên tối thiểu 32 ký tự trong `.env`, rồi chạy lại lệnh áp dụng cấu hình. Bên gửi xác thực bằng header `X-Cellphones-Webhook`. Nếu Odoo Studio không hỗ trợ header tùy chỉnh, dùng đầu chuyển tiếp xác thực nguồn Odoo trước khi thêm header.
3. Cấu hình Automation của Odoo gửi ID phiếu giao `stock.picking` khi phiếu giao bán cho khách chuyển sang `done`, và gửi ID `helpdesk.ticket` khi tạo hoặc thay đổi các trường đầu vào liên quan đến bảo hành. Dùng các đường dẫn sau trên tên miền HTTPS của WordPress.

| Sự kiện | Đường dẫn REST | Đường dẫn khi dùng permalink mặc định |
| --- | --- | --- |
| Phiếu giao | `/wp-json/cellphones/v1/webhooks/odoo/delivery` | `/?rest_route=/cellphones/v1/webhooks/odoo/delivery` |
| Phiếu hỗ trợ | `/wp-json/cellphones/v1/webhooks/odoo/ticket` | `/?rest_route=/cellphones/v1/webhooks/odoo/ticket` |

Để nhập hồ sơ IMEI từ các phiếu giao đã hoàn tất trước khi bật Automation, chạy lệnh sau sau khi WordPress và plugin đã được thiết lập.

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

Xem thêm [đặc tả nghiệp vụ và API](./DAC_TA_WEB_PHP_ODOO_CRM.md).
