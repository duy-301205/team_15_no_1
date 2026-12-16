# No1 · Xác thực T2 của A

Chạy `php -S 127.0.0.1:8000 -t final-api` từ thư mục gốc khi MariaDB trong XAMPP đang chạy. Mở Vue tại `http://127.0.0.1:5173`. Dùng cùng tên máy ở cả hai phía để trình duyệt gửi cookie phiên. Nếu dùng `localhost`, đổi cả hai URL.

## API cho frontend

Đường dẫn chung là `http://127.0.0.1:8000/app/controller/auth.php`. Mọi lệnh fetch cần `credentials: 'include'`. Trình duyệt tự quản lý cookie HttpOnly.

| Phương thức | Tham số | Body JSON | Kết quả 200 |
| --- | --- | --- | --- |
| POST | `?action=login` | `{"login":"admin","password":"Admin123"}` | Tạo phiên và trả về tài khoản |
| GET | `?action=me` | Không có | Trả về tài khoản của phiên hiện tại |
| POST | `?action=logout` | `{}` | Hủy phiên, `data` bằng null |

```js
const response = await fetch('http://127.0.0.1:8000/app/controller/auth.php?action=login', {
  method: 'POST',
  credentials: 'include',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({ login, password }),
})
const result = await response.json()
```

Ví dụ phản hồi đăng nhập thành công

```json
{
  "success": true,
  "code": 200,
  "message": "Đăng nhập thành công.",
  "data": {"id": 1, "role": "admin", "login_id": "admin", "logged_in_at": "2026-12-16 09:15"},
  "errors": {}
}
```

Với giáo viên, `data` gồm `id`, `role` bằng `user`, `email`, `name`, `avatar` và `logged_in_at`. Avatar rỗng dùng biểu tượng mặc định. Thời gian đăng nhập theo giờ Việt Nam. Sau khi tải lại trang, gọi `me` để xác định phiên và hiển thị trang chủ theo vai trò.

Ví dụ phản hồi khi gửi biểu mẫu trống

```json
{
  "success": false,
  "code": 422,
  "message": "Vui lòng kiểm tra thông tin đăng nhập.",
  "data": null,
  "errors": {"login":"Hãy nhập login id","password":"Hãy nhập password"}
}
```

- 422 — Hiển thị lỗi trên từng ô. Tài khoản tối thiểu 4 ký tự, mật khẩu tối thiểu 6 ký tự.
- 401 hoặc 403 khi đăng nhập — Hiển thị `message` từ PHP cho sai thông tin, chưa kích hoạt hoặc bị khóa.
- 401 hoặc 403 tại API được bảo vệ — Trở về màn hình đăng nhập. Sau khi đăng xuất cũng trở về màn hình này.
- 400, 404, 405, 415 — Kiểm tra JSON, action, phương thức và Content-Type tương ứng.

## Hàm phân quyền dùng chung

Ở đầu controller cần bảo vệ, gọi sau khi khởi tạo API và trước mọi thao tác nghiệp vụ.

```php
require_once __DIR__ . '/../common/auth.php';
api_init();
$admin = require_admin();
```

Gọi `api_init()` một lần mỗi request. Dùng `require_user()` cho màn hình giáo viên. Hai hàm trả về tài khoản đã xác thực và tự kiểm tra trạng thái trong DB. Lấy ID từ kết quả này. PHP trả 401 khi mất phiên và 403 khi sai vai trò.

## Tài khoản demo

Dữ liệu demo gồm `admin` với mật khẩu `Admin123` và ba giáo viên dùng `User1234`. Tài khoản `teacher@example.com` hoạt động, `pending@example.com` chưa kích hoạt và `locked@example.com` bị khóa.
