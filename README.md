# Hệ thống Quản lý mượn và trả thiết bị (No1)

Hệ thống được phát triển theo kiến trúc tách biệt Frontend – Backend:

- **Backend (`final-api/`)**: PHP thuần (`app/common`, `app/controller`, `app/model`).
- **Frontend (`final-frontend/`)**: Vue.js 3 (`3.5.47`) + Vue Router + Vite.
- **Database (`database/`)**: `schema.sql` (cấu trúc bảng) và `seed.sql` (dữ liệu mẫu).
- **Tài liệu (`docs/`)**: Đặc tả nghiệp vụ, phân công, checkpoint và tài liệu tích hợp API.

---

## 1. Môi trường yêu cầu

- **PHP**: `8.6.x` (bản mốc `8.6.0`, bật `pdo_mysql`)
- **Node.js**: `26.x LTS` (bản mốc `26.14.0`)
- **MariaDB / MySQL**: qua XAMPP hoặc dịch vụ MySQL cục bộ (cổng `3306`)

---

## 2. Khởi tạo Database

Nếu đã tạo database trước No3, chạy một lần `database/migrations/no3_unique_classroom.sql` thay cho việc import lại schema và seed. Nếu có phòng trùng tên trong cùng tòa nhà, script liệt kê các ID và việc thêm khóa sẽ thất bại. Kiểm tra và xử lý các bản ghi trùng rồi chạy lại script.

1. Khởi động **MariaDB / MySQL** (ví dụ bật MySQL trong XAMPP Control Panel).
2. Import lần lượt 2 file SQL trong thư mục `database/`:
   - `database/schema.sql` (tạo database `final_course` và các bảng)
   - `database/seed.sql` (nạp dữ liệu mẫu)

   Có thể import qua phpMyAdmin hoặc dòng lệnh MySQL/MariaDB:

   ```sh
   mysql -u root < database/schema.sql
   mysql -u root < database/seed.sql
   ```

3. Cấu hình kết nối DB mặc định nằm tại `final-api/app/common/db.php`:
   - Host: `127.0.0.1`, Port: `3306`
   - Database: `final_course`
   - Username: `root`, Password: `""` (trống)

---

## 3. Chạy Backend (PHP)

Mở terminal tại thư mục gốc dự án (`equipment-management/`) và chạy:

```sh
php -S 127.0.0.1:8000 -t final-api
```

Backend sẽ chạy tại: `http://127.0.0.1:8000`

Để gửi thư đăng ký No13, chạy `composer install --working-dir=final-api` từ thư mục gốc.
Sao chép `.env.example` thành `.env` ở thư mục gốc, ngang hàng với `final-api`.
Mẫu có sẵn máy chủ Gmail và STARTTLS. Điền cùng địa chỉ Gmail vào `MAIL_FROM`,
`MAIL_SMTP_USERNAME` và điền mật khẩu ứng dụng vào `MAIL_SMTP_PASSWORD` (bỏ dấu cách).
`.env` được Git bỏ qua. Biến đã đặt trong terminal có ưu tiên hơn giá trị trong tệp.

| Biến | Giá trị |
| --- | --- |
| `MAIL_FROM` | Địa chỉ gửi được dịch vụ SMTP cho phép |
| `MAIL_SMTP_HOST` | Máy chủ SMTP |
| `MAIL_SMTP_PORT` | Cổng SMTP, mặc định 587 với STARTTLS, 465 với TLS ngay khi kết nối hoặc 25 với relay |
| `MAIL_SMTP_USERNAME`, `MAIL_SMTP_PASSWORD` | Tài khoản và mật khẩu SMTP nếu dịch vụ yêu cầu xác thực |
| `MAIL_SMTP_ENCRYPTION` | `tls` cho STARTTLS, `ssl` cho TLS ngay khi kết nối. Mặc định STARTTLS khi có tài khoản SMTP |
| `APP_API_BASE_URL` | URL backend trong liên kết kích hoạt, mặc định `http://localhost:8000` |
| `APP_FRONTEND_BASE_URL` | URL Vue để mở màn hình kích hoạt, mặc định `http://localhost:5173` |

### Chạy lại kiểm thử No13–No14

Sau khi khởi động MariaDB với schema của dự án và chạy Composer install, dùng Python 3
chạy lệnh sau từ thư mục gốc:

```sh
python tests/registration_activation.py
```

Script tự chạy hai tiến trình PHP và SMTP giả lập trên các cổng cục bộ, tạo tài khoản thử
trong MariaDB rồi dọn tài khoản và ảnh thử. Nó kiểm tra thời điểm commit so với lúc SMTP nhận
thư, kích hoạt và đăng nhập, đăng ký lại giữ ID, token sai/hết hạn/đã dùng, kích hoạt đồng thời
và hoàn tác dữ liệu khi gửi thư lỗi. Script dùng relay thử riêng kể cả khi máy có cấu hình Gmail.

---

## 4. Chạy Frontend (Vue + Vite)

Mở terminal mới và chạy:

```sh
cd final-frontend
npm install
npm run dev -- --host 127.0.0.1 --port 5173
```

Frontend sẽ chạy tại: `http://127.0.0.1:5173`

> **Lưu ý quan trọng về Session Cookie:**
> Luôn sử dụng đồng nhất hostname `127.0.0.1` cho cả Frontend (`http://127.0.0.1:5173`) và Backend (`http://127.0.0.1:8000`) để trình duyệt gửi kèm cookie phiên `final_course_session` (`credentials: 'include'`). Nếu cần đổi URL Backend, cấu hình biến môi trường `VITE_API_BASE_URL` trong `final-frontend/`.

### Build bản production

```sh
cd final-frontend
npm run build
```

---

## 5. Tài khoản kiểm thử mẫu

| Vai trò | Tài khoản (`Người dùng`) | Mật khẩu | Ghi chú |
| --- | --- | --- | --- |
| **Admin** | `admin` | `Admin123` | Đăng nhập vào `/admin` |
| **User (Hoạt động)** | `teacher@example.com` | `User1234` | Đăng nhập vào `/user` |
| **User (Chưa kích hoạt)** | `pending@example.com` | `User1234` | Trả lỗi `403` chưa kích hoạt |
| **User (Bị khóa)** | `locked@example.com` | `User1234` | Trả lỗi `403` tài khoản bị khóa |
