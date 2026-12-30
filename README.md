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

Mở hai terminal tại thư mục gốc dự án. Terminal thứ nhất chạy PHP trên cổng nội bộ:

```sh
php -S 127.0.0.1:8001 -t final-api
```

Terminal thứ hai chạy cổng HTTP cho frontend:

```sh
node tools/no9-api-ingress.cjs 8000 8001
```

Vue và các client dùng `http://127.0.0.1:8000`. Với No9, cổng HTTP đọc các phần multipart trước khi PHP gộp các tệp trùng tên. Một ảnh vẫn dùng trường `image`; tổng request tối đa 8 MiB, giới hạn một ảnh là 2 MiB. Các API khác được chuyển tiếp đến PHP.

Khi triển khai, chuyển toàn bộ lưu lượng API từ reverse proxy đến cổng Node, giữ PHP upstream riêng trên loopback hoặc mạng nội bộ chỉ cổng Node truy cập được. Header `X-No9-Upload-Check` dành cho đoạn kết nối nội bộ; cổng Node xóa mọi giá trị do client gửi. Không đưa địa chỉ hoặc cổng PHP nội bộ ra ngoài. PHP CLI server trong ví dụ dùng cho môi trường phát triển.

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
