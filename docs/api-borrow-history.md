# No11 · Lịch sử mượn trả thiết bị

Admin mở **Trang chủ → Lịch sử mượn → Xem lịch sử** tại `/admin/transactions/history`. Màn hình gọi `GET /app/controller/borrow_history.php` bằng cookie phiên. Mỗi dòng là một lượt mượn, định danh bằng `transactions.id`.

## Truy vấn

| Tham số | Quy tắc |
| --- | --- |
| `device` | Tìm chuỗi con trong mã hoặc tên thiết bị. Tùy chọn, chuỗi UTF-8 tối đa 255 ký tự. |
| `borrower` | Tìm chuỗi con trong tên hoặc email người mượn. Cùng quy tắc với `device`. |
| `page` | Số nguyên từ 1 đến 1.000.000. Mặc định 1. |
| `per_page` | 10 hoặc 20 dòng. Mặc định 10. |

Ví dụ: `GET /app/controller/borrow_history.php?device=MC&borrower=teacher&page=1&per_page=10`. Khi dùng cả hai bộ lọc, mỗi lượt phải thỏa cả hai. API bỏ khoảng trắng đầu/cuối của từ khóa. Mã HTTP: 200 thành công, 401 thiếu phiên, 403 sai quyền, 405 sai phương thức, 422 tham số không hợp lệ.

## Phản hồi

JSON dùng cấu trúc chung `success, code, message, data, errors`. Khi thành công, `data` chứa `items`, `total` (số lượt sau khi lọc, trước phân trang), `page` và `per_page`. Thứ tự là ID lượt giảm dần. Trang vượt cuối trả `items: []` cùng tổng thực tế.

| Trường của mỗi phần tử trong `items` | Ý nghĩa |
| --- | --- |
| `id` | ID lượt mượn; cùng thiết bị có thể có nhiều lượt khác nhau. |
| `device_code`, `device_name` | Mã và tên thiết bị của lượt. |
| `borrower_name`, `borrower_email` | Người mượn theo `transactions.user_id`. |
| `classroom_name`, `building` | Phòng và tòa nhà theo `transactions.classroom_id`. |
| `created` | Thời điểm lập lượt. |
| `start_transaction_plan`, `end_transaction_plan` | Bắt đầu mượn và kết thúc dự kiến. |
| `returned_date` | `null` khi đang mượn; có thời điểm trả thực tế khi đã trả. Các mốc thời gian có dạng `YYYY-MM-DD HH:mm:ss`. |
| `borrow_note`, `return_note` | Ghi chú lúc mượn và lúc trả, có thể là `null`. |
| `borrow_images`, `return_images` | Hai mảng ảnh riêng của cùng `transaction_id`. Nhóm thiếu ảnh trả `[]`. |

Mỗi ảnh có dạng `{"id":7,"file_name":"borrow-7.jpg","sort_order":1}`. Loại 1 thuộc `borrow_images`, loại 2 thuộc `return_images`. Mỗi mảng sắp theo `sort_order` rồi `id` tăng dần. Vue tải ảnh tại `<API_BASE_URL>/web/borrow/<file_name>` và mã hóa tên tệp bằng `encodeURIComponent`. API đọc ảnh theo nhóm ID trên trang nên một lượt có nhiều ảnh vẫn chỉ chiếm một dòng.

## Chạy lại và demo

Từ gốc worktree trên Windows, dùng Node 22+, XAMPP và Microsoft Edge. Cài dependencies theo lockfile nếu là checkout mới. Bộ test tạo MariaDB, API và dữ liệu thử trong thư mục tạm riêng.

```powershell
npm.cmd --prefix final-frontend ci
node tests/no11-http.cjs --browser
npm.cmd --prefix final-frontend run build
```

Chạy riêng HTTP bằng `node tests/no11-http.cjs`. Để xem thủ công, khởi động PHP và Vue theo [README](../README.md), đăng nhập Admin rồi mở **Xem lịch sử**. Trên DB có giao dịch, nhập mã thiết bị và một phần email, kiểm tra tổng, chuyển trang và bấm ảnh ở từng nhóm để xem ảnh gốc. DB trống hiển thị “Không tìm thấy lượt mượn”.

## Bằng chứng và phần chờ tích hợp

Tại HEAD implementation `9fc23f6`: 19/19 test HTTP đạt, PHP lint 16/16 đạt, Vue production build và `git diff --check origin/main...HEAD` đạt. Demo Edge desktop và 375 px đạt với dữ liệu thử, gồm phân quyền, lọc kết hợp, phân trang, nhóm ảnh, ảnh thiếu, thử lại sau lỗi và bỏ qua phản hồi tìm kiếm cũ.

**No11.4 — PARTIAL PASS.** Schema và đặc tả No17/18 đã được đối chiếu. Tại checkpoint No11.5A, các nhánh và PR trên origin chưa cung cấp luồng mượn/trả thực tế của Role C. Cả năm ca dưới đây còn **BLOCKED**:

| Ca | Nghiệm thu còn thiếu |
| --- | --- |
| TC01 | Mượn qua No17 rồi tìm đúng lượt, thiết bị và người mượn trong API và giao diện No11. |
| TC02 | Đối chiếu thời gian, trạng thái đang mượn, ảnh lúc mượn và nhóm ảnh trả rỗng trên lượt vừa tạo. |
| TC03 | Trả qua No18 trên cùng ID; kiểm tra ngày trả, ảnh hai thời điểm và số lượt. |
| TC04 | Mượn/trả hai lần cùng thiết bị; đối chiếu ID, người mượn, ngày và ảnh từng lượt. |
| TC05 | Lọc riêng và kết hợp mã/tên thiết bị, tên/email người mượn trên dữ liệu do No17/18 tạo. |

Checklist No11 và mục kiểm thử tích hợp Role B vẫn mở cho đến khi chạy được các ca này.
