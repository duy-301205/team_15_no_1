# No9 · Admin đăng ký thiết bị

Từ **Trang chủ Admin → Thiết bị → Thêm mới**, Admin chọn loại, nhập thông tin và một ảnh, xem lại rồi đăng ký. Route Vue là `/admin/devices/create`. Client gọi `http://127.0.0.1:8000/app/controller/device.php` qua cổng Node, dùng cookie phiên Admin (`credentials: 'include'`). PHP ở cổng nội bộ 8001. [Khởi động backend và frontend](../README.md)

## Request và response

Mọi phản hồi của controller có các trường `success`, `code`, `message`, `data`, `errors`. Bảng dưới mô tả phần `data` khi thành công.

| Method | Query | HTTP | Dữ liệu trả về |
|---|---|---|---|
| GET | `?action=types` | 200 | `items` chứa tất cả loại, mỗi mục có `id`, `code`, `name`. |
| GET | `?action=suggest-code&device_type_id=2` | 200 | Ví dụ `{"device_type_id":2,"code":"LT0001"}`. Lấy ID thật từ danh sách loại. |
| POST | `?action=validate` | 200 | Các trường `device_type_id`, `code`, `name`, `description`, `available_flag` đã chuẩn hóa và `device_type: {id, code, name}`. Chỉ đọc DB và kiểm tra tệp. |
| POST | `?action=create` | 201 | Các trường như validate, cùng `id` của thiết bị vừa tạo và `file_name` của ảnh. |

Hai POST dùng `multipart/form-data`. Gửi lại cùng File ở bước đăng ký. Khi dùng FormData, để trình duyệt đặt Content-Type và boundary.

| Trường | Điều kiện |
|---|---|
| `device_type_id` | Số nguyên dương, loại tồn tại trong DB. |
| `code` | Đúng 6 ký tự A–Z/0–9, hai ký tự đầu bằng mã loại hiện hành, duy nhất trên toàn bộ bảng thiết bị. |
| `name`, `description` | Văn bản UTF-8 bắt buộc. Giới hạn lần lượt 100 và 1.000 ký tự sau khi chuẩn hóa xuống dòng và bỏ khoảng trắng đầu/cuối. |
| `available_flag` | Gửi chuỗi `1` hoặc `0`. Bỏ qua trường này sẽ nhận mặc định 1. |
| `image` | Đúng một tệp JPG/JPEG/PNG/GIF, tối đa 2 MiB. PHP kiểm tra phần mở rộng, MIME và thông tin ảnh. Cổng Node kiểm tra số phần tệp trước khi PHP gộp các trường trùng tên; tổng request tối đa 8 MiB. |

**Gợi ý mã.** Trong cùng loại, lấy hậu tố lớn nhất gồm đúng bốn chữ số, cộng 1 và đệm đủ bốn chữ số. Ví dụ với `MC0001`, `MC0017`, `MC9A99`, kết quả là `MC0018`. Loại chưa có hậu tố số bắt đầu từ `0001`. Gợi ý không giữ chỗ. Nếu đã tới `9999`, Admin vẫn có thể nhập một mã chữ-số hợp lệ khác.

## Lưu dữ liệu và xử lý lỗi

Create kiểm tra lại toàn bộ request. Trong một transaction PDO, server khóa chia sẻ dòng loại, kiểm tra lại prefix, thêm `devices`, lưu ảnh bằng tên mới dưới `final-api/web/device/`, rồi thêm `device_images(device_id, file_name, sort_order=1)` và commit. Frontend tải ảnh từ `/web/device/<file_name>`.

DB cần các bảng InnoDB, UNIQUE trên `devices.code`, FK từ `devices.device_type_id` tới `device_types.id` và từ `device_images.device_id` tới `devices.id`. Schema của repo đã có các ràng buộc này. Nếu hai Admin cùng gửi một mã, UNIQUE quyết định request thắng; request còn lại nhận lỗi tại trường code. Lỗi trước commit dẫn đến rollback và dọn tệp mới. Nếu mất xác nhận commit, server giữ tệp khi chưa xác minh được rollback và ghi log để đối chiếu ID cùng tên ảnh. [Schema](../database/schema.sql)

| HTTP | Cách xử lý |
|---|---|
| 400 / 405 | Kiểm tra action và phương thức. |
| 401 / 403 | Kiểm tra phiên đăng nhập và quyền Admin. |
| 404 / 409 | Khi lấy gợi ý: tải lại danh sách nếu loại đã mất; nhập mã thủ công nếu hết dải số. |
| 413 / 422 | Giảm dung lượng request hoặc sửa các trường trong `errors`. Khi POST, loại đã mất, mã trùng và nhiều tệp cùng tên đều trả 422. |
| 500 / 503 | Kiểm tra log và cấu hình cổng HTTP. Nếu kết quả lưu chưa xác định, đối chiếu mã và tệp trong DB trước khi gửi lại. |

## Kiểm thử

Từ gốc repo, trên Windows có Node 22+ và XAMPP, chạy:

```powershell
node tests/no9-http.cjs
npm.cmd --prefix final-frontend run build
```

Script dùng `C:/xampp` mặc định, có thể đặt `XAMPP_HOME` khi cài ở nơi khác. Cần các cổng local 19394 và 18494–18497 trống. Script tự dựng MariaDB cô lập, nạp schema/seed, chạy PHP và cổng HTTP, kiểm tra hai request đồng thời và gây lỗi SQL/tệp trên bản thử. Bước build dùng các dependency frontend đã cài. [Bộ kiểm thử](../tests/no9-http.cjs)

Nghiệm thu N9.07: 73/73 ca HTTP/PHP/MariaDB đạt, gồm hồi quy Auth, No2/No3 và No5/No6. 16/16 ca trình duyệt tự động đạt trong phiên kiểm thử, bao gồm kích thước 375 px. Demo thủ công đã đi qua Nhập → Xác nhận → Sửa lại → Đăng ký và xác minh lại ảnh qua HTTP.

<a id="ban-giao-c"></a>
## Thiết bị bàn giao cho C

Trên DB local của B tại lúc bàn giao: **LT0001 – Laptop demo T4**, ID 1, loại **LT – Laptop**, `available_flag = 1`, **0 lượt mượn đang mở**. Có đúng một ảnh JPEG 124.532 byte, `sort_order = 1`. Tệp đã tải qua cổng HTTP và đối chiếu với bản lưu trên đĩa.

Nếu C dùng DB khác, đăng nhập Admin trên môi trường của C, chọn loại LT (tạo loại qua No6 nếu thiếu), lấy mã gợi ý còn trống, nhập tên **Laptop demo T4**, mô tả **Laptop dùng để kiểm thử luồng mượn trả**, giữ Khả dụng và chọn một ảnh JPEG hợp lệ. Xác nhận rồi đăng ký. Ghi lại mã thực tế ở màn Hoàn tất. Dùng truy vấn sau với mã vừa tạo để kiểm tra trước khi mượn:

```sql
SELECT d.id, d.code, d.name, t.code AS type_code, d.available_flag,
       i.file_name, i.sort_order,
       (SELECT COUNT(*) FROM transactions b
        WHERE b.device_id = d.id AND b.returned_date IS NULL) AS open_loans
FROM devices d JOIN device_types t ON t.id = d.device_type_id
LEFT JOIN device_images i ON i.device_id = d.id
WHERE d.code = 'LT0001';
```

Chọn thiết bị có một dòng ảnh, khả dụng bằng 1 và `open_loans = 0`. Mở `http://127.0.0.1:8000/web/device/<file_name>` trên môi trường tương ứng để kiểm tra ảnh trước khi dùng mã ở No16/No17.

## No8

Từ trang chủ Admin, chọn **Thiết bị → Tìm kiếm** để mở `/admin/devices`. Cả hai API bên dưới dùng session Admin tại `/app/controller/device.php`. Phiên khách nhận 401, tài khoản User nhận 403.

| Phương thức | Tham số | Phản hồi thành công |
| --- | --- | --- |
| GET | `q`, `device_type_id`, `available_flag`, `borrowed`, `page`, `per_page` đều tùy chọn | `data = {items, total, page, per_page}` |
| DELETE | `id` nguyên dương | 200 với `data.id`. Trả 404 nếu thiết bị đã bị xóa, 409 nếu có bất kỳ lượt mượn nào. |

Từ khóa tối đa 100 ký tự, tìm chuỗi con trong mã, tên và mô tả. Loại dùng ID nguyên dương. Hai bộ lọc trạng thái nhận 0 hoặc 1 độc lập. Bỏ trống hoặc chọn cả hai ô cùng nhóm trên UI sẽ bỏ tham số đó. API trả 422 khi giá trị không hợp lệ. Trang đầu là 1, mặc định 10 dòng, hỗ trợ 10 hoặc 20 dòng.

Mỗi phần tử gồm `id, code, name, device_type_id, type_name, available_flag, borrowed, has_history, image`. Danh sách theo ID giảm dần. Ba cờ trạng thái là boolean. `image` là tên tệp thuộc `/web/device/` hoặc null. Ưu tiên ảnh có `sort_order` nhỏ nhất, rồi đến ID ảnh nhỏ nhất.

**Tích hợp No10 và No17.** No10 đăng ký route `devices-edit` tại `/admin/devices/:id/edit`. No8 truyền ID và chỉ hiện thao tác trên thiết bị rảnh. No10 phải kiểm tra lại tình trạng mượn lúc lưu. Cờ khả dụng có thể tắt tại No10. No17 cần khóa cùng dòng `devices` bằng `SELECT ... FOR UPDATE` và kiểm tra lại trước khi tạo lượt mượn. No8 kiểm tra toàn bộ lịch sử trong transaction, để FK xóa các dòng ảnh, rồi mới dọn tệp riêng sau commit. Tệp còn được thiết bị khác tham chiếu được giữ lại.

**Kiểm thử local.** Với Windows, XAMPP, Node 22+, Microsoft Edge và dependencies của `final-frontend`, chạy từ gốc worktree:

```powershell
node tests/no9-http.cjs --no8 --browser
npm.cmd --prefix final-frontend run build
```

Bộ test tạo MariaDB tạm riêng và chạy lại No9 trước No8. Kịch bản tranh chấp giữ khóa qua kết nối SQL độc lập trong khi HTTP DELETE đang chờ. Demo dùng Edge headless qua menu Admin để kiểm tra tìm kiếm, thiết bị đang mượn, hủy và xác nhận xóa, giao diện 375 px và điều hướng tới No9. Luồng sửa từ No8 được kiểm tra ở No10 bên dưới.

## No10

Admin chọn **Sửa** trên thiết bị rảnh ở No8 để mở `/admin/devices/:id/edit`. Các request dùng session Admin và endpoint `/app/controller/device.php`, với `id` là số nguyên dương.

| Request | Phản hồi 200 |
| --- | --- |
| `GET ?id=12` | Thông tin thiết bị gồm mã, tên, mô tả, loại, cờ khả dụng, trạng thái mượn và mảng `images`. Mỗi ảnh có `id`, `file_name`, `sort_order`. |
| `POST ?action=validate-update&id=12` | Trả các trường đã chuẩn hóa, loại thiết bị và danh sách ảnh hiện tại để hiển thị xác nhận. Bước này chỉ đọc. |
| `POST ?action=update&id=12` | Kiểm tra lại dữ liệu, lưu trong transaction và trả `data.id`. Giữ nguyên toàn bộ dữ liệu cũng thành công. |

Ở cả hai bước POST, gửi `FormData` với `code`, `device_type_id`, `name`, `description` và `available_flag` (0 hoặc 1). Áp dụng quy tắc mã, tiền tố và độ dài của No9. Khi xét mã duy nhất, bỏ qua chính ID đang sửa.

Bỏ qua trường `image` để giữ ảnh. Để thay ảnh đại diện, gửi một tệp JPG/JPEG/PNG/GIF hợp lệ, tối đa 2 MiB, ở cả hai lần POST qua cổng API. Nếu có nhiều ảnh, chỉ thay ảnh đầu theo `sort_order, id`; các ảnh còn lại giữ nguyên. Thiết bị chưa có ảnh cần một ảnh hợp lệ. Sau commit, chỉ dọn tệp cũ khi hết tham chiếu.

API trả 401 khi hết phiên, 403 khi sai quyền, 404 khi thiết bị không tồn tại và 422 cho dữ liệu hoặc tệp không hợp lệ. Request vượt giới hạn toàn bộ body trả 413. Khi lưu, server khóa dòng thiết bị và kiểm tra lại lượt mượn chưa trả. Nếu thiết bị vừa được mượn, API trả 409 và giữ dữ liệu cũ.

**Demo và kiểm thử.** Từ No8, chọn Sửa, bỏ Khả dụng, xác nhận, bấm Sửa lại để kiểm tra dữ liệu và tệp đã chọn, rồi cập nhật. Từ màn hình Hoàn tất, trở về No8 và tìm lại mã để kiểm tra trạng thái Đang hỏng. Chạy regression HTTP và demo Edge trên DB cô lập bằng lệnh sau:

```powershell
node tests/no9-http.cjs --no8 --no10 --browser
```

Ca tranh chấp dùng một kết nối SQL riêng tạo lượt mượn. Nghiệm thu trên ứng dụng User còn hai việc: kiểm tra thiết bị hỏng biến mất khỏi No16 và thử cập nhật đồng thời với lượt mượn tạo qua No17.
