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

Sao chép `.env.example` thành `.env` cùng thư mục với `docker-compose.yml`. Trước khi khởi động, thay hai mật khẩu mẫu bằng hai giá trị riêng. Dùng mật khẩu ngẫu nhiên gồm chữ và số để tương thích với cách Docker Compose và PHP đọc file.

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

### Bán hàng, tài khoản và thanh toán thử

Khách đăng ký tại **Đăng nhập → Đăng ký** trên trang chủ. WordPress quản lý mật khẩu. Khi bật kết nối Odoo, website tạo liên hệ có tên, email, số điện thoại và mã tham chiếu riêng. Những lần đăng nhập sau dùng lại liên hệ đó.

Giỏ của khách vãng lai được lưu trên trình duyệt. Khi khách đăng nhập qua cửa hàng, website gộp giỏ này vào giỏ của tài khoản. Thêm, xóa hoặc đổi số lượng sau khi đăng nhập sẽ cập nhật các dòng trên cùng một báo giá nháp trong Odoo Sales.

Để thử thanh toán, mở **Giỏ hàng → Thông tin nhận hàng**, chọn **Thanh toán thử**, điền địa chỉ và gửi. Trang hiển thị mã báo giá cùng tổng tiền do Odoo tính. Báo giá có ghi chú TEST, chi nhánh và thông tin nhận hàng. Số tiền thực thu là 0 đồng. Có thể đối chiếu mã vừa nhận trong Odoo Sales.

### Hiển thị và cập nhật sản phẩm

Trong chế độ kết nối Odoo, website lấy các biến thể đang hoạt động và được phép bán, có mã nội bộ bắt đầu bằng `SP-` hoặc đã bật xuất bản website trong Odoo. Sửa tên, giá, tồn kho, mô tả bán hàng, thuộc tính biến thể hoặc ảnh trên Odoo để thay đổi nội dung hiển thị. Lưu trữ sản phẩm hoặc tắt quyền bán để gỡ khỏi danh mục.

Trang danh mục đang mở kiểm tra lại mỗi 60 giây và khi người dùng quay lại tab. Máy chủ dùng bộ nhớ đệm tối đa 60 giây theo `CACHE_TTL_SECONDS`. Khi kiểm thử có thể đặt giá trị này bằng `0` rồi tải lại trang để đọc trực tiếp. Trong chế độ mô phỏng, website lấy sản phẩm từ tệp dữ liệu mẫu.

Ảnh của biến thể trong Odoo được ưu tiên. Khi thiếu ảnh, danh mục dùng ảnh dòng máy đã đối chiếu theo mã và tên, có liên kết nguồn ở phần chi tiết. Các sản phẩm còn lại dùng ảnh nhóm có chú thích “Ảnh minh họa”.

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
