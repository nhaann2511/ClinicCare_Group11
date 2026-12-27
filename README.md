# ClinicCare_Group11
Ứng dụng web mô phỏng quy trình quản lý phòng khám ngoại trú, xây dựng bằng HTML, CSS, JavaScript, PHP và MySQL/MariaDB.
> **Lưu ý:** Đây là sản phẩm đồ án/demo. Chỉ sử dụng dữ liệu giả lập trên máy cục bộ. Không đưa dữ liệu bệnh nhân thật hoặc thông tin đăng nhập cá nhân lên GitHub/GitLab. Không sử dụng phần mềm này để thay thế hệ thống y tế chuyên dụng.
1. Công nghệ sử dụng
Frontend: HTML5, CSS3, JavaScript.
Backend: PHP 8.x, PDO.
Cơ sở dữ liệu: MySQL hoặc MariaDB.
Môi trường phát triển khuyến nghị: Windows + WampServer, phpMyAdmin, Chrome/Edge.
Node.js chỉ cần nếu muốn chạy lệnh kiểm tra cú pháp JavaScript; không bắt buộc để chạy website.
2. Cấu trúc repository
```text
ClinicCare-Nhom11/
├── assets/
│   ├── app.js
│   ├── clinical.js
│   ├── pro.js
│   └── style.css
├── docs/
│   ├── Ket_qua_API.txt
│   └── Kiem_thu_ban_goc.txt
├── database.sql              # Script tạo database, bảng và dữ liệu demo
├── index.html                # Trang giao diện chính
├── api.php                   # API, phiên đăng nhập, phân quyền và lịch hẹn
├── clinical.php              # Nghiệp vụ khám, đơn thuốc, thu tiền/cấp phát
├── pro.php                   # Tiếp nhận, kho, hoàn tiền và báo cáo
├── config.php                # Cấu hình kết nối MySQL qua PDO
├── save_chat.php
├── save_chat.js
├── kiem_tra_database.php     # Kiểm tra database trên localhost
├── package.json              # Lệnh kiểm tra JavaScript (tùy chọn)
├── package-lock.json
├── .gitignore
└── README.md
```
Các tệp PHP ở thư mục gốc là có chủ đích vì ứng dụng đang tham chiếu chúng theo đường dẫn tương đối. Không tự ý chuyển chúng vào thư mục con nếu chưa cập nhật toàn bộ đường dẫn `require`, `fetch` và API trong mã nguồn.
3. Yêu cầu môi trường
Windows 10/11.
WampServer (Apache + PHP 8.x + MySQL/MariaDB + phpMyAdmin).
PHP bật các extension: `pdo_mysql`, `mbstring`, `ctype`, `session`.
Trình duyệt Chrome hoặc Microsoft Edge.
Dung lượng trống đủ để cài WampServer và lưu database.
4. Cài đặt và chạy trên máy local (WampServer)
Bước 1 – Giải nén và chép source
Giải nén repository hoặc file ZIP.
Chép thư mục dự án vào thư mục web của WampServer, ví dụ:
`C:\wamp64\www\ClinicCare-Nhom11`
Kiểm tra `index.html`, `config.php`, `api.php`, `clinical.php`, `pro.php` nằm trực tiếp trong thư mục `ClinicCare-Nhom11`, không bị lồng thêm một cấp thư mục.
Bước 2 – Khởi động máy chủ
Mở WampServer.
Khởi động Apache và MySQL/MariaDB.
Đợi biểu tượng WampServer báo dịch vụ đã hoạt động.
Mở phpMyAdmin tại `http://localhost/phpmyadmin/`.
Bước 3 – Tạo cơ sở dữ liệu
Trong phpMyAdmin, chọn tab Import (Nhập).
Chọn file `database.sql` trong thư mục dự án.
Chọn bộ ký tự UTF-8 nếu được hỏi.
Nhấn Go/Thực hiện để chạy script.
File `database.sql` tự tạo và chọn database tên `quan_ly_phong_kham`, tạo các bảng và thêm dữ liệu mẫu cần thiết. Tài khoản MySQL dùng để import phải có quyền tạo database, tạo bảng và thay đổi cấu trúc.
Nếu đã có database cũ: sao lưu trước khi import. Script có nhiều câu lệnh `CREATE TABLE IF NOT EXISTS` và dữ liệu mẫu có điều kiện, nhưng không bảo đảm nâng cấp an toàn mọi cấu trúc database cũ. Không import đè lên dữ liệu thật hoặc database đang sử dụng.
Bước 4 – Cấu hình kết nối database
Mở `config.php` bằng Visual Studio Code hoặc Notepad++ và kiểm tra các biến:
```php
$host = '127.0.0.1';
$port = 3306; // Thường là 3306; một số máy MariaDB dùng 3307
$dbname = 'quan_ly_phong_kham';
$username = 'root';
$password = ''; // Điền mật khẩu MySQL nếu máy của bạn có đặt
```
Điền đúng tài khoản, mật khẩu và cổng MySQL/MariaDB trên máy. Không sử dụng mật khẩu minh họa này trên máy chủ công khai; không commit thông tin đăng nhập cá nhân lên repository.
Bước 5 – Kiểm tra và mở website
Mở trang kiểm tra database:
`http://localhost/ClinicCare-Nhom11/kiem_tra_database.php`
Nếu trang báo database và các bảng hợp lệ, mở website:
`http://localhost/ClinicCare-Nhom11/`
Nhấn `Ctrl + F5` để tải lại tài nguyên mới.
Không mở trực tiếp `index.html` bằng đường dẫn `file://`, vì các chức năng PHP/API cần chạy qua Apache hoặc PHP server.
5. Chạy bằng PHP built-in server (tùy chọn)
Nếu máy đã cài PHP và MySQL/MariaDB:
Import `database.sql` bằng phpMyAdmin hoặc công cụ MySQL.
Cấu hình `config.php`.
Mở Terminal tại thư mục dự án.
Chạy:
```bash
php -S 127.0.0.1:8181
```
Mở `http://127.0.0.1:8181/`.
Dừng máy chủ bằng `Ctrl + C`.
Lưu ý: PHP CLI có thể sử dụng tệp `php.ini` khác với PHP chạy qua Apache. Nếu thiếu `pdo_mysql`, cần bật extension cho đúng môi trường đang chạy.
6. Tài khoản demo
Mật khẩu mặc định của các tài khoản được tạo trong database mới là `demo123`.
Email	Vai trò
`long@gmail.com`	Bệnh nhân
`tai@gmail.com`	Tiếp tân
`huy@gmail.com`	Bác sĩ Nội tổng quát
`nhi@gmail.com`	Bác sĩ Nhi khoa
`duocsi@gmail.com`	Dược sĩ
`nhan@gmail.com`	Trưởng phòng khám
Nếu database đã tồn tại và tài khoản đã được đổi mật khẩu, script không ghi đè mật khẩu cũ. Chỉ dùng tài khoản demo với dữ liệu giả lập.
7. Kịch bản chạy thử chức năng
Tiếp tân: mở Hồ sơ bệnh nhân, chọn hồ sơ Long và cập nhật thông tin giả lập.
Tiếp tân: vào Tiếp nhận & hàng đợi, tạo lượt khám trực tiếp hoặc tiếp nhận lịch hẹn phù hợp.
Tiếp tân: nhập các chỉ số sinh tồn giả lập.
Bác sĩ: mở hàng đợi, bắt đầu khám, nhập triệu chứng/chẩn đoán/hướng điều trị, chọn dịch vụ và thêm thuốc mẫu, sau đó lưu và in đơn.
Tiếp tân: mở Đơn thuốc & biên lai, xác nhận thu tiền và in biên lai.
Dược sĩ: mở đơn đã thanh toán, xác nhận cấp thuốc và in phiếu cấp thuốc.
Bệnh nhân: xem lịch sử khám, đơn thuốc và chứng từ.
Trưởng phòng khám: xem báo cáo thu tiền, nhật ký kho, nhật ký nghiệp vụ và thực hiện hoàn tiền theo luồng demo.
Kho thuốc: thử thêm thuốc, nhập kho, điều chỉnh số lượng và kiểm tra cảnh báo tồn thấp.
Lịch làm việc và dữ liệu demo được tạo bởi `database.sql`; lịch mẫu có thể phụ thuộc ngày import và thời điểm chạy thử.
8. Kiểm tra mã nguồn
Tùy chọn, cài Node.js để kiểm tra cú pháp JavaScript:
```bash
npm run check
```
Có thể kiểm tra cú pháp PHP bằng lệnh:
```bash
php -l api.php
php -l clinical.php
php -l pro.php
php -l config.php
php -l save_chat.php
php -l kiem_tra_database.php
```
Các lệnh trên chỉ kiểm tra cú pháp, không thay thế việc chạy thử toàn bộ chức năng với Apache và MySQL/MariaDB.
