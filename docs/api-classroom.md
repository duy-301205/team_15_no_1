# No2–No4 · API phòng học

Đăng nhập bằng tài khoản Admin theo [hướng dẫn xác thực](api-auth.md). Địa chỉ local là `http://127.0.0.1:8000/app/controller/classroom.php`. Khi gọi từ Vue, dùng `credentials: 'include'` để gửi cookie phiên.

| Phương thức | Query minh họa | Kết quả |
| --- | --- | --- |
| GET | `?q=12&building=A5&page=1&per_page=10` | 200 · Danh sách và phân trang |
| POST | `?action=validate` | 200 · Thông tin để hiển thị ở màn hình xác nhận |
| POST | `?action=create` | 201 · ID phòng vừa tạo |
| DELETE | `?id=12` | 200 · Đã xóa phòng |

## No2 · Tìm kiếm

Mọi tham số đều có thể bỏ qua. Kết quả sắp xếp theo ID giảm dần.

| Tham số | Quy tắc | Mặc định |
| --- | --- | --- |
| `q` | Tìm chuỗi trong tên hoặc mô tả, tối đa 100 ký tự UTF-8 | Rỗng |
| `building` | A5, T3, T4, T5 hoặc rỗng | Tất cả |
| `page` | Số nguyên từ 1 đến 1.000.000 | 1 |
| `per_page` | 10 hoặc 20 | 10 |

Ví dụ phản hồi khi có một phòng phù hợp

```json
{
  "success": true,
  "code": 200,
  "message": "Tải danh sách phòng học thành công.",
  "data": {
    "items": [{"id": 12, "name": "Phòng 12", "building": "A5", "description": "Có máy chiếu."}],
    "pagination": {"page": 1, "per_page": 10, "total": 1, "total_pages": 1}
  },
  "errors": {}
}
```

Khi không tìm thấy phòng, API vẫn trả 200 với `items: []`, `total: 0` và `total_pages: 1`.

## No3 · Xác nhận và đăng ký

Cả hai lần POST đều gửi đủ bốn trường bằng `multipart/form-data`. Dùng `FormData` và để trình duyệt tự đặt `Content-Type` cùng boundary.

| Trường bắt buộc | Điều kiện |
| --- | --- |
| `name` | Tối đa 100 ký tự, duy nhất trong cùng tòa nhà |
| `building` | A5, T3, T4 hoặc T5 |
| `description` | Tối đa 1.000 ký tự, hỗ trợ nhiều dòng |
| `avatar` | Một tệp JPG, JPEG, PNG hoặc GIF, tối đa 2 MB, nội dung phải khớp định dạng |

1. Gọi `validate`. API trả `data` gồm `name`, `building` và `description` đã chuẩn hóa. Bước này chưa tạo bản ghi hay lưu ảnh vào `web/avatar`. Frontend giữ tệp để xem trước và sửa lại.
2. Khi Admin nhấn **Đăng ký**, gửi lại các giá trị đã xác nhận và tệp ảnh đến `create`. Server kiểm tra lại dữ liệu, lưu ảnh bằng tên mới và ghi tên tệp vào `classrooms.avatar`.

Ví dụ gọi từng bước từ Vue với `room` là dữ liệu phòng và `avatar` là đối tượng File

```js
async function submitRoom(action, room, avatar) {
  const body = new FormData()
  for (const key of ['name', 'building', 'description']) body.append(key, room[key])
  body.append('avatar', avatar)
  const url = 'http://127.0.0.1:8000/app/controller/classroom.php'
  const response = await fetch(url + '?action=' + action, {
    method: 'POST', credentials: 'include', body,
  })
  return response.json()
}
```

Ví dụ đăng ký thành công

```json
{
  "success": true,
  "code": 201,
  "message": "Bạn đã đăng ký thành công phòng học.",
  "data": {"id": 12},
  "errors": {}
}
```

Nếu phòng đã được đăng ký trong lúc chờ xác nhận, quay lại biểu mẫu, giữ dữ liệu và hiển thị `errors.name`. Database tạo trước No3 cần chạy [script nâng cấp](../database/migrations/no3_unique_classroom.sql) để ngăn hai đăng ký đồng thời.

```json
{
  "success": false,
  "code": 422,
  "message": "Vui lòng kiểm tra thông tin phòng học.",
  "data": null,
  "errors": {"name": "Tên phòng học đã tồn tại trong tòa nhà này."}
}
```

## No2 · Xóa phòng

Gửi `DELETE ?id=12` với ID nguyên dương, không gửi body. Thành công trả 200 với `data: null`. Server chỉ dọn ảnh sau khi xóa bản ghi thành công và không còn bản ghi khác tham chiếu đến ảnh. Phòng đã có lịch sử mượn, kể cả đã trả, sẽ nhận 409.

## Xử lý lỗi

| HTTP | Ý nghĩa |
| --- | --- |
| 400 / 405 | Thiếu hoặc sai action khi POST / phương thức không hỗ trợ |
| 401 / 403 | Phiên không hợp lệ / không có quyền truy cập |
| 404 / 409 | Phòng cần xóa không tồn tại / không thể xóa |
| 413 | Tổng dung lượng request vượt `post_max_size` của PHP |
| 422 | Dữ liệu không hợp lệ, gồm ảnh vượt 2 MB hoặc tên trùng. Đọc `errors` theo từng trường |
| 500 / 503 | Lỗi xử lý trên server / chức năng chưa sẵn sàng |

Nếu INSERT thất bại, server dọn ảnh vừa tải lên. Nếu mất kết nối trước khi nhận phản hồi, kiểm tra lại danh sách phòng trước khi gửi lại.

## No4 · Sửa phòng học

| Phương thức | Query | Kết quả |
| --- | --- | --- |
| GET | `?id=12` | Trả thông tin phòng, tên tệp avatar và `version`. Phòng không tồn tại trả 404. |
| POST | `?action=validate-update&id=12` | Nhận `FormData` gồm `version`, `name`, `building`, `description` và ảnh mới nếu có. Trả dữ liệu đã chuẩn hóa để xác nhận. Bước này chỉ đọc. |
| POST | `?action=update&id=12` | Nhận lại dữ liệu đã xác nhận và cùng tệp ảnh nếu có. Thành công trả 200 cùng ID phòng. Phiên bản cũ trả 409, tên trùng trong cùng tòa trả 422. |
### Kiểm thử và nghiệm thu No4

- Chỉ Admin được sửa phòng. API trả 401 khi chưa đăng nhập và 403 khi tài khoản không có quyền Admin.
- Tên và mô tả bắt buộc, tối đa lần lượt 100 và 1.000 ký tự UTF-8. Tòa nhà thuộc A5, T3, T4 hoặc T5. Tên phòng duy nhất trong cùng tòa, loại trừ chính ID đang sửa.
- Avatar mới là tùy chọn. Nếu thay ảnh, chọn JPG/JPEG/PNG/GIF hợp lệ, tối đa 2 MB. Nếu giữ ảnh, bỏ qua trường `avatar` ở cả hai lần POST.
- Demo từ No2: chọn Sửa, đổi mô tả, xác nhận, bấm Sửa lại rồi cập nhật. Tìm lại phòng ở No2 và mở lại để kiểm tra. Lặp lại với ảnh mới và tải lại trang để kiểm tra ảnh đã lưu.
- Kiểm tra tranh chấp: mở cùng phòng ở hai tab, xác nhận ở cả hai rồi lưu lần lượt. Tab đầu cập nhật thành công. Tab còn lại nhận HTTP 409. Mở lại phòng để đối chiếu dữ liệu của tab đầu.
- DB cũ cần có `UNIQUE (name, building)`. Kiểm tra bằng `SHOW INDEX FROM classrooms`. Nếu thiếu khóa, dùng [migration No3](../database/migrations/no3_unique_classroom.sql).
- Kết quả tại commit `94b2be5`: 25/25 kiểm tra tích hợp HTTP/PHP/MariaDB đạt, PHP syntax 14/14 đạt, frontend build thành công. Đã demo trên desktop và ở chiều rộng 375 px. Đã xác minh khóa `uq_classrooms_name_building` trên DB local.
